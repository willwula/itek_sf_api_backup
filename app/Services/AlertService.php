<?php
// ABOUTME: 核心告警服務，實作分級告警邏輯與自動控制觸發
// ABOUTME: 管理告警生命週期與滅火系統自動啟動

namespace App\Services;

use App\Models\Alert;
use App\Models\SensorData;
use App\Models\BatteryPack;
use App\Models\ControlAction;
use App\Jobs\TriggerFireSuppressionJob;
use App\Events\TemperatureAlertTriggered;
use App\Events\FireSuppressionActivated;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class AlertService
{
    const TEMP_WARNING_THRESHOLD = 160.0;
    const TEMP_CRITICAL_THRESHOLD = 240.0;

    public function __construct(
        private RelayCommandService $relayService
    ) {}

    /**
     * 檢查溫度告警
     */
    public function checkTemperatureAlert(SensorData $sensorData): ?Alert
    {
        $temperature = $sensorData->temperature;
        $batteryPack = $sensorData->batteryPack;

        // 檢查是否達到告警閾值
        if ($temperature < self::TEMP_WARNING_THRESHOLD) {
            return null; // 正常溫度
        }

        // 檢查是否已有相同等級的活動告警
        $alertLevel = $temperature >= self::TEMP_CRITICAL_THRESHOLD ? 'critical' : 'warning';
        
        $existingAlert = Alert::where('battery_pack_id', $batteryPack->id)
            ->where('level', $alertLevel)
            ->where('status', 'active')
            ->latest('triggered_at')
            ->first();

        // 如果已有相同等級的活動告警，不重複建立
        if ($existingAlert) {
            Log::debug('Alert already exists for this level', [
                'battery_pack_id' => $batteryPack->id,
                'level' => $alertLevel,
                'existing_alert_id' => $existingAlert->id
            ]);
            return $existingAlert;
        }

        $threshold = $alertLevel === 'critical' 
            ? self::TEMP_CRITICAL_THRESHOLD 
            : self::TEMP_WARNING_THRESHOLD;

        // 建立告警記錄
        $alert = Alert::create([
            'battery_pack_id' => $batteryPack->id,
            'level' => $alertLevel,
            'temperature' => $temperature,
            'threshold' => $threshold,
            'message' => $this->generateAlertMessage($alertLevel, $temperature, $batteryPack),
            'triggered_at' => now(),
            'status' => 'active'
        ]);

        Log::info("Temperature alert triggered", [
            'alert_id' => $alert->id,
            'level' => $alertLevel,
            'temperature' => $temperature,
            'threshold' => $threshold,
            'battery_pack_id' => $batteryPack->id,
            'storage_unit' => $batteryPack->storageUnit->unit_id,
            'container' => $batteryPack->storageUnit->container->container_id
        ]);

        // 廣播告警事件
        broadcast(new TemperatureAlertTriggered($alert));

        // 如果是嚴重告警，立即觸發滅火系統
        if ($alertLevel === 'critical') {
            $this->triggerFireSuppression($alert);
        }

        return $alert;
    }

    /**
     * 觸發滅火系統
     */
    private function triggerFireSuppression(Alert $alert): void
    {
        Log::critical('Triggering fire suppression system', [
            'alert_id' => $alert->id,
            'battery_pack_id' => $alert->battery_pack_id,
            'temperature' => $alert->temperature
        ]);

        // 建立控制動作記錄
        $controlAction = ControlAction::create([
            'alert_id' => $alert->id,
            'battery_pack_id' => $alert->battery_pack_id,
            'action_type' => 'valve_open',
            'trigger_type' => 'automatic',
            'status' => 'pending'
        ]);

        // 非同步執行滅火指令 - 使用高優先級佇列
        TriggerFireSuppressionJob::dispatch($controlAction)
            ->onQueue('fire-suppression');

        // 廣播滅火啟動事件
        broadcast(new FireSuppressionActivated($alert, $controlAction));

        Log::info('Fire suppression job dispatched', [
            'alert_id' => $alert->id,
            'control_action_id' => $controlAction->id
        ]);
    }

    /**
     * 生成告警訊息
     */
    private function generateAlertMessage(string $level, float $temperature, BatteryPack $batteryPack): string
    {
        $unit = $batteryPack->storageUnit;
        $container = $unit->container;
        
        $levelText = $level === 'critical' ? '嚴重告警' : '警告';
        
        return sprintf(
            '%s: 溫度異常 - 容器 %s, 儲能櫃 %s, 電池包 %d, 溫度: %.1f°C (閾值: %.1f°C)',
            $levelText,
            $container->name,
            $unit->unit_id,
            $batteryPack->pack_number,
            $temperature,
            $level === 'critical' ? self::TEMP_CRITICAL_THRESHOLD : self::TEMP_WARNING_THRESHOLD
        );
    }

    /**
     * 確認告警
     */
    public function acknowledgeAlert(int $alertId, ?string $userId = null): bool
    {
        $alert = Alert::find($alertId);
        
        if (!$alert || $alert->status !== 'active') {
            Log::warning('Cannot acknowledge alert', [
                'alert_id' => $alertId,
                'status' => $alert?->status,
                'user_id' => $userId
            ]);
            return false;
        }

        $alert->update([
            'status' => 'acknowledged',
            'acknowledged_at' => now()
        ]);

        Log::info('Alert acknowledged', [
            'alert_id' => $alertId,
            'user_id' => $userId,
            'acknowledged_at' => now()->toISOString()
        ]);

        return true;
    }

    /**
     * 解決告警
     */
    public function resolveAlert(int $alertId, ?string $userId = null): bool
    {
        $alert = Alert::find($alertId);
        
        if (!$alert || !in_array($alert->status, ['active', 'acknowledged'])) {
            Log::warning('Cannot resolve alert', [
                'alert_id' => $alertId,
                'status' => $alert?->status,
                'user_id' => $userId
            ]);
            return false;
        }

        $alert->update([
            'status' => 'resolved',
            'resolved_at' => now()
        ]);

        Log::info('Alert resolved', [
            'alert_id' => $alertId,
            'user_id' => $userId,
            'resolved_at' => now()->toISOString(),
            'duration_minutes' => $alert->triggered_at->diffInMinutes(now())
        ]);

        return true;
    }

    /**
     * 獲取活動告警統計
     */
    public function getActiveAlertStats(): array
    {
        $stats = Alert::where('status', 'active')
            ->selectRaw('
                level,
                COUNT(*) as count,
                AVG(temperature) as avg_temp,
                MAX(temperature) as max_temp,
                MIN(triggered_at) as oldest_alert
            ')
            ->groupBy('level')
            ->get()
            ->keyBy('level');

        return [
            'total_active' => Alert::where('status', 'active')->count(),
            'warning_count' => $stats->get('warning')?->count ?? 0,
            'critical_count' => $stats->get('critical')?->count ?? 0,
            'stats_by_level' => $stats->toArray()
        ];
    }

    /**
     * 檢查電池包是否有活動告警
     */
    public function hasActiveAlert(BatteryPack $batteryPack, ?string $level = null): bool
    {
        $query = Alert::where('battery_pack_id', $batteryPack->id)
            ->where('status', 'active');

        if ($level) {
            $query->where('level', $level);
        }

        return $query->exists();
    }

    /**
     * 自動解決過期的警告告警
     */
    public function autoResolveExpiredWarnings(int $hoursThreshold = 2): int
    {
        $expiredThreshold = Carbon::now()->subHours($hoursThreshold);
        
        $expiredAlerts = Alert::where('status', 'active')
            ->where('level', 'warning')
            ->where('triggered_at', '<', $expiredThreshold)
            ->get();

        $resolvedCount = 0;
        
        foreach ($expiredAlerts as $alert) {
            // 檢查最新溫度是否已回到正常範圍
            $latestReading = $alert->batteryPack->latestSensorData();
            
            if ($latestReading && $latestReading->temperature < self::TEMP_WARNING_THRESHOLD) {
                $this->resolveAlert($alert->id, 'system_auto');
                $resolvedCount++;
            }
        }

        if ($resolvedCount > 0) {
            Log::info('Auto-resolved expired warning alerts', [
                'resolved_count' => $resolvedCount,
                'hours_threshold' => $hoursThreshold
            ]);
        }

        return $resolvedCount;
    }
}
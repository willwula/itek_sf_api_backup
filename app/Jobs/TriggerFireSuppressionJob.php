<?php
// ABOUTME: 非同步執行滅火系統觸發任務
// ABOUTME: 發送電磁閥開啟指令並記錄執行結果

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use App\Models\ControlAction;
use App\Services\RelayCommandService;

class TriggerFireSuppressionJob implements ShouldQueue
{
    use Queueable;

    public $timeout = 30;
    public $tries = 2; // 重要安全操作，只重試一次
    public $maxExceptions = 1;

    /**
     * Create a new job instance.
     */
    public function __construct(
        private ControlAction $controlAction
    ) {
        // 設定為高優先級佇列
        $this->onQueue('fire-suppression');
    }

    /**
     * Execute the job.
     */
    public function handle(RelayCommandService $relayService): void
    {
        $batteryPack = $this->controlAction->batteryPack;
        $alert = $this->controlAction->alert;
        
        Log::critical('Executing fire suppression command', [
            'control_action_id' => $this->controlAction->id,
            'alert_id' => $alert->id,
            'battery_pack_id' => $batteryPack->id,
            'storage_unit' => $batteryPack->storageUnit->unit_id,
            'container' => $batteryPack->storageUnit->container->container_id,
            'temperature' => $alert->temperature
        ]);

        try {
            // 發送電磁閥開啟指令
            $result = $relayService->sendValveControl($batteryPack, 'open');
            
            // 更新控制動作狀態
            $this->controlAction->update([
                'status' => $result['success'] ? 'executed' : 'failed',
                'command_sent' => json_encode($result['command']),
                'response_received' => json_encode($result['response'] ?? $result['error']),
                'executed_at' => $result['executed_at']
            ]);

            if ($result['success']) {
                Log::critical('Fire suppression activated successfully', [
                    'control_action_id' => $this->controlAction->id,
                    'battery_pack_id' => $batteryPack->id,
                    'alert_id' => $alert->id,
                    'execution_time_ms' => $this->calculateExecutionTime(),
                    'command_response' => $result['response']
                ]);

                // 記錄成功的滅火操作到審計日誌
                $this->logFireSuppressionSuccess($result);
                
            } else {
                Log::critical('Fire suppression activation failed', [
                    'control_action_id' => $this->controlAction->id,
                    'battery_pack_id' => $batteryPack->id,
                    'alert_id' => $alert->id,
                    'error' => $result['error'],
                    'command_sent' => $result['command']
                ]);

                // 記錄失敗的滅火操作
                $this->logFireSuppressionFailure($result);
                
                // 滅火失敗時，考慮觸發額外的緊急處理
                $this->handleFireSuppressionFailure($result);
            }

        } catch (\Exception $e) {
            // 更新為失敗狀態
            $this->controlAction->update([
                'status' => 'failed',
                'response_received' => json_encode([
                    'error' => $e->getMessage(),
                    'exception' => get_class($e)
                ]),
                'executed_at' => now()
            ]);

            Log::critical('Fire suppression job exception', [
                'control_action_id' => $this->controlAction->id,
                'battery_pack_id' => $batteryPack->id,
                'alert_id' => $alert->id,
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            throw $e; // 重新拋出異常以觸發重試機制
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        $this->controlAction->update([
            'status' => 'failed',
            'response_received' => json_encode([
                'final_error' => $exception->getMessage(),
                'failed_at' => now()->toISOString()
            ])
        ]);

        $batteryPack = $this->controlAction->batteryPack;
        $alert = $this->controlAction->alert;

        Log::critical('Fire suppression job failed permanently', [
            'control_action_id' => $this->controlAction->id,
            'battery_pack_id' => $batteryPack->id,
            'alert_id' => $alert->id,
            'final_error' => $exception->getMessage(),
            'attempts' => $this->attempts()
        ]);

        // 可以在這裡觸發緊急通知或備用處理程序
        $this->triggerEmergencyNotification($exception);
    }

    /**
     * 記錄成功的滅火操作
     */
    private function logFireSuppressionSuccess(array $result): void
    {
        $batteryPack = $this->controlAction->batteryPack;
        $alert = $this->controlAction->alert;
        
        Log::channel('audit')->info('FIRE_SUPPRESSION_SUCCESS', [
            'control_action_id' => $this->controlAction->id,
            'alert_id' => $alert->id,
            'battery_pack_id' => $batteryPack->id,
            'storage_unit_id' => $batteryPack->storageUnit->unit_id,
            'container_id' => $batteryPack->storageUnit->container->container_id,
            'temperature' => $alert->temperature,
            'threshold' => $alert->threshold,
            'executed_at' => $result['executed_at'],
            'command_sent' => $result['command'],
            'relay_response' => $result['response']
        ]);
    }

    /**
     * 記錄失敗的滅火操作
     */
    private function logFireSuppressionFailure(array $result): void
    {
        $batteryPack = $this->controlAction->batteryPack;
        $alert = $this->controlAction->alert;
        
        Log::channel('audit')->error('FIRE_SUPPRESSION_FAILURE', [
            'control_action_id' => $this->controlAction->id,
            'alert_id' => $alert->id,
            'battery_pack_id' => $batteryPack->id,
            'storage_unit_id' => $batteryPack->storageUnit->unit_id,
            'container_id' => $batteryPack->storageUnit->container->container_id,
            'temperature' => $alert->temperature,
            'error' => $result['error'],
            'command_sent' => $result['command'],
            'failed_at' => $result['executed_at']
        ]);
    }

    /**
     * 處理滅火失敗的情況
     */
    private function handleFireSuppressionFailure(array $result): void
    {
        $batteryPack = $this->controlAction->batteryPack;
        
        // 檢查是否需要觸發儲能櫃級別的緊急停機
        $criticalAlerts = $batteryPack->storageUnit->batteryPacks()
            ->whereHas('alerts', function ($query) {
                $query->where('status', 'active')
                      ->where('level', 'critical');
            })
            ->count();

        // 如果同一個儲能櫃有多個嚴重告警，考慮整櫃停機
        if ($criticalAlerts >= 3) {
            Log::critical('Multiple critical alerts detected, considering unit shutdown', [
                'storage_unit_id' => $batteryPack->storageUnit->id,
                'critical_alerts_count' => $criticalAlerts
            ]);
            
            // 這裡可以觸發儲能櫃級別的緊急停機
            // $this->triggerUnitEmergencyShutdown($batteryPack->storageUnit);
        }
    }

    /**
     * 觸發緊急通知
     */
    private function triggerEmergencyNotification(\Throwable $exception): void
    {
        $batteryPack = $this->controlAction->batteryPack;
        $alert = $this->controlAction->alert;
        
        // 這裡可以實作緊急通知邏輯
        // 例如：發送SMS、電子郵件、推播通知等
        
        Log::critical('EMERGENCY_NOTIFICATION_TRIGGERED', [
            'reason' => 'fire_suppression_job_failed',
            'control_action_id' => $this->controlAction->id,
            'alert_id' => $alert->id,
            'battery_pack_id' => $batteryPack->id,
            'temperature' => $alert->temperature,
            'exception' => $exception->getMessage()
        ]);
    }

    /**
     * 計算執行時間
     */
    private function calculateExecutionTime(): ?int
    {
        if (!$this->controlAction->executed_at) {
            return null;
        }
        
        return $this->controlAction->created_at
            ->diffInMilliseconds($this->controlAction->executed_at);
    }

    /**
     * Get the tags that should be assigned to the job.
     *
     * @return array<int, string>
     */
    public function tags(): array
    {
        return [
            'fire-suppression',
            'critical',
            'control-action:' . $this->controlAction->id,
            'battery-pack:' . $this->controlAction->battery_pack_id
        ];
    }
}
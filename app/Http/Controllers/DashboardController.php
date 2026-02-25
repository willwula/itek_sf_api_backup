<?php
// ABOUTME: 儀表板控制器，提供系統整體統計和狀態概覽
// ABOUTME: 聚合容器、告警和感測器數據的即時統計資訊

namespace App\Http\Controllers;

use App\Models\Container;
use App\Models\StorageUnit;
use App\Models\BatteryPack;
use App\Models\Alert;
use App\Models\SensorData;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    /**
     * 取得系統整體狀態概覽
     */
    public function overview(): JsonResponse
    {
        $totalContainers  = Container::count();
        $totalStorageUnits = StorageUnit::count();
        $totalBatteryPacks = BatteryPack::where('is_active', true)->count();

        $criticalAlerts = Alert::where('status', 'active')->where('level', 'critical')->count();
        $warningAlerts  = Alert::where('status', 'active')->where('level', 'warning')->count();
        $activeAlerts   = $criticalAlerts + $warningAlerts;

        $systemStatus = 'normal';
        if ($criticalAlerts > 0) {
            $systemStatus = 'critical';
        } elseif ($warningAlerts > 0) {
            $systemStatus = 'warning';
        }

        $lastUpdate = SensorData::latest('measured_at')->value('measured_at');

        return response()->json([
            'success' => true,
            'data'    => [
                'total_containers'      => $totalContainers,
                'total_storage_units'   => $totalStorageUnits,
                'total_battery_packs'   => $totalBatteryPacks,
                'active_alerts'         => $activeAlerts,
                'active_critical_alerts' => $criticalAlerts,
                'active_warning_alerts' => $warningAlerts,
                'system_status'         => $systemStatus,
                'last_update'           => $lastUpdate?->toISOString() ?? now()->toISOString(),
            ],
        ]);
    }
}

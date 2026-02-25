<?php
// ABOUTME: 容器控制器，管理儲能貨櫃、儲能櫃和電池包的資料查詢
// ABOUTME: 提供嵌套結構的設備層級數據，包含即時溫度與告警狀態

namespace App\Http\Controllers;

use App\Models\Container;
use App\Models\StorageUnit;
use App\Models\BatteryPack;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class ContainerController extends Controller
{
    /**
     * 取得所有容器（含嵌套儲能櫃與電池包最新溫度）
     */
    public function containers(): JsonResponse
    {
        $containers = Container::with([
            'storageUnits' => function ($q) {
                $q->orderBy('unit_id')->with([
                    'batteryPacks' => function ($q) {
                        $q->where('is_active', true)
                          ->orderBy('pack_number')
                          ->with([
                              'sensorData' => fn($q) => $q->latest('measured_at')->limit(1),
                              'activeAlerts',
                          ]);
                    },
                ]);
            },
        ])->get();

        $data = $containers->map(fn($c) => $this->transformContainer($c));

        return response()->json(['success' => true, 'data' => $data]);
    }

    /**
     * 取得儲能櫃列表
     */
    public function storageUnits(Request $request): JsonResponse
    {
        $query = StorageUnit::with('container')->orderBy('unit_id');

        if ($request->has('container_id')) {
            $query->where('container_id', $request->integer('container_id'));
        }

        return response()->json(['success' => true, 'data' => $query->get()]);
    }

    /**
     * 取得電池包列表（含最新感測器數據）
     */
    public function batteryPacks(Request $request): JsonResponse
    {
        $query = BatteryPack::with([
            'sensorData' => fn($q) => $q->latest('measured_at')->limit(1),
            'storageUnit.container',
        ])->orderBy('pack_number');

        if ($request->has('storage_unit_id')) {
            $query->where('storage_unit_id', $request->integer('storage_unit_id'));
        }

        return response()->json(['success' => true, 'data' => $query->get()]);
    }

    /**
     * 將容器資料轉換為前端所需格式（含嵌套層級與狀態）
     */
    private function transformContainer(Container $container): array
    {
        $hasCritical = false;
        $hasWarning = false;

        $units = $container->storageUnits->map(function ($unit) use (&$hasCritical, &$hasWarning) {
            $packs = $unit->batteryPacks->map(function ($pack) use (&$hasCritical, &$hasWarning) {
                $latestData = $pack->sensorData->first();
                $temperature = $latestData?->temperature ?? 0;
                $alertLevel = 'normal';

                if ($pack->activeAlerts->isNotEmpty()) {
                    $maxLevel = $pack->activeAlerts->contains('level', 'critical') ? 'critical' : 'warning';
                    $alertLevel = $maxLevel;
                    if ($maxLevel === 'critical') {
                        $hasCritical = true;
                    } else {
                        $hasWarning = true;
                    }
                } elseif ($temperature >= 240) {
                    $alertLevel = 'critical';
                    $hasCritical = true;
                } elseif ($temperature >= 160) {
                    $alertLevel = 'warning';
                    $hasWarning = true;
                }

                return [
                    'id'           => $pack->id,
                    'pack_number'  => $pack->pack_number,
                    'name'         => "電池包-{$pack->pack_number}",
                    'temperature'  => $temperature,
                    'quality'      => $latestData?->quality ?? 'unknown',
                    'alertLevel'   => $alertLevel,
                    'last_updated' => $latestData?->measured_at?->toISOString(),
                ];
            })->values()->toArray();

            return [
                'id'      => $unit->id,
                'unit_id' => $unit->unit_id,
                'name'    => "儲能櫃-{$unit->unit_id}",
                'enabled' => $unit->is_active,
                'plc_id'  => $unit->plc_id,
                'packs'   => $packs,
            ];
        })->values()->toArray();

        $status = 'normal';
        if ($hasCritical) {
            $status = 'critical';
        } elseif ($hasWarning) {
            $status = 'warning';
        }

        return [
            'id'           => $container->id,
            'container_id' => $container->container_id,
            'name'         => $container->name,
            'location'     => $container->location,
            'status'       => $status,
            'units'        => $units,
        ];
    }
}

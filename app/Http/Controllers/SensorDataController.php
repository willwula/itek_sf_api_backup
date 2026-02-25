<?php
// ABOUTME: 感測器數據控制器，提供即時和歷史溫度查詢功能
// ABOUTME: 支援依容器、儲能櫃或電池包篩選，並提供系統統計

namespace App\Http\Controllers;

use App\Models\SensorData;
use App\Models\BatteryPack;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class SensorDataController extends Controller
{
    /**
     * 取得各電池包最新一筆感測器數據
     */
    public function current(Request $request): JsonResponse
    {
        // 子查詢取得每個電池包最新記錄的 ID
        $latestIds = SensorData::selectRaw('MAX(id) as id')
            ->groupBy('battery_pack_id');

        $query = SensorData::with(['batteryPack.storageUnit.container'])
            ->joinSub($latestIds, 'latest', fn($j) => $j->on('sensor_data.id', '=', 'latest.id'));

        if ($request->has('storage_unit_id')) {
            $query->whereHas('batteryPack', fn($q) =>
                $q->where('storage_unit_id', $request->integer('storage_unit_id'))
            );
        }

        if ($request->has('battery_pack_id')) {
            $query->where('battery_pack_id', $request->integer('battery_pack_id'));
        }

        $data = $query->get('sensor_data.*')->map(fn($sd) => [
            'battery_pack_id' => $sd->battery_pack_id,
            'temperature'     => $sd->temperature,
            'quality'         => $sd->quality,
            'measured_at'     => $sd->measured_at?->toISOString(),
            'battery_pack'    => [
                'id'              => $sd->batteryPack->id,
                'pack_number'     => $sd->batteryPack->pack_number,
                'storage_unit_id' => $sd->batteryPack->storage_unit_id,
            ],
        ]);

        return response()->json(['success' => true, 'data' => $data]);
    }

    /**
     * 取得感測器歷史數據（依時間範圍）
     */
    public function history(Request $request): JsonResponse
    {
        $request->validate([
            'battery_pack_id' => 'sometimes|integer|exists:battery_packs,id',
            'storage_unit_id' => 'sometimes|integer|exists:storage_units,id',
            'start_time'      => 'sometimes|date',
            'end_time'        => 'sometimes|date|after:start_time',
            'interval'        => 'sometimes|string|in:1m,10m,1h',
        ]);

        $query = SensorData::query()->orderBy('measured_at');

        if ($request->has('battery_pack_id')) {
            $query->where('battery_pack_id', $request->integer('battery_pack_id'));
        }

        if ($request->has('storage_unit_id')) {
            $query->whereHas('batteryPack', fn($q) =>
                $q->where('storage_unit_id', $request->integer('storage_unit_id'))
            );
        }

        $startTime = $request->start_time ? now()->parse($request->start_time) : now()->subDay();
        $endTime   = $request->end_time   ? now()->parse($request->end_time)   : now();

        $data = $query->whereBetween('measured_at', [$startTime, $endTime])
            ->get(['battery_pack_id', 'temperature', 'quality', 'measured_at'])
            ->map(fn($sd) => [
                'battery_pack_id' => $sd->battery_pack_id,
                'temperature'     => $sd->temperature,
                'quality'         => $sd->quality,
                'measured_at'     => $sd->measured_at?->toISOString(),
            ]);

        return response()->json([
            'success' => true,
            'data'    => $data,
            'meta'    => [
                'start_time' => $startTime->toISOString(),
                'end_time'   => $endTime->toISOString(),
                'count'      => $data->count(),
            ],
        ]);
    }

    /**
     * 取得感測器系統統計資訊
     */
    public function stats(): JsonResponse
    {
        $cutoffTime = now()->subMinutes(5);

        $totalPacks  = BatteryPack::where('is_active', true)->count();
        $onlinePacks = SensorData::selectRaw('COUNT(DISTINCT battery_pack_id) as count')
            ->where('measured_at', '>=', $cutoffTime)
            ->value('count');

        $latestTemps = SensorData::joinSub(
            SensorData::selectRaw('MAX(id) as id')->groupBy('battery_pack_id'),
            'latest',
            fn($j) => $j->on('sensor_data.id', '=', 'latest.id')
        )->get('sensor_data.temperature');

        $avgTemp = $latestTemps->avg('temperature');
        $maxTemp = $latestTemps->max('temperature');
        $minTemp = $latestTemps->min('temperature');

        return response()->json([
            'success' => true,
            'data'    => [
                'total_sensors'  => $totalPacks,
                'online_sensors' => (int) $onlinePacks,
                'avg_temperature' => $avgTemp ? round($avgTemp, 1) : null,
                'max_temperature' => $maxTemp,
                'min_temperature' => $minTemp,
                'last_updated'    => now()->toISOString(),
            ],
        ]);
    }
}

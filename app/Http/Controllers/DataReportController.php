<?php
// ABOUTME: 接收來自 Relay 的感測器數據上傳 API
// ABOUTME: 驗證數據格式並將處理任務放入佇列

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use App\Jobs\ProcessSensorDataJob;
use App\Http\Requests\SensorDataReportRequest;

class DataReportController extends Controller
{
    /**
     * 接收 Relay 上傳的感測器數據
     */
    public function reportSensorData(SensorDataReportRequest $request): JsonResponse
    {
        $validatedData = $request->validated();

        Log::info('Sensor data received from relay', [
            'container_id' => $validatedData['containerId'],
            'timestamp' => $validatedData['timestamp'],
            'data_count' => count($validatedData['data'])
        ]);

        // 將數據處理任務放入佇列
        ProcessSensorDataJob::dispatch($validatedData)
            ->onQueue('sensor-data');

        return response()->json([
            'success' => true,
            'message' => 'Data received and queued for processing',
            'received_at' => now()->toISOString()
        ]);
    }

    /**
     * Relay 心跳檢查
     */
    public function heartbeat(Request $request): JsonResponse
    {
        // 更新 Relay 狀態
        Cache::put('relay_last_heartbeat', now(), 300); // 5分鐘過期

        Log::debug('Relay heartbeat received', [
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent()
        ]);

        return response()->json([
            'status' => 'ok',
            'server_time' => now()->toISOString()
        ]);
    }

    /**
     * 獲取 Relay 狀態
     */
    public function getRelayStatus(): JsonResponse
    {
        $lastHeartbeat = Cache::get('relay_last_heartbeat');
        $isOnline = $lastHeartbeat && $lastHeartbeat->gt(now()->subMinutes(2));

        return response()->json([
            'relay_online' => $isOnline,
            'last_heartbeat' => $lastHeartbeat?->toISOString(),
            'status' => $isOnline ? 'online' : 'offline'
        ]);
    }
}

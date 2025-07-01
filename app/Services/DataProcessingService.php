<?php
// ABOUTME: 數據處理服務，負責感測器數據的驗證、轉換和儲存
// ABOUTME: 包含數據品質評估和業務規則驗證邏輯

namespace App\Services;

use App\Models\BatteryPack;
use App\Models\SensorData;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class DataProcessingService
{
    /**
     * 儲存感測器數據
     */
    public function storeSensorData(
        BatteryPack $batteryPack,
        array $packData,
        Carbon $timestamp
    ): SensorData {
        // 驗證溫度範圍
        $temperature = $this->validateTemperature($packData['temperature']);
        
        // 評估數據品質
        $quality = $this->evaluateDataQuality($packData);
        
        $sensorData = SensorData::create([
            'battery_pack_id' => $batteryPack->id,
            'temperature' => $temperature,
            'quality' => $quality,
            'measured_at' => $timestamp
        ]);

        Log::debug('Sensor data stored', [
            'battery_pack_id' => $batteryPack->id,
            'temperature' => $temperature,
            'quality' => $quality,
            'storage_unit' => $batteryPack->storageUnit->unit_id,
            'pack_number' => $batteryPack->pack_number
        ]);

        return $sensorData;
    }

    /**
     * 驗證溫度數值的合理性
     */
    private function validateTemperature(float $temperature): float
    {
        // 基本範圍檢查 (-50°C 到 1000°C)
        if ($temperature < -50 || $temperature > 1000) {
            Log::warning('Temperature out of valid range', [
                'temperature' => $temperature
            ]);
            throw new \InvalidArgumentException("溫度超出有效範圍: {$temperature}°C");
        }

        // 異常高溫警告 (超過 500°C 很可能是感測器錯誤)
        if ($temperature > 500) {
            Log::warning('Extremely high temperature detected', [
                'temperature' => $temperature
            ]);
        }

        return round($temperature, 2);
    }

    /**
     * 評估數據品質
     */
    private function evaluateDataQuality(array $packData): string
    {
        $originalQuality = $packData['quality'];
        $temperature = $packData['temperature'];

        // 如果原始品質已經是 bad 或 uncertain，保持原狀
        if (in_array($originalQuality, ['bad', 'uncertain'])) {
            return $originalQuality;
        }

        // 額外的品質檢查
        // 1. 檢查溫度是否在合理工作範圍內
        if ($temperature < -10 || $temperature > 80) {
            // 超出正常電池工作範圍，降級為 uncertain
            Log::info('Temperature outside normal operating range', [
                'temperature' => $temperature,
                'original_quality' => $originalQuality,
                'adjusted_quality' => 'uncertain'
            ]);
            return 'uncertain';
        }

        // 2. 檢查溫度變化是否過於劇烈（需要歷史數據，暫時跳過）
        
        return $originalQuality;
    }

    /**
     * 批量處理感測器數據
     */
    public function batchStoreSensorData(array $sensorDataBatch): array
    {
        $results = [];
        $successCount = 0;
        $errorCount = 0;

        foreach ($sensorDataBatch as $item) {
            try {
                $sensorData = $this->storeSensorData(
                    $item['batteryPack'],
                    $item['packData'],
                    $item['timestamp']
                );
                
                $results[] = [
                    'success' => true,
                    'sensor_data' => $sensorData
                ];
                $successCount++;
                
            } catch (\Exception $e) {
                $results[] = [
                    'success' => false,
                    'error' => $e->getMessage(),
                    'battery_pack_id' => $item['batteryPack']->id
                ];
                $errorCount++;
                
                Log::error('Failed to store sensor data', [
                    'battery_pack_id' => $item['batteryPack']->id,
                    'error' => $e->getMessage()
                ]);
            }
        }

        Log::info('Batch sensor data processing completed', [
            'total' => count($sensorDataBatch),
            'success' => $successCount,
            'errors' => $errorCount
        ]);

        return [
            'results' => $results,
            'summary' => [
                'total' => count($sensorDataBatch),
                'success' => $successCount,
                'errors' => $errorCount
            ]
        ];
    }

    /**
     * 獲取數據品質統計
     */
    public function getDataQualityStats(BatteryPack $batteryPack, int $hours = 24): array
    {
        $since = Carbon::now()->subHours($hours);
        
        $stats = SensorData::where('battery_pack_id', $batteryPack->id)
            ->where('measured_at', '>=', $since)
            ->selectRaw('
                quality,
                COUNT(*) as count,
                AVG(temperature) as avg_temp,
                MIN(temperature) as min_temp,
                MAX(temperature) as max_temp
            ')
            ->groupBy('quality')
            ->get()
            ->keyBy('quality');

        return [
            'period_hours' => $hours,
            'since' => $since->toISOString(),
            'stats' => $stats->toArray()
        ];
    }

    /**
     * 檢查數據完整性
     */
    public function validateDataIntegrity(array $packData): bool
    {
        $requiredFields = ['batteryPackId', 'temperature', 'registerAddress', 'quality'];
        
        foreach ($requiredFields as $field) {
            if (!isset($packData[$field])) {
                Log::warning('Missing required field in pack data', [
                    'missing_field' => $field,
                    'pack_data' => $packData
                ]);
                return false;
            }
        }

        // 檢查數據類型
        if (!is_numeric($packData['temperature'])) {
            Log::warning('Invalid temperature data type', [
                'temperature' => $packData['temperature'],
                'type' => gettype($packData['temperature'])
            ]);
            return false;
        }

        if (!in_array($packData['quality'], ['good', 'bad', 'uncertain'])) {
            Log::warning('Invalid quality value', [
                'quality' => $packData['quality']
            ]);
            return false;
        }

        return true;
    }
}
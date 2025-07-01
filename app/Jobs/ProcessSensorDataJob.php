<?php
// ABOUTME: 非同步處理感測器數據，執行儲存與告警檢查
// ABOUTME: 實作資料驗證、品質檢查與告警觸發邏輯

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use App\Models\Container;
use App\Models\StorageUnit;
use App\Models\BatteryPack;
use App\Models\SensorData;
use App\Services\AlertService;
use App\Services\DataProcessingService;
use App\Events\SensorDataUpdated;
use Carbon\Carbon;

class ProcessSensorDataJob implements ShouldQueue
{
    use Queueable;

    public $timeout = 120;
    public $tries = 3;

    /**
     * Create a new job instance.
     */
    public function __construct(
        private array $sensorData
    ) {}

    /**
     * Execute the job.
     */
    public function handle(
        DataProcessingService $dataService,
        AlertService $alertService
    ): void {
        Log::info('Processing sensor data job started', [
            'container_id' => $this->sensorData['containerId'],
            'data_count' => count($this->sensorData['data'])
        ]);

        try {
            DB::beginTransaction();

            // 確保容器存在
            $container = Container::firstOrCreate(
                ['container_id' => $this->sensorData['containerId']],
                [
                    'name' => 'Container ' . $this->sensorData['containerId'],
                    'location' => 'Default Location',
                    'metadata' => []
                ]
            );

            $processedCount = 0;
            $alertsTriggered = 0;

            foreach ($this->sensorData['data'] as $plcData) {
                // 確保儲能櫃存在
                $storageUnit = StorageUnit::firstOrCreate(
                    [
                        'container_id' => $container->id,
                        'plc_id' => $plcData['plcId']
                    ],
                    [
                        'unit_id' => $plcData['storageUnitId'],
                        'plc_host' => 'localhost', // 預設值，後續可從配置取得
                        'plc_port' => 502,
                        'is_active' => true
                    ]
                );

                foreach ($plcData['batteryPacks'] as $packData) {
                    // 確保電池包存在
                    $batteryPack = BatteryPack::firstOrCreate(
                        [
                            'storage_unit_id' => $storageUnit->id,
                            'pack_number' => $packData['batteryPackId']
                        ],
                        [
                            'temperature_register' => $packData['registerAddress'],
                            'valve_coil' => $packData['registerAddress'], // 假設閥控制與溫度暫存器相同
                            'is_active' => true
                        ]
                    );

                    // 儲存感測器數據
                    $sensorReading = $dataService->storeSensorData(
                        $batteryPack,
                        $packData,
                        Carbon::parse($this->sensorData['timestamp'])
                    );

                    // 執行告警檢查
                    $alert = $alertService->checkTemperatureAlert($sensorReading);
                    if ($alert) {
                        $alertsTriggered++;
                    }

                    $processedCount++;
                }
            }

            DB::commit();

            Log::info('Sensor data processing completed', [
                'container_id' => $this->sensorData['containerId'],
                'processed_count' => $processedCount,
                'alerts_triggered' => $alertsTriggered
            ]);

            // 廣播即時更新
            broadcast(new SensorDataUpdated([
                'containerId' => $this->sensorData['containerId'],
                'timestamp' => $this->sensorData['timestamp'],
                'processedCount' => $processedCount,
                'alertsTriggered' => $alertsTriggered
            ]));

        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('Sensor data processing failed', [
                'container_id' => $this->sensorData['containerId'],
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            throw $e;
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('ProcessSensorDataJob failed permanently', [
            'container_id' => $this->sensorData['containerId'],
            'error' => $exception->getMessage(),
            'data' => $this->sensorData
        ]);
    }
}
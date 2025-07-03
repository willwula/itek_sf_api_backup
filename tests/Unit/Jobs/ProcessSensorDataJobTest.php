<?php
// ABOUTME: ProcessSensorDataJob 測試，驗證感測器數據非同步處理的完整流程
// ABOUTME: 測試涵蓋資料處理、告警觸發、事務管理和錯誤處理

namespace Tests\Unit\Jobs;

use Tests\TestCase;
use App\Jobs\ProcessSensorDataJob;
use App\Models\Container;
use App\Models\StorageUnit;
use App\Models\BatteryPack;
use App\Models\SensorData;
use App\Models\Alert;
use App\Services\AlertService;
use App\Services\DataProcessingService;
use App\Events\SensorDataUpdated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Carbon\Carbon;
use Mockery;

class ProcessSensorDataJobTest extends TestCase
{
    use RefreshDatabase;

    private array $sampleSensorData;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->sampleSensorData = [
            'timestamp' => '2025-07-03T12:00:00.000Z',
            'containerId' => 'CONTAINER_001',
            'data' => [
                [
                    'plcId' => 'PLC_001',
                    'storageUnitId' => 1,
                    'batteryPacks' => [
                        [
                            'batteryPackId' => 1,
                            'temperature' => 25.5,
                            'registerAddress' => 0,
                            'quality' => 'good'
                        ],
                        [
                            'batteryPackId' => 2,
                            'temperature' => 180.0,
                            'registerAddress' => 2,
                            'quality' => 'good'
                        ]
                    ]
                ]
            ]
        ];
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_job_can_be_created_with_sensor_data(): void
    {
        $job = new ProcessSensorDataJob($this->sampleSensorData);
        
        $this->assertInstanceOf(ProcessSensorDataJob::class, $job);
        $this->assertEquals(120, $job->timeout);
        $this->assertEquals(3, $job->tries);
    }

    public function test_job_processes_sensor_data_successfully(): void
    {
        // Mock services
        $dataService = Mockery::mock(DataProcessingService::class);
        $alertService = Mockery::mock(AlertService::class);
        
        // Mock SensorData creation
        $mockSensorData1 = Mockery::mock(SensorData::class);
        $mockSensorData2 = Mockery::mock(SensorData::class);
        
        $dataService->shouldReceive('storeSensorData')
            ->twice()
            ->andReturn($mockSensorData1, $mockSensorData2);
        
        // Mock alert checking
        $alertService->shouldReceive('checkTemperatureAlert')
            ->with($mockSensorData1)
            ->once()
            ->andReturn(null); // No alert for normal temperature
            
        $alertService->shouldReceive('checkTemperatureAlert')
            ->with($mockSensorData2)
            ->once()
            ->andReturn(Mockery::mock(Alert::class)); // Alert for high temperature
        
        // Setup event expectations
        Event::fake();
        
        // Execute job
        $job = new ProcessSensorDataJob($this->sampleSensorData);
        $job->handle($dataService, $alertService);
        
        // Verify container was created
        $this->assertDatabaseHas('containers', [
            'container_id' => 'CONTAINER_001',
            'name' => 'Container CONTAINER_001'
        ]);
        
        // Verify storage unit was created
        $this->assertDatabaseHas('storage_units', [
            'plc_id' => 'PLC_001',
            'unit_id' => 1
        ]);
        
        // Verify battery packs were created
        $this->assertDatabaseHas('battery_packs', [
            'pack_number' => 1,
            'temperature_register' => 0
        ]);
        
        $this->assertDatabaseHas('battery_packs', [
            'pack_number' => 2,
            'temperature_register' => 2
        ]);
        
        // Verify event was broadcasted
        Event::assertDispatched(SensorDataUpdated::class, function ($event) {
            $data = $event->broadcastWith();
            return $data['containerId'] === 'CONTAINER_001' &&
                   $data['processedCount'] === 2 &&
                   $data['alertsTriggered'] === 1;
        });
    }

    public function test_job_creates_container_if_not_exists(): void
    {
        $dataService = Mockery::mock(DataProcessingService::class);
        $alertService = Mockery::mock(AlertService::class);
        
        $dataService->shouldReceive('storeSensorData')->andReturn(Mockery::mock(SensorData::class));
        $alertService->shouldReceive('checkTemperatureAlert')->andReturn(null);
        
        Event::fake();
        
        // Ensure container doesn't exist
        $this->assertDatabaseMissing('containers', ['container_id' => 'CONTAINER_001']);
        
        $job = new ProcessSensorDataJob($this->sampleSensorData);
        $job->handle($dataService, $alertService);
        
        // Verify container was created with default values
        $this->assertDatabaseHas('containers', [
            'container_id' => 'CONTAINER_001',
            'name' => 'Container CONTAINER_001',
            'location' => 'Default Location'
        ]);
    }

    public function test_job_reuses_existing_container(): void
    {
        // Create existing container
        $existingContainer = Container::factory()->create([
            'container_id' => 'CONTAINER_001',
            'name' => 'Existing Container',
            'location' => 'Existing Location'
        ]);
        
        $dataService = Mockery::mock(DataProcessingService::class);
        $alertService = Mockery::mock(AlertService::class);
        
        $dataService->shouldReceive('storeSensorData')->andReturn(Mockery::mock(SensorData::class));
        $alertService->shouldReceive('checkTemperatureAlert')->andReturn(null);
        
        Event::fake();
        
        $job = new ProcessSensorDataJob($this->sampleSensorData);
        $job->handle($dataService, $alertService);
        
        // Verify existing container was reused (not overwritten)
        $container = Container::where('container_id', 'CONTAINER_001')->first();
        $this->assertEquals('Existing Container', $container->name);
        $this->assertEquals('Existing Location', $container->location);
        $this->assertEquals($existingContainer->id, $container->id);
        
        // Verify only one container exists
        $this->assertEquals(1, Container::where('container_id', 'CONTAINER_001')->count());
    }

    public function test_job_creates_storage_unit_if_not_exists(): void
    {
        $container = Container::factory()->create(['container_id' => 'CONTAINER_001']);
        
        $dataService = Mockery::mock(DataProcessingService::class);
        $alertService = Mockery::mock(AlertService::class);
        
        $dataService->shouldReceive('storeSensorData')->andReturn(Mockery::mock(SensorData::class));
        $alertService->shouldReceive('checkTemperatureAlert')->andReturn(null);
        
        Event::fake();
        
        $job = new ProcessSensorDataJob($this->sampleSensorData);
        $job->handle($dataService, $alertService);
        
        // Verify storage unit was created
        $this->assertDatabaseHas('storage_units', [
            'container_id' => $container->id,
            'plc_id' => 'PLC_001',
            'unit_id' => 1,
            'plc_host' => 'localhost',
            'plc_port' => 502,
            'is_active' => true
        ]);
    }

    public function test_job_creates_battery_packs_if_not_exist(): void
    {
        $container = Container::factory()->create(['container_id' => 'CONTAINER_001']);
        $storageUnit = StorageUnit::factory()->forContainer($container)->create(['plc_id' => 'PLC_001']);
        
        $dataService = Mockery::mock(DataProcessingService::class);
        $alertService = Mockery::mock(AlertService::class);
        
        $dataService->shouldReceive('storeSensorData')->andReturn(Mockery::mock(SensorData::class));
        $alertService->shouldReceive('checkTemperatureAlert')->andReturn(null);
        
        Event::fake();
        
        $job = new ProcessSensorDataJob($this->sampleSensorData);
        $job->handle($dataService, $alertService);
        
        // Verify battery packs were created
        $this->assertDatabaseHas('battery_packs', [
            'storage_unit_id' => $storageUnit->id,
            'pack_number' => 1,
            'temperature_register' => 0,
            'valve_coil' => 0,
            'is_active' => true
        ]);
        
        $this->assertDatabaseHas('battery_packs', [
            'storage_unit_id' => $storageUnit->id,
            'pack_number' => 2,
            'temperature_register' => 2,
            'valve_coil' => 2,
            'is_active' => true
        ]);
    }

    public function test_job_handles_multiple_plcs_in_same_container(): void
    {
        $multiPlcData = [
            'timestamp' => '2025-07-03T12:00:00.000Z',
            'containerId' => 'CONTAINER_001',
            'data' => [
                [
                    'plcId' => 'PLC_001',
                    'storageUnitId' => 1,
                    'batteryPacks' => [
                        ['batteryPackId' => 1, 'temperature' => 25.5, 'registerAddress' => 0, 'quality' => 'good']
                    ]
                ],
                [
                    'plcId' => 'PLC_002',
                    'storageUnitId' => 2,
                    'batteryPacks' => [
                        ['batteryPackId' => 1, 'temperature' => 30.0, 'registerAddress' => 0, 'quality' => 'good']
                    ]
                ]
            ]
        ];
        
        $dataService = Mockery::mock(DataProcessingService::class);
        $alertService = Mockery::mock(AlertService::class);
        
        $dataService->shouldReceive('storeSensorData')->twice()->andReturn(Mockery::mock(SensorData::class));
        $alertService->shouldReceive('checkTemperatureAlert')->twice()->andReturn(null);
        
        Event::fake();
        
        $job = new ProcessSensorDataJob($multiPlcData);
        $job->handle($dataService, $alertService);
        
        // Verify both storage units were created
        $this->assertDatabaseHas('storage_units', ['plc_id' => 'PLC_001']);
        $this->assertDatabaseHas('storage_units', ['plc_id' => 'PLC_002']);
        
        // Verify battery packs for both units
        $storageUnit1 = StorageUnit::where('plc_id', 'PLC_001')->first();
        $storageUnit2 = StorageUnit::where('plc_id', 'PLC_002')->first();
        
        $this->assertDatabaseHas('battery_packs', [
            'storage_unit_id' => $storageUnit1->id,
            'pack_number' => 1
        ]);
        
        $this->assertDatabaseHas('battery_packs', [
            'storage_unit_id' => $storageUnit2->id,
            'pack_number' => 1
        ]);
    }

    public function test_job_counts_alerts_correctly(): void
    {
        $dataService = Mockery::mock(DataProcessingService::class);
        $alertService = Mockery::mock(AlertService::class);
        
        $dataService->shouldReceive('storeSensorData')->twice()->andReturn(Mockery::mock(SensorData::class));
        
        // First battery pack triggers alert, second doesn't
        $alertService->shouldReceive('checkTemperatureAlert')
            ->once()
            ->andReturn(null);
            
        $alertService->shouldReceive('checkTemperatureAlert')
            ->once()
            ->andReturn(Mockery::mock(Alert::class));
        
        Event::fake();
        
        $job = new ProcessSensorDataJob($this->sampleSensorData);
        $job->handle($dataService, $alertService);
        
        Event::assertDispatched(SensorDataUpdated::class, function ($event) {
            $data = $event->broadcastWith();
            return $data['alertsTriggered'] === 1;
        });
    }

    public function test_job_handles_database_transaction_rollback_on_exception(): void
    {
        $dataService = Mockery::mock(DataProcessingService::class);
        $alertService = Mockery::mock(AlertService::class);
        
        // Mock service to throw exception
        $dataService->shouldReceive('storeSensorData')
            ->once()
            ->andThrow(new \Exception('Database error'));
        
        $job = new ProcessSensorDataJob($this->sampleSensorData);
        
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Database error');
        
        $job->handle($dataService, $alertService);
        
        // Verify rollback - no data should be saved
        $this->assertDatabaseMissing('containers', ['container_id' => 'CONTAINER_001']);
        $this->assertDatabaseMissing('storage_units', ['plc_id' => 'PLC_001']);
        $this->assertDatabaseCount('battery_packs', 0);
    }

    public function test_job_logs_processing_start_and_completion(): void
    {
        Log::shouldReceive('info')
            ->once()
            ->with('Processing sensor data job started', [
                'container_id' => 'CONTAINER_001',
                'data_count' => 1
            ]);
            
        Log::shouldReceive('info')
            ->once()
            ->with('Sensor data processing completed', Mockery::type('array'));
        
        $dataService = Mockery::mock(DataProcessingService::class);
        $alertService = Mockery::mock(AlertService::class);
        
        $dataService->shouldReceive('storeSensorData')->andReturn(Mockery::mock(SensorData::class));
        $alertService->shouldReceive('checkTemperatureAlert')->andReturn(null);
        
        Event::fake();
        
        $job = new ProcessSensorDataJob($this->sampleSensorData);
        $job->handle($dataService, $alertService);
    }

    public function test_job_logs_error_on_exception(): void
    {
        Log::shouldReceive('info')->twice(); // Start and error logs
        Log::shouldReceive('error')
            ->once()
            ->with('Sensor data processing failed', Mockery::type('array'));
        
        $dataService = Mockery::mock(DataProcessingService::class);
        $alertService = Mockery::mock(AlertService::class);
        
        $dataService->shouldReceive('storeSensorData')
            ->andThrow(new \Exception('Processing error'));
        
        $job = new ProcessSensorDataJob($this->sampleSensorData);
        
        $this->expectException(\Exception::class);
        $job->handle($dataService, $alertService);
    }

    public function test_job_failed_method_logs_permanent_failure(): void
    {
        Log::shouldReceive('error')
            ->once()
            ->with('ProcessSensorDataJob failed permanently', Mockery::type('array'));
        
        $job = new ProcessSensorDataJob($this->sampleSensorData);
        $exception = new \Exception('Permanent failure');
        
        $job->failed($exception);
    }

    public function test_job_handles_timestamp_parsing(): void
    {
        $dataService = Mockery::mock(DataProcessingService::class);
        $alertService = Mockery::mock(AlertService::class);
        
        // Verify timestamp is parsed correctly
        $dataService->shouldReceive('storeSensorData')
            ->twice()
            ->with(
                Mockery::type(BatteryPack::class),
                Mockery::type('array'),
                Mockery::on(function ($timestamp) {
                    return $timestamp instanceof Carbon &&
                           $timestamp->format('Y-m-d\TH:i:s.000\Z') === '2025-07-03T12:00:00.000Z';
                })
            )
            ->andReturn(Mockery::mock(SensorData::class));
        
        $alertService->shouldReceive('checkTemperatureAlert')->andReturn(null);
        
        Event::fake();
        
        $job = new ProcessSensorDataJob($this->sampleSensorData);
        $job->handle($dataService, $alertService);
    }

    public function test_job_handles_empty_battery_packs_array(): void
    {
        $emptyData = [
            'timestamp' => '2025-07-03T12:00:00.000Z',
            'containerId' => 'CONTAINER_001',
            'data' => [
                [
                    'plcId' => 'PLC_001',
                    'storageUnitId' => 1,
                    'batteryPacks' => [] // Empty array
                ]
            ]
        ];
        
        $dataService = Mockery::mock(DataProcessingService::class);
        $alertService = Mockery::mock(AlertService::class);
        
        // No storeSensorData calls expected
        Event::fake();
        
        $job = new ProcessSensorDataJob($emptyData);
        $job->handle($dataService, $alertService);
        
        // Verify container and storage unit are still created
        $this->assertDatabaseHas('containers', ['container_id' => 'CONTAINER_001']);
        $this->assertDatabaseHas('storage_units', ['plc_id' => 'PLC_001']);
        
        // But no battery packs
        $this->assertDatabaseCount('battery_packs', 0);
        
        Event::assertDispatched(SensorDataUpdated::class, function ($event) {
            $data = $event->broadcastWith();
            return $data['processedCount'] === 0 && $data['alertsTriggered'] === 0;
        });
    }

    public function test_job_uses_database_transactions(): void
    {
        DB::shouldReceive('beginTransaction')->once();
        DB::shouldReceive('commit')->once();
        
        $dataService = Mockery::mock(DataProcessingService::class);
        $alertService = Mockery::mock(AlertService::class);
        
        $dataService->shouldReceive('storeSensorData')->andReturn(Mockery::mock(SensorData::class));
        $alertService->shouldReceive('checkTemperatureAlert')->andReturn(null);
        
        Event::fake();
        
        $job = new ProcessSensorDataJob($this->sampleSensorData);
        $job->handle($dataService, $alertService);
    }
}
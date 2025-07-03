<?php
// ABOUTME: DataProcessingService 資料處理測試，驗證感測器資料的驗證、轉換和儲存邏輯
// ABOUTME: 測試涵蓋溫度驗證、資料品質評估、批量處理和資料完整性檢查

namespace Tests\Unit\Services;

use Tests\TestCase;
use App\Services\DataProcessingService;
use App\Models\Container;
use App\Models\StorageUnit;
use App\Models\BatteryPack;
use App\Models\SensorData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class DataProcessingServiceTest extends TestCase
{
    use RefreshDatabase;

    private DataProcessingService $dataProcessingService;
    private Container $container;
    private StorageUnit $storageUnit;
    private BatteryPack $batteryPack;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->dataProcessingService = new DataProcessingService();
        
        // Create test data hierarchy
        $this->container = Container::create([
            'name' => 'TEST_CONTAINER',
            'container_id' => 'CONTAINER_001',
            'location' => 'Test Location'
        ]);
        
        $this->storageUnit = StorageUnit::create([
            'container_id' => $this->container->id,
            'unit_id' => 'UNIT_001',
            'plc_id' => 'PLC_001',
            'plc_host' => '192.168.1.100',
            'plc_port' => 502,
            'is_active' => true
        ]);
        
        $this->batteryPack = BatteryPack::create([
            'storage_unit_id' => $this->storageUnit->id,
            'pack_number' => 1,
            'temperature_register' => 0,
            'valve_coil' => 0,
            'is_active' => true
        ]);
    }

    public function test_store_sensor_data_successfully(): void
    {
        // Arrange
        $packData = [
            'batteryPackId' => 1,
            'temperature' => 25.5,
            'registerAddress' => 0,
            'quality' => 'good'
        ];
        $timestamp = Carbon::now();

        // Act
        $sensorData = $this->dataProcessingService->storeSensorData(
            $this->batteryPack,
            $packData,
            $timestamp
        );

        // Assert
        $this->assertInstanceOf(SensorData::class, $sensorData);
        $this->assertEquals($this->batteryPack->id, $sensorData->battery_pack_id);
        $this->assertEquals(25.5, $sensorData->temperature);
        $this->assertEquals('good', $sensorData->quality);
        $this->assertEquals($timestamp->format('Y-m-d H:i:s'), $sensorData->measured_at->format('Y-m-d H:i:s'));

        // Verify data is stored in database
        $this->assertDatabaseHas('sensor_data', [
            'battery_pack_id' => $this->batteryPack->id,
            'temperature' => 25.5,
            'quality' => 'good'
        ]);
    }

    public function test_temperature_validation_rounds_to_two_decimals(): void
    {
        // Arrange
        $packData = [
            'batteryPackId' => 1,
            'temperature' => 25.123456,
            'registerAddress' => 0,
            'quality' => 'good'
        ];
        $timestamp = Carbon::now();

        // Act
        $sensorData = $this->dataProcessingService->storeSensorData(
            $this->batteryPack,
            $packData,
            $timestamp
        );

        // Assert
        $this->assertEquals(25.12, $sensorData->temperature);
    }

    public function test_temperature_validation_throws_exception_for_out_of_range_values(): void
    {
        // Test temperature too low
        $lowTempData = [
            'batteryPackId' => 1,
            'temperature' => -60.0, // Below -50°C limit
            'registerAddress' => 0,
            'quality' => 'good'
        ];
        $timestamp = Carbon::now();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('溫度超出有效範圍: -60°C');

        $this->dataProcessingService->storeSensorData(
            $this->batteryPack,
            $lowTempData,
            $timestamp
        );

        // Test temperature too high
        $highTempData = [
            'batteryPackId' => 1,
            'temperature' => 1100.0, // Above 1000°C limit
            'registerAddress' => 0,
            'quality' => 'good'
        ];

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('溫度超出有效範圍: 1100°C');

        $this->dataProcessingService->storeSensorData(
            $this->batteryPack,
            $highTempData,
            $timestamp
        );
    }

    public function test_extremely_high_temperature_logs_warning(): void
    {
        // Arrange
        Log::shouldReceive('debug')->once()->withAnyArgs();
        Log::shouldReceive('warning')
            ->once()
            ->with('Extremely high temperature detected', [
                'temperature' => 600.0
            ]);
        Log::shouldReceive('info')
            ->once()
            ->with('Temperature outside normal operating range', \Mockery::type('array'));

        $packData = [
            'batteryPackId' => 1,
            'temperature' => 600.0, // Above 500°C warning threshold (also outside normal range)
            'registerAddress' => 0,
            'quality' => 'good'
        ];
        $timestamp = Carbon::now();

        // Act
        $sensorData = $this->dataProcessingService->storeSensorData(
            $this->batteryPack,
            $packData,
            $timestamp
        );

        // Assert
        $this->assertEquals(600.0, $sensorData->temperature);
        $this->assertEquals('uncertain', $sensorData->quality); // Quality should be downgraded
    }

    public function test_data_quality_evaluation_preserves_bad_and_uncertain_quality(): void
    {
        // Test bad quality preservation
        $badQualityData = [
            'batteryPackId' => 1,
            'temperature' => 25.0,
            'registerAddress' => 0,
            'quality' => 'bad'
        ];
        $timestamp = Carbon::now();

        $sensorData = $this->dataProcessingService->storeSensorData(
            $this->batteryPack,
            $badQualityData,
            $timestamp
        );
        $this->assertEquals('bad', $sensorData->quality);

        // Test uncertain quality preservation
        $uncertainQualityData = [
            'batteryPackId' => 1,
            'temperature' => 25.0,
            'registerAddress' => 0,
            'quality' => 'uncertain'
        ];

        $sensorData = $this->dataProcessingService->storeSensorData(
            $this->batteryPack,
            $uncertainQualityData,
            $timestamp
        );
        $this->assertEquals('uncertain', $sensorData->quality);
    }

    public function test_data_quality_downgrades_to_uncertain_for_extreme_temperatures(): void
    {
        // Arrange
        Log::shouldReceive('debug')->twice()->withAnyArgs();
        Log::shouldReceive('info')
            ->twice()
            ->with('Temperature outside normal operating range', \Mockery::type('array'));

        // Test too cold temperature
        $coldData = [
            'batteryPackId' => 1,
            'temperature' => -15.0, // Below -10°C normal range
            'registerAddress' => 0,
            'quality' => 'good'
        ];
        $timestamp = Carbon::now();

        $sensorData = $this->dataProcessingService->storeSensorData(
            $this->batteryPack,
            $coldData,
            $timestamp
        );
        $this->assertEquals('uncertain', $sensorData->quality);

        // Test too hot temperature
        $hotData = [
            'batteryPackId' => 1,
            'temperature' => 90.0, // Above 80°C normal range
            'registerAddress' => 0,
            'quality' => 'good'
        ];

        $sensorData = $this->dataProcessingService->storeSensorData(
            $this->batteryPack,
            $hotData,
            $timestamp
        );
        $this->assertEquals('uncertain', $sensorData->quality);
    }

    public function test_data_quality_keeps_good_for_normal_temperatures(): void
    {
        // Test normal temperature range
        $normalTemperatures = [20.0, 35.0, 50.0, 65.0, 75.0];

        foreach ($normalTemperatures as $temp) {
            $packData = [
                'batteryPackId' => 1,
                'temperature' => $temp,
                'registerAddress' => 0,
                'quality' => 'good'
            ];
            $timestamp = Carbon::now();

            $sensorData = $this->dataProcessingService->storeSensorData(
                $this->batteryPack,
                $packData,
                $timestamp
            );
            
            $this->assertEquals('good', $sensorData->quality, "Temperature {$temp}°C should maintain good quality");
        }
    }

    public function test_batch_store_sensor_data_processes_all_items(): void
    {
        // Arrange
        $secondBatteryPack = BatteryPack::create([
            'storage_unit_id' => $this->storageUnit->id,
            'pack_number' => 2,
            'temperature_register' => 1,
            'valve_coil' => 1,
            'is_active' => true
        ]);

        $sensorDataBatch = [
            [
                'batteryPack' => $this->batteryPack,
                'packData' => [
                    'batteryPackId' => 1,
                    'temperature' => 25.0,
                    'registerAddress' => 0,
                    'quality' => 'good'
                ],
                'timestamp' => Carbon::now()
            ],
            [
                'batteryPack' => $secondBatteryPack,
                'packData' => [
                    'batteryPackId' => 2,
                    'temperature' => 30.0,
                    'registerAddress' => 1,
                    'quality' => 'good'
                ],
                'timestamp' => Carbon::now()
            ]
        ];

        // Act
        $result = $this->dataProcessingService->batchStoreSensorData($sensorDataBatch);

        // Assert
        $this->assertArrayHasKey('results', $result);
        $this->assertArrayHasKey('summary', $result);
        
        $this->assertEquals(2, $result['summary']['total']);
        $this->assertEquals(2, $result['summary']['success']);
        $this->assertEquals(0, $result['summary']['errors']);

        $this->assertCount(2, $result['results']);
        $this->assertTrue($result['results'][0]['success']);
        $this->assertTrue($result['results'][1]['success']);

        // Verify both sensor data records are created
        $this->assertDatabaseCount('sensor_data', 2);
    }

    public function test_batch_store_handles_errors_gracefully(): void
    {
        // Arrange: Create one valid and one invalid battery pack
        $invalidBatteryPack = new BatteryPack(); // Not saved to database, will cause error

        $sensorDataBatch = [
            [
                'batteryPack' => $this->batteryPack,
                'packData' => [
                    'batteryPackId' => 1,
                    'temperature' => 25.0,
                    'registerAddress' => 0,
                    'quality' => 'good'
                ],
                'timestamp' => Carbon::now()
            ],
            [
                'batteryPack' => $invalidBatteryPack,
                'packData' => [
                    'batteryPackId' => 999,
                    'temperature' => -100.0, // Invalid temperature
                    'registerAddress' => 999,
                    'quality' => 'good'
                ],
                'timestamp' => Carbon::now()
            ]
        ];

        // Act
        $result = $this->dataProcessingService->batchStoreSensorData($sensorDataBatch);

        // Assert
        $this->assertEquals(2, $result['summary']['total']);
        $this->assertEquals(1, $result['summary']['success']);
        $this->assertEquals(1, $result['summary']['errors']);

        $this->assertTrue($result['results'][0]['success']);
        $this->assertFalse($result['results'][1]['success']);
        $this->assertArrayHasKey('error', $result['results'][1]);

        // Verify only valid data is stored
        $this->assertDatabaseCount('sensor_data', 1);
    }

    public function test_get_data_quality_stats_returns_correct_statistics(): void
    {
        // Arrange: Create sensor data with different qualities
        $timestamp = Carbon::now();
        
        SensorData::create([
            'battery_pack_id' => $this->batteryPack->id,
            'temperature' => 25.0,
            'quality' => 'good',
            'measured_at' => $timestamp->copy()->subHours(1)
        ]);
        
        SensorData::create([
            'battery_pack_id' => $this->batteryPack->id,
            'temperature' => 30.0,
            'quality' => 'good',
            'measured_at' => $timestamp->copy()->subHours(2)
        ]);
        
        SensorData::create([
            'battery_pack_id' => $this->batteryPack->id,
            'temperature' => 35.0,
            'quality' => 'uncertain',
            'measured_at' => $timestamp->copy()->subHours(3)
        ]);

        // Create old data outside the time range
        SensorData::create([
            'battery_pack_id' => $this->batteryPack->id,
            'temperature' => 40.0,
            'quality' => 'bad',
            'measured_at' => $timestamp->copy()->subHours(30) // Outside 24 hour range
        ]);

        // Act
        $stats = $this->dataProcessingService->getDataQualityStats($this->batteryPack, 24);

        // Assert
        $this->assertEquals(24, $stats['period_hours']);
        $this->assertArrayHasKey('since', $stats);
        $this->assertArrayHasKey('stats', $stats);

        $statsData = $stats['stats'];
        
        // Check good quality stats
        $this->assertArrayHasKey('good', $statsData);
        $this->assertEquals(2, $statsData['good']['count']);
        $this->assertEquals(27.5, $statsData['good']['avg_temp']); // (25 + 30) / 2
        $this->assertEquals(25.0, $statsData['good']['min_temp']);
        $this->assertEquals(30.0, $statsData['good']['max_temp']);

        // Check uncertain quality stats
        $this->assertArrayHasKey('uncertain', $statsData);
        $this->assertEquals(1, $statsData['uncertain']['count']);
        $this->assertEquals(35.0, $statsData['uncertain']['avg_temp']);

        // Bad quality should not appear (outside time range)
        $this->assertArrayNotHasKey('bad', $statsData);
    }

    public function test_validate_data_integrity_checks_required_fields(): void
    {
        // Test valid data
        $validData = [
            'batteryPackId' => 1,
            'temperature' => 25.0,
            'registerAddress' => 0,
            'quality' => 'good'
        ];
        $this->assertTrue($this->dataProcessingService->validateDataIntegrity($validData));

        // Test missing required fields
        $requiredFields = ['batteryPackId', 'temperature', 'registerAddress', 'quality'];
        
        foreach ($requiredFields as $field) {
            $invalidData = $validData;
            unset($invalidData[$field]);
            
            $this->assertFalse(
                $this->dataProcessingService->validateDataIntegrity($invalidData),
                "Should fail validation when missing field: {$field}"
            );
        }
    }

    public function test_validate_data_integrity_checks_data_types(): void
    {
        // Test invalid temperature type
        $invalidTempData = [
            'batteryPackId' => 1,
            'temperature' => 'not-a-number',
            'registerAddress' => 0,
            'quality' => 'good'
        ];
        $this->assertFalse($this->dataProcessingService->validateDataIntegrity($invalidTempData));

        // Test invalid quality value
        $invalidQualityData = [
            'batteryPackId' => 1,
            'temperature' => 25.0,
            'registerAddress' => 0,
            'quality' => 'invalid-quality'
        ];
        $this->assertFalse($this->dataProcessingService->validateDataIntegrity($invalidQualityData));
    }

    public function test_validate_data_integrity_accepts_valid_quality_values(): void
    {
        $validQualities = ['good', 'bad', 'uncertain'];
        
        foreach ($validQualities as $quality) {
            $validData = [
                'batteryPackId' => 1,
                'temperature' => 25.0,
                'registerAddress' => 0,
                'quality' => $quality
            ];
            
            $this->assertTrue(
                $this->dataProcessingService->validateDataIntegrity($validData),
                "Should accept valid quality: {$quality}"
            );
        }
    }

    public function test_validate_data_integrity_accepts_numeric_strings_for_temperature(): void
    {
        // Test numeric string temperature
        $numericStringData = [
            'batteryPackId' => 1,
            'temperature' => '25.5', // String but numeric
            'registerAddress' => 0,
            'quality' => 'good'
        ];
        
        $this->assertTrue($this->dataProcessingService->validateDataIntegrity($numericStringData));
    }

    public function test_data_processing_logs_debug_information(): void
    {
        // Arrange
        Log::shouldReceive('debug')
            ->once()
            ->with('Sensor data stored', \Mockery::type('array'));

        $packData = [
            'batteryPackId' => 1,
            'temperature' => 25.0,
            'registerAddress' => 0,
            'quality' => 'good'
        ];
        $timestamp = Carbon::now();

        // Act
        $this->dataProcessingService->storeSensorData(
            $this->batteryPack,
            $packData,
            $timestamp
        );

        // Assert is handled by Log mock expectation
    }

    public function test_batch_processing_logs_summary_information(): void
    {
        // Arrange
        Log::shouldReceive('debug')->once()->withAnyArgs();
        Log::shouldReceive('info')
            ->once()
            ->with('Batch sensor data processing completed', [
                'total' => 1,
                'success' => 1,
                'errors' => 0
            ]);

        $sensorDataBatch = [
            [
                'batteryPack' => $this->batteryPack,
                'packData' => [
                    'batteryPackId' => 1,
                    'temperature' => 25.0,
                    'registerAddress' => 0,
                    'quality' => 'good'
                ],
                'timestamp' => Carbon::now()
            ]
        ];

        // Act
        $this->dataProcessingService->batchStoreSensorData($sensorDataBatch);

        // Assert is handled by Log mock expectation
    }
}
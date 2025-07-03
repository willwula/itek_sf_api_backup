<?php
// ABOUTME: AlertService 核心告警邏輯測試，確保溫度閾值、告警分級和滅火觸發正常運作
// ABOUTME: 測試涵蓋告警生成、狀態管理、自動控制系統觸發和統計功能

namespace Tests\Unit\Services;

use Tests\TestCase;
use App\Services\AlertService;
use App\Services\RelayCommandService;
use App\Models\Alert;
use App\Models\SensorData;
use App\Models\BatteryPack;
use App\Models\StorageUnit;
use App\Models\Container;
use App\Models\ControlAction;
use App\Jobs\TriggerFireSuppressionJob;
use App\Events\TemperatureAlertTriggered;
use App\Events\FireSuppressionActivated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use Mockery;

class AlertServiceTest extends TestCase
{
    use RefreshDatabase;

    private AlertService $alertService;
    private RelayCommandService $mockRelayService;
    private Container $container;
    private StorageUnit $storageUnit;
    private BatteryPack $batteryPack;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Mock RelayCommandService
        $this->mockRelayService = Mockery::mock(RelayCommandService::class);
        
        // Create AlertService with mocked RelayCommandService
        $this->alertService = new AlertService($this->mockRelayService);
        
        // Create test data hierarchy
        $this->container = Container::create([
            'name' => 'TEST_CONTAINER_001',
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
        
        // Setup test queues and events
        Queue::fake();
        Event::fake();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /** @test */
    public function it_creates_no_alert_for_normal_temperature()
    {
        // Arrange: 正常溫度
        $sensorData = $this->createSensorData(50.0);
        
        // Act
        $alert = $this->alertService->checkTemperatureAlert($sensorData);
        
        // Assert
        $this->assertNull($alert);
        $this->assertDatabaseCount('alerts', 0);
        Event::assertNotDispatched(TemperatureAlertTriggered::class);
    }

    /** @test */
    public function it_creates_warning_alert_for_warning_threshold()
    {
        // Arrange: 警告溫度 (160°C)
        $sensorData = $this->createSensorData(160.0);
        
        // Act
        $alert = $this->alertService->checkTemperatureAlert($sensorData);
        
        // Assert
        $this->assertNotNull($alert);
        $this->assertEquals('warning', $alert->level);
        $this->assertEquals(160.0, $alert->temperature);
        $this->assertEquals(160.0, $alert->threshold);
        $this->assertEquals('active', $alert->status);
        $this->assertDatabaseCount('alerts', 1);
        
        // Check event broadcasting
        Event::assertDispatched(TemperatureAlertTriggered::class, function ($event) use ($alert) {
            return $event->alert->id === $alert->id;
        });
        
        // Should not trigger fire suppression for warning level
        Queue::assertNotPushed(TriggerFireSuppressionJob::class);
        Event::assertNotDispatched(FireSuppressionActivated::class);
    }

    /** @test */
    public function it_creates_critical_alert_and_triggers_fire_suppression()
    {
        // Arrange: 嚴重溫度 (240°C)
        $sensorData = $this->createSensorData(240.0);
        
        // Act
        $alert = $this->alertService->checkTemperatureAlert($sensorData);
        
        // Assert: Alert creation
        $this->assertNotNull($alert);
        $this->assertEquals('critical', $alert->level);
        $this->assertEquals(240.0, $alert->temperature);
        $this->assertEquals(240.0, $alert->threshold);
        $this->assertEquals('active', $alert->status);
        
        // Assert: Control action created
        $this->assertDatabaseHas('control_actions', [
            'alert_id' => $alert->id,
            'battery_pack_id' => $this->batteryPack->id,
            'action_type' => 'valve_open',
            'trigger_type' => 'automatic',
            'status' => 'pending'
        ]);
        
        // Assert: Fire suppression job dispatched
        Queue::assertPushed(TriggerFireSuppressionJob::class, function ($job) {
            return $job->queue === 'fire-suppression';
        });
        
        // Assert: Events broadcasted
        Event::assertDispatched(TemperatureAlertTriggered::class);
        Event::assertDispatched(FireSuppressionActivated::class);
    }

    /** @test */
    public function it_does_not_create_duplicate_alert_for_same_level()
    {
        // Arrange: Create existing warning alert
        Alert::create([
            'battery_pack_id' => $this->batteryPack->id,
            'level' => 'warning',
            'temperature' => 165.0,
            'threshold' => 160.0,
            'message' => 'Test warning alert',
            'triggered_at' => now(),
            'status' => 'active'
        ]);
        
        $sensorData = $this->createSensorData(170.0);
        
        // Act
        $alert = $this->alertService->checkTemperatureAlert($sensorData);
        
        // Assert: Returns existing alert, no new alert created
        $this->assertNotNull($alert);
        $this->assertEquals(165.0, $alert->temperature); // Original temperature
        $this->assertDatabaseCount('alerts', 1);
    }

    /** @test */
    public function it_can_upgrade_warning_to_critical_alert()
    {
        // Arrange: Create warning alert first
        $warningData = $this->createSensorData(160.0);
        $warningAlert = $this->alertService->checkTemperatureAlert($warningData);
        
        // Act: Temperature escalates to critical
        $criticalData = $this->createSensorData(240.0);
        $criticalAlert = $this->alertService->checkTemperatureAlert($criticalData);
        
        // Assert: Both warning and critical alerts exist
        $this->assertNotNull($warningAlert);
        $this->assertNotNull($criticalAlert);
        $this->assertNotEquals($warningAlert->id, $criticalAlert->id);
        $this->assertEquals('warning', $warningAlert->level);
        $this->assertEquals('critical', $criticalAlert->level);
        $this->assertDatabaseCount('alerts', 2);
    }

    /** @test */
    public function it_generates_correct_alert_message()
    {
        // Arrange
        $sensorData = $this->createSensorData(180.0);
        
        // Act
        $alert = $this->alertService->checkTemperatureAlert($sensorData);
        
        // Assert
        $expectedMessage = sprintf(
            '警告: 溫度異常 - 容器 %s, 儲能櫃 %s, 電池包 %d, 溫度: %.1f°C (閾值: %.1f°C)',
            $this->container->name,
            $this->storageUnit->unit_id,
            $this->batteryPack->pack_number,
            180.0,
            160.0
        );
        
        $this->assertEquals($expectedMessage, $alert->message);
    }

    /** @test */
    public function it_can_acknowledge_active_alert()
    {
        // Arrange
        $alert = Alert::create([
            'battery_pack_id' => $this->batteryPack->id,
            'level' => 'warning',
            'temperature' => 170.0,
            'threshold' => 160.0,
            'message' => 'Test alert',
            'triggered_at' => now(),
            'status' => 'active'
        ]);
        
        // Act
        $result = $this->alertService->acknowledgeAlert($alert->id, 'test_user_123');
        
        // Assert
        $this->assertTrue($result);
        $alert->refresh();
        $this->assertEquals('acknowledged', $alert->status);
        $this->assertNotNull($alert->acknowledged_at);
    }

    /** @test */
    public function it_cannot_acknowledge_non_active_alert()
    {
        // Arrange: Create resolved alert
        $alert = Alert::create([
            'battery_pack_id' => $this->batteryPack->id,
            'level' => 'warning',
            'temperature' => 170.0,
            'threshold' => 160.0,
            'message' => 'Test alert',
            'triggered_at' => now(),
            'status' => 'resolved'
        ]);
        
        // Act
        $result = $this->alertService->acknowledgeAlert($alert->id, 'test_user_123');
        
        // Assert
        $this->assertFalse($result);
        $alert->refresh();
        $this->assertEquals('resolved', $alert->status);
        $this->assertNull($alert->acknowledged_at);
    }

    /** @test */
    public function it_can_resolve_active_or_acknowledged_alert()
    {
        // Arrange: Active alert
        $activeAlert = Alert::create([
            'battery_pack_id' => $this->batteryPack->id,
            'level' => 'warning',
            'temperature' => 170.0,
            'threshold' => 160.0,
            'message' => 'Test alert',
            'triggered_at' => now(),
            'status' => 'active'
        ]);
        
        // Arrange: Acknowledged alert
        $acknowledgedAlert = Alert::create([
            'battery_pack_id' => $this->batteryPack->id,
            'level' => 'critical',
            'temperature' => 250.0,
            'threshold' => 240.0,
            'message' => 'Test critical alert',
            'triggered_at' => now(),
            'status' => 'acknowledged'
        ]);
        
        // Act
        $result1 = $this->alertService->resolveAlert($activeAlert->id, 'test_user_123');
        $result2 = $this->alertService->resolveAlert($acknowledgedAlert->id, 'test_user_123');
        
        // Assert
        $this->assertTrue($result1);
        $this->assertTrue($result2);
        
        $activeAlert->refresh();
        $acknowledgedAlert->refresh();
        
        $this->assertEquals('resolved', $activeAlert->status);
        $this->assertEquals('resolved', $acknowledgedAlert->status);
        $this->assertNotNull($activeAlert->resolved_at);
        $this->assertNotNull($acknowledgedAlert->resolved_at);
    }

    /** @test */
    public function it_returns_correct_active_alert_stats()
    {
        // Arrange: Create test alerts
        Alert::create([
            'battery_pack_id' => $this->batteryPack->id,
            'level' => 'warning',
            'temperature' => 170.0,
            'threshold' => 160.0,
            'message' => 'Warning 1',
            'triggered_at' => now(),
            'status' => 'active'
        ]);
        
        Alert::create([
            'battery_pack_id' => $this->batteryPack->id,
            'level' => 'warning',
            'temperature' => 180.0,
            'threshold' => 160.0,
            'message' => 'Warning 2',
            'triggered_at' => now(),
            'status' => 'active'
        ]);
        
        Alert::create([
            'battery_pack_id' => $this->batteryPack->id,
            'level' => 'critical',
            'temperature' => 250.0,
            'threshold' => 240.0,
            'message' => 'Critical 1',
            'triggered_at' => now(),
            'status' => 'active'
        ]);
        
        // Create resolved alert (should not be counted)
        Alert::create([
            'battery_pack_id' => $this->batteryPack->id,
            'level' => 'warning',
            'temperature' => 165.0,
            'threshold' => 160.0,
            'message' => 'Resolved warning',
            'triggered_at' => now(),
            'status' => 'resolved'
        ]);
        
        // Act
        $stats = $this->alertService->getActiveAlertStats();
        
        // Assert
        $this->assertEquals(3, $stats['total_active']);
        $this->assertEquals(2, $stats['warning_count']);
        $this->assertEquals(1, $stats['critical_count']);
        
        $this->assertArrayHasKey('warning', $stats['stats_by_level']);
        $this->assertArrayHasKey('critical', $stats['stats_by_level']);
        
        $warningStats = $stats['stats_by_level']['warning'];
        $this->assertEquals(2, $warningStats['count']);
        $this->assertEquals(175.0, $warningStats['avg_temp']); // (170 + 180) / 2
        $this->assertEquals(180.0, $warningStats['max_temp']);
    }

    /** @test */
    public function it_checks_active_alert_existence_correctly()
    {
        // Arrange: Create active and resolved alerts
        Alert::create([
            'battery_pack_id' => $this->batteryPack->id,
            'level' => 'warning',
            'temperature' => 170.0,
            'threshold' => 160.0,
            'message' => 'Active warning',
            'triggered_at' => now(),
            'status' => 'active'
        ]);
        
        Alert::create([
            'battery_pack_id' => $this->batteryPack->id,
            'level' => 'critical',
            'temperature' => 250.0,
            'threshold' => 240.0,
            'message' => 'Resolved critical',
            'triggered_at' => now(),
            'status' => 'resolved'
        ]);
        
        // Act & Assert
        $this->assertTrue($this->alertService->hasActiveAlert($this->batteryPack));
        $this->assertTrue($this->alertService->hasActiveAlert($this->batteryPack, 'warning'));
        $this->assertFalse($this->alertService->hasActiveAlert($this->batteryPack, 'critical'));
    }

    /** @test */
    public function it_auto_resolves_expired_warning_alerts_when_temperature_normalized()
    {
        // Arrange: Create expired warning alert
        $expiredAlert = Alert::create([
            'battery_pack_id' => $this->batteryPack->id,
            'level' => 'warning',
            'temperature' => 170.0,
            'threshold' => 160.0,
            'message' => 'Expired warning',
            'triggered_at' => Carbon::now()->subHours(3), // 3 hours ago
            'status' => 'active'
        ]);
        
        // Create recent sensor data showing normal temperature
        SensorData::create([
            'battery_pack_id' => $this->batteryPack->id,
            'temperature' => 50.0, // Normal temperature
            'measured_at' => now(),
            'quality' => 'good'
        ]);
        
        // Act
        $resolvedCount = $this->alertService->autoResolveExpiredWarnings(2);
        
        // Assert
        $this->assertEquals(1, $resolvedCount);
        $expiredAlert->refresh();
        $this->assertEquals('resolved', $expiredAlert->status);
        $this->assertNotNull($expiredAlert->resolved_at);
    }

    /** @test */
    public function it_does_not_auto_resolve_expired_warnings_if_temperature_still_high()
    {
        // Arrange: Create expired warning alert
        $expiredAlert = Alert::create([
            'battery_pack_id' => $this->batteryPack->id,
            'level' => 'warning',
            'temperature' => 170.0,
            'threshold' => 160.0,
            'message' => 'Expired warning',
            'triggered_at' => Carbon::now()->subHours(3),
            'status' => 'active'
        ]);
        
        // Create recent sensor data showing still high temperature
        SensorData::create([
            'battery_pack_id' => $this->batteryPack->id,
            'temperature' => 165.0, // Still above warning threshold
            'measured_at' => now(),
            'quality' => 'good'
        ]);
        
        // Act
        $resolvedCount = $this->alertService->autoResolveExpiredWarnings(2);
        
        // Assert
        $this->assertEquals(0, $resolvedCount);
        $expiredAlert->refresh();
        $this->assertEquals('active', $expiredAlert->status);
        $this->assertNull($expiredAlert->resolved_at);
    }

    /** @test */
    public function it_validates_temperature_thresholds_constants()
    {
        // Assert: Verify threshold constants
        $this->assertEquals(160.0, AlertService::TEMP_WARNING_THRESHOLD);
        $this->assertEquals(240.0, AlertService::TEMP_CRITICAL_THRESHOLD);
        
        // Assert: Critical threshold is higher than warning
        $this->assertGreaterThan(AlertService::TEMP_WARNING_THRESHOLD, AlertService::TEMP_CRITICAL_THRESHOLD);
    }

    /**
     * Helper method to create sensor data
     */
    private function createSensorData(float $temperature): SensorData
    {
        return SensorData::create([
            'battery_pack_id' => $this->batteryPack->id,
            'temperature' => $temperature,
            'measured_at' => now(),
            'quality' => 'good'
        ]);
    }
}
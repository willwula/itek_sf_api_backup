<?php
// ABOUTME: BatteryPack 模型測試，驗證電池包模型的關聯關係和業務邏輯方法
// ABOUTME: 測試涵蓋感測器資料、告警管理、控制動作和查詢範圍

namespace Tests\Unit\Models;

use Tests\TestCase;
use App\Models\BatteryPack;
use App\Models\StorageUnit;
use App\Models\Container;
use App\Models\SensorData;
use App\Models\Alert;
use App\Models\ControlAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Carbon\Carbon;

class BatteryPackTest extends TestCase
{
    use RefreshDatabase;

    private Container $container;
    private StorageUnit $storageUnit;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->container = Container::factory()->create();
        $this->storageUnit = StorageUnit::factory()->forContainer($this->container)->create();
    }

    public function test_battery_pack_can_be_created_with_factory(): void
    {
        $batteryPack = BatteryPack::factory()->forStorageUnit($this->storageUnit)->create();
        
        $this->assertDatabaseHas('battery_packs', [
            'id' => $batteryPack->id,
            'storage_unit_id' => $this->storageUnit->id,
        ]);
        
        $this->assertEquals($this->storageUnit->id, $batteryPack->storage_unit_id);
        $this->assertIsInt($batteryPack->pack_number);
        $this->assertIsInt($batteryPack->temperature_register);
        $this->assertIsInt($batteryPack->valve_coil);
        $this->assertTrue($batteryPack->is_active);
    }

    public function test_battery_pack_fillable_attributes(): void
    {
        $batteryPackData = [
            'storage_unit_id' => $this->storageUnit->id,
            'pack_number' => 5,
            'temperature_register' => 10,
            'valve_coil' => 5,
            'is_active' => false
        ];
        
        $batteryPack = BatteryPack::create($batteryPackData);
        
        $this->assertEquals($this->storageUnit->id, $batteryPack->storage_unit_id);
        $this->assertEquals(5, $batteryPack->pack_number);
        $this->assertEquals(10, $batteryPack->temperature_register);
        $this->assertEquals(5, $batteryPack->valve_coil);
        $this->assertFalse($batteryPack->is_active);
    }

    public function test_battery_pack_casts(): void
    {
        $batteryPack = BatteryPack::factory()->create([
            'pack_number' => '10',
            'temperature_register' => '20',
            'valve_coil' => '15',
            'is_active' => 1
        ]);
        
        $this->assertIsInt($batteryPack->pack_number);
        $this->assertIsInt($batteryPack->temperature_register);
        $this->assertIsInt($batteryPack->valve_coil);
        $this->assertIsBool($batteryPack->is_active);
        $this->assertTrue($batteryPack->is_active);
    }

    public function test_battery_pack_belongs_to_storage_unit(): void
    {
        $batteryPack = BatteryPack::factory()->forStorageUnit($this->storageUnit)->create();
        
        $this->assertInstanceOf(StorageUnit::class, $batteryPack->storageUnit);
        $this->assertEquals($this->storageUnit->id, $batteryPack->storageUnit->id);
        $this->assertEquals($this->storageUnit->unit_id, $batteryPack->storageUnit->unit_id);
    }

    public function test_battery_pack_has_many_sensor_data(): void
    {
        $batteryPack = BatteryPack::factory()->forStorageUnit($this->storageUnit)->create();
        
        $sensorData1 = SensorData::factory()->forBatteryPack($batteryPack)->create();
        $sensorData2 = SensorData::factory()->forBatteryPack($batteryPack)->create();
        $sensorData3 = SensorData::factory()->forBatteryPack($batteryPack)->create();
        
        $this->assertCount(3, $batteryPack->sensorData);
        
        foreach ($batteryPack->sensorData as $data) {
            $this->assertInstanceOf(SensorData::class, $data);
            $this->assertEquals($batteryPack->id, $data->battery_pack_id);
        }
    }

    public function test_battery_pack_has_many_alerts(): void
    {
        $batteryPack = BatteryPack::factory()->forStorageUnit($this->storageUnit)->create();
        
        $alert1 = Alert::factory()->forBatteryPack($batteryPack)->warning()->create();
        $alert2 = Alert::factory()->forBatteryPack($batteryPack)->critical()->create();
        
        $this->assertCount(2, $batteryPack->alerts);
        
        foreach ($batteryPack->alerts as $alert) {
            $this->assertInstanceOf(Alert::class, $alert);
            $this->assertEquals($batteryPack->id, $alert->battery_pack_id);
        }
    }

    public function test_battery_pack_has_many_control_actions(): void
    {
        $batteryPack = BatteryPack::factory()->forStorageUnit($this->storageUnit)->create();
        $alert = Alert::factory()->forBatteryPack($batteryPack)->create();
        
        $controlAction1 = ControlAction::factory()->forAlertAndBatteryPack($alert, $batteryPack)->create();
        $controlAction2 = ControlAction::factory()->forAlertAndBatteryPack($alert, $batteryPack)->create();
        
        $this->assertCount(2, $batteryPack->controlActions);
        
        foreach ($batteryPack->controlActions as $action) {
            $this->assertInstanceOf(ControlAction::class, $action);
            $this->assertEquals($batteryPack->id, $action->battery_pack_id);
        }
    }

    public function test_battery_pack_latest_sensor_data(): void
    {
        $batteryPack = BatteryPack::factory()->forStorageUnit($this->storageUnit)->create();
        
        // Create sensor data with different timestamps
        $oldData = SensorData::factory()
            ->forBatteryPack($batteryPack)
            ->measuredAt(Carbon::now()->subHours(2))
            ->create();
            
        $newerData = SensorData::factory()
            ->forBatteryPack($batteryPack)
            ->measuredAt(Carbon::now()->subHour())
            ->create();
            
        $latestData = SensorData::factory()
            ->forBatteryPack($batteryPack)
            ->measuredAt(Carbon::now())
            ->create();
        
        $latest = $batteryPack->latestSensorData();
        
        $this->assertInstanceOf(SensorData::class, $latest);
        $this->assertEquals($latestData->id, $latest->id);
        $this->assertNotEquals($oldData->id, $latest->id);
        $this->assertNotEquals($newerData->id, $latest->id);
    }

    public function test_battery_pack_latest_sensor_data_returns_null_when_no_data(): void
    {
        $batteryPack = BatteryPack::factory()->forStorageUnit($this->storageUnit)->create();
        
        $latest = $batteryPack->latestSensorData();
        
        $this->assertNull($latest);
    }

    public function test_battery_pack_active_alerts_scope(): void
    {
        $batteryPack = BatteryPack::factory()->forStorageUnit($this->storageUnit)->create();
        
        // Create alerts with different statuses
        $activeAlert1 = Alert::factory()->forBatteryPack($batteryPack)->active()->create();
        $activeAlert2 = Alert::factory()->forBatteryPack($batteryPack)->active()->create();
        $acknowledgedAlert = Alert::factory()->forBatteryPack($batteryPack)->acknowledged()->create();
        $resolvedAlert = Alert::factory()->forBatteryPack($batteryPack)->resolved()->create();
        
        $activeAlerts = $batteryPack->activeAlerts;
        
        $this->assertCount(2, $activeAlerts);
        
        $activeIds = $activeAlerts->pluck('id')->toArray();
        $this->assertContains($activeAlert1->id, $activeIds);
        $this->assertContains($activeAlert2->id, $activeIds);
        $this->assertNotContains($acknowledgedAlert->id, $activeIds);
        $this->assertNotContains($resolvedAlert->id, $activeIds);
    }

    public function test_battery_pack_has_critical_alert(): void
    {
        $batteryPack = BatteryPack::factory()->forStorageUnit($this->storageUnit)->create();
        
        // Initially no critical alert
        $this->assertFalse($batteryPack->hasCriticalAlert());
        
        // Add warning alert (should still be false)
        Alert::factory()->forBatteryPack($batteryPack)->warning()->active()->create();
        $this->assertFalse($batteryPack->hasCriticalAlert());
        
        // Add critical alert (should now be true)
        Alert::factory()->forBatteryPack($batteryPack)->critical()->active()->create();
        $this->assertTrue($batteryPack->hasCriticalAlert());
        
        // Add resolved critical alert (should not affect result)
        Alert::factory()->forBatteryPack($batteryPack)->critical()->resolved()->create();
        $this->assertTrue($batteryPack->hasCriticalAlert()); // Still true because of active critical alert
    }

    public function test_battery_pack_critical_alert_only_counts_active(): void
    {
        $batteryPack = BatteryPack::factory()->forStorageUnit($this->storageUnit)->create();
        
        // Create critical alert but resolved
        Alert::factory()->forBatteryPack($batteryPack)->critical()->resolved()->create();
        $this->assertFalse($batteryPack->hasCriticalAlert());
        
        // Create critical alert but acknowledged
        Alert::factory()->forBatteryPack($batteryPack)->critical()->acknowledged()->create();
        $this->assertFalse($batteryPack->hasCriticalAlert());
        
        // Create active critical alert
        Alert::factory()->forBatteryPack($batteryPack)->critical()->active()->create();
        $this->assertTrue($batteryPack->hasCriticalAlert());
    }

    public function test_battery_pack_pack_number_uniqueness_per_storage_unit(): void
    {
        $storageUnit1 = StorageUnit::factory()
            ->forContainer($this->container)
            ->withUnitId('UNIT_TEST_1')
            ->create();
        $storageUnit2 = StorageUnit::factory()
            ->forContainer($this->container)
            ->withUnitId('UNIT_TEST_2')
            ->create();
        
        // Same pack number in different storage units should be allowed
        $batteryPack1 = BatteryPack::factory()->forStorageUnit($storageUnit1)->withPackNumber(1)->create();
        $batteryPack2 = BatteryPack::factory()->forStorageUnit($storageUnit2)->withPackNumber(1)->create();
        
        $this->assertEquals(1, $batteryPack1->pack_number);
        $this->assertEquals(1, $batteryPack2->pack_number);
        $this->assertNotEquals($batteryPack1->storage_unit_id, $batteryPack2->storage_unit_id);
        
        // Same pack number in same storage unit should fail
        $this->expectException(\Illuminate\Database\QueryException::class);
        BatteryPack::factory()->forStorageUnit($storageUnit1)->withPackNumber(1)->create();
    }

    public function test_battery_pack_modbus_addresses(): void
    {
        $batteryPack = BatteryPack::factory()
            ->forStorageUnit($this->storageUnit)
            ->withModbusAddresses(100, 50)
            ->create();
        
        $this->assertEquals(100, $batteryPack->temperature_register);
        $this->assertEquals(50, $batteryPack->valve_coil);
    }

    public function test_battery_pack_factory_full_set(): void
    {
        $batteryPacks = BatteryPack::factory()->fullSet($this->storageUnit);
        
        $this->assertCount(22, $batteryPacks);
        
        for ($i = 0; $i < 22; $i++) {
            $expectedPackNumber = $i + 1;
            $this->assertEquals($expectedPackNumber, $batteryPacks[$i]->pack_number);
            $this->assertEquals($this->storageUnit->id, $batteryPacks[$i]->storage_unit_id);
        }
    }

    public function test_battery_pack_inactive_state(): void
    {
        $activePack = BatteryPack::factory()
            ->forStorageUnit($this->storageUnit)
            ->withPackNumber(1)
            ->create(['is_active' => true]);
            
        $inactivePack = BatteryPack::factory()
            ->forStorageUnit($this->storageUnit)
            ->withPackNumber(2)
            ->inactive()
            ->create();
        
        $this->assertTrue($activePack->is_active);
        $this->assertFalse($inactivePack->is_active);
    }

    public function test_battery_pack_relationships_with_cascade(): void
    {
        $batteryPack = BatteryPack::factory()->forStorageUnit($this->storageUnit)->create();
        
        // Create related data
        $sensorData = SensorData::factory()->forBatteryPack($batteryPack)->create();
        $alert = Alert::factory()->forBatteryPack($batteryPack)->create();
        $controlAction = ControlAction::factory()->forAlertAndBatteryPack($alert, $batteryPack)->create();
        
        // Verify relationships exist
        $this->assertEquals($batteryPack->id, $sensorData->battery_pack_id);
        $this->assertEquals($batteryPack->id, $alert->battery_pack_id);
        $this->assertEquals($batteryPack->id, $controlAction->battery_pack_id);
        
        // Test that relationships can be loaded
        $batteryPackWithRelations = BatteryPack::with(['sensorData', 'alerts', 'controlActions'])
            ->find($batteryPack->id);
            
        $this->assertTrue($batteryPackWithRelations->relationLoaded('sensorData'));
        $this->assertTrue($batteryPackWithRelations->relationLoaded('alerts'));
        $this->assertTrue($batteryPackWithRelations->relationLoaded('controlActions'));
    }

    public function test_battery_pack_complex_scenario(): void
    {
        $batteryPack = BatteryPack::factory()->forStorageUnit($this->storageUnit)->withPackNumber(5)->create();
        
        // Create time series of sensor data showing temperature rise
        $baseTime = Carbon::now()->subHours(3);
        for ($i = 0; $i < 4; $i++) {
            $timestamp = $baseTime->copy()->addHours($i);
            $temperature = 25.0 + ($i * 60); // 25°C, 85°C, 145°C, 205°C
            
            SensorData::factory()
                ->forBatteryPack($batteryPack)
                ->withTemperature($temperature)
                ->measuredAt($timestamp)
                ->create();
        }
        
        // Create escalating alerts
        $warningAlert = Alert::factory()->forBatteryPack($batteryPack)->warning()->active()->create();
        $criticalAlert = Alert::factory()->forBatteryPack($batteryPack)->critical()->active()->create();
        
        // Create control action for critical alert
        $controlAction = ControlAction::factory()
            ->forAlertAndBatteryPack($criticalAlert, $batteryPack)
            ->fireSuppression()
            ->executed()
            ->create();
        
        // Test the complete scenario
        $this->assertCount(4, $batteryPack->sensorData);
        $this->assertEquals(205.0, $batteryPack->latestSensorData()->temperature);
        
        $this->assertCount(2, $batteryPack->alerts);
        $this->assertCount(2, $batteryPack->activeAlerts);
        $this->assertTrue($batteryPack->hasCriticalAlert());
        
        $this->assertCount(1, $batteryPack->controlActions);
        $this->assertEquals('executed', $batteryPack->controlActions->first()->status);
    }

    public function test_battery_pack_timestamps(): void
    {
        $batteryPack = BatteryPack::factory()->forStorageUnit($this->storageUnit)->create();
        
        $this->assertNotNull($batteryPack->created_at);
        $this->assertNotNull($batteryPack->updated_at);
        $this->assertInstanceOf(\Carbon\Carbon::class, $batteryPack->created_at);
        $this->assertInstanceOf(\Carbon\Carbon::class, $batteryPack->updated_at);
    }
}
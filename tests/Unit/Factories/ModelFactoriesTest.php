<?php
// ABOUTME: Model Factories 測試，驗證所有工廠類別的正確性和關聯完整性
// ABOUTME: 確保測試資料生成的一致性和可靠性

namespace Tests\Unit\Factories;

use Tests\TestCase;
use App\Models\User;
use App\Models\Container;
use App\Models\StorageUnit;
use App\Models\BatteryPack;
use App\Models\SensorData;
use App\Models\Alert;
use App\Models\ControlAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Carbon\Carbon;

class ModelFactoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_factory_creates_valid_users(): void
    {
        // Test basic user creation
        $user = User::factory()->create();
        
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => $user->email,
        ]);
        
        $this->assertNotNull($user->name);
        $this->assertNotNull($user->email);
        $this->assertContains($user->role, ['admin', 'operator', 'monitor']);
        $this->assertTrue($user->is_active);
    }

    public function test_user_factory_role_states(): void
    {
        // Test specific roles
        $admin = User::factory()->admin()->create();
        $operator = User::factory()->operator()->create();
        $monitor = User::factory()->monitor()->create();
        $inactive = User::factory()->inactive()->create();
        
        $this->assertEquals('admin', $admin->role);
        $this->assertEquals('operator', $operator->role);
        $this->assertEquals('monitor', $monitor->role);
        $this->assertFalse($inactive->is_active);
    }

    public function test_container_factory_creates_valid_containers(): void
    {
        $container = Container::factory()->create();
        
        $this->assertDatabaseHas('containers', [
            'id' => $container->id,
            'container_id' => $container->container_id,
        ]);
        
        $this->assertNotNull($container->name);
        $this->assertNotNull($container->container_id);
        $this->assertNotNull($container->location);
        $this->assertIsArray($container->metadata);
    }

    public function test_container_factory_states(): void
    {
        $container = Container::factory()
            ->withContainerId('TEST_001')
            ->atLocation('Test Location')
            ->create();
            
        $this->assertEquals('TEST_001', $container->container_id);
        $this->assertEquals('Test Location', $container->location);
        $this->assertEquals('Container-TEST_001', $container->name);
    }

    public function test_storage_unit_factory_creates_valid_units(): void
    {
        $storageUnit = StorageUnit::factory()->create();
        
        $this->assertDatabaseHas('storage_units', [
            'id' => $storageUnit->id,
            'unit_id' => $storageUnit->unit_id,
        ]);
        
        $this->assertNotNull($storageUnit->container_id);
        $this->assertNotNull($storageUnit->unit_id);
        $this->assertNotNull($storageUnit->plc_id);
        $this->assertNotNull($storageUnit->plc_host);
        $this->assertIsInt($storageUnit->plc_port);
        $this->assertTrue($storageUnit->is_active);
    }

    public function test_storage_unit_factory_relationships(): void
    {
        $container = Container::factory()->create();
        $storageUnit = StorageUnit::factory()->forContainer($container)->create();
        
        $this->assertEquals($container->id, $storageUnit->container_id);
        $this->assertInstanceOf(Container::class, $storageUnit->container);
    }

    public function test_battery_pack_factory_creates_valid_packs(): void
    {
        $batteryPack = BatteryPack::factory()->create();
        
        $this->assertDatabaseHas('battery_packs', [
            'id' => $batteryPack->id,
            'pack_number' => $batteryPack->pack_number,
        ]);
        
        $this->assertNotNull($batteryPack->storage_unit_id);
        $this->assertIsInt($batteryPack->pack_number);
        $this->assertIsInt($batteryPack->temperature_register);
        $this->assertIsInt($batteryPack->valve_coil);
        $this->assertTrue($batteryPack->is_active);
    }

    public function test_battery_pack_factory_full_set(): void
    {
        $storageUnit = StorageUnit::factory()->create();
        $batteryPacks = BatteryPack::factory()->fullSet($storageUnit);
        
        $this->assertCount(22, $batteryPacks);
        
        foreach ($batteryPacks as $index => $batteryPack) {
            $expectedPackNumber = $index + 1;
            $this->assertEquals($expectedPackNumber, $batteryPack->pack_number);
            $this->assertEquals($storageUnit->id, $batteryPack->storage_unit_id);
        }
    }

    public function test_sensor_data_factory_creates_valid_data(): void
    {
        $sensorData = SensorData::factory()->create();
        
        $this->assertDatabaseHas('sensor_data', [
            'id' => $sensorData->id,
            'battery_pack_id' => $sensorData->battery_pack_id,
        ]);
        
        $this->assertNotNull($sensorData->battery_pack_id);
        $this->assertIsFloat($sensorData->temperature);
        $this->assertContains($sensorData->quality, ['good', 'uncertain', 'bad']);
        $this->assertNotNull($sensorData->measured_at);
    }

    public function test_sensor_data_factory_quality_states(): void
    {
        $goodData = SensorData::factory()->goodQuality()->create();
        $uncertainData = SensorData::factory()->uncertainQuality()->create();
        $badData = SensorData::factory()->badQuality()->create();
        
        $this->assertEquals('good', $goodData->quality);
        $this->assertEquals('uncertain', $uncertainData->quality);
        $this->assertEquals('bad', $badData->quality);
    }

    public function test_sensor_data_factory_temperature_ranges(): void
    {
        $normal = SensorData::factory()->normalTemperature()->create();
        $warning = SensorData::factory()->warningTemperature()->create();
        $critical = SensorData::factory()->criticalTemperature()->create();
        $extreme = SensorData::factory()->extremeTemperature()->create();
        
        $this->assertGreaterThanOrEqual(20.0, $normal->temperature);
        $this->assertLessThanOrEqual(80.0, $normal->temperature);
        
        $this->assertGreaterThanOrEqual(160.0, $warning->temperature);
        $this->assertLessThan(240.0, $warning->temperature);
        
        $this->assertGreaterThanOrEqual(240.0, $critical->temperature);
        $this->assertLessThanOrEqual(350.0, $critical->temperature);
        
        $this->assertGreaterThanOrEqual(500.0, $extreme->temperature);
    }

    public function test_sensor_data_factory_time_series(): void
    {
        $batteryPack = BatteryPack::factory()->create();
        $timeSeriesData = SensorData::factory()->timeSeriesFor($batteryPack, 12, 60);
        
        $this->assertCount(12, $timeSeriesData);
        
        foreach ($timeSeriesData as $data) {
            $this->assertEquals($batteryPack->id, $data->battery_pack_id);
            $this->assertEquals('good', $data->quality);
        }
    }

    public function test_alert_factory_creates_valid_alerts(): void
    {
        $alert = Alert::factory()->create();
        
        $this->assertDatabaseHas('alerts', [
            'id' => $alert->id,
            'battery_pack_id' => $alert->battery_pack_id,
        ]);
        
        $this->assertNotNull($alert->battery_pack_id);
        $this->assertContains($alert->level, ['warning', 'critical']);
        $this->assertIsFloat($alert->temperature);
        $this->assertIsFloat($alert->threshold);
        $this->assertNotNull($alert->message);
        $this->assertNotNull($alert->triggered_at);
        $this->assertEquals('active', $alert->status);
    }

    public function test_alert_factory_level_states(): void
    {
        $warning = Alert::factory()->warning()->create();
        $critical = Alert::factory()->critical()->create();
        
        $this->assertEquals('warning', $warning->level);
        $this->assertEquals(160.0, $warning->threshold);
        $this->assertGreaterThanOrEqual(160.0, $warning->temperature);
        
        $this->assertEquals('critical', $critical->level);
        $this->assertEquals(240.0, $critical->threshold);
        $this->assertGreaterThanOrEqual(240.0, $critical->temperature);
    }

    public function test_alert_factory_status_states(): void
    {
        $active = Alert::factory()->active()->create();
        $acknowledged = Alert::factory()->acknowledged()->create();
        $resolved = Alert::factory()->resolved()->create();
        
        $this->assertEquals('active', $active->status);
        $this->assertNull($active->acknowledged_at);
        $this->assertNull($active->resolved_at);
        
        $this->assertEquals('acknowledged', $acknowledged->status);
        $this->assertNotNull($acknowledged->acknowledged_at);
        $this->assertNull($acknowledged->resolved_at);
        
        $this->assertEquals('resolved', $resolved->status);
        $this->assertNotNull($resolved->acknowledged_at);
        $this->assertNotNull($resolved->resolved_at);
    }

    public function test_alert_factory_escalating_sequence(): void
    {
        $batteryPack = BatteryPack::factory()->create();
        $alerts = Alert::factory()->escalatingSequence($batteryPack);
        
        $this->assertCount(2, $alerts);
        
        $warningAlert = $alerts[0];
        $criticalAlert = $alerts[1];
        
        $this->assertEquals('warning', $warningAlert->level);
        $this->assertEquals('critical', $criticalAlert->level);
        $this->assertEquals($batteryPack->id, $warningAlert->battery_pack_id);
        $this->assertEquals($batteryPack->id, $criticalAlert->battery_pack_id);
        
        $this->assertLessThan($criticalAlert->triggered_at, $warningAlert->triggered_at);
    }

    public function test_control_action_factory_creates_valid_actions(): void
    {
        $controlAction = ControlAction::factory()->create();
        
        $this->assertDatabaseHas('control_actions', [
            'id' => $controlAction->id,
            'alert_id' => $controlAction->alert_id,
        ]);
        
        $this->assertNotNull($controlAction->alert_id);
        $this->assertNotNull($controlAction->battery_pack_id);
        $this->assertContains($controlAction->action_type, ['valve_open', 'valve_close']);
        $this->assertContains($controlAction->trigger_type, ['automatic', 'manual']);
        $this->assertContains($controlAction->status, ['pending', 'executed', 'failed']);
        $this->assertNotNull($controlAction->command_sent);
    }

    public function test_control_action_factory_action_types(): void
    {
        $valveOpen = ControlAction::factory()->valveOpen()->create();
        $valveClose = ControlAction::factory()->valveClose()->create();
        
        $this->assertEquals('valve_open', $valveOpen->action_type);
        $this->assertEquals('valve_close', $valveClose->action_type);
    }

    public function test_control_action_factory_trigger_types(): void
    {
        $automatic = ControlAction::factory()->automatic()->create();
        $manual = ControlAction::factory()->manual()->create();
        
        $this->assertEquals('automatic', $automatic->trigger_type);
        $this->assertEquals('manual', $manual->trigger_type);
    }

    public function test_control_action_factory_status_states(): void
    {
        $pending = ControlAction::factory()->pending()->create();
        $executed = ControlAction::factory()->executed()->create();
        $failed = ControlAction::factory()->failed()->create();
        
        $this->assertEquals('pending', $pending->status);
        $this->assertNull($pending->response_received);
        $this->assertNull($pending->executed_at);
        
        $this->assertEquals('executed', $executed->status);
        $this->assertNotNull($executed->response_received);
        $this->assertNotNull($executed->executed_at);
        
        $this->assertEquals('failed', $failed->status);
        $this->assertNotNull($failed->response_received);
        $this->assertNull($failed->executed_at);
    }

    public function test_factory_relationships_integrity(): void
    {
        // Create a complete hierarchy
        $container = Container::factory()->create();
        $storageUnit = StorageUnit::factory()->forContainer($container)->create();
        $batteryPack = BatteryPack::factory()->forStorageUnit($storageUnit)->create();
        $sensorData = SensorData::factory()->forBatteryPack($batteryPack)->create();
        $alert = Alert::factory()->forBatteryPack($batteryPack)->create();
        $controlAction = ControlAction::factory()
            ->forAlertAndBatteryPack($alert, $batteryPack)
            ->create();
        
        // Verify relationships
        $this->assertEquals($container->id, $storageUnit->container_id);
        $this->assertEquals($storageUnit->id, $batteryPack->storage_unit_id);
        $this->assertEquals($batteryPack->id, $sensorData->battery_pack_id);
        $this->assertEquals($batteryPack->id, $alert->battery_pack_id);
        $this->assertEquals($alert->id, $controlAction->alert_id);
        $this->assertEquals($batteryPack->id, $controlAction->battery_pack_id);
        
        // Test loaded relationships
        $this->assertInstanceOf(Container::class, $storageUnit->container);
        $this->assertInstanceOf(StorageUnit::class, $batteryPack->storageUnit);
        $this->assertInstanceOf(BatteryPack::class, $sensorData->batteryPack);
        $this->assertInstanceOf(BatteryPack::class, $alert->batteryPack);
        $this->assertInstanceOf(Alert::class, $controlAction->alert);
        $this->assertInstanceOf(BatteryPack::class, $controlAction->batteryPack);
    }

    public function test_factories_with_custom_timestamps(): void
    {
        $specificTime = Carbon::now()->subHours(3);
        
        $sensorData = SensorData::factory()
            ->measuredAt($specificTime)
            ->create();
            
        $alert = Alert::factory()
            ->triggeredAt($specificTime)
            ->create();
            
        $controlAction = ControlAction::factory()
            ->executedAt($specificTime)
            ->create();
        
        $this->assertEquals($specificTime->format('Y-m-d H:i:s'), $sensorData->measured_at->format('Y-m-d H:i:s'));
        $this->assertEquals($specificTime->format('Y-m-d H:i:s'), $alert->triggered_at->format('Y-m-d H:i:s'));
        $this->assertEquals($specificTime->format('Y-m-d H:i:s'), $controlAction->executed_at->format('Y-m-d H:i:s'));
    }

    public function test_factories_performance_with_batch_creation(): void
    {
        $startTime = microtime(true);
        
        // Create a realistic test scenario with unique IDs
        $container = Container::factory()->create();
        
        for ($i = 1; $i <= 5; $i++) {
            $storageUnit = StorageUnit::factory()
                ->forContainer($container)
                ->withUnitId("UNIT_TEST_{$i}")
                ->create();
                
            for ($j = 1; $j <= 10; $j++) {
                $batteryPack = BatteryPack::factory()
                    ->forStorageUnit($storageUnit)
                    ->withPackNumber($j)
                    ->create();
                    
                SensorData::factory()
                    ->count(5)
                    ->forBatteryPack($batteryPack)
                    ->create();
            }
        }
        
        $endTime = microtime(true);
        $executionTime = $endTime - $startTime;
        
        // Should complete within reasonable time (adjust threshold as needed)
        $this->assertLessThan(5.0, $executionTime, 'Factory batch creation took too long');
        
        // Verify correct count
        $this->assertDatabaseCount('containers', 1);
        $this->assertDatabaseCount('storage_units', 5);
        $this->assertDatabaseCount('battery_packs', 50);
        $this->assertDatabaseCount('sensor_data', 250);
    }
}
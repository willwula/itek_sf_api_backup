<?php
// ABOUTME: Container 模型測試，驗證容器模型的關聯關係和業務邏輯方法
// ABOUTME: 測試涵蓋一對多關聯、遠程關聯、metadata 處理和查詢範圍

namespace Tests\Unit\Models;

use Tests\TestCase;
use App\Models\Container;
use App\Models\StorageUnit;
use App\Models\BatteryPack;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ContainerTest extends TestCase
{
    use RefreshDatabase;

    public function test_container_can_be_created_with_factory(): void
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

    public function test_container_fillable_attributes(): void
    {
        $containerData = [
            'container_id' => 'CONTAINER_TEST_001',
            'name' => 'Test Container',
            'location' => 'Test Facility',
            'metadata' => [
                'capacity_kwh' => 1000,
                'max_storage_units' => 10,
                'installation_date' => '2025-01-01'
            ]
        ];
        
        $container = Container::create($containerData);
        
        $this->assertEquals('CONTAINER_TEST_001', $container->container_id);
        $this->assertEquals('Test Container', $container->name);
        $this->assertEquals('Test Facility', $container->location);
        $this->assertIsArray($container->metadata);
        $this->assertEquals(1000, $container->metadata['capacity_kwh']);
    }

    public function test_container_metadata_cast(): void
    {
        $metadata = [
            'capacity_kwh' => 1500,
            'max_storage_units' => 10,
            'notes' => 'Test metadata'
        ];
        
        $container = Container::factory()->create(['metadata' => $metadata]);
        
        $this->assertIsArray($container->metadata);
        $this->assertEquals($metadata, $container->metadata);
        
        // Test that metadata is properly cast when retrieved from database
        $retrievedContainer = Container::find($container->id);
        $this->assertIsArray($retrievedContainer->metadata);
        $this->assertEquals($metadata, $retrievedContainer->metadata);
    }

    public function test_container_has_many_storage_units_relationship(): void
    {
        $container = Container::factory()->create();
        
        $storageUnits = [];
        for ($i = 1; $i <= 3; $i++) {
            $storageUnits[] = StorageUnit::factory()
                ->forContainer($container)
                ->withUnitId("UNIT_REL_{$i}")
                ->create();
        }
        
        $this->assertCount(3, $container->storageUnits);
        
        foreach ($container->storageUnits as $storageUnit) {
            $this->assertInstanceOf(StorageUnit::class, $storageUnit);
            $this->assertEquals($container->id, $storageUnit->container_id);
        }
    }

    public function test_container_has_many_through_battery_packs_relationship(): void
    {
        $container = Container::factory()->create();
        
        // Create 2 storage units with 3 battery packs each
        $storageUnit1 = StorageUnit::factory()
            ->forContainer($container)
            ->withUnitId('UNIT_THROUGH_1')
            ->create();
        $storageUnit2 = StorageUnit::factory()
            ->forContainer($container)
            ->withUnitId('UNIT_THROUGH_2')
            ->create();
        
        for ($i = 1; $i <= 3; $i++) {
            BatteryPack::factory()->forStorageUnit($storageUnit1)->withPackNumber($i)->create();
            BatteryPack::factory()->forStorageUnit($storageUnit2)->withPackNumber($i)->create();
        }
        
        $batteryPacks = $container->batteryPacks;
        
        $this->assertCount(6, $batteryPacks);
        
        foreach ($batteryPacks as $batteryPack) {
            $this->assertInstanceOf(BatteryPack::class, $batteryPack);
            $this->assertContains($batteryPack->storage_unit_id, [$storageUnit1->id, $storageUnit2->id]);
        }
    }

    public function test_container_active_storage_units_scope(): void
    {
        $container = Container::factory()->create();
        
        // Create active and inactive storage units
        $activeUnit1 = StorageUnit::factory()
            ->forContainer($container)
            ->withUnitId('UNIT_ACTIVE_1')
            ->create(['is_active' => true]);
        $activeUnit2 = StorageUnit::factory()
            ->forContainer($container)
            ->withUnitId('UNIT_ACTIVE_2')
            ->create(['is_active' => true]);
        $inactiveUnit = StorageUnit::factory()
            ->forContainer($container)
            ->withUnitId('UNIT_INACTIVE_1')
            ->create(['is_active' => false]);
        
        $activeStorageUnits = $container->activeStorageUnits;
        
        $this->assertCount(2, $activeStorageUnits);
        
        $activeIds = $activeStorageUnits->pluck('id')->toArray();
        $this->assertContains($activeUnit1->id, $activeIds);
        $this->assertContains($activeUnit2->id, $activeIds);
        $this->assertNotContains($inactiveUnit->id, $activeIds);
    }

    public function test_container_can_handle_empty_metadata(): void
    {
        $container = Container::factory()->create(['metadata' => null]);
        
        $this->assertNull($container->metadata);
        
        $container->update(['metadata' => []]);
        $this->assertIsArray($container->metadata);
        $this->assertEmpty($container->metadata);
    }

    public function test_container_metadata_can_be_updated(): void
    {
        $container = Container::factory()->create([
            'metadata' => ['capacity_kwh' => 1000]
        ]);
        
        $newMetadata = [
            'capacity_kwh' => 1500,
            'installation_date' => '2025-01-01',
            'maintenance_schedule' => 'quarterly'
        ];
        
        $container->update(['metadata' => $newMetadata]);
        
        $this->assertEquals($newMetadata, $container->fresh()->metadata);
    }

    public function test_container_relationships_with_complex_hierarchy(): void
    {
        $container = Container::factory()->create();
        
        // Create a realistic hierarchy: 2 storage units with 5 battery packs each
        for ($i = 1; $i <= 2; $i++) {
            $storageUnit = StorageUnit::factory()
                ->forContainer($container)
                ->withUnitId("UNIT_00{$i}")
                ->create();
                
            for ($j = 1; $j <= 5; $j++) {
                BatteryPack::factory()
                    ->forStorageUnit($storageUnit)
                    ->withPackNumber($j)
                    ->create();
            }
        }
        
        // Test relationships
        $this->assertCount(2, $container->storageUnits);
        $this->assertCount(10, $container->batteryPacks);
        
        // Test that all storage units belong to this container
        foreach ($container->storageUnits as $storageUnit) {
            $this->assertEquals($container->id, $storageUnit->container_id);
            $this->assertCount(5, $storageUnit->batteryPacks);
        }
    }

    public function test_container_timestamps(): void
    {
        $container = Container::factory()->create();
        
        $this->assertNotNull($container->created_at);
        $this->assertNotNull($container->updated_at);
        $this->assertInstanceOf(\Carbon\Carbon::class, $container->created_at);
        $this->assertInstanceOf(\Carbon\Carbon::class, $container->updated_at);
    }

    public function test_container_table_name(): void
    {
        $container = new Container();
        
        $this->assertEquals('containers', $container->getTable());
    }

    public function test_container_key_name(): void
    {
        $container = new Container();
        
        $this->assertEquals('id', $container->getKeyName());
        $this->assertTrue($container->incrementing);
    }

    public function test_container_unique_constraint_on_container_id(): void
    {
        Container::factory()->create(['container_id' => 'UNIQUE_001']);
        
        $this->expectException(\Illuminate\Database\QueryException::class);
        Container::factory()->create(['container_id' => 'UNIQUE_001']); // Should throw exception
    }

    public function test_container_factory_states(): void
    {
        $specificContainer = Container::factory()
            ->withContainerId('CUSTOM_001')
            ->atLocation('Custom Location')
            ->create();
            
        $this->assertEquals('CUSTOM_001', $specificContainer->container_id);
        $this->assertEquals('Custom Location', $specificContainer->location);
        
        $highCapacityContainer = Container::factory()
            ->highCapacity()
            ->create();
            
        $this->assertGreaterThanOrEqual(1500, $highCapacityContainer->metadata['capacity_kwh']);
    }

    public function test_container_can_retrieve_nested_data(): void
    {
        $container = Container::factory()->create();
        $storageUnit = StorageUnit::factory()->forContainer($container)->create();
        $batteryPack = BatteryPack::factory()->forStorageUnit($storageUnit)->create();
        
        // Load relationships and test access
        $containerWithRelations = Container::with('storageUnits.batteryPacks')->find($container->id);
        
        $this->assertCount(1, $containerWithRelations->storageUnits);
        $this->assertCount(1, $containerWithRelations->storageUnits->first()->batteryPacks);
        $this->assertEquals($batteryPack->id, $containerWithRelations->storageUnits->first()->batteryPacks->first()->id);
    }

    public function test_container_handles_large_metadata(): void
    {
        $largeMetadata = [
            'capacity_kwh' => 2000,
            'max_storage_units' => 10,
            'max_battery_packs_per_unit' => 22,
            'installation_date' => '2025-01-01',
            'maintenance_schedule' => 'monthly',
            'specifications' => [
                'voltage' => '400V',
                'frequency' => '50Hz',
                'protection_class' => 'IP65'
            ],
            'sensors' => [
                'temperature_sensors' => 220,
                'smoke_detectors' => 10,
                'fire_suppression_valves' => 220
            ],
            'emergency_contacts' => [
                'primary' => '+886-123-456-789',
                'secondary' => '+886-987-654-321'
            ],
            'notes' => str_repeat('Long note content. ', 100) // Long text
        ];
        
        $container = Container::factory()->create(['metadata' => $largeMetadata]);
        
        $this->assertEquals($largeMetadata, $container->fresh()->metadata);
        $this->assertEquals(2000, $container->metadata['capacity_kwh']);
        $this->assertIsArray($container->metadata['specifications']);
        $this->assertIsArray($container->metadata['sensors']);
    }

    public function test_container_relationships_are_properly_loaded(): void
    {
        $container = Container::factory()->create();
        $storageUnit = StorageUnit::factory()->forContainer($container)->create();
        
        // Test lazy loading
        $freshContainer = Container::find($container->id);
        $this->assertFalse($freshContainer->relationLoaded('storageUnits'));
        
        $storageUnits = $freshContainer->storageUnits;
        $this->assertTrue($freshContainer->relationLoaded('storageUnits'));
        $this->assertCount(1, $storageUnits);
        
        // Test eager loading
        $eagerContainer = Container::with('storageUnits')->find($container->id);
        $this->assertTrue($eagerContainer->relationLoaded('storageUnits'));
    }
}
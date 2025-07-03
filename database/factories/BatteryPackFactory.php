<?php
// ABOUTME: BatteryPack 模型工廠，用於生成測試用的電池包資料
// ABOUTME: 支援不同電池包編號和 Modbus 地址配置的測試場景

namespace Database\Factories;

use App\Models\BatteryPack;
use App\Models\StorageUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\BatteryPack>
 */
class BatteryPackFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     */
    protected $model = BatteryPack::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $packNumber = fake()->numberBetween(1, 22);
        
        return [
            'storage_unit_id' => StorageUnit::factory(),
            'pack_number' => $packNumber,
            'temperature_register' => ($packNumber - 1) * 2, // Sequential register addresses
            'valve_coil' => ($packNumber - 1), // Sequential coil addresses
            'is_active' => true,
        ];
    }

    /**
     * Create a battery pack for a specific storage unit.
     */
    public function forStorageUnit(StorageUnit $storageUnit): static
    {
        return $this->state(fn (array $attributes) => [
            'storage_unit_id' => $storageUnit->id,
        ]);
    }

    /**
     * Create a battery pack with a specific pack number.
     */
    public function withPackNumber(int $packNumber): static
    {
        return $this->state(fn (array $attributes) => [
            'pack_number' => $packNumber,
            'temperature_register' => ($packNumber - 1) * 2,
            'valve_coil' => ($packNumber - 1),
        ]);
    }

    /**
     * Create a battery pack with specific Modbus addresses.
     */
    public function withModbusAddresses(int $temperatureRegister, int $valveCoil): static
    {
        return $this->state(fn (array $attributes) => [
            'temperature_register' => $temperatureRegister,
            'valve_coil' => $valveCoil,
        ]);
    }

    /**
     * Create an inactive battery pack.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    /**
     * Create battery packs with sequential pack numbers for a storage unit.
     */
    public function sequential(int $startNumber = 1): static
    {
        static $counter = 0;
        $counter = max($counter, $startNumber - 1);
        
        return $this->state(fn (array $attributes) => [
            'pack_number' => ++$counter,
            'temperature_register' => ($counter - 1) * 2,
            'valve_coil' => ($counter - 1),
        ]);
    }

    /**
     * Create a full set of battery packs (1-22) for a storage unit.
     */
    public function fullSet(StorageUnit $storageUnit): array
    {
        $batteryPacks = [];
        
        for ($i = 1; $i <= 22; $i++) {
            $batteryPacks[] = $this->forStorageUnit($storageUnit)
                ->withPackNumber($i)
                ->create();
        }
        
        return $batteryPacks;
    }

    /**
     * Create battery packs with specific pack numbers.
     */
    public function withPackNumbers(array $packNumbers, StorageUnit $storageUnit): array
    {
        $batteryPacks = [];
        
        foreach ($packNumbers as $packNumber) {
            $batteryPacks[] = $this->forStorageUnit($storageUnit)
                ->withPackNumber($packNumber)
                ->create();
        }
        
        return $batteryPacks;
    }
}
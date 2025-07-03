<?php
// ABOUTME: StorageUnit 模型工廠，用於生成測試用的儲能櫃資料
// ABOUTME: 支援不同 PLC 配置和狀態的測試場景

namespace Database\Factories;

use App\Models\StorageUnit;
use App\Models\Container;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\StorageUnit>
 */
class StorageUnitFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     */
    protected $model = StorageUnit::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $unitNumber = fake()->numberBetween(1, 10);
        $plcNumber = fake()->numberBetween(1, 50);

        return [
            'container_id' => Container::factory(),
            'unit_id' => sprintf('UNIT_%03d', $unitNumber),
            'plc_id' => sprintf('PLC_%03d', $plcNumber),
            'plc_host' => fake()->localIpv4(),
            'plc_port' => fake()->randomElement([502, 503, 504]), // Common Modbus ports
            'is_active' => true,
        ];
    }

    /**
     * Create a storage unit for a specific container.
     */
    public function forContainer(Container $container): static
    {
        return $this->state(fn (array $attributes) => [
            'container_id' => $container->id,
        ]);
    }

    /**
     * Create a storage unit with a specific unit ID.
     */
    public function withUnitId(string $unitId): static
    {
        return $this->state(fn (array $attributes) => [
            'unit_id' => $unitId,
        ]);
    }

    /**
     * Create a storage unit with specific PLC configuration.
     */
    public function withPlcConfig(string $plcId, string $plcHost, int $plcPort = 502): static
    {
        return $this->state(fn (array $attributes) => [
            'plc_id' => $plcId,
            'plc_host' => $plcHost,
            'plc_port' => $plcPort,
        ]);
    }

    /**
     * Create an inactive storage unit.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    /**
     * Create storage units with sequential unit IDs for a container.
     */
    public function sequential(int $startNumber = 1): static
    {
        static $counters = [];
        $key = spl_object_hash($this);
        
        if (!isset($counters[$key])) {
            $counters[$key] = $startNumber - 1;
        }
        
        return $this->state(fn (array $attributes) => [
            'unit_id' => sprintf('UNIT_%03d', ++$counters[$key]),
            'plc_id' => sprintf('PLC_%03d', $counters[$key]),
        ]);
    }

    /**
     * Create a storage unit with a specific IP range.
     */
    public function withIpRange(string $baseIp = '192.168.1'): static
    {
        return $this->state(fn (array $attributes) => [
            'plc_host' => $baseIp . '.' . fake()->numberBetween(100, 200),
        ]);
    }
}

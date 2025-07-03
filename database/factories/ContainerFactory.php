<?php
// ABOUTME: Container 模型工廠，用於生成測試用的容器資料
// ABOUTME: 支援各種容器狀態和配置的測試場景

namespace Database\Factories;

use App\Models\Container;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Container>
 */
class ContainerFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     */
    protected $model = Container::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $containerNumber = fake()->unique()->numberBetween(1, 999);
        
        return [
            'name' => "Container-{$containerNumber}",
            'container_id' => sprintf('CONTAINER_%03d', $containerNumber),
            'location' => fake()->randomElement([
                'Storage Area A',
                'Storage Area B', 
                'Storage Area C',
                'Warehouse Zone 1',
                'Warehouse Zone 2',
                'Battery Farm North',
                'Battery Farm South'
            ]),
            'metadata' => [
                'capacity_kwh' => fake()->numberBetween(500, 2000),
                'max_storage_units' => 10,
                'max_battery_packs_per_unit' => 22,
                'installation_date' => fake()->dateTimeBetween('-2 years', '-6 months')->format('Y-m-d'),
                'maintenance_schedule' => fake()->randomElement(['monthly', 'quarterly', 'semi-annual']),
                'emergency_contact' => fake()->phoneNumber(),
                'notes' => fake()->optional(0.3)->sentence()
            ]
        ];
    }

    /**
     * Create a container with a specific container ID.
     */
    public function withContainerId(string $containerId): static
    {
        return $this->state(fn (array $attributes) => [
            'container_id' => $containerId,
            'name' => "Container-{$containerId}",
        ]);
    }

    /**
     * Create a container at a specific location.
     */
    public function atLocation(string $location): static
    {
        return $this->state(fn (array $attributes) => [
            'location' => $location,
        ]);
    }

    /**
     * Create a high-capacity container.
     */
    public function highCapacity(): static
    {
        return $this->state(fn (array $attributes) => [
            'metadata' => array_merge($attributes['metadata'] ?? [], [
                'capacity_kwh' => fake()->numberBetween(1500, 2000),
                'max_storage_units' => 10,
                'max_battery_packs_per_unit' => 22,
            ])
        ]);
    }

    /**
     * Create a container with minimal metadata.
     */
    public function minimal(): static
    {
        return $this->state(fn (array $attributes) => [
            'metadata' => [
                'capacity_kwh' => fake()->numberBetween(500, 1000),
                'max_storage_units' => 10,
                'max_battery_packs_per_unit' => 22,
            ]
        ]);
    }
}
<?php
// ABOUTME: SensorData 模型工廠，用於生成測試用的感測器資料
// ABOUTME: 支援不同溫度範圍、品質等級和時間序列的測試場景

namespace Database\Factories;

use App\Models\SensorData;
use App\Models\BatteryPack;
use Illuminate\Database\Eloquent\Factories\Factory;
use Carbon\Carbon;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\SensorData>
 */
class SensorDataFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     */
    protected $model = SensorData::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'battery_pack_id' => BatteryPack::factory(),
            'temperature' => fake()->randomFloat(2, 20.0, 60.0), // Normal operating range
            'quality' => fake()->randomElement(['good', 'uncertain', 'bad']),
            'measured_at' => fake()->dateTimeBetween('-24 hours', 'now'),
        ];
    }

    /**
     * Create sensor data for a specific battery pack.
     */
    public function forBatteryPack(BatteryPack $batteryPack): static
    {
        return $this->state(fn (array $attributes) => [
            'battery_pack_id' => $batteryPack->id,
        ]);
    }

    /**
     * Create sensor data with a specific temperature.
     */
    public function withTemperature(float $temperature): static
    {
        return $this->state(fn (array $attributes) => [
            'temperature' => $temperature,
        ]);
    }

    /**
     * Create sensor data with a specific quality.
     */
    public function withQuality(string $quality): static
    {
        return $this->state(fn (array $attributes) => [
            'quality' => $quality,
        ]);
    }

    /**
     * Create sensor data at a specific time.
     */
    public function measuredAt(Carbon $timestamp): static
    {
        return $this->state(fn (array $attributes) => [
            'measured_at' => $timestamp,
        ]);
    }

    /**
     * Create good quality sensor data.
     */
    public function goodQuality(): static
    {
        return $this->state(fn (array $attributes) => [
            'quality' => 'good',
            'temperature' => fake()->randomFloat(2, 20.0, 60.0),
        ]);
    }

    /**
     * Create uncertain quality sensor data.
     */
    public function uncertainQuality(): static
    {
        return $this->state(fn (array $attributes) => [
            'quality' => 'uncertain',
            'temperature' => fake()->randomFloat(2, 15.0, 85.0), // Wider range for uncertain
        ]);
    }

    /**
     * Create bad quality sensor data.
     */
    public function badQuality(): static
    {
        return $this->state(fn (array $attributes) => [
            'quality' => 'bad',
            'temperature' => fake()->randomFloat(2, -10.0, 100.0), // Even wider range for bad
        ]);
    }

    /**
     * Create normal temperature sensor data (20-80°C).
     */
    public function normalTemperature(): static
    {
        return $this->state(fn (array $attributes) => [
            'temperature' => fake()->randomFloat(2, 20.0, 80.0),
            'quality' => 'good',
        ]);
    }

    /**
     * Create warning level temperature sensor data (160-239°C).
     */
    public function warningTemperature(): static
    {
        return $this->state(fn (array $attributes) => [
            'temperature' => fake()->randomFloat(2, 160.0, 239.0),
            'quality' => fake()->randomElement(['good', 'uncertain']),
        ]);
    }

    /**
     * Create critical level temperature sensor data (240°C+).
     */
    public function criticalTemperature(): static
    {
        return $this->state(fn (array $attributes) => [
            'temperature' => fake()->randomFloat(2, 240.0, 350.0),
            'quality' => fake()->randomElement(['good', 'uncertain']),
        ]);
    }

    /**
     * Create extremely high temperature sensor data (500°C+).
     */
    public function extremeTemperature(): static
    {
        return $this->state(fn (array $attributes) => [
            'temperature' => fake()->randomFloat(2, 500.0, 800.0),
            'quality' => fake()->randomElement(['good', 'uncertain']),
        ]);
    }

    /**
     * Create a time series of sensor data for a battery pack.
     */
    public function timeSeriesFor(BatteryPack $batteryPack, int $hours = 24, int $intervalMinutes = 60): array
    {
        $sensorData = [];
        $startTime = Carbon::now()->subHours($hours);
        
        for ($i = 0; $i < $hours; $i += ($intervalMinutes / 60)) {
            $timestamp = $startTime->copy()->addHours($i);
            
            $sensorData[] = $this->forBatteryPack($batteryPack)
                ->measuredAt($timestamp)
                ->normalTemperature()
                ->create();
        }
        
        return $sensorData;
    }

    /**
     * Create recent sensor data (within last hour).
     */
    public function recent(): static
    {
        return $this->state(fn (array $attributes) => [
            'measured_at' => fake()->dateTimeBetween('-1 hour', 'now'),
        ]);
    }

    /**
     * Create old sensor data (more than 24 hours ago).
     */
    public function old(): static
    {
        return $this->state(fn (array $attributes) => [
            'measured_at' => fake()->dateTimeBetween('-1 week', '-24 hours'),
        ]);
    }

    /**
     * Create sensor data with temperature trend (increasing/decreasing).
     */
    public function withTrend(BatteryPack $batteryPack, string $trend = 'increasing', float $startTemp = 25.0, int $dataPoints = 10): array
    {
        $sensorData = [];
        $tempStep = $trend === 'increasing' ? 2.0 : -2.0;
        $currentTemp = $startTemp;
        
        for ($i = 0; $i < $dataPoints; $i++) {
            $timestamp = Carbon::now()->subMinutes(($dataPoints - $i) * 10);
            
            $sensorData[] = $this->forBatteryPack($batteryPack)
                ->withTemperature($currentTemp)
                ->measuredAt($timestamp)
                ->goodQuality()
                ->create();
                
            $currentTemp += $tempStep;
        }
        
        return $sensorData;
    }
}
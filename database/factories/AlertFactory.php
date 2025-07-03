<?php
// ABOUTME: Alert 模型工廠，用於生成測試用的告警資料
// ABOUTME: 支援不同告警等級、狀態和時間範圍的測試場景

namespace Database\Factories;

use App\Models\Alert;
use App\Models\BatteryPack;
use Illuminate\Database\Eloquent\Factories\Factory;
use Carbon\Carbon;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Alert>
 */
class AlertFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     */
    protected $model = Alert::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $level = fake()->randomElement(['warning', 'critical']);
        $temperature = $level === 'critical' 
            ? fake()->randomFloat(2, 240.0, 350.0) 
            : fake()->randomFloat(2, 160.0, 239.0);
        $threshold = $level === 'critical' ? 240.0 : 160.0;
        
        return [
            'battery_pack_id' => BatteryPack::factory(),
            'level' => $level,
            'temperature' => $temperature,
            'threshold' => $threshold,
            'message' => $this->generateAlertMessage($level, $temperature),
            'triggered_at' => fake()->dateTimeBetween('-24 hours', 'now'),
            'acknowledged_at' => null,
            'resolved_at' => null,
            'status' => 'active',
        ];
    }

    /**
     * Create an alert for a specific battery pack.
     */
    public function forBatteryPack(BatteryPack $batteryPack): static
    {
        return $this->state(fn (array $attributes) => [
            'battery_pack_id' => $batteryPack->id,
            'message' => $this->generateAlertMessageForPack($batteryPack, $attributes['level'], $attributes['temperature']),
        ]);
    }

    /**
     * Create a warning level alert.
     */
    public function warning(): static
    {
        $temperature = fake()->randomFloat(2, 160.0, 239.0);
        
        return $this->state(fn (array $attributes) => [
            'level' => 'warning',
            'temperature' => $temperature,
            'threshold' => 160.0,
            'message' => $this->generateAlertMessage('warning', $temperature),
        ]);
    }

    /**
     * Create a critical level alert.
     */
    public function critical(): static
    {
        $temperature = fake()->randomFloat(2, 240.0, 350.0);
        
        return $this->state(fn (array $attributes) => [
            'level' => 'critical',
            'temperature' => $temperature,
            'threshold' => 240.0,
            'message' => $this->generateAlertMessage('critical', $temperature),
        ]);
    }

    /**
     * Create an active alert.
     */
    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'active',
            'acknowledged_at' => null,
            'resolved_at' => null,
        ]);
    }

    /**
     * Create an acknowledged alert.
     */
    public function acknowledged(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'acknowledged',
            'acknowledged_at' => fake()->dateTimeBetween($attributes['triggered_at'], 'now'),
            'resolved_at' => null,
        ]);
    }

    /**
     * Create a resolved alert.
     */
    public function resolved(): static
    {
        $acknowledgedAt = fake()->dateTimeBetween('-24 hours', '-1 hour');
        
        return $this->state(fn (array $attributes) => [
            'status' => 'resolved',
            'acknowledged_at' => $acknowledgedAt,
            'resolved_at' => fake()->dateTimeBetween($acknowledgedAt, 'now'),
        ]);
    }

    /**
     * Create an alert triggered at a specific time.
     */
    public function triggeredAt(Carbon $timestamp): static
    {
        return $this->state(fn (array $attributes) => [
            'triggered_at' => $timestamp,
        ]);
    }

    /**
     * Create a recent alert (within last hour).
     */
    public function recent(): static
    {
        return $this->state(fn (array $attributes) => [
            'triggered_at' => fake()->dateTimeBetween('-1 hour', 'now'),
        ]);
    }

    /**
     * Create an old alert (more than 24 hours ago).
     */
    public function old(): static
    {
        return $this->state(fn (array $attributes) => [
            'triggered_at' => fake()->dateTimeBetween('-1 week', '-24 hours'),
        ]);
    }

    /**
     * Create an expired warning alert (for auto-resolution testing).
     */
    public function expiredWarning(int $hoursAgo = 3): static
    {
        return $this->state(fn (array $attributes) => [
            'level' => 'warning',
            'temperature' => fake()->randomFloat(2, 160.0, 239.0),
            'threshold' => 160.0,
            'triggered_at' => Carbon::now()->subHours($hoursAgo),
            'status' => 'active',
        ]);
    }

    /**
     * Create an alert with specific temperature and level.
     */
    public function withTemperatureAndLevel(float $temperature, string $level): static
    {
        $threshold = $level === 'critical' ? 240.0 : 160.0;
        
        return $this->state(fn (array $attributes) => [
            'level' => $level,
            'temperature' => $temperature,
            'threshold' => $threshold,
            'message' => $this->generateAlertMessage($level, $temperature),
        ]);
    }

    /**
     * Create a sequence of escalating alerts for a battery pack.
     */
    public function escalatingSequence(BatteryPack $batteryPack): array
    {
        $alerts = [];
        $baseTime = Carbon::now()->subHours(2);
        
        // Warning alert first
        $alerts[] = $this->forBatteryPack($batteryPack)
            ->warning()
            ->triggeredAt($baseTime->copy())
            ->active()
            ->create();
            
        // Critical alert 30 minutes later
        $alerts[] = $this->forBatteryPack($batteryPack)
            ->critical()
            ->triggeredAt($baseTime->copy()->addMinutes(30))
            ->active()
            ->create();
            
        return $alerts;
    }

    /**
     * Generate alert message based on level and temperature.
     */
    private function generateAlertMessage(string $level, float $temperature): string
    {
        $levelText = $level === 'critical' ? '嚴重告警' : '警告';
        $threshold = $level === 'critical' ? 240.0 : 160.0;
        
        return sprintf(
            '%s: 溫度異常 - 溫度: %.1f°C (閾值: %.1f°C)',
            $levelText,
            $temperature,
            $threshold
        );
    }

    /**
     * Generate alert message for a specific battery pack.
     */
    private function generateAlertMessageForPack(BatteryPack $batteryPack, string $level, float $temperature): string
    {
        // Load relationships if needed
        $batteryPack->load('storageUnit.container');
        
        $levelText = $level === 'critical' ? '嚴重告警' : '警告';
        $threshold = $level === 'critical' ? 240.0 : 160.0;
        
        return sprintf(
            '%s: 溫度異常 - 容器 %s, 儲能櫃 %s, 電池包 %d, 溫度: %.1f°C (閾值: %.1f°C)',
            $levelText,
            $batteryPack->storageUnit->container->name ?? 'Unknown Container',
            $batteryPack->storageUnit->unit_id ?? 'Unknown Unit',
            $batteryPack->pack_number,
            $temperature,
            $threshold
        );
    }
}
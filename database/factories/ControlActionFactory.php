<?php
// ABOUTME: ControlAction 模型工廠，用於生成測試用的控制動作資料
// ABOUTME: 支援不同動作類型、觸發方式和執行狀態的測試場景

namespace Database\Factories;

use App\Models\ControlAction;
use App\Models\Alert;
use App\Models\BatteryPack;
use Illuminate\Database\Eloquent\Factories\Factory;
use Carbon\Carbon;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ControlAction>
 */
class ControlActionFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     */
    protected $model = ControlAction::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $actionType = fake()->randomElement(['valve_open', 'valve_close']);
        $triggerType = fake()->randomElement(['automatic', 'manual']);
        $status = fake()->randomElement(['pending', 'executed', 'failed']);
        
        return [
            'alert_id' => Alert::factory(),
            'battery_pack_id' => BatteryPack::factory(),
            'action_type' => $actionType,
            'trigger_type' => $triggerType,
            'status' => $status,
            'command_sent' => $this->generateCommand($actionType),
            'response_received' => $status === 'executed' ? $this->generateResponse(true) : null,
            'executed_at' => $status === 'executed' ? fake()->dateTimeBetween('-1 hour', 'now') : null,
        ];
    }

    /**
     * Create a control action for a specific alert and battery pack.
     */
    public function forAlertAndBatteryPack(Alert $alert, BatteryPack $batteryPack): static
    {
        return $this->state(fn (array $attributes) => [
            'alert_id' => $alert->id,
            'battery_pack_id' => $batteryPack->id,
        ]);
    }

    /**
     * Create a valve open control action.
     */
    public function valveOpen(): static
    {
        return $this->state(fn (array $attributes) => [
            'action_type' => 'valve_open',
            'command_sent' => $this->generateCommand('valve_open'),
        ]);
    }

    /**
     * Create a valve close control action.
     */
    public function valveClose(): static
    {
        return $this->state(fn (array $attributes) => [
            'action_type' => 'valve_close',
            'command_sent' => $this->generateCommand('valve_close'),
        ]);
    }

    /**
     * Create an automatic trigger control action.
     */
    public function automatic(): static
    {
        return $this->state(fn (array $attributes) => [
            'trigger_type' => 'automatic',
        ]);
    }

    /**
     * Create a manual trigger control action.
     */
    public function manual(): static
    {
        return $this->state(fn (array $attributes) => [
            'trigger_type' => 'manual',
        ]);
    }

    /**
     * Create a pending control action.
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'pending',
            'response_received' => null,
            'executed_at' => null,
        ]);
    }

    /**
     * Create an executed control action.
     */
    public function executed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'executed',
            'response_received' => $this->generateResponse(true),
            'executed_at' => fake()->dateTimeBetween('-1 hour', 'now'),
        ]);
    }

    /**
     * Create a failed control action.
     */
    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'failed',
            'response_received' => $this->generateResponse(false),
            'executed_at' => null,
        ]);
    }

    /**
     * Create a control action executed at a specific time.
     */
    public function executedAt(Carbon $timestamp): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'executed',
            'response_received' => $this->generateResponse(true),
            'executed_at' => $timestamp,
        ]);
    }

    /**
     * Create a recent control action (within last hour).
     */
    public function recent(): static
    {
        return $this->state(fn (array $attributes) => [
            'created_at' => fake()->dateTimeBetween('-1 hour', 'now'),
        ]);
    }

    /**
     * Create a fire suppression control action (automatic valve open).
     */
    public function fireSuppression(): static
    {
        return $this->state(fn (array $attributes) => [
            'action_type' => 'valve_open',
            'trigger_type' => 'automatic',
            'command_sent' => $this->generateCommand('valve_open'),
        ]);
    }

    /**
     * Create an emergency shutdown sequence for a storage unit.
     */
    public function emergencyShutdownSequence(array $batteryPacks): array
    {
        $controlActions = [];
        $baseTime = Carbon::now();
        
        foreach ($batteryPacks as $index => $batteryPack) {
            $controlActions[] = $this->forAlertAndBatteryPack(
                    Alert::factory()->critical()->forBatteryPack($batteryPack)->create(),
                    $batteryPack
                )
                ->valveOpen()
                ->automatic()
                ->executed()
                ->executedAt($baseTime->copy()->addSeconds($index * 2))
                ->create();
        }
        
        return $controlActions;
    }

    /**
     * Create a control action with specific command and response.
     */
    public function withCommandAndResponse(string $command, ?string $response): static
    {
        return $this->state(fn (array $attributes) => [
            'command_sent' => $command,
            'response_received' => $response,
            'status' => $response ? 'executed' : 'failed',
        ]);
    }

    /**
     * Generate a command based on action type.
     */
    private function generateCommand(string $actionType): string
    {
        $commands = [
            'valve_open' => [
                '{"action":"open_valve","battery_pack":1,"timestamp":"2025-07-03T00:00:00Z"}',
                '{"plcId":"PLC_001","batteryPackId":1,"coilAddress":0,"action":"open"}',
                '{"command":"activate_suppression","pack_id":1,"valve_address":0}'
            ],
            'valve_close' => [
                '{"action":"close_valve","battery_pack":1,"timestamp":"2025-07-03T00:00:00Z"}',
                '{"plcId":"PLC_001","batteryPackId":1,"coilAddress":0,"action":"close"}',
                '{"command":"deactivate_suppression","pack_id":1,"valve_address":0}'
            ]
        ];
        
        return fake()->randomElement($commands[$actionType]);
    }

    /**
     * Generate a response based on success status.
     */
    private function generateResponse(bool $success): string
    {
        if ($success) {
            return fake()->randomElement([
                '{"status":"success","message":"Command executed successfully"}',
                '{"result":"ok","execution_time":"0.15s","valve_status":"open"}',
                '{"success":true,"valve_position":"open","timestamp":"2025-07-03T00:00:01Z"}'
            ]);
        } else {
            return fake()->randomElement([
                '{"status":"error","message":"PLC connection timeout"}',
                '{"result":"fail","error":"Invalid coil address","code":404}',
                '{"success":false,"error":"Valve mechanism failure","code":"VALVE_ERR_001"}'
            ]);
        }
    }
}
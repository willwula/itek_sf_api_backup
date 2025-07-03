<?php
// ABOUTME: 滅火系統啟動事件，用於即時廣播滅火動作執行狀況
// ABOUTME: 提供告警和控制動作的完整資訊，確保操作員即時得知滅火系統狀態

namespace App\Events;

use App\Models\Alert;
use App\Models\ControlAction;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class FireSuppressionActivated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public Alert $alert;
    public ControlAction $controlAction;

    /**
     * Create a new event instance.
     */
    public function __construct(Alert $alert, ControlAction $controlAction)
    {
        $this->alert = $alert;
        $this->controlAction = $controlAction;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel('fire-suppression'),
            new PrivateChannel('container.' . $this->alert->batteryPack->storageUnit->container->container_id),
        ];
    }

    /**
     * Get the data to broadcast.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'alert' => [
                'id' => $this->alert->id,
                'level' => $this->alert->level,
                'temperature' => $this->alert->temperature,
                'threshold' => $this->alert->threshold,
                'message' => $this->alert->message,
                'triggered_at' => $this->alert->triggered_at->toISOString(),
            ],
            'control_action' => [
                'id' => $this->controlAction->id,
                'action_type' => $this->controlAction->action_type,
                'trigger_type' => $this->controlAction->trigger_type,
                'status' => $this->controlAction->status,
                'created_at' => $this->controlAction->created_at->toISOString(),
            ],
            'battery_pack' => [
                'id' => $this->alert->batteryPack->id,
                'pack_number' => $this->alert->batteryPack->pack_number,
                'storage_unit' => [
                    'id' => $this->alert->batteryPack->storageUnit->id,
                    'unit_id' => $this->alert->batteryPack->storageUnit->unit_id,
                    'container' => [
                        'id' => $this->alert->batteryPack->storageUnit->container->id,
                        'name' => $this->alert->batteryPack->storageUnit->container->name,
                        'container_id' => $this->alert->batteryPack->storageUnit->container->container_id,
                    ]
                ]
            ]
        ];
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return 'fire.suppression.activated';
    }
}

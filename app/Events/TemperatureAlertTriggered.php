<?php
// ABOUTME: 溫度告警觸發事件，用於即時廣播告警資訊到前端儀表板
// ABOUTME: 提供告警詳細資訊包含溫度、電池包位置、告警等級等

namespace App\Events;

use App\Models\Alert;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TemperatureAlertTriggered implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public Alert $alert;

    /**
     * Create a new event instance.
     */
    public function __construct(Alert $alert)
    {
        $this->alert = $alert;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel('alerts'),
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
            'alert_id' => $this->alert->id,
            'level' => $this->alert->level,
            'temperature' => $this->alert->temperature,
            'threshold' => $this->alert->threshold,
            'message' => $this->alert->message,
            'triggered_at' => $this->alert->triggered_at->toISOString(),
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
        return 'temperature.alert.triggered';
    }
}

<?php
// ABOUTME: 感測器數據更新廣播事件，通知前端儀表板最新溫度數據
// ABOUTME: 透過 WebSocket 廣播容器感測器處理結果

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SensorDataUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public readonly array $data) {}

    public function broadcastOn(): array
    {
        return [
            new Channel('sensor-data'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'sensor.data.updated';
    }

    public function broadcastWith(): array
    {
        return $this->data;
    }
}

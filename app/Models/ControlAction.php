<?php
// ABOUTME: 控制動作模型，記錄滅火系統和電磁閥控制指令
// ABOUTME: 支援自動和手動觸發，追蹤執行狀態和結果

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ControlAction extends Model
{
    use HasFactory;

    protected $fillable = [
        'alert_id',
        'battery_pack_id',
        'action_type',
        'trigger_type',
        'status',
        'command_sent',
        'response_received',
        'executed_at'
    ];

    protected $casts = [
        'command_sent' => 'array',
        'response_received' => 'array',
        'executed_at' => 'datetime'
    ];

    /**
     * 觸發這個動作的告警
     */
    public function alert(): BelongsTo
    {
        return $this->belongsTo(Alert::class);
    }

    /**
     * 目標電池包
     */
    public function batteryPack(): BelongsTo
    {
        return $this->belongsTo(BatteryPack::class);
    }

    /**
     * 檢查是否為自動觸發
     */
    public function isAutomatic(): bool
    {
        return $this->trigger_type === 'automatic';
    }

    /**
     * 檢查是否為手動觸發
     */
    public function isManual(): bool
    {
        return $this->trigger_type === 'manual';
    }

    /**
     * 檢查是否已執行
     */
    public function isExecuted(): bool
    {
        return $this->status === 'executed';
    }

    /**
     * 檢查是否執行失敗
     */
    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    /**
     * 檢查是否為開閥動作
     */
    public function isValveOpen(): bool
    {
        return $this->action_type === 'valve_open';
    }

    /**
     * 獲取執行耗時(毫秒)
     */
    public function getExecutionTimeAttribute(): ?int
    {
        if (!$this->executed_at) {
            return null;
        }
        return $this->created_at->diffInMilliseconds($this->executed_at);
    }
}

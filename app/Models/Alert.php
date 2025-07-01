<?php
// ABOUTME: 告警模型，管理溫度告警的生命週期和狀態追蹤
// ABOUTME: 支援分級告警、確認和解決機制

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Alert extends Model
{
    use HasFactory;

    protected $fillable = [
        'battery_pack_id',
        'level',
        'temperature',
        'threshold',
        'message',
        'triggered_at',
        'acknowledged_at',
        'resolved_at',
        'status'
    ];

    protected $casts = [
        'temperature' => 'decimal:2',
        'threshold' => 'decimal:2',
        'triggered_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'resolved_at' => 'datetime'
    ];

    /**
     * 所屬的電池包
     */
    public function batteryPack(): BelongsTo
    {
        return $this->belongsTo(BatteryPack::class);
    }

    /**
     * 這個告警觸發的控制動作
     */
    public function controlActions(): HasMany
    {
        return $this->hasMany(ControlAction::class);
    }

    /**
     * 檢查是否為嚴重告警
     */
    public function isCritical(): bool
    {
        return $this->level === 'critical';
    }

    /**
     * 檢查是否為活動狀態
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * 檢查是否已被確認
     */
    public function isAcknowledged(): bool
    {
        return in_array($this->status, ['acknowledged', 'resolved']);
    }

    /**
     * 檢查是否已解決
     */
    public function isResolved(): bool
    {
        return $this->status === 'resolved';
    }

    /**
     * 獲取告警持續時間
     */
    public function getDurationAttribute(): ?int
    {
        if (!$this->resolved_at) {
            return null;
        }
        return $this->triggered_at->diffInMinutes($this->resolved_at);
    }
}

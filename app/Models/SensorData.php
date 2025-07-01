<?php
// ABOUTME: 感測器數據模型，儲存溫度讀數和數據品質評估
// ABOUTME: 時間序列數據，支援歷史查詢和即時監控

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Carbon\Carbon;

class SensorData extends Model
{
    use HasFactory;

    protected $fillable = [
        'battery_pack_id',
        'temperature',
        'quality',
        'measured_at'
    ];

    protected $casts = [
        'temperature' => 'decimal:2',
        'measured_at' => 'datetime'
    ];

    /**
     * 所屬的電池包
     */
    public function batteryPack(): BelongsTo
    {
        return $this->belongsTo(BatteryPack::class);
    }

    /**
     * 檢查溫度是否達到警告闾值
     */
    public function isWarningTemperature(): bool
    {
        return $this->temperature >= config('services.alert_thresholds.warning', 160.0);
    }

    /**
     * 檢查溫度是否達到嚴重闾值
     */
    public function isCriticalTemperature(): bool
    {
        return $this->temperature >= config('services.alert_thresholds.critical', 240.0);
    }

    /**
     * 檢查數據品質是否良好
     */
    public function isGoodQuality(): bool
    {
        return $this->quality === 'good';
    }

    /**
     * 獲取溫度狀態等級
     */
    public function getTemperatureStatus(): string
    {
        if ($this->isCriticalTemperature()) {
            return 'critical';
        } elseif ($this->isWarningTemperature()) {
            return 'warning';
        }
        return 'normal';
    }
}

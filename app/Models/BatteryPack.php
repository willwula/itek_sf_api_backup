<?php
// ABOUTME: 電池包模型，個別電池包的溫度監控和電磁閥控制
// ABOUTME: 連結儲能櫃、感測器數據和告警記錄

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class BatteryPack extends Model
{
    use HasFactory;

    protected $fillable = [
        'storage_unit_id',
        'pack_number',
        'temperature_register',
        'valve_coil',
        'is_active'
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'pack_number' => 'integer',
        'temperature_register' => 'integer',
        'valve_coil' => 'integer'
    ];

    /**
     * 所屬的儲能櫃
     */
    public function storageUnit(): BelongsTo
    {
        return $this->belongsTo(StorageUnit::class);
    }

    /**
     * 此電池包的感測器數據
     */
    public function sensorData(): HasMany
    {
        return $this->hasMany(SensorData::class);
    }

    /**
     * 此電池包的告警記錄
     */
    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }

    /**
     * 此電池包的控制動作記錄
     */
    public function controlActions(): HasMany
    {
        return $this->hasMany(ControlAction::class);
    }

    /**
     * 獲取最新的感測器數據
     */
    public function latestSensorData(): ?SensorData
    {
        return $this->sensorData()->latest('measured_at')->first();
    }

    /**
     * 獲取活動告警
     */
    public function activeAlerts(): HasMany
    {
        return $this->alerts()->where('status', 'active');
    }

    /**
     * 檢查是否有嚴重告警
     */
    public function hasCriticalAlert(): bool
    {
        return $this->activeAlerts()->where('level', 'critical')->exists();
    }
}

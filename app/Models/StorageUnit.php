<?php
// ABOUTME: 儲能櫃模型，管理PLC連線和電池包組織
// ABOUTME: 連結容器和電池包，包含PLC通訊配置

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class StorageUnit extends Model
{
    use HasFactory;

    protected $fillable = [
        'container_id',
        'unit_id',
        'plc_id',
        'plc_host',
        'plc_port',
        'is_active'
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'plc_port' => 'integer'
    ];

    /**
     * 所屬的容器
     */
    public function container(): BelongsTo
    {
        return $this->belongsTo(Container::class);
    }

    /**
     * 此儲能櫃下的所有電池包
     */
    public function batteryPacks(): HasMany
    {
        return $this->hasMany(BatteryPack::class);
    }

    /**
     * 此儲能櫃的活動電池包
     */
    public function activeBatteryPacks(): HasMany
    {
        return $this->batteryPacks()->where('is_active', true);
    }

    /**
     * 檢查PLC連線狀態
     */
    public function isOnline(): bool
    {
        return $this->is_active;
    }
}

<?php
// ABOUTME: 儲能貨櫃模型，管理整個消防監控系統的容器層級
// ABOUTME: 與儲能櫃(StorageUnit)建立一對多關聯關係

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Container extends Model
{
    use HasFactory;

    protected $fillable = [
        'container_id',
        'name',
        'location',
        'metadata'
    ];

    protected $casts = [
        'metadata' => 'array'
    ];

    /**
     * 獲取此容器下的所有儲能櫃
     */
    public function storageUnits(): HasMany
    {
        return $this->hasMany(StorageUnit::class);
    }

    /**
     * 獲取此容器下的所有電池包
     */
    public function batteryPacks(): HasManyThrough
    {
        return $this->hasManyThrough(BatteryPack::class, StorageUnit::class);
    }

    /**
     * 獲取此容器的活動儲能櫃
     */
    public function activeStorageUnits(): HasMany
    {
        return $this->storageUnits()->where('is_active', true);
    }
}

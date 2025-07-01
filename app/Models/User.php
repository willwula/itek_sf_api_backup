<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasApiTokens;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_active',
        'last_login_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * 檢查用戶是否為管理員
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * 檢查用戶是否為操作員
     */
    public function isOperator(): bool
    {
        return $this->role === 'operator';
    }

    /**
     * 檢查用戶是否為監控員
     */
    public function isMonitor(): bool
    {
        return $this->role === 'monitor';
    }

    /**
     * 檢查用戶是否有特定權限
     */
    public function hasPermission(string $permission): bool
    {
        $permissions = [
            'admin' => [
                'dashboard.view', 'monitoring.view', 'alerts.view', 'alerts.acknowledge', 
                'alerts.resolve', 'reports.view', 'reports.export', 'settings.view', 
                'settings.update', 'users.manage', 'system.control', 'fire_suppression.manual'
            ],
            'operator' => [
                'dashboard.view', 'monitoring.view', 'alerts.view', 'alerts.acknowledge',
                'alerts.resolve', 'reports.view', 'fire_suppression.manual'
            ],
            'monitor' => [
                'dashboard.view', 'monitoring.view', 'alerts.view', 'reports.view'
            ]
        ];

        $userPermissions = $permissions[$this->role] ?? [];
        return in_array($permission, $userPermissions);
    }
}

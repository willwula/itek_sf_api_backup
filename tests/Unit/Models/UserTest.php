<?php
// ABOUTME: User 模型測試，驗證使用者角色權限、狀態管理和業務邏輯方法
// ABOUTME: 測試涵蓋角色檢查、權限驗證、資料轉換和模型方法

namespace Tests\Unit\Models;

use Tests\TestCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

class UserTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_be_created_with_factory(): void
    {
        $user = User::factory()->create();
        
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => $user->email,
        ]);
        
        $this->assertNotNull($user->name);
        $this->assertNotNull($user->email);
        $this->assertContains($user->role, ['admin', 'operator', 'monitor']);
        $this->assertTrue($user->is_active);
    }

    public function test_user_fillable_attributes(): void
    {
        $userData = [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
            'role' => 'admin',
            'is_active' => true,
            'last_login_at' => now(),
        ];
        
        $user = User::create($userData);
        
        $this->assertEquals('Test User', $user->name);
        $this->assertEquals('test@example.com', $user->email);
        $this->assertEquals('admin', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertNotNull($user->last_login_at);
    }

    public function test_user_hidden_attributes(): void
    {
        $user = User::factory()->create(['password' => Hash::make('secret')]);
        
        $userArray = $user->toArray();
        
        $this->assertArrayNotHasKey('password', $userArray);
        $this->assertArrayNotHasKey('remember_token', $userArray);
    }

    public function test_user_casts(): void
    {
        $user = User::factory()->create([
            'is_active' => 1,
            'last_login_at' => '2025-07-03 12:00:00',
        ]);
        
        $this->assertIsBool($user->is_active);
        $this->assertInstanceOf(\Carbon\Carbon::class, $user->last_login_at);
    }

    public function test_is_admin_method(): void
    {
        $admin = User::factory()->admin()->create();
        $operator = User::factory()->operator()->create();
        $monitor = User::factory()->monitor()->create();
        
        $this->assertTrue($admin->isAdmin());
        $this->assertFalse($operator->isAdmin());
        $this->assertFalse($monitor->isAdmin());
    }

    public function test_is_operator_method(): void
    {
        $admin = User::factory()->admin()->create();
        $operator = User::factory()->operator()->create();
        $monitor = User::factory()->monitor()->create();
        
        $this->assertFalse($admin->isOperator());
        $this->assertTrue($operator->isOperator());
        $this->assertFalse($monitor->isOperator());
    }

    public function test_is_monitor_method(): void
    {
        $admin = User::factory()->admin()->create();
        $operator = User::factory()->operator()->create();
        $monitor = User::factory()->monitor()->create();
        
        $this->assertFalse($admin->isMonitor());
        $this->assertFalse($operator->isMonitor());
        $this->assertTrue($monitor->isMonitor());
    }

    public function test_admin_has_all_permissions(): void
    {
        $admin = User::factory()->admin()->create();
        
        $adminPermissions = [
            'dashboard.view', 'monitoring.view', 'alerts.view', 'alerts.acknowledge',
            'alerts.resolve', 'reports.view', 'reports.export', 'settings.view',
            'settings.update', 'users.manage', 'system.control', 'fire_suppression.manual'
        ];
        
        foreach ($adminPermissions as $permission) {
            $this->assertTrue($admin->hasPermission($permission), "Admin should have {$permission} permission");
        }
    }

    public function test_operator_has_correct_permissions(): void
    {
        $operator = User::factory()->operator()->create();
        
        // Permissions operator should have
        $allowedPermissions = [
            'dashboard.view', 'monitoring.view', 'alerts.view', 'alerts.acknowledge',
            'alerts.resolve', 'reports.view', 'fire_suppression.manual'
        ];
        
        foreach ($allowedPermissions as $permission) {
            $this->assertTrue($operator->hasPermission($permission), "Operator should have {$permission} permission");
        }
        
        // Permissions operator should NOT have
        $deniedPermissions = [
            'reports.export', 'settings.view', 'settings.update', 'users.manage', 'system.control'
        ];
        
        foreach ($deniedPermissions as $permission) {
            $this->assertFalse($operator->hasPermission($permission), "Operator should NOT have {$permission} permission");
        }
    }

    public function test_monitor_has_limited_permissions(): void
    {
        $monitor = User::factory()->monitor()->create();
        
        // Permissions monitor should have
        $allowedPermissions = [
            'dashboard.view', 'monitoring.view', 'alerts.view', 'reports.view'
        ];
        
        foreach ($allowedPermissions as $permission) {
            $this->assertTrue($monitor->hasPermission($permission), "Monitor should have {$permission} permission");
        }
        
        // Permissions monitor should NOT have
        $deniedPermissions = [
            'alerts.acknowledge', 'alerts.resolve', 'reports.export', 'settings.view',
            'settings.update', 'users.manage', 'system.control', 'fire_suppression.manual'
        ];
        
        foreach ($deniedPermissions as $permission) {
            $this->assertFalse($monitor->hasPermission($permission), "Monitor should NOT have {$permission} permission");
        }
    }

    public function test_user_with_invalid_role_has_no_permissions(): void
    {
        $user = User::factory()->create(['role' => 'invalid_role']);
        
        $this->assertFalse($user->hasPermission('dashboard.view'));
        $this->assertFalse($user->hasPermission('users.manage'));
        $this->assertFalse($user->hasPermission('fire_suppression.manual'));
    }

    public function test_user_permission_check_with_nonexistent_permission(): void
    {
        $admin = User::factory()->admin()->create();
        
        $this->assertFalse($admin->hasPermission('nonexistent.permission'));
        $this->assertFalse($admin->hasPermission(''));
    }

    public function test_inactive_user_status(): void
    {
        $activeUser = User::factory()->create(['is_active' => true]);
        $inactiveUser = User::factory()->inactive()->create();
        
        $this->assertTrue($activeUser->is_active);
        $this->assertFalse($inactiveUser->is_active);
    }

    public function test_user_login_timestamp_handling(): void
    {
        $user = User::factory()->create(['last_login_at' => null]);
        
        $this->assertNull($user->last_login_at);
        
        $loginTime = now();
        $user->update(['last_login_at' => $loginTime]);
        
        $this->assertNotNull($user->last_login_at);
        $this->assertEquals($loginTime->format('Y-m-d H:i:s'), $user->last_login_at->format('Y-m-d H:i:s'));
    }

    public function test_password_is_properly_hashed(): void
    {
        $plainPassword = 'plain_password_123';
        $user = User::factory()->create(['password' => Hash::make($plainPassword)]);
        
        // Password should be hashed, not plain text
        $this->assertNotEquals($plainPassword, $user->getAuthPassword());
        $this->assertTrue(Hash::check($plainPassword, $user->getAuthPassword()));
    }

    public function test_user_roles_are_case_sensitive(): void
    {
        $user = User::factory()->create(['role' => 'ADMIN']); // Uppercase
        
        $this->assertFalse($user->isAdmin()); // Should be false because role is case-sensitive
        $this->assertFalse($user->hasPermission('users.manage'));
    }

    public function test_user_can_have_email_verified(): void
    {
        $verifiedUser = User::factory()->create(['email_verified_at' => now()]);
        $unverifiedUser = User::factory()->unverified()->create();
        
        $this->assertNotNull($verifiedUser->email_verified_at);
        $this->assertNull($unverifiedUser->email_verified_at);
    }

    public function test_user_model_uses_correct_table(): void
    {
        $user = new User();
        
        $this->assertEquals('users', $user->getTable());
    }

    public function test_user_has_timestamps(): void
    {
        $user = User::factory()->create();
        
        $this->assertNotNull($user->created_at);
        $this->assertNotNull($user->updated_at);
        $this->assertInstanceOf(\Carbon\Carbon::class, $user->created_at);
        $this->assertInstanceOf(\Carbon\Carbon::class, $user->updated_at);
    }

    public function test_user_role_permissions_are_consistent(): void
    {
        // Test that permission hierarchy is logical
        $admin = User::factory()->admin()->create();
        $operator = User::factory()->operator()->create();
        $monitor = User::factory()->monitor()->create();
        
        // All roles should have basic viewing permissions
        $basicPermissions = ['dashboard.view', 'monitoring.view', 'alerts.view', 'reports.view'];
        
        foreach ($basicPermissions as $permission) {
            $this->assertTrue($admin->hasPermission($permission));
            $this->assertTrue($operator->hasPermission($permission));
            $this->assertTrue($monitor->hasPermission($permission));
        }
        
        // Only admin and operator should have action permissions
        $actionPermissions = ['alerts.acknowledge', 'alerts.resolve'];
        
        foreach ($actionPermissions as $permission) {
            $this->assertTrue($admin->hasPermission($permission));
            $this->assertTrue($operator->hasPermission($permission));
            $this->assertFalse($monitor->hasPermission($permission));
        }
        
        // Only admin should have management permissions
        $managementPermissions = ['users.manage', 'settings.update', 'system.control'];
        
        foreach ($managementPermissions as $permission) {
            $this->assertTrue($admin->hasPermission($permission));
            $this->assertFalse($operator->hasPermission($permission));
            $this->assertFalse($monitor->hasPermission($permission));
        }
    }

    public function test_user_email_is_unique(): void
    {
        $email = 'unique@example.com';
        
        User::factory()->create(['email' => $email]);
        
        $this->expectException(\Illuminate\Database\QueryException::class);
        User::factory()->create(['email' => $email]); // Should throw exception
    }

    public function test_user_role_validation(): void
    {
        $validRoles = ['admin', 'operator', 'monitor'];
        
        foreach ($validRoles as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->assertEquals($role, $user->role);
        }
    }
}
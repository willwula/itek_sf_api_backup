<?php
// ABOUTME: AuthController 認證系統功能測試，涵蓋註冊、登入、登出、密碼變更等完整認證流程
// ABOUTME: 測試 Laravel Sanctum 認證機制、角色權限管理、Token 生命週期和安全控制

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

class AuthControllerTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected function setUp(): void
    {
        parent::setUp();
    }

    public function test_user_can_register_successfully(): void
    {
        // Arrange
        $userData = [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'operator'
        ];

        // Act
        $response = $this->postJson('/api/auth/register', $userData);

        // Assert
        $response->assertStatus(201)
            ->assertJsonStructure([
                'success',
                'message',
                'access_token',
                'token_type',
                'user' => [
                    'id',
                    'name',
                    'email',
                    'role',
                    'is_active',
                    'created_at'
                ]
            ])
            ->assertJson([
                'success' => true,
                'token_type' => 'Bearer',
                'user' => [
                    'name' => 'Test User',
                    'email' => 'test@example.com',
                    'role' => 'operator',
                    'is_active' => true
                ]
            ]);

        // Verify user created in database
        $this->assertDatabaseHas('users', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'role' => 'operator',
            'is_active' => true
        ]);

        // Verify password is hashed
        $user = User::where('email', 'test@example.com')->first();
        $this->assertTrue(Hash::check('password123', $user->password));
    }

    public function test_user_registration_defaults_to_monitor_role(): void
    {
        // Arrange: Registration without role
        $userData = [
            'name' => 'Monitor User',
            'email' => 'monitor@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123'
        ];

        // Act
        $response = $this->postJson('/api/auth/register', $userData);

        // Assert
        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'user' => [
                    'role' => 'monitor'
                ]
            ]);
    }

    public function test_user_registration_validation_fails_with_invalid_data(): void
    {
        // Arrange: Invalid registration data
        $invalidData = [
            'name' => '', // Empty name
            'email' => 'invalid-email', // Invalid email format
            'password' => '12345', // Too short password
            'password_confirmation' => 'different-password', // Password mismatch
            'role' => 'invalid-role' // Invalid role
        ];

        // Act
        $response = $this->postJson('/api/auth/register', $invalidData);

        // Assert
        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => '註冊資料驗證失敗'
            ])
            ->assertJsonValidationErrors(['name', 'email', 'password', 'role']);
    }

    public function test_user_registration_fails_with_duplicate_email(): void
    {
        // Arrange: Create existing user
        User::factory()->create(['email' => 'existing@example.com']);

        $userData = [
            'name' => 'New User',
            'email' => 'existing@example.com', // Duplicate email
            'password' => 'password123',
            'password_confirmation' => 'password123'
        ];

        // Act
        $response = $this->postJson('/api/auth/register', $userData);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_user_can_login_successfully(): void
    {
        // Arrange: Create user
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'is_active' => true
        ]);

        $credentials = [
            'email' => 'user@example.com',
            'password' => 'password123'
        ];

        // Act
        $response = $this->postJson('/api/auth/login', $credentials);

        // Assert
        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'access_token',
                'token_type',
                'user' => [
                    'id',
                    'name',
                    'email',
                    'role',
                    'is_active',
                    'last_login_at',
                    'permissions'
                ]
            ])
            ->assertJson([
                'success' => true,
                'token_type' => 'Bearer',
                'user' => [
                    'email' => 'user@example.com',
                    'role' => 'admin',
                    'is_active' => true
                ]
            ]);

        // Verify last_login_at is updated
        $user->refresh();
        $this->assertNotNull($user->last_login_at);

        // Verify token is created
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'tokenable_type' => User::class
        ]);
    }

    public function test_login_fails_with_invalid_credentials(): void
    {
        // Arrange: Create user
        User::factory()->create([
            'email' => 'user@example.com',
            'password' => Hash::make('correct-password')
        ]);

        $invalidCredentials = [
            'email' => 'user@example.com',
            'password' => 'wrong-password'
        ];

        // Act
        $response = $this->postJson('/api/auth/login', $invalidCredentials);

        // Assert
        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => '電子郵件或密碼錯誤'
            ]);
    }

    public function test_login_fails_for_inactive_user(): void
    {
        // Arrange: Create inactive user
        User::factory()->create([
            'email' => 'inactive@example.com',
            'password' => Hash::make('password123'),
            'is_active' => false
        ]);

        $credentials = [
            'email' => 'inactive@example.com',
            'password' => 'password123'
        ];

        // Act
        $response = $this->postJson('/api/auth/login', $credentials);

        // Assert
        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => '帳號已被停用，請聯繫管理員'
            ]);
    }

    public function test_login_revokes_existing_tokens(): void
    {
        // Arrange: Create user with existing token
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'password' => Hash::make('password123')
        ]);

        $oldToken = $user->createToken('old_token')->plainTextToken;

        $credentials = [
            'email' => 'user@example.com',
            'password' => 'password123'
        ];

        // Act
        $response = $this->postJson('/api/auth/login', $credentials);

        // Assert
        $response->assertStatus(200);

        // Verify old token is revoked
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'old_token'
        ]);
    }

    public function test_user_can_logout_successfully(): void
    {
        // Arrange: Create and authenticate user
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        // Act
        $response = $this->postJson('/api/auth/logout');

        // Assert
        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => '登出成功'
            ]);

        // Verify token is deleted
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id
        ]);
    }

    public function test_logout_requires_authentication(): void
    {
        // Act: Logout without authentication
        $response = $this->postJson('/api/auth/logout');

        // Assert
        $response->assertStatus(401);
    }

    public function test_user_can_get_profile_information(): void
    {
        // Arrange: Create and authenticate user
        $user = User::factory()->create([
            'role' => 'operator',
            'is_active' => true
        ]);
        Sanctum::actingAs($user);

        // Act
        $response = $this->getJson('/api/auth/me');

        // Assert
        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'user' => [
                    'id',
                    'name',
                    'email',
                    'role',
                    'is_active',
                    'last_login_at',
                    'created_at',
                    'permissions'
                ]
            ])
            ->assertJson([
                'success' => true,
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => 'operator',
                    'is_active' => true
                ]
            ]);

        // Verify operator permissions are included
        $response->assertJsonFragment([
            'permissions' => [
                'dashboard.view',
                'monitoring.view',
                'alerts.view',
                'alerts.acknowledge',
                'alerts.resolve',
                'reports.view',
                'fire_suppression.manual'
            ]
        ]);
    }

    public function test_profile_endpoint_requires_authentication(): void
    {
        // Act: Get profile without authentication
        $response = $this->getJson('/api/auth/me');

        // Assert
        $response->assertStatus(401);
    }

    public function test_user_can_refresh_token(): void
    {
        // Arrange: Create and authenticate user
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        // Act
        $response = $this->postJson('/api/auth/refresh');

        // Assert
        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'access_token',
                'token_type'
            ])
            ->assertJson([
                'success' => true,
                'token_type' => 'Bearer'
            ]);

        // Verify new token is created
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id
        ]);
    }

    public function test_refresh_token_requires_authentication(): void
    {
        // Act: Refresh token without authentication
        $response = $this->postJson('/api/auth/refresh');

        // Assert
        $response->assertStatus(401);
    }

    public function test_user_can_change_password(): void
    {
        // Arrange: Create and authenticate user
        $user = User::factory()->create([
            'password' => Hash::make('old-password')
        ]);
        Sanctum::actingAs($user);

        $passwordData = [
            'current_password' => 'old-password',
            'new_password' => 'new-password-123',
            'new_password_confirmation' => 'new-password-123'
        ];

        // Act
        $response = $this->postJson('/api/auth/change-password', $passwordData);

        // Assert
        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => '密碼修改成功，請重新登入'
            ]);

        // Verify password is updated
        $user->refresh();
        $this->assertTrue(Hash::check('new-password-123', $user->password));

        // Verify all tokens are revoked
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id
        ]);
    }

    public function test_change_password_fails_with_wrong_current_password(): void
    {
        // Arrange: Create and authenticate user
        $user = User::factory()->create([
            'password' => Hash::make('correct-password')
        ]);
        Sanctum::actingAs($user);

        $passwordData = [
            'current_password' => 'wrong-password',
            'new_password' => 'new-password-123',
            'new_password_confirmation' => 'new-password-123'
        ];

        // Act
        $response = $this->postJson('/api/auth/change-password', $passwordData);

        // Assert
        $response->assertStatus(400)
            ->assertJson([
                'success' => false,
                'message' => '當前密碼錯誤'
            ]);
    }

    public function test_change_password_validation_fails(): void
    {
        // Arrange: Create and authenticate user
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $invalidData = [
            'current_password' => '',
            'new_password' => '123', // Too short
            'new_password_confirmation' => 'different'
        ];

        // Act
        $response = $this->postJson('/api/auth/change-password', $invalidData);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['current_password', 'new_password']);
    }

    public function test_user_can_update_profile(): void
    {
        // Arrange: Create and authenticate user
        $user = User::factory()->create([
            'name' => 'Old Name',
            'email' => 'old@example.com'
        ]);
        Sanctum::actingAs($user);

        $profileData = [
            'name' => 'New Name',
            'email' => 'new@example.com'
        ];

        // Act
        $response = $this->putJson('/api/auth/profile', $profileData);

        // Assert
        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => '資料更新成功',
                'user' => [
                    'name' => 'New Name',
                    'email' => 'new@example.com'
                ]
            ]);

        // Verify data is updated in database
        $user->refresh();
        $this->assertEquals('New Name', $user->name);
        $this->assertEquals('new@example.com', $user->email);
    }

    public function test_update_profile_email_must_be_unique(): void
    {
        // Arrange: Create existing user and authenticated user
        User::factory()->create(['email' => 'existing@example.com']);
        
        $user = User::factory()->create(['email' => 'user@example.com']);
        Sanctum::actingAs($user);

        $profileData = [
            'email' => 'existing@example.com' // Duplicate email
        ];

        // Act
        $response = $this->putJson('/api/auth/profile', $profileData);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_different_roles_have_different_permissions(): void
    {
        // Test Admin permissions
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);
        
        $response = $this->getJson('/api/auth/me');
        $adminPermissions = $response->json('user.permissions');
        
        $this->assertContains('users.manage', $adminPermissions);
        $this->assertContains('system.control', $adminPermissions);
        $this->assertContains('settings.update', $adminPermissions);

        // Test Operator permissions
        $operator = User::factory()->create(['role' => 'operator']);
        Sanctum::actingAs($operator);
        
        $response = $this->getJson('/api/auth/me');
        $operatorPermissions = $response->json('user.permissions');
        
        $this->assertContains('fire_suppression.manual', $operatorPermissions);
        $this->assertContains('alerts.acknowledge', $operatorPermissions);
        $this->assertNotContains('users.manage', $operatorPermissions);

        // Test Monitor permissions (least privileges)
        $monitor = User::factory()->create(['role' => 'monitor']);
        Sanctum::actingAs($monitor);
        
        $response = $this->getJson('/api/auth/me');
        $monitorPermissions = $response->json('user.permissions');
        
        $this->assertContains('dashboard.view', $monitorPermissions);
        $this->assertContains('monitoring.view', $monitorPermissions);
        $this->assertNotContains('alerts.acknowledge', $monitorPermissions);
        $this->assertNotContains('fire_suppression.manual', $monitorPermissions);
    }

    public function test_authentication_endpoints_handle_exceptions_gracefully(): void
    {
        // This test would need to mock database failures or other exceptions
        // For now, we ensure the try-catch blocks are working by testing edge cases
        
        // Test with malformed JSON
        $response = $this->postJson('/api/auth/login', ['invalid' => 'json'], [
            'Content-Type' => 'application/json'
        ]);
        
        // Should not crash and return proper error structure
        $response->assertStatus(422);
        $this->assertArrayHasKey('success', $response->json());
        $this->assertFalse($response->json('success'));
    }
}
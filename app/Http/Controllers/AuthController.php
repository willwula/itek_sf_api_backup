<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * 用戶註冊
     */
    public function register(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'email' => 'required|string|email|max:255|unique:users',
                'password' => 'required|string|min:6|confirmed',
                'role' => 'sometimes|string|in:admin,operator,monitor'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => '註冊資料驗證失敗',
                    'errors' => $validator->errors()
                ], 422);
            }

            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
                'role' => $request->role ?? 'monitor', // 預設為監控員角色
                'is_active' => true
            ]);

            $token = $user->createToken('auth_token')->plainTextToken;

            return response()->json([
                'success' => true,
                'message' => '註冊成功',
                'access_token' => $token,
                'token_type' => 'Bearer',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'is_active' => $user->is_active,
                    'created_at' => $user->created_at
                ]
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '註冊失敗，請稍後再試',
                'error' => config('app.debug') ? $e->getMessage() : null
            ], 500);
        }
    }

    /**
     * 用戶登入
     */
    public function login(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'email' => 'required|email',
                'password' => 'required|string'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => '登入資料驗證失敗',
                    'errors' => $validator->errors()
                ], 422);
            }

            $credentials = $request->only('email', 'password');

            if (!Auth::attempt($credentials)) {
                return response()->json([
                    'success' => false,
                    'message' => '電子郵件或密碼錯誤'
                ], 401);
            }

            $user = Auth::user();

            // 檢查用戶是否啟用
            if (!$user->is_active) {
                return response()->json([
                    'success' => false,
                    'message' => '帳號已被停用，請聯繫管理員'
                ], 403);
            }

            // 撤銷現有 token
            $user->tokens()->delete();

            // 創建新 token
            $token = $user->createToken('auth_token')->plainTextToken;

            // 更新最後登入時間
            $user->update(['last_login_at' => now()]);

            return response()->json([
                'success' => true,
                'message' => '登入成功',
                'access_token' => $token,
                'token_type' => 'Bearer',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'is_active' => $user->is_active,
                    'last_login_at' => $user->last_login_at,
                    'permissions' => $this->getUserPermissions($user->role)
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '登入失敗，請稍後再試',
                'error' => config('app.debug') ? $e->getMessage() : null
            ], 500);
        }
    }

    /**
     * 登出
     */
    public function logout(Request $request): JsonResponse
    {
        try {
            // 撤銷當前 token
            $request->user()->currentAccessToken()->delete();

            return response()->json([
                'success' => true,
                'message' => '登出成功'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '登出失敗',
                'error' => config('app.debug') ? $e->getMessage() : null
            ], 500);
        }
    }

    /**
     * 獲取當前用戶資訊
     */
    public function me(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            return response()->json([
                'success' => true,
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'is_active' => $user->is_active,
                    'last_login_at' => $user->last_login_at,
                    'created_at' => $user->created_at,
                    'permissions' => $this->getUserPermissions($user->role)
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '獲取用戶資訊失敗',
                'error' => config('app.debug') ? $e->getMessage() : null
            ], 500);
        }
    }

    /**
     * 刷新 token
     */
    public function refresh(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            // 撤銷舊 token
            $request->user()->currentAccessToken()->delete();
            
            // 創建新 token
            $token = $user->createToken('auth_token')->plainTextToken;

            return response()->json([
                'success' => true,
                'message' => 'Token 刷新成功',
                'access_token' => $token,
                'token_type' => 'Bearer'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Token 刷新失敗',
                'error' => config('app.debug') ? $e->getMessage() : null
            ], 500);
        }
    }

    /**
     * 修改密碼
     */
    public function changePassword(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'current_password' => 'required|string',
                'new_password' => 'required|string|min:6|confirmed'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => '密碼驗證失敗',
                    'errors' => $validator->errors()
                ], 422);
            }

            $user = $request->user();

            // 檢查當前密碼
            if (!Hash::check($request->current_password, $user->password)) {
                return response()->json([
                    'success' => false,
                    'message' => '當前密碼錯誤'
                ], 400);
            }

            // 更新密碼
            $user->update([
                'password' => Hash::make($request->new_password)
            ]);

            // 撤銷所有 token，強制重新登入
            $user->tokens()->delete();

            return response()->json([
                'success' => true,
                'message' => '密碼修改成功，請重新登入'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '密碼修改失敗',
                'error' => config('app.debug') ? $e->getMessage() : null
            ], 500);
        }
    }

    /**
     * 更新用戶資料
     */
    public function updateProfile(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            $validator = Validator::make($request->all(), [
                'name' => 'sometimes|string|max:255',
                'email' => 'sometimes|email|max:255|unique:users,email,' . $user->id
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => '資料驗證失敗',
                    'errors' => $validator->errors()
                ], 422);
            }

            $user->update($request->only(['name', 'email']));

            return response()->json([
                'success' => true,
                'message' => '資料更新成功',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'is_active' => $user->is_active
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => '資料更新失敗',
                'error' => config('app.debug') ? $e->getMessage() : null
            ], 500);
        }
    }

    /**
     * 根據角色獲取權限列表
     */
    private function getUserPermissions(string $role): array
    {
        $permissions = [
            'admin' => [
                'dashboard.view',
                'monitoring.view',
                'alerts.view',
                'alerts.acknowledge',
                'alerts.resolve',
                'reports.view',
                'reports.export',
                'settings.view',
                'settings.update',
                'users.manage',
                'system.control',
                'fire_suppression.manual'
            ],
            'operator' => [
                'dashboard.view',
                'monitoring.view',
                'alerts.view',
                'alerts.acknowledge',
                'alerts.resolve',
                'reports.view',
                'fire_suppression.manual'
            ],
            'monitor' => [
                'dashboard.view',
                'monitoring.view',
                'alerts.view',
                'reports.view'
            ]
        ];

        return $permissions[$role] ?? [];
    }
}
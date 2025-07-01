<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DataReportController;
use App\Http\Controllers\AuthController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

/*
|--------------------------------------------------------------------------
| Authentication Routes (無需認證)
|--------------------------------------------------------------------------
*/
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    
    // 需要認證的路由
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/refresh', [AuthController::class, 'refresh']);
        Route::post('/change-password', [AuthController::class, 'changePassword']);
        Route::put('/profile', [AuthController::class, 'updateProfile']);
    });
});

/*
|--------------------------------------------------------------------------
| Protected API Routes (需要認證)
|--------------------------------------------------------------------------
*/
Route::middleware('auth:sanctum')->group(function () {
    // 用戶資訊
    Route::get('/user', function (Request $request) {
        return $request->user();
    });
    
    // 儀表板相關 API
    Route::prefix('dashboard')->group(function () {
        Route::get('/overview', function () {
            return response()->json([
                'success' => true,
                'data' => [
                    'total_containers' => 1,
                    'total_storage_units' => 10,
                    'total_battery_packs' => 220,
                    'active_alerts' => 0,
                    'system_status' => 'normal',
                    'last_update' => now()->toISOString()
                ]
            ]);
        });
    });
    
    // 感測器數據相關 API (需要認證的查詢)
    Route::prefix('sensor-data')->group(function () {
        Route::get('/current', function () {
            return response()->json([
                'success' => true,
                'data' => [
                    'container_id' => 'CONTAINER_001',
                    'timestamp' => now()->toISOString(),
                    'storage_units' => []
                ]
            ]);
        });
        
        Route::get('/history', function (Request $request) {
            return response()->json([
                'success' => true,
                'data' => [],
                'pagination' => [
                    'current_page' => 1,
                    'total_pages' => 0,
                    'total_records' => 0
                ]
            ]);
        });
    });
    
    // 告警相關 API
    Route::prefix('alerts')->group(function () {
        Route::get('/', function () {
            return response()->json([
                'success' => true,
                'data' => []
            ]);
        });
        
        Route::post('/{id}/acknowledge', function ($id) {
            return response()->json([
                'success' => true,
                'message' => '告警已確認'
            ]);
        });
        
        Route::post('/{id}/resolve', function ($id) {
            return response()->json([
                'success' => true,
                'message' => '告警已解決'
            ]);
        });
    });
});

/*
|--------------------------------------------------------------------------
| Public API Routes (無需認證)
|--------------------------------------------------------------------------
*/

// 數據接收路由 (來自 Relay)
Route::prefix('sensor-data')->group(function () {
    Route::post('/report', [DataReportController::class, 'reportSensorData']);
    Route::post('/heartbeat', [DataReportController::class, 'heartbeat']);
    Route::get('/relay-status', [DataReportController::class, 'getRelayStatus']);
});

// 健康檢查
Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'timestamp' => now()->toISOString(),
        'service' => 'Smart Fire Safety API',
        'version' => '1.0.0'
    ]);
});
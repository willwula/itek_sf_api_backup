<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DataReportController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ContainerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SensorDataController;
use App\Http\Controllers\AlertController;

/*
|--------------------------------------------------------------------------
| Authentication Routes (無需認證)
|--------------------------------------------------------------------------
*/
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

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
| Public API Routes (無需認證)
|--------------------------------------------------------------------------
*/

// Relay 數據接收
Route::prefix('sensor-data')->group(function () {
    Route::post('/report', [DataReportController::class, 'reportSensorData']);
    Route::post('/heartbeat', [DataReportController::class, 'heartbeat']);
    Route::get('/relay-status', [DataReportController::class, 'getRelayStatus']);
});

// 健康檢查
Route::get('/health', function () {
    return response()->json([
        'status'    => 'ok',
        'timestamp' => now()->toISOString(),
        'service'   => 'Smart Fire Safety API',
        'version'   => '1.0.0',
    ]);
});

/*
|--------------------------------------------------------------------------
| Protected API Routes (需要 Sanctum 認證)
|--------------------------------------------------------------------------
*/
Route::middleware('auth:sanctum')->group(function () {

    // 儀表板
    Route::get('/dashboard/overview', [DashboardController::class, 'overview']);

    // 容器層級資料
    Route::get('/containers', [ContainerController::class, 'containers']);
    Route::get('/storage-units', [ContainerController::class, 'storageUnits']);
    Route::get('/battery-packs', [ContainerController::class, 'batteryPacks']);

    // 感測器數據（查詢用）
    Route::prefix('sensor-data')->group(function () {
        Route::get('/current', [SensorDataController::class, 'current']);
        Route::get('/history', [SensorDataController::class, 'history']);
        Route::get('/stats', [SensorDataController::class, 'stats']);
    });

    // 告警管理
    Route::prefix('alerts')->group(function () {
        Route::get('/', [AlertController::class, 'index']);
        Route::get('/stats', [AlertController::class, 'stats']);
        Route::post('/{alert}/acknowledge', [AlertController::class, 'acknowledge']);
        Route::post('/{alert}/resolve', [AlertController::class, 'resolve']);
    });
});

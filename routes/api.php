<?php

use App\Http\Controllers\Api\Admin\AdminDashboardController;
use App\Http\Controllers\Api\Admin\StoreController;
use App\Http\Controllers\Api\Admin\UserApprovalController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Store\StoreDashboardController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Admin\CategoryController;
use App\Http\Controllers\Api\Admin\ProductController;
use App\Http\Controllers\Api\Admin\MovementController;
use App\Http\Controllers\Api\Admin\WarehouseStockController;

/* ---------- Auth ---------- */
Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::middleware('auth:api')->post('logout', [AuthController::class, 'logout']);
    Route::middleware(['auth:api', 'approved'])->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('refresh', [AuthController::class, 'refresh']);
    });
});

/* ---------- Admin ---------- */
Route::middleware(['auth:api', 'approved', 'role:admin'])
    ->prefix('admin')
    ->group(function () {
        Route::get('dashboard', AdminDashboardController::class);
        Route::get('users', [UserApprovalController::class, 'index']);
        Route::post('users/{user}/approve', [UserApprovalController::class, 'approve']);
        Route::post('users/{user}/reject', [UserApprovalController::class, 'reject']);
        Route::post('users/{user}/block', [UserApprovalController::class, 'block']);
        Route::post('users/{user}/unblock', [UserApprovalController::class, 'unblock']);
        Route::apiResource('categories', CategoryController::class)->except('show');
        Route::apiResource('products', ProductController::class)->except('show');
        Route::apiResource('stores', StoreController::class)->except('show');
        Route::prefix('warehouse')->group(function () {
            Route::get('summary', [WarehouseStockController::class, 'summary']);
            Route::get('stock', [WarehouseStockController::class, 'index']);
            Route::post('receive', [WarehouseStockController::class, 'receive']);
            Route::post('adjust', [WarehouseStockController::class, 'adjust']);
        });

        Route::get('movements', [MovementController::class, 'index']);
    });

/* ---------- Store ---------- */
Route::middleware(['auth:api', 'approved', 'role:store'])
    ->prefix('store')
    ->group(function () {
        Route::get('ping', fn() => response()->json(['message' => 'Store area OK']));
        Route::get('dashboard', StoreDashboardController::class);
    });
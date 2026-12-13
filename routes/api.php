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
use App\Http\Controllers\Api\Admin\AllocationController as AdminAllocationController;
use App\Http\Controllers\Api\Store\AllocationController as StoreAllocationController;
use App\Http\Controllers\Api\Store\StockController as StoreStockController;
use App\Http\Controllers\Api\Admin\DamageReportController as AdminDamageReportController;
use App\Http\Controllers\Api\Store\DamageReportController as StoreDamageReportController;
use App\Http\Controllers\Api\Store\MovementController as StoreMovementController;
use App\Http\Controllers\Api\Store\StockOutController;
use App\Http\Controllers\Api\Admin\StockRequestController as AdminStockRequestController;
use App\Http\Controllers\Api\Store\StockRequestController as StoreStockRequestController;
use App\Http\Controllers\Api\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Api\Store\ReportController as StoreReportController;
use App\Http\Controllers\Api\Admin\AuditLogController;
use App\Http\Controllers\Api\ProfileController;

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
/* ---------- Profile (admin and store) ---------- */
Route::middleware(['auth:api', 'approved', 'audit'])->group(function () {
    Route::put('profile', [ProfileController::class, 'update']);
    Route::post('profile/password', [ProfileController::class, 'password'])->middleware('throttle:5,1');
    Route::get('profile/activity', [ProfileController::class, 'activity']);
});
/* ---------- Admin ---------- */
Route::middleware(['auth:api', 'approved', 'role:admin', 'audit'])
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
        Route::get('allocation-products', [AdminAllocationController::class, 'products']);
        Route::get('allocations', [AdminAllocationController::class, 'index']);
        Route::post('allocations', [AdminAllocationController::class, 'store']);
        Route::get('allocations/{allocation}', [AdminAllocationController::class, 'show']);
        Route::post('allocations/{allocation}/cancel', [AdminAllocationController::class, 'cancel']);
        Route::get('damage-reports', [AdminDamageReportController::class, 'index']);
        Route::get('stock-requests', [AdminStockRequestController::class, 'index']);
        Route::get('stock-requests/{stockRequest}', [AdminStockRequestController::class, 'show']);
        Route::post('stock-requests/{stockRequest}/approve', [AdminStockRequestController::class, 'approve']);
        Route::post('stock-requests/{stockRequest}/reject', [AdminStockRequestController::class, 'reject']);
        Route::prefix('reports')->group(function () {
            Route::get('stock', [AdminReportController::class, 'stock']);
            Route::get('stores', [AdminReportController::class, 'stores']);
            Route::get('charts/stock-by-category', [AdminReportController::class, 'chartStockByCategory']);
            Route::get('charts/allocations', [AdminReportController::class, 'chartAllocations']);
            Route::get('charts/top-products', [AdminReportController::class, 'chartTopProducts']);
            Route::get('alerts', [AdminReportController::class, 'alerts']);
            Route::middleware('throttle:20,1')->prefix('export')->group(function () {
                Route::get('stock', [AdminReportController::class, 'exportStock']);
                Route::get('stores', [AdminReportController::class, 'exportStores']);
                Route::get('movements', [AdminReportController::class, 'exportMovements']);
            });
        });
        Route::get('audit-logs', [AuditLogController::class, 'index']);
    });

/* ---------- Store ---------- */
Route::middleware(['auth:api', 'approved', 'role:store', 'audit'])
    ->prefix('store')
    ->group(function () {
        Route::get('ping', fn() => response()->json(['message' => 'Store area OK']));
        Route::get('dashboard', StoreDashboardController::class);
        Route::get('allocations', [StoreAllocationController::class, 'index']);
        Route::get('allocations/{id}', [StoreAllocationController::class, 'show'])->whereNumber('id');
        Route::post('allocations/{id}/receive', [StoreAllocationController::class, 'receive'])->whereNumber('id');
        Route::post('allocations/{id}/reject', [StoreAllocationController::class, 'reject'])->whereNumber('id');
        Route::get('stock', [StoreStockController::class, 'index']);
        Route::post('stock-out', [StockOutController::class, 'store']);
        Route::post('damage-reports', [StoreDamageReportController::class, 'store']);
        Route::get('movements', [StoreMovementController::class, 'index']);
        Route::get('request-products', [StoreStockRequestController::class, 'products']);
        Route::get('stock-requests', [StoreStockRequestController::class, 'index']);
        Route::post('stock-requests', [StoreStockRequestController::class, 'store']);
        Route::get('stock-requests/{id}', [StoreStockRequestController::class, 'show'])->whereNumber('id');
        Route::post('stock-requests/{id}/cancel', [StoreStockRequestController::class, 'cancel'])->whereNumber('id');
        Route::prefix('reports')->group(function () {
            Route::get('charts/movements', [StoreReportController::class, 'chartMovements']);
            Route::get('alerts', [StoreReportController::class, 'alerts']);

            Route::middleware('throttle:20,1')->prefix('export')->group(function () {
                Route::get('stock', [StoreReportController::class, 'exportStock']);
                Route::get('movements', [StoreReportController::class, 'exportMovements']);
            });
        });
    });
<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Store\Http\Controllers\AdminStoreController;
use Modules\Store\Http\Controllers\StorePortalController;

// 总后台：门店与有效期管理
Route::prefix('admin/stores')->middleware(['auth:sanctum', 'platform.admin'])->group(function () {
    Route::get('/', [AdminStoreController::class, 'index']);
    Route::middleware('perm:store:manage')->group(function () {
        Route::post('/', [AdminStoreController::class, 'store']);
        Route::put('/{store}', [AdminStoreController::class, 'update']);
        Route::patch('/{store}/status', [AdminStoreController::class, 'updateStatus']);
        Route::patch('/{store}/expiry', [AdminStoreController::class, 'updateExpiry']);
    });
});

// 门店端：店铺资料与员工管理
Route::prefix('store')->middleware(['auth:sanctum', 'store.account'])->group(function () {
    Route::get('/profile', [StorePortalController::class, 'profile']);
    Route::get('/roles', [StorePortalController::class, 'roles']);
    Route::get('/staff', [StorePortalController::class, 'staff']);

    Route::middleware(['store.active', 'perm:store:staff'])->group(function () {
        Route::put('/profile', [StorePortalController::class, 'updateProfile']);
        Route::post('/staff', [StorePortalController::class, 'storeStaff']);
        Route::put('/staff/{id}', [StorePortalController::class, 'updateStaff']);
        Route::patch('/staff/{id}/reset-password', [StorePortalController::class, 'resetStaffPassword']);
    });
});

<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Product\Http\Controllers\AdminProductAuditController;
use Modules\Product\Http\Controllers\StoreProductController;

// 总后台：商品审核与全平台监管
Route::prefix('admin/products')->middleware(['auth:sanctum', 'platform.admin'])->group(function () {
    Route::get('/', [AdminProductAuditController::class, 'index']);
    Route::get('/audit', [AdminProductAuditController::class, 'auditQueue']);
    Route::get('/pending-audit-count', [AdminProductAuditController::class, 'pendingAuditCount']);
    Route::post('/batch-approve', [AdminProductAuditController::class, 'batchApprove'])->middleware('perm:product:audit');
    Route::post('/{id}/approve', [AdminProductAuditController::class, 'approve'])->middleware('perm:product:audit');
    Route::post('/{id}/reject', [AdminProductAuditController::class, 'reject'])->middleware('perm:product:audit');
    Route::post('/{id}/force-off-shelf', [AdminProductAuditController::class, 'forceOffShelf'])->middleware('perm:product:audit');
    Route::get('/{id}/audit-logs', [AdminProductAuditController::class, 'auditLogs']);
});

// 门店端：双端共用商品管理（使用 int $id + StoreContext 显式查询，避免 SubstituteBindings 先于中间件执行的越权隐患）
Route::prefix('store/products')->middleware(['auth:sanctum', 'store.account'])->group(function () {
    Route::get('/', [StoreProductController::class, 'index']);
    Route::get('/scan-check', [StoreProductController::class, 'scanCheck']);
    Route::get('/{id}', [StoreProductController::class, 'show'])->whereNumber('id');
    Route::get('/{id}/audit-logs', [StoreProductController::class, 'auditLogs'])->whereNumber('id');

    Route::middleware('store.active')->group(function () {
        Route::post('/', [StoreProductController::class, 'store'])->middleware('perm:product:create');
        Route::put('/{id}', [StoreProductController::class, 'update'])->whereNumber('id')->middleware('perm:product:create');
        Route::post('/batch-submit-audit', [StoreProductController::class, 'batchSubmitAudit'])->middleware('perm:product:submit');
        Route::post('/{id}/submit-audit', [StoreProductController::class, 'submitAudit'])->whereNumber('id')->middleware('perm:product:submit');
        Route::patch('/{id}/price', [StoreProductController::class, 'updatePrice'])->whereNumber('id')->middleware('perm:product:price');
        Route::patch('/{id}/off-shelf', [StoreProductController::class, 'offShelf'])->whereNumber('id')->middleware('perm:product:price');
        Route::post('/{id}/mark-sold', [StoreProductController::class, 'markSold'])->whereNumber('id')->middleware('perm:product:sold');
    });
});

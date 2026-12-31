<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\System\Http\Controllers\AnnouncementController;
use Modules\System\Http\Controllers\AuthController;
use Modules\System\Http\Controllers\ConfigController;
use Modules\System\Http\Controllers\RbacController;

// 统一账号密码登录
Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::put('/profile', [AuthController::class, 'updateProfile']);
        Route::post('/change-password', [AuthController::class, 'changePassword']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

// 总后台：权限、管理员账号与系统配置
Route::prefix('admin')->middleware(['auth:sanctum', 'platform.admin'])->group(function () {
    Route::get('/permissions', [RbacController::class, 'permissions']);
    Route::get('/roles', [RbacController::class, 'roles']);
    Route::get('/admins', [RbacController::class, 'admins']);
    Route::get('/config', [ConfigController::class, 'show']);

    Route::get('/announcements', [AnnouncementController::class, 'adminIndex']);

    Route::middleware('perm:rbac:manage')->group(function () {
        Route::post('/roles', [RbacController::class, 'storeRole']);
        Route::put('/roles/{role}', [RbacController::class, 'updateRole']);
        Route::post('/admins', [RbacController::class, 'storeAdmin']);
        Route::put('/admins/{admin}', [RbacController::class, 'updateAdmin']);
        Route::patch('/admins/{admin}/reset-password', [RbacController::class, 'resetPassword']);
        Route::put('/config', [ConfigController::class, 'update']);
        Route::post('/announcements', [AnnouncementController::class, 'adminStore']);
        Route::put('/announcements/{id}', [AnnouncementController::class, 'adminUpdate'])->whereNumber('id');
        Route::delete('/announcements/{id}', [AnnouncementController::class, 'adminDestroy'])->whereNumber('id');
    });
});

// 门店端：本店公告管理（严格隔离到当前门店）
Route::prefix('store/announcements')->middleware(['auth:sanctum', 'store.account'])->group(function () {
    Route::get('/', [AnnouncementController::class, 'storeIndex']);

    Route::middleware(['store.active', 'perm:announcement:manage'])->group(function () {
        Route::post('/', [AnnouncementController::class, 'storeStore']);
        Route::put('/{id}', [AnnouncementController::class, 'storeUpdate'])->whereNumber('id');
        Route::delete('/{id}', [AnnouncementController::class, 'storeDestroy'])->whereNumber('id');
    });
});

// 小程序公开只读公告接口（平台公告 + 当前门店公告）
Route::prefix('app')->group(function () {
    Route::get('/stores/{storeId}/notices', [AnnouncementController::class, 'publicIndex'])->whereNumber('storeId');
    Route::get('/notices/{id}', [AnnouncementController::class, 'publicShow'])->whereNumber('id');
});

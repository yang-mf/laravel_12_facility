<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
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

    Route::middleware('perm:rbac:manage')->group(function () {
        Route::put('/roles/{role}', [RbacController::class, 'updateRole']);
        Route::post('/admins', [RbacController::class, 'storeAdmin']);
        Route::put('/admins/{admin}', [RbacController::class, 'updateAdmin']);
        Route::patch('/admins/{admin}/reset-password', [RbacController::class, 'resetPassword']);
        Route::put('/config', [ConfigController::class, 'update']);
    });
});

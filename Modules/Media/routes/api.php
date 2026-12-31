<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Media\Http\Controllers\UploadController;

// 公开只读媒体文件兜底接口（当服务器未创建 storage:link 或 Nginx 拦截 /storage/ 时直接输出 public 磁盘文件）
Route::get('/media/file/{path}', [UploadController::class, 'serve'])->where('path', '.*');

Route::middleware('auth:sanctum')->prefix('media')->group(function () {
    Route::post('/upload', [UploadController::class, 'upload']);
    Route::delete('/', [UploadController::class, 'destroy'])->middleware(['platform.admin', 'perm:rbac:manage']);
});

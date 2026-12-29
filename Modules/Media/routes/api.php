<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Media\Http\Controllers\UploadController;

Route::middleware('auth:sanctum')->prefix('media')->group(function () {
    Route::post('/upload', [UploadController::class, 'upload']);
    Route::delete('/', [UploadController::class, 'destroy'])->middleware(['platform.admin', 'perm:rbac:manage']);
});

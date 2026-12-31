<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Statistics\Http\Controllers\StatisticsController;

Route::prefix('admin/statistics')->middleware(['auth:sanctum', 'platform.admin', 'perm:stats:platform'])->group(function () {
    Route::get('/overview', [StatisticsController::class, 'platformOverview']);
});

Route::prefix('store/statistics')->middleware(['auth:sanctum', 'store.account', 'perm:stats:store'])->group(function () {
    Route::get('/overview', [StatisticsController::class, 'storeOverview']);
});

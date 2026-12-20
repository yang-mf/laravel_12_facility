<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\MiniApp\Http\Controllers\MiniAppController;

Route::prefix('app')->group(function () {
    Route::get('/stores', [MiniAppController::class, 'stores']);
    Route::get('/stores/{storeId}/home', [MiniAppController::class, 'home']);
    Route::get('/products', [MiniAppController::class, 'products']);
    Route::get('/products/{id}', [MiniAppController::class, 'productDetail']);
    Route::post('/events/track', [MiniAppController::class, 'trackEvent']);
});

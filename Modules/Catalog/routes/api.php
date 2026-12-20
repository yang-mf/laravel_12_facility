<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Catalog\Http\Controllers\CatalogController;

// 门店端 & 小程序只读接口
foreach (['store/catalog', 'app/catalog'] as $prefix) {
    Route::prefix($prefix)->group(function () {
        Route::get('/tree', [CatalogController::class, 'tree']);
        Route::get('/categories', [CatalogController::class, 'flatCategories']);
        Route::get('/attributes', [CatalogController::class, 'attributes']);
        Route::get('/condition-grades', [CatalogController::class, 'conditionGrades']);
        Route::get('/quick-entries', [CatalogController::class, 'quickEntries']);
    });
}

// 总后台专属读写接口（严禁门店端访问）
Route::prefix('admin/catalog')->middleware(['auth:sanctum', 'platform.admin'])->group(function () {
    Route::get('/categories', [CatalogController::class, 'flatCategories']);
    Route::post('/categories', [CatalogController::class, 'storeCategory'])->middleware('perm:catalog:write');
    Route::put('/categories/{category}', [CatalogController::class, 'updateCategory'])->middleware('perm:catalog:write');
    Route::delete('/categories/{category}', [CatalogController::class, 'destroyCategory'])->middleware('perm:catalog:write');

    Route::get('/attributes', [CatalogController::class, 'attributes']);
    Route::post('/attributes', [CatalogController::class, 'storeAttribute'])->middleware('perm:catalog:write');
    Route::delete('/attributes/{attribute}', [CatalogController::class, 'destroyAttribute'])->middleware('perm:catalog:write');
    Route::post('/attributes/{attribute}/options', [CatalogController::class, 'addOption'])->middleware('perm:catalog:write');
    Route::delete('/attributes/{attribute}/options/{option}', [CatalogController::class, 'deleteOption'])->middleware('perm:catalog:write');

    Route::get('/condition-grades', [CatalogController::class, 'allConditionGrades']);
    Route::post('/condition-grades', [CatalogController::class, 'storeConditionGrade'])->middleware('perm:catalog:write');
    Route::put('/condition-grades/{grade}', [CatalogController::class, 'updateConditionGrade'])->middleware('perm:catalog:write');
    Route::delete('/condition-grades/{grade}', [CatalogController::class, 'destroyConditionGrade'])->middleware('perm:catalog:write');

    Route::get('/quick-entries', [CatalogController::class, 'allQuickEntries']);
    Route::post('/quick-entries', [CatalogController::class, 'storeQuickEntry'])->middleware('perm:catalog:write');
    Route::put('/quick-entries/{entry}', [CatalogController::class, 'updateQuickEntry'])->middleware('perm:catalog:write');
    Route::delete('/quick-entries/{entry}', [CatalogController::class, 'destroyQuickEntry'])->middleware('perm:catalog:write');
});

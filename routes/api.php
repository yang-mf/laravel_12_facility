<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json([
    'code' => 0,
    'message' => 'ok',
    'data' => [
        'service' => 'jishitong-api',
        'version' => '1.0.0',
        'time' => now()->toISOString(),
    ],
]));

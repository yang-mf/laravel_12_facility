<?php

declare(strict_types=1);

namespace Modules\MiniApp\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class MiniAppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::prefix('api')
            ->middleware('api')
            ->group(module_path('MiniApp', 'routes/api.php'));
    }
}

<?php

declare(strict_types=1);

namespace Modules\Store\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class StoreServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Store', 'database/migrations'));

        Route::prefix('api')
            ->middleware('api')
            ->group(module_path('Store', 'routes/api.php'));
    }
}

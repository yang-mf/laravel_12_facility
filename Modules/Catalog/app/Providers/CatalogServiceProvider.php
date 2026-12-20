<?php

declare(strict_types=1);

namespace Modules\Catalog\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class CatalogServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Catalog', 'database/migrations'));

        Route::prefix('api')
            ->middleware('api')
            ->group(module_path('Catalog', 'routes/api.php'));
    }
}

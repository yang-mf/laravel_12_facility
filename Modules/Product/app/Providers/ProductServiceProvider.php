<?php

declare(strict_types=1);

namespace Modules\Product\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ProductServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Product', 'database/migrations'));

        Route::prefix('api')
            ->middleware('api')
            ->group(module_path('Product', 'routes/api.php'));
    }
}

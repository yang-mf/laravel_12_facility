<?php

declare(strict_types=1);

namespace Modules\Statistics\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class StatisticsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Statistics', 'database/migrations'));

        Route::prefix('api')
            ->middleware('api')
            ->group(module_path('Statistics', 'routes/api.php'));
    }
}

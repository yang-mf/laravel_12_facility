<?php

declare(strict_types=1);

namespace Modules\System\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class SystemServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('System', 'database/migrations'));

        Route::prefix('api')
            ->middleware('api')
            ->group(module_path('System', 'routes/api.php'));
    }
}

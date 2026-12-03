<?php

namespace Modules\ContractWorkflow\App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;

class RouteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        parent::boot();
    }

    public function map(): void
    {
        Route::prefix('api/v1/contract-workflow')
            ->middleware('api')
            ->group(module_path('ContractWorkflow', 'routes/api.php'));
    }
}

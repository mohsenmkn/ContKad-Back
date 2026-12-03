<?php

namespace Modules\ContractWorkflow\App\Providers;

use Illuminate\Support\ServiceProvider;

class ContractWorkflowServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(module_path('ContractWorkflow', 'Resources/views'), 'contractworkflow');
        $this->loadMigrationsFrom(module_path('ContractWorkflow', 'Database/migrations'));
    }
}

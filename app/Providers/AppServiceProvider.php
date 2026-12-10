<?php

namespace App\Providers;

use App\Models\LowStockAlert;
use App\Models\MachinePlacementApplication;
use App\Policies\MachinePlacementApplicationPolicy;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(MachinePlacementApplication::class, MachinePlacementApplicationPolicy::class);
        // Dark, mobile-friendly pagination that matches the Vendigo layout.
        Paginator::defaultView('vendor.pagination.vendigo');
        Paginator::defaultSimpleView('vendor.pagination.vendigo');

        // Open low-stock alert count for the sidebar badge and the top bar bell.
        View::composer('layouts.app', function ($view) {
            $placementStages = auth()->user()?->role === 'operator'
                ? MachinePlacementApplication::ASSESSMENT_STATUSES
                : MachinePlacementApplication::OPEN_STATUSES;
            $view->with('openAlertCount', Schema::hasTable('low_stock_alerts')
                ? LowStockAlert::where('status', 'active')->count()
                : 0);
            $view->with('openPlacementCount', Schema::hasTable('machine_placement_applications')
                ? MachinePlacementApplication::whereIn('status', $placementStages)->count()
                : 0);
        });
    }
}

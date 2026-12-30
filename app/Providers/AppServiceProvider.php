<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::before(function ($user) {
            return $user->isSuperAdmin() ? true : null;
        });

        Gate::define('admin-access', fn ($user) => $user->isSuperAdmin());
        Gate::define('manage-users', fn ($user) => $user->hasPermission('users.write'));
        Gate::define('view-products', fn ($user) => $user->hasPermission('products.read'));
        Gate::define('manage-products', fn ($user) => $user->hasPermission('products.write'));
        Gate::define('manage-customers', fn ($user) => $user->hasPermission('customers.write'));
        Gate::define('create-sales', fn ($user) => $user->hasPermission('pos.write'));
        Gate::define('use-pos', fn ($user) => $user->hasPermission('pos.read'));
        Gate::define('view-purchases', fn ($user) => $user->hasPermission('purchases.read'));
        Gate::define('manage-purchases', fn ($user) => $user->hasPermission('purchases.write'));
        Gate::define('view-inventory', fn ($user) => $user->hasPermission('inventory.read'));
        Gate::define('view-financial-reports', fn ($user) => $user->hasPermission('reports.read'));
        Gate::define('export-reports', fn ($user) => $user->hasPermission('reports.write'));
        Gate::define('manage-company-settings', fn ($user) => $user->hasPermission('settings.write'));
    }
}

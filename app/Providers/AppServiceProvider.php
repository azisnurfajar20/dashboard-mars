<?php

namespace App\Providers;

use App\Models\User;
use App\Policies\MarsAccess;
use Illuminate\Support\Facades\Gate;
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
        $canAccess = fn (User $user): bool => app(MarsAccess::class)->canAccess($user);

        Gate::define('mars.leads', $canAccess);
        Gate::define('mars.actions', $canAccess);
    }
}

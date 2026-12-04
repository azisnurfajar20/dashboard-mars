<?php

namespace App\Providers;

use App\Models\Role;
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
        Gate::define('mars.monitoring', $canAccess);
        Gate::define('mars.monitoring.export', $canAccess);
        Gate::define('mars.monitoring.finance', fn (User $user): bool => $user->hasAnyRole(Role::SUPER_ADMIN));
        Gate::define('mars.monitoring.manage_activities', fn (User $user): bool => $user->hasAnyRole(
            Role::SUPER_ADMIN, Role::MARKETING_MANAGER, Role::MARKETING_STAFF,
        ));
        Gate::define('mars.admission', fn (User $user): bool => $user->hasAnyRole(Role::SUPER_ADMIN, 'admission_staff'));
        Gate::define('mars.admission.decide', fn (User $user): bool => $user->hasAnyRole(Role::SUPER_ADMIN));
        Gate::define('mars.admission.finance', fn (User $user): bool => $user->hasAnyRole(Role::SUPER_ADMIN));
    }
}

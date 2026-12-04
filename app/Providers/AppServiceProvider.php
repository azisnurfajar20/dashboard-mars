<?php

namespace App\Providers;

use App\Models\Role;
use App\Models\User;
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
        $allows = fn (User $user, string $permission, array $legacyRoles): bool => $user->hasConfiguredPermissions()
            ? $user->hasAnyPermission($permission)
            : $user->hasAnyRole(...$legacyRoles);

        Gate::define('mars.leads', fn (User $user): bool => $allows($user, 'marketing.manage_leads', [Role::SUPER_ADMIN, Role::MARKETING_MANAGER, Role::MARKETING_STAFF]));
        Gate::define('mars.actions', fn (User $user): bool => $allows($user, 'marketing.manage_followups', [Role::SUPER_ADMIN, Role::MARKETING_MANAGER, Role::MARKETING_STAFF]));
        Gate::define('mars.marketing.calendar', fn (User $user): bool => $allows($user, 'marketing.manage_calendar', [Role::SUPER_ADMIN, Role::MARKETING_MANAGER, Role::MARKETING_STAFF]));
        Gate::define('mars.marketing.content', fn (User $user): bool => $allows($user, 'marketing.manage_content', [Role::SUPER_ADMIN, Role::MARKETING_MANAGER, Role::MARKETING_STAFF]));
        Gate::define('mars.marketing.templates', fn (User $user): bool => $allows($user, 'marketing.manage_templates', [Role::SUPER_ADMIN, Role::MARKETING_MANAGER, Role::MARKETING_STAFF]));
        Gate::define('mars.monitoring', fn (User $user): bool => $allows($user, 'monitoring.view_activity_reports', [Role::SUPER_ADMIN, Role::MARKETING_MANAGER, Role::MARKETING_STAFF]));
        Gate::define('mars.monitoring.export', fn (User $user): bool => $allows($user, 'monitoring.export', [Role::SUPER_ADMIN, Role::MARKETING_MANAGER]));
        Gate::define('mars.monitoring.finance', fn (User $user): bool => $allows($user, 'monitoring.view_financial', [Role::SUPER_ADMIN]));
        Gate::define('mars.monitoring.manage_activities', fn (User $user): bool => $allows($user, 'monitoring.manage_activities', [Role::SUPER_ADMIN, Role::MARKETING_MANAGER, Role::MARKETING_STAFF]));
        Gate::define('mars.admission', fn (User $user): bool => $allows($user, 'admission.manage_applicants', [Role::SUPER_ADMIN, 'admission_staff']));
        Gate::define('mars.admission.interviews', fn (User $user): bool => $allows($user, 'admission.manage_interviews', [Role::SUPER_ADMIN, 'admission_staff']));
        Gate::define('mars.admission.assessment', fn (User $user): bool => $allows($user, 'admission.submit_assessment', [Role::SUPER_ADMIN, 'admission_staff']));
        Gate::define('mars.admission.selection', fn (User $user): bool => $allows($user, 'admission.manage_selection', [Role::SUPER_ADMIN, 'admission_staff']));
        Gate::define('mars.admission.registration', fn (User $user): bool => $allows($user, 'admission.manage_registration', [Role::SUPER_ADMIN, 'admission_staff']));
        Gate::define('mars.admission.decide', fn (User $user): bool => $allows($user, 'admission.manage_selection', [Role::SUPER_ADMIN]));
        Gate::define('mars.admission.finance', fn (User $user): bool => $allows($user, 'admission.manage_billing', [Role::SUPER_ADMIN]));
        Gate::define('mars.admin.audit', fn (User $user): bool => $allows($user, 'administration.view_audit_logs', [Role::SUPER_ADMIN]));
        Gate::define('mars.admin.audit.export', fn (User $user): bool => $allows($user, 'administration.export_audit_logs', [Role::SUPER_ADMIN]));
        Gate::define('mars.admin.users', fn (User $user): bool => $allows($user, 'administration.manage_users', [Role::SUPER_ADMIN]));
        Gate::define('mars.admin.users.export', fn (User $user): bool => $allows($user, 'administration.export_users', [Role::SUPER_ADMIN]));
        Gate::define('mars.admin.roles', fn (User $user): bool => $allows($user, 'administration.manage_roles', [Role::SUPER_ADMIN]));
        Gate::define('mars.admin.automation', fn (User $user): bool => $allows($user, 'administration.manage_automation', [Role::SUPER_ADMIN]));
        Gate::define('mars.admin.automation.execute', fn (User $user): bool => $allows($user, 'administration.execute_automation', [Role::SUPER_ADMIN]));
        Gate::define('mars.admin.master-data', fn (User $user): bool => $allows($user, 'administration.manage_master_data', [Role::SUPER_ADMIN]));
        Gate::define('mars.admin.master-data.export', fn (User $user): bool => $allows($user, 'administration.export_master_data', [Role::SUPER_ADMIN]));
        Gate::define('mars.admin.settings', fn (User $user): bool => $allows($user, 'administration.manage_settings', [Role::SUPER_ADMIN]));
    }
}

<?php

namespace App\Policies;

use App\Models\Application;
use App\Models\Lead;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class MarsAccess
{
    public function canAccess(User $user): bool
    {
        return $user->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER, Role::MARKETING_STAFF);
    }

    public function leads(User $user): Builder
    {
        $query = Lead::query();
        $assignees = $this->scopedUserIds($user);
        if ($assignees === null) {
            return $query;
        }

        $query->whereIn('leads.assigned_user_id', $assignees);

        return $query;
    }

    /** Return null for organization-wide access, otherwise a query of visible user IDs. */
    public function scopedUserIds(User $user): ?Builder
    {
        if ($user->hasAnyRole(Role::SUPER_ADMIN)) {
            return null;
        }
        $scopes = $user->roles()->pluck('data_scope')->unique()->all();
        if (in_array('all', $scopes, true)) {
            return null;
        }

        $team = trim((string) $user->team);
        $region = trim((string) $user->region);

        return User::query()->select('users.id')->where(function (Builder $scope) use ($user, $scopes, $team, $region): void {
            if ($scopes === [] || in_array('own', $scopes, true) || ($team === '' && in_array('team', $scopes, true))
                || ($region === '' && in_array('region', $scopes, true))) {
                $scope->where('users.id', $user->getKey());
            }
            if ($team !== '' && in_array('team', $scopes, true)) {
                $scope->orWhere('users.team', $team);
            }
            if ($region !== '' && in_array('region', $scopes, true)) {
                $scope->orWhere('users.region', $region);
            }
        });
    }

    public function tasks(User $user): Builder
    {
        $leads = $this->leads($user)->select('leads.id');
        $assignees = $this->scopedUserIds($user);
        $tasks = Task::query();
        if ($assignees !== null) {
            $tasks->whereIn('assigned_user_id', $assignees)
                ->where(fn (Builder $query) => $query->whereNull('lead_id')->orWhereIn('lead_id', $leads));
        }

        return $tasks
            // A follow-up must not indirectly expose a lead outside the task's scope.
            ->where(fn (Builder $query) => $query->whereNull('follow_up_id')->orWhereExists(
                fn ($followUps) => $followUps->selectRaw('1')->from('follow_ups')
                    ->whereColumn('follow_ups.id', 'tasks.follow_up_id')
                    ->whereColumn('follow_ups.lead_id', 'tasks.lead_id')
            ));
    }

    public function applications(User $user): Builder
    {
        $query = Application::query();
        $assignees = $this->scopedUserIds($user);
        if ($assignees === null) {
            return $query;
        }

        $leadIds = $this->leads($user)->select('leads.id');

        return $query->where(fn (Builder $scope) => $scope
            ->whereIn('applications.assigned_user_id', $assignees)
            ->orWhereIn('applications.lead_id', $leadIds));
    }
}

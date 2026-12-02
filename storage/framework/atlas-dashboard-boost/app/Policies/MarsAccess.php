<?php

namespace App\Policies;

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
        return $this->owned(Lead::query(), $user);
    }

    public function tasks(User $user): Builder
    {
        $leads = $this->leads($user)->select('leads.id');

        return $this->owned(Task::query(), $user)
            ->where(fn (Builder $query) => $query->whereNull('lead_id')->orWhereIn('lead_id', $leads))
            // A follow-up must not indirectly expose a lead outside the task's scope.
            ->where(fn (Builder $query) => $query->whereNull('follow_up_id')->orWhereExists(
                fn ($followUps) => $followUps->selectRaw('1')->from('follow_ups')
                    ->whereColumn('follow_ups.id', 'tasks.follow_up_id')
                    ->whereColumn('follow_ups.lead_id', 'tasks.lead_id')
            ));
    }

    private function owned(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER)) {
            return $query;
        }

        if ($user->hasAnyRole(Role::MARKETING_STAFF)) {
            return $query->where('assigned_user_id', $user->getKey());
        }

        return $query->whereRaw('1 = 0');
    }
}

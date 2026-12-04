<?php

namespace App\Services;

use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MarketingWorkspace
{
    public const TIMEZONE = 'Asia/Jakarta';

    public function team(User $user): bool
    {
        return $user->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER);
    }

    public function scoped(Builder $query, User $user): Builder
    {
        return $query->when(! $this->team($user), fn (Builder $rows) => $rows->where('assigned_user_id', $user->id));
    }

    public function assignees(): Builder
    {
        return User::query()->whereHas('roles', fn (Builder $roles) => $roles->whereIn('code', [
            Role::SUPER_ADMIN, Role::MARKETING_MANAGER, Role::MARKETING_STAFF,
        ]));
    }

    public function assignedRule(User $user): array
    {
        return [
            'nullable', 'integer',
            Rule::in($this->team($user) ? $this->assignees()->pluck('id')->all() : [$user->id]),
        ];
    }

    public function localToStored(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, self::TIMEZONE)
            ->setTimezone(config('app.timezone'))->toDateTimeString();
    }

    public function log(Model $record, User $actor, string $action, array $metadata = []): void
    {
        DB::table('audit_logs')->insert([
            'actor_id' => $actor->id, 'action' => $action, 'subject_type' => $record::class,
            'subject_id' => (string) $record->getKey(), 'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
            'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

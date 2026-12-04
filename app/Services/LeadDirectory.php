<?php

namespace App\Services;

use App\Models\AdmissionPeriod;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Program;
use App\Models\Role;
use App\Models\User;
use App\Policies\MarsAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class LeadDirectory
{
    private const SORTS = [
        'newest' => ['id', 'desc'],
        'oldest' => ['id', 'asc'],
        'name' => ['full_name', 'asc'],
        'last_contact' => ['last_contact_at', 'desc'],
        'next_follow_up' => ['next_follow_up_at', 'asc'],
    ];

    public function __construct(private MarsAccess $access) {}

    public function filters(Request $request): array
    {
        $input = array_filter($request->only(['q', 'period', 'priority', 'stage', 'source', 'program', 'pic', 'sort']), 'is_string');
        $filters = [
            'q' => mb_substr(trim($input['q'] ?? ''), 0, 160),
            'priority' => in_array($input['priority'] ?? null, Lead::PRIORITIES, true) ? $input['priority'] : null,
            'stage' => array_key_exists($input['stage'] ?? '', config('lead-pipeline.stages')) ? $input['stage'] : null,
            'sort' => array_key_exists($input['sort'] ?? '', self::SORTS) ? $input['sort'] : null,
        ];
        foreach (['period', 'source', 'program', 'pic'] as $key) {
            $id = $input[$key] ?? '';
            $filters[$key] = ctype_digit($id) && strlen($id) <= 19 ? $id : null;
        }

        return array_filter($filters, fn ($value) => $value !== null && $value !== '');
    }

    public function query(User $actor, array $filters): Builder
    {
        $query = $this->access->leads($actor);
        if (isset($filters['q'])) {
            $search = strtr(mb_strtolower($filters['q']), ['!' => '!!', '%' => '!%', '_' => '!_']);
            $query->where(fn (Builder $query) => $query
                ->whereRaw("LOWER(full_name) LIKE ? ESCAPE '!'", ['%'.$search.'%'])
                ->orWhereRaw("LOWER(email) LIKE ? ESCAPE '!'", ['%'.$search.'%'])
                ->orWhereRaw("LOWER(whatsapp) LIKE ? ESCAPE '!'", ['%'.$search.'%']));
        }

        foreach (['period' => 'admission_period_id', 'priority' => 'priority', 'source' => 'lead_source_id', 'program' => 'program_id', 'pic' => 'assigned_user_id'] as $key => $column) {
            if (isset($filters[$key])) {
                $query->where($column, $filters[$key]);
            }
        }

        if (isset($filters['stage'])) {
            $query->whereIn('status', $this->statusesFor($filters['stage']));
        }

        [$column, $direction] = self::SORTS[$filters['sort'] ?? 'newest'];
        if ($column === 'next_follow_up_at') {
            $query->orderByRaw('CASE WHEN next_follow_up_at IS NULL THEN 1 ELSE 0 END');
        }
        $query->orderBy($column, $direction);

        return $column === 'id' ? $query : $query->orderByDesc('id');
    }

    public function statusesFor(string $stage): array
    {
        return [$stage, ...array_keys(config('lead-pipeline.legacy_stages'), $stage, true)];
    }

    public function options(User $actor): array
    {
        return [
            'periods' => AdmissionPeriod::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'sources' => LeadSource::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'programs' => Program::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'pics' => $actor->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER) ? $this->pics()->get() : collect(),
            'stages' => config('lead-pipeline.stages'),
            'sortOptions' => [
                'newest' => 'Terbaru',
                'oldest' => 'Terlama',
                'name' => 'Nama A–Z',
                'last_contact' => 'Kontak terakhir',
                'next_follow_up' => 'Tindak lanjut berikutnya',
            ],
        ];
    }

    public function pics(): Builder
    {
        return User::query()->select(['id', 'name'])->orderBy('name')->whereHas('roles', fn (Builder $query) => $query
            ->whereIn('code', [Role::SUPER_ADMIN, Role::MARKETING_MANAGER, Role::MARKETING_STAFF]));
    }
}

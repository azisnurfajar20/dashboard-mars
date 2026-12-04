<?php

namespace App\Services;

use App\Models\ManualMarketingActivity;
use App\Models\MessageTemplate;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ActivityReport
{
    public function options(User $actor): array
    {
        $workspace = app(MarketingWorkspace::class);
        $users = $workspace->assignees()->when(! $workspace->team($actor), fn ($query) => $query->whereKey($actor->id))
            ->orderBy('name')->get(['id', 'name']);

        return [
            'users' => $users,
            'schools' => DB::table('schools')->orderBy('name')->get(['id', 'name']),
            'programs' => DB::table('programs')->orderBy('name')->get(['id', 'name']),
            'regions' => DB::table('schools')->whereNotNull('city')->distinct()->orderBy('city')->pluck('city')
                ->merge(DB::table('leads')->whereNotNull('province')->distinct()->orderBy('province')->pluck('province'))
                ->filter()->unique()->sort()->values(),
            'types' => ManualMarketingActivity::CATEGORIES,
            'statuses' => ManualMarketingActivity::STATUSES + ['overdue' => 'Terlambat'],
        ];
    }

    /** @param array<string, mixed> $filters */
    public function page(User $actor, array $filters): LengthAwarePaginator
    {
        $query = $this->filtered($actor, $filters);

        return $query->orderByDesc('occurred_at')->orderByDesc('reference')
            ->paginate(25)->withQueryString();
    }

    /** @param array<string, mixed> $filters @return array<string, int> */
    public function summary(User $actor, array $filters): array
    {
        $base = $this->filtered($actor, $filters);
        $now = CarbonImmutable::now('Asia/Jakarta')->setTimezone(config('app.timezone'));
        $start = $this->dateBoundary($now->startOfDay());
        $tomorrow = $this->dateBoundary($now->addDay()->startOfDay());
        $weekStart = $this->dateBoundary($now->startOfWeek()->startOfDay());
        $monthStart = $this->dateBoundary($now->startOfMonth()->startOfDay());
        $tomorrowEnd = $tomorrow;

        return [
            'today' => (clone $base)->where('occurred_at', '>=', $start)->where('occurred_at', '<', $tomorrowEnd)->count(),
            'week' => (clone $base)->where('occurred_at', '>=', $weekStart)->where('occurred_at', '<', $tomorrowEnd)->count(),
            'month' => (clone $base)->where('occurred_at', '>=', $monthStart)->where('occurred_at', '<', $tomorrowEnd)->count(),
            'completed' => (clone $base)->where('status', 'completed')->count(),
            'pending' => (clone $base)->whereIn('status', ['planned', 'in_progress', 'postponed'])->count(),
            'overdue' => (clone $base)->where('status', 'overdue')->count(),
            'follow_ups' => (clone $base)->where('source', 'follow_up')->count(),
            'school_outreach' => (clone $base)->whereIn('type', ['school_outreach', 'school_visit'])->count(),
            'content' => (clone $base)->where('source', 'content')->count(),
            'meetings' => (clone $base)->whereIn('type', ['personal_meeting', 'marketing_meeting', 'online_meeting'])->count(),
            'admission' => (clone $base)->whereIn('source', ['admission', 'interview', 'selection', 'registration', 'payment'])->count(),
        ];
    }

    /** @param array<string, mixed> $filters @return array<string, mixed> */
    public function trend(User $actor, array $filters): array
    {
        $rows = $this->filtered($actor, $filters)
            ->selectRaw("DATE(occurred_at) as day, SUM(CASE WHEN status IN ('planned','postponed','in_progress') THEN 1 ELSE 0 END) as planned, SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed, SUM(CASE WHEN status = 'overdue' THEN 1 ELSE 0 END) as overdue")
            ->groupBy('day')->orderBy('day')->limit(366)->get();

        return [
            'labels' => $rows->map(fn ($row) => CarbonImmutable::parse($row->day, config('app.timezone'))->setTimezone('Asia/Jakarta')->format('d/m'))->all(),
            'planned' => $rows->pluck('planned')->map(fn ($value) => (int) $value)->all(),
            'completed' => $rows->pluck('completed')->map(fn ($value) => (int) $value)->all(),
            'overdue' => $rows->pluck('overdue')->map(fn ($value) => (int) $value)->all(),
        ];
    }

    /** @param array<string, mixed> $filters @return \Illuminate\Support\Collection<int, array<string, mixed>> */
    public function performance(User $actor, array $filters): Collection
    {
        return $this->filtered($actor, $filters)
            ->selectRaw("pic_id, COALESCE(pic, 'Tidak ditentukan') as name, SUM(CASE WHEN status IN ('planned','postponed','in_progress') THEN 1 ELSE 0 END) as planned, SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed, SUM(CASE WHEN source = 'follow_up' THEN 1 ELSE 0 END) as followups, SUM(CASE WHEN source = 'follow_up' AND status = 'completed' THEN 1 ELSE 0 END) as completed_followups, SUM(CASE WHEN source = 'pipeline' AND type = 'lead_created' THEN 1 ELSE 0 END) as leads, SUM(CASE WHEN source = 'admission' THEN 1 ELSE 0 END) as applicants, SUM(CASE WHEN source = 'registration' THEN 1 ELSE 0 END) as registrations")
            ->groupBy('pic_id', 'pic')->orderByDesc('completed')->orderBy('name')->limit(100)->get()
            ->map(fn ($row) => [
                'pic_id' => $row->pic_id === null ? null : (int) $row->pic_id,
                'name' => $row->name, 'planned' => (int) $row->planned,
                'completed' => (int) $row->completed, 'followups' => (int) $row->followups,
                'leads' => (int) $row->leads, 'applicants' => (int) $row->applicants,
                'registrations' => (int) $row->registrations,
                'followup_rate' => ((int) $row->followups) > 0
                    ? round(((int) $row->completed_followups) / (int) $row->followups * 100, 1) : null,
            ]);
    }

    /** @param array<string, mixed> $filters */
    public function exportQuery(User $actor, array $filters): Builder
    {
        return $this->filtered($actor, $filters)->orderByDesc('occurred_at')->orderByDesc('reference');
    }

    /** @param array<string, mixed> $filters */
    private function filtered(User $actor, array $filters): Builder
    {
        $query = DB::query()->fromSub($this->sources($actor), 'activity_rows')->select('activity_rows.*');
        $query->addSelect(DB::raw("CASE WHEN manual_activity_id IS NULL THEN NULL ELSE CONCAT('/monitoring/activities/manual/', manual_activity_id, '/document') END as documentation_url"));

        if (! empty($filters['from'])) {
            $from = $this->localDay((string) $filters['from'])->startOfDay();
            $query->where('occurred_at', '>=', $this->dateBoundary($from));
        }
        if (! empty($filters['to'])) {
            $to = $this->localDay((string) $filters['to'])->addDay()->startOfDay();
            $query->where('occurred_at', '<', $this->dateBoundary($to));
        }
        if (! empty($filters['pic'])) {
            $query->where('pic_id', (int) $filters['pic']);
        }
        if (! empty($filters['school'])) {
            $query->where('school_id', (int) $filters['school']);
        }
        if (! empty($filters['region'])) {
            $query->where('region', (string) $filters['region']);
        }
        if (! empty($filters['program'])) {
            $query->where('program_id', (int) $filters['program']);
        }
        if (! empty($filters['type'])) {
            $query->where('type', (string) $filters['type']);
        }
        if (($filters['report'] ?? null) === 'outreach') {
            $query->whereIn('type', ['school_outreach', 'school_visit']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }
        if (! empty($filters['q'])) {
            $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim((string) $filters['q'])).'%';
            $query->where(fn (Builder $q) => $q->where('title', 'like', $term)
                ->orWhere('type', 'like', $term)->orWhere('pic', 'like', $term)
                ->orWhere('school', 'like', $term)->orWhere('description', 'like', $term));
        }

        return $query;
    }

    private function sources(User $actor): Builder
    {
        $sources = [
            $this->leads($actor),
            $this->leadActivities($actor),
            $this->leadStatusChanges($actor),
            $this->followUps($actor),
            $this->events($actor),
            $this->content($actor),
            $this->templateUsage($actor),
            $this->manual($actor),
        ];
        if (Gate::forUser($actor)->allows('mars.admission')) {
            $sources[] = $this->applications($actor);
            $sources[] = $this->interviews($actor);
            $sources[] = $this->selection($actor);
            $sources[] = $this->registrations($actor);
        }
        if (Gate::forUser($actor)->allows('mars.admission.finance')
            && Gate::forUser($actor)->allows('mars.monitoring.finance')) {
            $sources[] = $this->payments($actor);
        }

        $union = array_shift($sources);
        foreach ($sources as $source) {
            $union->unionAll($source);
        }

        return $union;
    }

    private function leads(User $actor): Builder
    {
        $q = DB::table('leads')->leftJoin('users as pic_user', 'pic_user.id', '=', 'leads.assigned_user_id')
            ->leftJoin('schools', 'schools.id', '=', 'leads.school_id')
            ->whereNull('leads.deleted_at');
        $this->scopeLead($q, $actor, 'leads.assigned_user_id');

        return $q->selectRaw("CONCAT('lead:', leads.id) as reference, NULL as manual_activity_id, 'pipeline' as source, 'Pipeline' as source_label, leads.created_at as occurred_at, CONCAT('Lead baru: ', leads.full_name) as title, 'lead_created' as type, leads.marketing_notes as description, pic_user.name as pic, leads.assigned_user_id as pic_id, schools.name as school, leads.school_id as school_id, leads.province as region, NULL as target_audience, NULL as participants, 'completed' as status, NULL as result, leads.marketing_notes as notes, NULL as documentation, CONCAT('/leads/', leads.id) as url, 0 as editable, leads.id as lead_id, leads.program_id as program_id");
    }

    private function leadActivities(User $actor): Builder
    {
        $q = DB::table('lead_activities')->join('leads', 'leads.id', '=', 'lead_activities.lead_id')
            ->leftJoin('users as actor_user', 'actor_user.id', '=', 'lead_activities.actor_id')
            ->leftJoin('users as pic_user', 'pic_user.id', '=', 'leads.assigned_user_id')
            ->leftJoin('schools', 'schools.id', '=', 'leads.school_id')->whereNull('leads.deleted_at');
        $this->scopeLead($q, $actor, 'leads.assigned_user_id');
        $q->whereNotIn('lead_activities.type', ['lead_created', 'lead_stage_changed', 'follow_up_scheduled', 'follow_up_completed', 'follow_up_cancelled']);

        return $q->selectRaw("CONCAT('lead_activity:', lead_activities.id) as reference, NULL as manual_activity_id, 'pipeline' as source, 'Pipeline' as source_label, lead_activities.occurred_at as occurred_at, CONCAT('Aktivitas lead: ', leads.full_name) as title, lead_activities.type as type, lead_activities.notes as description, COALESCE(actor_user.name, pic_user.name) as pic, COALESCE(lead_activities.actor_id, leads.assigned_user_id) as pic_id, schools.name as school, leads.school_id as school_id, leads.province as region, NULL as target_audience, NULL as participants, 'completed' as status, NULL as result, lead_activities.notes as notes, NULL as documentation, CONCAT('/leads/', leads.id) as url, 0 as editable, leads.id as lead_id, leads.program_id as program_id");
    }

    private function leadStatusChanges(User $actor): Builder
    {
        $q = DB::table('lead_status_histories')->join('leads', 'leads.id', '=', 'lead_status_histories.lead_id')
            ->leftJoin('users as actor_user', 'actor_user.id', '=', 'lead_status_histories.changed_by')
            ->leftJoin('users as pic_user', 'pic_user.id', '=', 'leads.assigned_user_id')
            ->leftJoin('schools', 'schools.id', '=', 'leads.school_id')->whereNull('leads.deleted_at');
        $this->scopeLead($q, $actor, 'leads.assigned_user_id');

        return $q->selectRaw("CONCAT('lead_status:', lead_status_histories.id) as reference, NULL as manual_activity_id, 'pipeline' as source, 'Pipeline' as source_label, lead_status_histories.changed_at as occurred_at, CONCAT('Tahap lead berubah: ', leads.full_name) as title, 'lead_status_changed' as type, CONCAT(COALESCE(lead_status_histories.from_status, 'baru'), ' → ', lead_status_histories.to_status) as description, COALESCE(actor_user.name, pic_user.name) as pic, COALESCE(lead_status_histories.changed_by, leads.assigned_user_id) as pic_id, schools.name as school, leads.school_id as school_id, leads.province as region, NULL as target_audience, NULL as participants, 'completed' as status, lead_status_histories.reason as result, lead_status_histories.reason as notes, NULL as documentation, CONCAT('/leads/', leads.id) as url, 0 as editable, leads.id as lead_id, leads.program_id as program_id");
    }

    private function followUps(User $actor): Builder
    {
        $q = DB::table('follow_ups')->join('leads', 'leads.id', '=', 'follow_ups.lead_id')
            ->leftJoin('users as pic_user', 'pic_user.id', '=', 'follow_ups.assigned_user_id')
            ->leftJoin('schools', 'schools.id', '=', 'leads.school_id')->whereNull('leads.deleted_at');
        $this->scopeLead($q, $actor, 'leads.assigned_user_id');
        if (! $actor->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER)) {
            $q->where('follow_ups.assigned_user_id', $actor->id);
        }

        return $q->selectRaw("CONCAT('follow_up:', follow_ups.id) as reference, NULL as manual_activity_id, 'follow_up' as source, 'Follow-up Center' as source_label, COALESCE(follow_ups.completed_at, follow_ups.due_at) as occurred_at, CONCAT('Follow-up: ', leads.full_name) as title, COALESCE(follow_ups.channel, 'follow_up') as type, follow_ups.notes as description, pic_user.name as pic, follow_ups.assigned_user_id as pic_id, schools.name as school, leads.school_id as school_id, leads.province as region, NULL as target_audience, NULL as participants, CASE WHEN follow_ups.status = 'completed' THEN 'completed' WHEN follow_ups.status = 'cancelled' THEN 'cancelled' WHEN follow_ups.status = 'postponed' THEN 'postponed' WHEN follow_ups.due_at < ? THEN 'overdue' ELSE 'planned' END as status, follow_ups.result as result, follow_ups.notes as notes, NULL as documentation, CONCAT('/marketing/followups/', follow_ups.id) as url, 0 as editable, leads.id as lead_id, leads.program_id as program_id", [now()->toDateTimeString()]);
    }

    private function events(User $actor): Builder
    {
        $q = DB::table('marketing_events')->leftJoin('users as pic_user', 'pic_user.id', '=', 'marketing_events.assigned_user_id')
            ->leftJoin('leads', 'leads.id', '=', 'marketing_events.lead_id')
            ->leftJoin('schools', 'schools.id', '=', 'leads.school_id');
        if (! $actor->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER)) {
            $q->where(fn (Builder $sub) => $sub->where('marketing_events.assigned_user_id', $actor->id)
                ->orWhere('leads.assigned_user_id', $actor->id));
        }

        return $q->selectRaw("CONCAT('event:', marketing_events.id) as reference, NULL as manual_activity_id, 'calendar' as source, 'Kalender Marketing' as source_label, marketing_events.starts_at as occurred_at, marketing_events.title as title, marketing_events.kind as type, marketing_events.notes as description, pic_user.name as pic, marketing_events.assigned_user_id as pic_id, schools.name as school, leads.school_id as school_id, leads.province as region, marketing_events.target_audience as target_audience, NULL as participants, CASE WHEN marketing_events.status = 'cancelled' THEN 'cancelled' WHEN marketing_events.status = 'completed' THEN 'completed' WHEN marketing_events.starts_at < ? THEN 'overdue' ELSE 'planned' END as status, NULL as result, marketing_events.notes as notes, NULL as documentation, '/marketing/calendar' as url, 0 as editable, marketing_events.lead_id as lead_id, leads.program_id as program_id", [now()->toDateTimeString()]);
    }

    private function content(User $actor): Builder
    {
        $q = DB::table('content_plans')->leftJoin('users as pic_user', 'pic_user.id', '=', 'content_plans.assigned_user_id')
            ->leftJoin('content_categories', 'content_categories.id', '=', 'content_plans.content_category_id');
        if (! $actor->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER)) {
            $q->where('content_plans.assigned_user_id', $actor->id);
        }

        return $q->selectRaw("CONCAT('content:', content_plans.id) as reference, NULL as manual_activity_id, 'content' as source, 'Content Planner' as source_label, COALESCE(content_plans.published_at, content_plans.scheduled_at, content_plans.created_at) as occurred_at, content_plans.title as title, COALESCE(content_categories.code, 'content_distribution') as type, content_plans.caption as description, pic_user.name as pic, content_plans.assigned_user_id as pic_id, NULL as school, NULL as school_id, NULL as region, content_plans.target_audience as target_audience, NULL as participants, CASE WHEN content_plans.status = 'published' THEN 'completed' WHEN content_plans.status = 'cancelled' THEN 'cancelled' WHEN COALESCE(content_plans.scheduled_at, content_plans.created_at) < ? AND content_plans.status IN ('draft', 'scheduled') THEN 'overdue' ELSE 'planned' END as status, NULL as result, content_plans.notes as notes, content_plans.media_name as documentation, '/marketing/content' as url, 0 as editable, NULL as lead_id, NULL as program_id", [now()->toDateTimeString()]);
    }

    private function templateUsage(User $actor): Builder
    {
        $q = DB::table('audit_logs')->join('message_templates', function ($join): void {
            $join->on('audit_logs.subject_id', '=', 'message_templates.id');
        })->leftJoin('users as pic_user', 'pic_user.id', '=', 'audit_logs.actor_id')
            ->where('audit_logs.subject_type', MessageTemplate::class)
            ->whereIn('audit_logs.action', ['message_template_copied', 'message_template_whatsapp_opened']);
        if (! $actor->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER)) {
            $q->where('audit_logs.actor_id', $actor->id);
        }

        return $q->selectRaw("CONCAT('template_usage:', audit_logs.id) as reference, NULL as manual_activity_id, 'template' as source, 'Template Pesan' as source_label, audit_logs.occurred_at as occurred_at, CONCAT('Template digunakan: ', message_templates.title) as title, CONCAT('template_', audit_logs.action) as type, NULL as description, pic_user.name as pic, audit_logs.actor_id as pic_id, NULL as school, NULL as school_id, NULL as region, NULL as target_audience, NULL as participants, 'completed' as status, NULL as result, NULL as notes, NULL as documentation, '/marketing/templates' as url, 0 as editable, NULL as lead_id, NULL as program_id");
    }

    private function manual(User $actor): Builder
    {
        $q = DB::table('manual_marketing_activities')->leftJoin('users as pic_user', 'pic_user.id', '=', 'manual_marketing_activities.assigned_user_id')
            ->leftJoin('users as creator_user', 'creator_user.id', '=', 'manual_marketing_activities.created_by')
            ->leftJoin('schools', 'schools.id', '=', 'manual_marketing_activities.school_id')
            ->whereNull('manual_marketing_activities.archived_at');
        if (! $actor->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER)) {
            $q->where(fn (Builder $sub) => $sub->where('manual_marketing_activities.assigned_user_id', $actor->id)
                ->orWhere('manual_marketing_activities.created_by', $actor->id));
        }

        return $q->selectRaw("CONCAT('manual:', manual_marketing_activities.id) as reference, manual_marketing_activities.id as manual_activity_id, 'manual' as source, 'Aktivitas Manual' as source_label, manual_marketing_activities.occurred_at as occurred_at, manual_marketing_activities.title as title, manual_marketing_activities.category as type, manual_marketing_activities.description as description, COALESCE(pic_user.name, creator_user.name) as pic, COALESCE(manual_marketing_activities.assigned_user_id, manual_marketing_activities.created_by) as pic_id, schools.name as school, manual_marketing_activities.school_id as school_id, schools.city as region, manual_marketing_activities.target_audience as target_audience, manual_marketing_activities.participant_count as participants, CASE WHEN manual_marketing_activities.status IN ('planned','in_progress') AND manual_marketing_activities.occurred_at < ? THEN 'overdue' ELSE manual_marketing_activities.status END as status, manual_marketing_activities.result as result, manual_marketing_activities.notes as notes, manual_marketing_activities.documentation_name as documentation, CONCAT('/monitoring/activities/manual/', manual_marketing_activities.id, '/edit') as url, 1 as editable, NULL as lead_id, NULL as program_id", [now()->toDateTimeString()]);
    }

    private function applications(User $actor): Builder
    {
        $q = DB::table('applications')->join('leads', 'leads.id', '=', 'applications.lead_id')
            ->leftJoin('users as pic_user', 'pic_user.id', '=', DB::raw('COALESCE(applications.assigned_user_id, leads.assigned_user_id)'))
            ->leftJoin('schools', 'schools.id', '=', 'leads.school_id')->whereNull('leads.deleted_at');
        if (! $actor->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER)) {
            $q->where(fn (Builder $sub) => $sub->where('applications.assigned_user_id', $actor->id)->orWhere('leads.assigned_user_id', $actor->id));
        }

        return $q->selectRaw("CONCAT('application:', applications.id) as reference, NULL as manual_activity_id, 'admission' as source, 'Pendaftar' as source_label, applications.submitted_at as occurred_at, CONCAT('Pendaftar baru: ', leads.full_name) as title, 'applicant_registration' as type, NULL as description, pic_user.name as pic, COALESCE(applications.assigned_user_id, leads.assigned_user_id) as pic_id, schools.name as school, leads.school_id as school_id, leads.province as region, NULL as target_audience, NULL as participants, 'completed' as status, applications.status as result, NULL as notes, NULL as documentation, CONCAT('/admission/applicants/', applications.id) as url, 0 as editable, leads.id as lead_id, applications.program_id as program_id");
    }

    private function interviews(User $actor): Builder
    {
        $q = DB::table('interviews')->join('applications', 'applications.id', '=', 'interviews.application_id')
            ->join('leads', 'leads.id', '=', 'applications.lead_id')
            ->leftJoin('users as pic_user', 'pic_user.id', '=', 'interviews.interviewer_id')
            ->leftJoin('schools', 'schools.id', '=', 'leads.school_id')->whereNull('leads.deleted_at')
            ->whereNotNull('interviews.starts_at');
        if (! $actor->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER)) {
            $q->where(fn (Builder $sub) => $sub->where('interviews.interviewer_id', $actor->id)
                ->orWhere('applications.assigned_user_id', $actor->id)->orWhere('leads.assigned_user_id', $actor->id));
        }

        return $q->selectRaw("CONCAT('interview:', interviews.id) as reference, NULL as manual_activity_id, 'interview' as source, 'Interview' as source_label, COALESCE(interviews.completed_at, interviews.starts_at) as occurred_at, CONCAT('Interview: ', leads.full_name) as title, 'interview_assistance' as type, NULL as description, pic_user.name as pic, interviews.interviewer_id as pic_id, schools.name as school, leads.school_id as school_id, leads.province as region, NULL as target_audience, NULL as participants, CASE WHEN interviews.status = 'completed' THEN 'completed' WHEN interviews.status = 'cancelled' THEN 'cancelled' WHEN interviews.status = 'in_progress' THEN 'in_progress' WHEN interviews.status = 'no_show' THEN 'cancelled' WHEN interviews.starts_at < ? THEN 'overdue' ELSE 'planned' END as status, interviews.status as result, interviews.notes as notes, NULL as documentation, CONCAT('/admission/interviews/', interviews.id) as url, 0 as editable, leads.id as lead_id, applications.program_id as program_id", [now()->toDateTimeString()]);
    }

    private function selection(User $actor): Builder
    {
        $q = DB::table('selection_results')->join('applications', 'applications.id', '=', 'selection_results.application_id')
            ->join('leads', 'leads.id', '=', 'applications.lead_id')
            ->leftJoin('users as pic_user', 'pic_user.id', '=', 'applications.assigned_user_id')
            ->leftJoin('schools', 'schools.id', '=', 'leads.school_id')->whereNull('leads.deleted_at');
        if (! $actor->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER)) {
            $q->where(fn (Builder $sub) => $sub->where('applications.assigned_user_id', $actor->id)->orWhere('leads.assigned_user_id', $actor->id));
        }

        return $q->selectRaw("CONCAT('selection:', selection_results.id) as reference, NULL as manual_activity_id, 'selection' as source, 'Hasil Seleksi' as source_label, COALESCE(selection_results.published_at, selection_results.decided_at) as occurred_at, CONCAT('Hasil seleksi: ', leads.full_name) as title, 'selection_activity' as type, NULL as description, pic_user.name as pic, applications.assigned_user_id as pic_id, schools.name as school, leads.school_id as school_id, leads.province as region, NULL as target_audience, NULL as participants, 'completed' as status, selection_results.outcome as result, NULL as notes, NULL as documentation, CONCAT('/admission/selection/', applications.id) as url, 0 as editable, leads.id as lead_id, applications.program_id as program_id");
    }

    private function registrations(User $actor): Builder
    {
        $q = DB::table('registrations')->join('applications', 'applications.id', '=', 'registrations.application_id')
            ->join('leads', 'leads.id', '=', 'applications.lead_id')
            ->leftJoin('users as pic_user', 'pic_user.id', '=', 'applications.assigned_user_id')
            ->leftJoin('schools', 'schools.id', '=', 'leads.school_id')->whereNull('leads.deleted_at');
        if (! $actor->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER)) {
            $q->where(fn (Builder $sub) => $sub->where('applications.assigned_user_id', $actor->id)->orWhere('leads.assigned_user_id', $actor->id));
        }

        return $q->selectRaw("CONCAT('registration:', registrations.id) as reference, NULL as manual_activity_id, 'registration' as source, 'Registrasi' as source_label, COALESCE(registrations.registered_at, registrations.created_at) as occurred_at, CONCAT('Registrasi: ', leads.full_name) as title, 'registration_assistance' as type, NULL as description, pic_user.name as pic, applications.assigned_user_id as pic_id, schools.name as school, leads.school_id as school_id, leads.province as region, NULL as target_audience, NULL as participants, CASE WHEN registrations.status = 'completed' OR registrations.status = 'registered' THEN 'completed' WHEN registrations.status = 'cancelled' THEN 'cancelled' ELSE 'planned' END as status, registrations.status as result, registrations.notes as notes, NULL as documentation, CONCAT('/admission/registrations/', registrations.id) as url, 0 as editable, leads.id as lead_id, applications.program_id as program_id");
    }

    private function payments(User $actor): Builder
    {
        $q = DB::table('payments')->join('payment_installments', 'payment_installments.id', '=', 'payments.payment_installment_id')
            ->join('payment_plans', 'payment_plans.id', '=', 'payment_installments.payment_plan_id')
            ->join('registrations', 'registrations.id', '=', 'payment_plans.registration_id')
            ->join('applications', 'applications.id', '=', 'registrations.application_id')
            ->join('leads', 'leads.id', '=', 'applications.lead_id')
            ->leftJoin('users as pic_user', 'pic_user.id', '=', 'payments.verified_by')
            ->leftJoin('schools', 'schools.id', '=', 'leads.school_id')->whereNull('leads.deleted_at')
            ->whereIn('payments.status', ['verified', 'refunded']);

        return $q->selectRaw("CONCAT('payment:', payments.id) as reference, NULL as manual_activity_id, 'payment' as source, 'Pembayaran' as source_label, COALESCE(payments.verified_at, payments.received_at) as occurred_at, 'Transaksi pembayaran diperbarui' as title, 'payment_reminder' as type, NULL as description, pic_user.name as pic, payments.verified_by as pic_id, schools.name as school, leads.school_id as school_id, leads.province as region, NULL as target_audience, NULL as participants, 'completed' as status, payments.status as result, NULL as notes, NULL as documentation, CONCAT('/admission/payments/', payment_plans.id) as url, 0 as editable, leads.id as lead_id, applications.program_id as program_id");
    }

    private function scopeLead(Builder $query, User $actor, string $column): void
    {
        if ($actor->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER)) {
            return;
        }
        $query->where($column, $actor->id);
    }

    private function localDay(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, 'Asia/Jakarta')->setTimezone(config('app.timezone'));
    }

    private function dateBoundary(CarbonImmutable $date): string
    {
        return $date->setTimezone(config('app.timezone'))->toDateTimeString();
    }
}

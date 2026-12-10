<?php

namespace App\Services;

use App\Models\Application;
use App\Models\User;
use App\Policies\MarsAccess;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Read-only, database-backed marketing and admission analytics. */
class MarketingAnalytics
{
    private const TZ = 'Asia/Jakarta';

    public function __construct(private readonly MarsAccess $access) {}

    public function build(User $actor, array $filters): array
    {
        [$from, $to] = $this->period($filters);
        $filters['from'] = $from->toDateString();
        $filters['to'] = $to->toDateString();

        $leads = $this->leadQuery($actor, $filters, $from, $to);
        $leadIds = (clone $leads)->select('leads.id');
        $applications = $this->applicationQuery($leadIds, $filters);
        $applicationIds = (clone $applications)->select('applications.id');
        $registrationQuery = DB::table('registrations')->whereIn('application_id', $applicationIds);
        $interviews = DB::table('interviews')->whereIn('application_id', $applicationIds);
        $publishedDecisions = $this->publishedDecisions($applicationIds);

        $counts = [
            'total_leads' => (clone $leads)->count(),
            'new_leads' => (clone $leads)->where('status', 'new_lead')->count(),
            'contacted_leads' => $this->reachedLeadCount($leads, ['contacted', 'joined_group', 'interested', 'considering', 'ready_to_apply', 'applied', 'registered']),
            'interested_leads' => $this->reachedLeadCount($leads, ['interested', 'considering', 'ready_to_apply', 'applied', 'registered']),
            'active_leads' => (clone $leads)->whereNotIn('status', ['applied', 'registered', 'not_interested', 'unresponsive'])->count(),
            'total_applicants' => (clone $applications)->distinct('lead_id')->count('lead_id'),
            'total_interviews' => (clone $interviews)->whereNotIn('status', ['cancelled'])->count(),
            'accepted_applicants' => (clone $publishedDecisions)->whereIn('outcome', ['accepted', 'conditionally_accepted'])->distinct('applications.lead_id')->count('applications.lead_id'),
            'registered_students' => (clone $registrationQuery)->where('registrations.status', 'registered')->distinct('applications.lead_id')->join('applications', 'applications.id', '=', 'registrations.application_id')->count('applications.lead_id'),
        ];

        $contacted = $counts['contacted_leads'];
        $interested = $counts['interested_leads'];
        $completedInterviewLeads = DB::table('interviews')->whereIn('application_id', $applicationIds)
            ->where('interviews.status', 'completed')->join('applications', 'applications.id', '=', 'interviews.application_id')
            ->distinct()->count('applications.lead_id');
        $finalDecisionApplications = (clone $publishedDecisions)->distinct('applications.id')->count('applications.id');
        $registeredLeads = (clone $registrationQuery)->where('registrations.status', 'registered')
            ->join('applications', 'applications.id', '=', 'registrations.application_id')->distinct()->count('applications.lead_id');

        $teamRows = $this->teamRows($leads, $applications, $applicationIds, $from, $to);
        $schoolRows = $this->schoolRows($leads, $applications, $registrationQuery);
        $sourceRows = $this->sourceRows($leads, $applications, $registrationQuery);
        $regions = $this->regionRows($leads, $registrationQuery);
        $followUps = $this->followUpMetrics($leadIds, $from, $to, $teamRows);
        $content = $this->contentMetrics($actor, $from, $to, $filters, $leads);
        $targets = $this->targetMetrics($actor, $filters, $from, $to);
        $finance = Gate::forUser($actor)->allows('mars.monitoring.finance')
            ? $this->financeMetrics($leadIds, $applicationIds, $from, $to)
            : null;

        $comparison = $this->comparison($actor, $filters, $from, $to);
        $metrics = [
            $this->metric('total_leads', 'Total Leads', $counts['total_leads'], $comparison['leads'], 'count', route('marketing.pipeline.index', $this->sourceFilters($filters))),
            $this->metric('new_leads', 'New Leads', $counts['new_leads'], null, 'count', route('marketing.pipeline.index', $this->sourceFilters($filters) + ['stage' => 'new_lead'])),
            $this->metric('contacted_leads', 'Contacted Leads', $counts['contacted_leads'], null, 'count', route('marketing.pipeline.index', $this->sourceFilters($filters) + ['stage' => 'contacted'])),
            $this->metric('interested_leads', 'Interested Leads', $counts['interested_leads'], null, 'count', route('marketing.pipeline.index', $this->sourceFilters($filters) + ['stage' => 'interested'])),
            $this->metric('active_leads', 'Active Leads', $counts['active_leads'], null, 'count', route('marketing.pipeline.index', $this->sourceFilters($filters))),
            $this->metric('total_applicants', 'Total Pendaftar', $counts['total_applicants'], $comparison['applicants'], 'count', route('admission.applicants.index')),
            $this->metric('total_interviews', 'Total Interview', $counts['total_interviews'], null, 'count', route('admission.interviews.index')),
            $this->metric('accepted_applicants', 'Lolos Seleksi', $counts['accepted_applicants'], null, 'count', route('admission.selection.index')),
            $this->metric('registered_students', 'Peserta Registrasi', $counts['registered_students'], $comparison['registrations'], 'count', route('admission.registrations.index')),
            $this->metric('lead_conversion_rate', 'Lead → Pendaftar', $this->rate($counts['total_applicants'], $counts['total_leads']), null, 'percent', null),
            $this->metric('registration_conversion_rate', 'Lead → Registrasi', $this->rate($counts['registered_students'], $counts['total_leads']), null, 'percent', null),
            $this->metric('target_achievement', 'Pencapaian Target', $targets['achievement'] ?? null, null, 'percent', null, isset($targets['achievement'])),
            $this->metric('followup_completion_rate', 'Follow-up Selesai', $followUps['completion_rate'], null, 'percent', route('marketing.followups.index')),
            $this->metric('overdue_followups', 'Follow-up Terlambat', $followUps['overdue'], null, 'count', route('marketing.followups.index', ['category' => 'overdue'])),
        ];
        if ($finance !== null) {
            $metrics[] = $this->metric('fully_paid_students', 'Peserta Lunas', $finance['fully_paid'], null, 'count', route('admission.payments.index', ['status' => 'paid']));
        }

        $result = [
            'filters' => $filters,
            'options' => $this->options($actor, $leads),
            'metrics' => $metrics,
            'funnel' => $this->funnel($counts['total_leads'], $contacted, $interested, $counts['total_applicants'], $completedInterviewLeads, $counts['accepted_applicants'], $registeredLeads, $finance['fully_paid'] ?? null),
            'trends' => $this->trends($leads, $applications, $registrationQuery, $from, $to),
            'sources' => $sourceRows,
            'team' => ['rows' => $teamRows, 'trend' => []],
            'schools' => $schoolRows,
            'regions' => $regions,
            'followUps' => $followUps,
            'content' => $content,
            'targets' => $targets,
            'admission' => [
                'applicants' => $counts['total_applicants'],
                'verified' => (clone $applications)->where('status', 'verified')->distinct('lead_id')->count('lead_id'),
                'interviews_scheduled' => (clone $interviews)->whereIn('status', ['scheduled', 'rescheduled'])->count(),
                'interviews_completed' => (clone $interviews)->where('status', 'completed')->count(),
                'accepted' => (clone $publishedDecisions)->where('outcome', 'accepted')->distinct('applications.lead_id')->count('applications.lead_id'),
                'conditionally_accepted' => (clone $publishedDecisions)->where('outcome', 'conditionally_accepted')->distinct('applications.lead_id')->count('applications.lead_id'),
                'rejected' => (clone $publishedDecisions)->where('outcome', 'rejected')->distinct('applications.lead_id')->count('applications.lead_id'),
                'registered' => $counts['registered_students'],
                'withdrawn' => (clone $applications)->where('status', 'withdrawn')->distinct('lead_id')->count('lead_id'),
                'acceptance_rate' => $this->rate($counts['accepted_applicants'], $finalDecisionApplications),
                'registration_completion_rate' => $this->rate($counts['registered_students'], $counts['accepted_applicants']),
            ],
            'finance' => $finance,
            'attribution' => 'PIC Marketing memakai assigned_user_id saat ini pada Lead. Riwayat perubahan PIC tidak tersedia sebagai snapshot historis.',
        ];

        return $result;
    }

    public function exportRows(User $actor, array $filters): array
    {
        $data = $this->build($actor, $filters);
        $rows = [['Jenis', 'Indikator', 'Nilai', 'Periode', 'Perbandingan']];
        foreach ($data['metrics'] as $metric) {
            $rows[] = ['KPI', $metric['label'], $metric['available'] ? ($metric['value'] ?? 'N/A') : 'Belum dikonfigurasi', $data['filters']['from'].' sampai '.$data['filters']['to'], $metric['previous'] ?? 'N/A'];
        }
        foreach ($data['funnel'] as $item) {
            $rows[] = ['Funnel', $item['label'], $item['value'] ?? 'N/A', $data['filters']['from'].' sampai '.$data['filters']['to'], $item['conversion_rate'] === null ? 'N/A' : $item['conversion_rate'].'%'];
        }
        foreach ($data['sources'] as $item) {
            $rows[] = ['Sumber Lead', $item['label'], $item['leads'], $data['filters']['from'].' sampai '.$data['filters']['to'], 'Registrasi '.$item['registrations']];
        }
        foreach ($data['team']['rows'] as $item) {
            $rows[] = ['PIC Marketing', $item['name'], $item['leads'], $data['filters']['from'].' sampai '.$data['filters']['to'], 'Registrasi '.$item['registrations']];
        }
        foreach ($data['schools'] as $item) {
            $rows[] = ['Sekolah', $item['name'], $item['leads'], $data['filters']['from'].' sampai '.$data['filters']['to'], 'Registrasi '.$item['registrations']];
        }

        return $rows;
    }

    private function leadQuery(User $actor, array $filters, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): Builder
    {
        $query = $this->access->leads($actor);
        if ($from && $to) {
            $query->where('leads.created_at', '>=', $this->dbTime($from->startOfDay()))
                ->where('leads.created_at', '<', $this->dbTime($to->addDay()->startOfDay()));
        }
        foreach (['pic' => 'assigned_user_id', 'school' => 'school_id', 'program' => 'program_id', 'period' => 'admission_period_id', 'source' => 'lead_source_id', 'province' => 'province'] as $key => $column) {
            if (filled($filters[$key] ?? null)) {
                $query->where('leads.'.$column, $filters[$key]);
            }
        }
        if (filled($filters['city'] ?? null)) {
            $query->whereExists(fn ($schools) => $schools->selectRaw('1')->from('schools')
                ->whereColumn('schools.id', 'leads.school_id')->where('schools.city', $filters['city']));
        }
        if (filled($filters['stage'] ?? null)) {
            $stage = $filters['stage'];
            $statuses = $stage === 'contacted' ? ['contacted', 'joined_group'] : [$stage];
            $query->whereIn('leads.status', $statuses);
        }
        if (filled($filters['applicant_status'] ?? null)) {
            $query->whereExists(fn ($apps) => $apps->selectRaw('1')->from('applications')
                ->whereColumn('applications.lead_id', 'leads.id')->where('applications.status', $filters['applicant_status']));
        }

        return $query;
    }

    private function applicationQuery($leadIds, array $filters)
    {
        return DB::table('applications')->whereIn('applications.lead_id', $leadIds)
            ->when(filled($filters['program'] ?? null), fn ($q) => $q->where('applications.program_id', $filters['program']))
            ->when(filled($filters['period'] ?? null), fn ($q) => $q->where('applications.admission_period_id', $filters['period']))
            ->when(filled($filters['applicant_status'] ?? null), fn ($q) => $q->where('applications.status', $filters['applicant_status']));
    }

    private function publishedDecisions($applicationIds)
    {
        $latest = $this->latestPublishedDecisionIds($applicationIds);

        return DB::table('selection_results as decisions')->joinSub($latest, 'latest', 'latest.id', '=', 'decisions.id')
            ->join('applications', 'applications.id', '=', 'decisions.application_id');
    }

    private function latestPublishedDecisionIds($applicationIds)
    {
        return DB::table('selection_results')->selectRaw('MAX(id) as id')
            ->whereIn('application_id', $applicationIds)
            ->whereNotNull('published_at')
            ->groupBy('application_id');
    }

    private function metric(string $key, string $label, int|float|null $value, int|float|null $previous, string $format, ?string $href, bool $available = true): array
    {
        $change = $value !== null && $previous !== null ? $value - $previous : null;
        $changePercent = $change !== null && $previous !== 0 ? round(($change / $previous) * 100, 1) : null;

        return compact('key', 'label', 'value', 'previous', 'change', 'changePercent', 'available', 'format', 'href') + ['change_percent' => $changePercent];
    }

    private function rate(int|float $numerator, int|float $denominator): ?float
    {
        return $denominator > 0 ? round(($numerator / $denominator) * 100, 1) : null;
    }

    private function funnel(int $leads, int $contacted, int $interested, int $applicants, int $interviewed, int $accepted, int $registered, ?int $paid): array
    {
        $values = [
            ['leads', 'Total Leads', $leads], ['contacted', 'Contacted', $contacted], ['interested', 'Interested', $interested],
            ['applicants', 'Pendaftar', $applicants], ['interview_completed', 'Interview Completed', $interviewed],
            ['accepted', 'Accepted', $accepted], ['registered', 'Registered', $registered],
        ];
        if ($paid !== null) {
            $values[] = ['fully_paid', 'Fully Paid', $paid];
        }
        $previous = null;
        $result = [];
        foreach ($values as [$key, $label, $value]) {
            // If the data cannot establish a consistent cohort progression, avoid misleading rates.
            $consistent = $previous === null || $value <= $previous;
            $conversion = $previous === null || ! $consistent ? null : $this->rate($value, $previous);
            $result[] = ['key' => $key, 'label' => $label, 'value' => $value, 'conversion_rate' => $conversion,
                'dropoff_rate' => $previous === null || ! $consistent ? null : round(100 - ($conversion ?? 0), 1)];
            $previous = $value;
        }

        return $result;
    }

    /**
     * Cumulative lead milestone count within the selected lead-created cohort.
     * A current later stage is evidence that the lead passed earlier funnel stages;
     * status history preserves that evidence after a lead moves or exits a stage.
     */
    private function reachedLeadCount(Builder $leads, array $statuses): int
    {
        return (clone $leads)->where(function ($query) use ($statuses): void {
            $query->whereIn('leads.status', $statuses)
                ->orWhereExists(fn ($history) => $history->selectRaw('1')->from('lead_status_histories')
                    ->whereColumn('lead_status_histories.lead_id', 'leads.id')
                    ->whereIn('lead_status_histories.to_status', $statuses));
        })->count();
    }

    private function trends(Builder $leads, $applications, $registrations, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $labels = [];
        $leadCounts = [];
        $appCounts = [];
        $registrationCounts = [];
        $leadTrend = (clone $leads)->selectRaw('DATE(leads.created_at) as day, COUNT(*) as total')->groupBy('day')->pluck('total', 'day');
        $applicationTrend = (clone $applications)->selectRaw('DATE(applications.submitted_at) as day, COUNT(DISTINCT applications.lead_id) as total')->whereBetween('applications.submitted_at', [$this->dbTime($from->startOfDay()), $this->dbTime($to->endOfDay())])->groupBy('day')->pluck('total', 'day');
        $registrationTrend = (clone $registrations)->join('applications', 'applications.id', '=', 'registrations.application_id')
            ->selectRaw('DATE(registrations.registered_at) as day, COUNT(DISTINCT applications.lead_id) as total')->where('registrations.status', 'registered')
            ->whereBetween('registrations.registered_at', [$this->dbTime($from->startOfDay()), $this->dbTime($to->endOfDay())])->groupBy('day')->pluck('total', 'day');
        for ($day = $from; $day <= $to; $day = $day->addDay()) {
            $key = $day->toDateString();
            $labels[] = $day->format('d/m');
            $leadCounts[] = (int) ($leadTrend[$key] ?? 0);
            $appCounts[] = (int) ($applicationTrend[$key] ?? 0);
            $registrationCounts[] = (int) ($registrationTrend[$key] ?? 0);
        }

        return ['labels' => $labels, 'leads' => $leadCounts, 'applicants' => $appCounts, 'registrations' => $registrationCounts];
    }

    private function sourceRows(Builder $leads, $applications, $registrations): array
    {
        $rows = (clone $leads)->leftJoin('lead_sources', 'lead_sources.id', '=', 'leads.lead_source_id')
            ->selectRaw('leads.lead_source_id as id, COALESCE(lead_sources.name, ?) as label, COUNT(DISTINCT leads.id) as leads', ['Tidak diketahui'])
            ->groupBy('leads.lead_source_id', 'lead_sources.name')->orderByDesc('leads')->get();
        $appCounts = (clone $applications)->join('leads', 'leads.id', '=', 'applications.lead_id')
            ->selectRaw('leads.lead_source_id as id, COUNT(DISTINCT leads.id) as total')->groupBy('leads.lead_source_id')->pluck('total', 'id');
        $registrationCounts = (clone $registrations)->where('registrations.status', 'registered')->join('applications', 'applications.id', '=', 'registrations.application_id')
            ->join('leads', 'leads.id', '=', 'applications.lead_id')->selectRaw('leads.lead_source_id as id, COUNT(DISTINCT leads.id) as total')->groupBy('leads.lead_source_id')->pluck('total', 'id');

        return $rows->map(fn ($row) => ['id' => $row->id, 'label' => $row->label, 'leads' => (int) $row->leads,
            'applicants' => (int) ($appCounts[$row->id ?? ''] ?? 0), 'registrations' => (int) ($registrationCounts[$row->id ?? ''] ?? 0),
            'conversion_rate' => $this->rate((int) ($registrationCounts[$row->id ?? ''] ?? 0), (int) $row->leads)])->all();
    }

    private function teamRows(Builder $leads, $applications, $applicationIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $groups = (clone $leads)->leftJoin('users', 'users.id', '=', 'leads.assigned_user_id')
            ->selectRaw('leads.assigned_user_id as user_id, COALESCE(users.name, ?) as name, COUNT(DISTINCT leads.id) as leads, SUM(CASE WHEN leads.status = ? THEN 1 ELSE 0 END) as new_leads, SUM(CASE WHEN leads.last_contact_at IS NOT NULL THEN 1 ELSE 0 END) as contacted', ['Belum ditugaskan', 'new_lead'])
            ->groupBy('leads.assigned_user_id', 'users.name')->orderByDesc('leads')->get()->keyBy(fn ($row) => (string) ($row->user_id ?? 0));
        $idsByPic = (clone $leads)->select('id', 'assigned_user_id')->get()->groupBy(fn ($lead) => (string) ($lead->assigned_user_id ?? 0));
        $followups = DB::table('follow_ups')->join('leads', 'leads.id', '=', 'follow_ups.lead_id')
            ->whereIn('follow_ups.lead_id', (clone $leads)->select('leads.id'))
            ->whereBetween('follow_ups.due_at', [$this->dbTime($from->startOfDay()), $this->dbTime($to->endOfDay())])
            ->selectRaw('leads.assigned_user_id as user_id, COUNT(*) as total, SUM(CASE WHEN follow_ups.status = ? THEN 1 ELSE 0 END) as completed, SUM(CASE WHEN follow_ups.status = ? AND follow_ups.due_at < ? THEN 1 ELSE 0 END) as overdue', ['completed', 'scheduled', $this->dbTime(now(self::TZ))])
            ->groupBy('leads.assigned_user_id')->get()->keyBy(fn ($row) => (string) ($row->user_id ?? 0));
        $appCounts = (clone $applications)->join('leads', 'leads.id', '=', 'applications.lead_id')
            ->selectRaw('leads.assigned_user_id as user_id, COUNT(DISTINCT leads.id) as applicants')->groupBy('leads.assigned_user_id')->pluck('applicants', 'user_id');
        $interviewCounts = DB::table('interviews')->join('applications', 'applications.id', '=', 'interviews.application_id')->join('leads', 'leads.id', '=', 'applications.lead_id')
            ->whereIn('interviews.application_id', $applicationIds)->where('interviews.status', '<>', 'cancelled')
            ->selectRaw('leads.assigned_user_id as user_id, COUNT(*) as total')->groupBy('leads.assigned_user_id')->pluck('total', 'user_id');
        $registrationCounts = DB::table('registrations')->join('applications', 'applications.id', '=', 'registrations.application_id')->join('leads', 'leads.id', '=', 'applications.lead_id')
            ->whereIn('applications.lead_id', (clone $leads)->select('leads.id'))->where('registrations.status', 'registered')
            ->selectRaw('leads.assigned_user_id as user_id, COUNT(DISTINCT leads.id) as total')->groupBy('leads.assigned_user_id')->pluck('total', 'user_id');
        $latestPublished = $this->latestPublishedDecisionIds($applicationIds);
        $acceptedCounts = DB::table('selection_results as decision')->joinSub($latestPublished, 'latest', 'latest.id', '=', 'decision.id')
            ->join('applications', 'applications.id', '=', 'decision.application_id')->join('leads', 'leads.id', '=', 'applications.lead_id')
            ->whereIn('decision.outcome', ['accepted', 'conditionally_accepted'])
            ->selectRaw('leads.assigned_user_id as user_id, COUNT(DISTINCT leads.id) as total')->groupBy('leads.assigned_user_id')->pluck('total', 'user_id');

        return $groups->map(function ($row, $key) use ($followups, $appCounts, $interviewCounts, $registrationCounts, $acceptedCounts) {
            $follow = $followups[$key] ?? null;
            $leadCount = (int) $row->leads;
            $applicantCount = (int) ($appCounts[$row->user_id ?? ''] ?? 0);
            $registrationCount = (int) ($registrationCounts[$row->user_id ?? ''] ?? 0);
            $followCount = (int) ($follow?->total ?? 0);
            $completed = (int) ($follow?->completed ?? 0);

            return ['user_id' => $row->user_id, 'name' => $row->name, 'leads' => $leadCount,
                'new_leads' => (int) $row->new_leads, 'contacted' => (int) $row->contacted,
                'followups' => $followCount, 'followups_completed' => $completed, 'followups_overdue' => (int) ($follow?->overdue ?? 0),
                'applicants' => $applicantCount, 'interviews' => (int) ($interviewCounts[$row->user_id ?? ''] ?? 0),
                'accepted' => (int) ($acceptedCounts[$row->user_id ?? ''] ?? 0), 'registrations' => $registrationCount,
                'lead_conversion_rate' => $this->rate($applicantCount, $leadCount),
                'registration_conversion_rate' => $this->rate($registrationCount, $leadCount),
                'followup_completion_rate' => $this->rate($completed, $followCount)];
        })->values()->all();
    }

    private function schoolRows(Builder $leads, $applications, $registrations): array
    {
        $base = (clone $leads)->leftJoin('schools', 'schools.id', '=', 'leads.school_id')
            ->selectRaw('leads.school_id, COALESCE(schools.name, ?) as name, schools.city, leads.province, COUNT(DISTINCT leads.id) as leads', ['Tidak diketahui'])
            ->groupBy('leads.school_id', 'schools.name', 'schools.city', 'leads.province')->orderByDesc('leads')->limit(100)->get();
        $apps = (clone $applications)->join('leads', 'leads.id', '=', 'applications.lead_id')->selectRaw('leads.school_id, COUNT(DISTINCT leads.id) as total')->groupBy('leads.school_id')->pluck('total', 'school_id');
        $regs = (clone $registrations)->where('registrations.status', 'registered')->join('applications', 'applications.id', '=', 'registrations.application_id')->join('leads', 'leads.id', '=', 'applications.lead_id')->selectRaw('leads.school_id, COUNT(DISTINCT leads.id) as total')->groupBy('leads.school_id')->pluck('total', 'school_id');

        return $base->map(fn ($row) => ['school_id' => $row->school_id, 'name' => $row->name, 'city' => $row->city, 'province' => $row->province,
            'leads' => (int) $row->leads, 'applicants' => (int) ($apps[$row->school_id ?? ''] ?? 0), 'registrations' => (int) ($regs[$row->school_id ?? ''] ?? 0),
            'conversion_rate' => $this->rate((int) ($regs[$row->school_id ?? ''] ?? 0), (int) $row->leads)])->all();
    }

    private function regionRows(Builder $leads, $registrations): array
    {
        $base = (clone $leads)->selectRaw('COALESCE(province, ?) as label, COUNT(DISTINCT leads.id) as leads', ['Tidak diketahui'])
            ->groupBy('province')->orderByDesc('leads')->limit(50)->get()->keyBy('label');
        $regs = (clone $registrations)->where('registrations.status', 'registered')->join('applications', 'applications.id', '=', 'registrations.application_id')->join('leads', 'leads.id', '=', 'applications.lead_id')
            ->selectRaw('COALESCE(leads.province, ?) as label, COUNT(DISTINCT leads.id) as total', ['Tidak diketahui'])->groupBy('leads.province')->pluck('total', 'label');

        return $base->map(fn ($row, $label) => ['label' => $label, 'leads' => (int) $row->leads, 'registrations' => (int) ($regs[$label] ?? 0), 'conversion_rate' => $this->rate((int) ($regs[$label] ?? 0), (int) $row->leads)])->values()->all();
    }

    private function followUpMetrics($leadIds, CarbonImmutable $from, CarbonImmutable $to, array $teamRows): array
    {
        $range = DB::table('follow_ups')->whereIn('lead_id', $leadIds)->whereBetween('due_at', [$this->dbTime($from->startOfDay()), $this->dbTime($to->endOfDay())]);
        $scheduled = (clone $range)->where('status', '<>', 'cancelled')->count();
        $completed = (clone $range)->where('status', 'completed')->count();
        $pending = (clone $range)->where('status', 'scheduled')->count();
        $overdue = (clone $range)->where('status', 'scheduled')->where('due_at', '<', $this->dbTime(now(self::TZ)))->count();
        $cancelled = (clone $range)->where('status', 'cancelled')->count();
        $outcomes = DB::table('follow_ups')->whereIn('lead_id', $leadIds)->whereBetween('due_at', [$this->dbTime($from->startOfDay()), $this->dbTime($to->endOfDay())])
            ->selectRaw('COALESCE(result, ?) as label, COUNT(*) as total', ['Belum dicatat'])->groupBy('result')->pluck('total', 'label')->all();
        $neverContacted = DB::table('leads')->whereIn('id', $leadIds)->whereNull('last_contact_at')->count();
        $noNext = DB::table('leads')->whereIn('id', $leadIds)->whereNull('next_follow_up_at')->count();
        $trend = (clone $range)->selectRaw('DATE(due_at) as day, COUNT(*) as scheduled, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed', ['completed'])->groupBy('day')->orderBy('day')->get()->keyBy('day');
        $labels = $planned = $done = [];
        for ($day = $from; $day <= $to; $day = $day->addDay()) {
            $labels[] = $day->format('d/m');
            $planned[] = (int) ($trend[$day->toDateString()]->scheduled ?? 0);
            $done[] = (int) ($trend[$day->toDateString()]->completed ?? 0);
        }

        return ['scheduled' => $scheduled, 'completed' => $completed, 'pending' => $pending, 'overdue' => $overdue, 'cancelled' => $cancelled,
            'completion_rate' => $this->rate($completed, $scheduled), 'never_contacted' => $neverContacted, 'no_next_followup' => $noNext,
            'outcomes' => collect($outcomes)->map(fn ($value, $key) => ['label' => $key, 'value' => (int) $value])->values()->all(),
            'trend' => ['labels' => $labels, 'scheduled' => $planned, 'completed' => $done], 'team' => $teamRows];
    }

    private function targetMetrics(User $actor, array $filters, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $targets = DB::table('marketing_targets')
            ->join('programs', 'programs.id', '=', 'marketing_targets.program_id')
            ->join('admission_periods', 'admission_periods.id', '=', 'marketing_targets.admission_period_id')
            ->where('marketing_targets.is_active', true)
            ->where('marketing_targets.window_starts_on', '<=', $to->toDateString())
            ->where('marketing_targets.window_ends_on', '>=', $from->toDateString())
            ->when(filled($filters['period'] ?? null), fn ($query) => $query->where('marketing_targets.admission_period_id', $filters['period']))
            ->when(filled($filters['program'] ?? null), fn ($query) => $query->where('marketing_targets.program_id', $filters['program']))
            ->orderBy('admission_periods.year')->orderBy('programs.name')->orderBy('marketing_targets.metric')
            ->get([
                'marketing_targets.id', 'marketing_targets.metric', 'marketing_targets.target_value',
                'marketing_targets.window_starts_on', 'marketing_targets.window_ends_on',
                'marketing_targets.admission_period_id', 'marketing_targets.program_id',
                'programs.name as program_name', 'admission_periods.name as period_name',
            ]);

        if ($targets->isEmpty()) {
            return ['status' => 'not_configured', 'message' => 'Target belum dikonfigurasi pada data master.'];
        }

        $items = [];
        $actualSum = 0;
        $targetSum = 0;
        foreach ($targets as $target) {
            $start = CarbonImmutable::parse($target->window_starts_on, self::TZ)->max($from)->startOfDay();
            $end = CarbonImmutable::parse($target->window_ends_on, self::TZ)->min($to)->endOfDay();
            $leadIds = $this->access->leads($actor)
                ->where('leads.admission_period_id', $target->admission_period_id)
                ->where('leads.program_id', $target->program_id)
                ->where('leads.created_at', '>=', $this->dbTime($start))
                ->where('leads.created_at', '<=', $this->dbTime($end))
                ->select('leads.id');

            $actual = match ($target->metric) {
                'leads' => (clone $leadIds)->count(),
                'applicants' => DB::table('applications')->whereIn('lead_id', $leadIds)
                    ->whereBetween('submitted_at', [$this->dbTime($start), $this->dbTime($end)])
                    ->distinct('lead_id')->count('lead_id'),
                'registrations' => DB::table('registrations')->join('applications', 'applications.id', '=', 'registrations.application_id')
                    ->whereIn('applications.lead_id', $leadIds)->where('registrations.status', 'registered')
                    ->whereBetween('registrations.registered_at', [$this->dbTime($start), $this->dbTime($end)])
                    ->distinct('applications.lead_id')->count('applications.lead_id'),
                'follow_ups' => DB::table('follow_ups')->whereIn('lead_id', $leadIds)->where('status', 'completed')
                    ->whereBetween('completed_at', [$this->dbTime($start), $this->dbTime($end)])->count(),
                default => 0,
            };
            $targetValue = (int) $target->target_value;
            $percentage = round(($actual / $targetValue) * 100, 1);
            $items[] = [
                'label' => $target->program_name.' · '.$target->period_name.' · '.str_replace('_', ' ', ucfirst($target->metric)),
                'actual' => $actual, 'target' => $targetValue, 'percentage' => $percentage,
                'remaining' => max(0, $targetValue - $actual),
            ];
            $actualSum += $actual;
            $targetSum += $targetValue;
        }

        return ['status' => 'configured', 'items' => $items, 'achievement' => round(($actualSum / $targetSum) * 100, 1)];
    }

    private function contentMetrics(User $actor, CarbonImmutable $from, CarbonImmutable $to, array $filters, Builder $leads): array
    {
        $query = DB::table('content_plans')->whereBetween('content_plans.scheduled_at', [$this->dbTime($from->startOfDay()), $this->dbTime($to->endOfDay())]);
        if (filled($filters['pic'] ?? null)) {
            $query->where('content_plans.assigned_user_id', $filters['pic']);
        }
        $assignees = $this->access->scopedUserIds($actor);
        if ($assignees !== null) {
            $query->whereIn('content_plans.assigned_user_id', $assignees);
        }
        $total = (clone $query)->count();
        $published = (clone $query)->whereNotNull('published_at')->where('status', 'published')->count();
        $scheduled = (clone $query)->whereNotNull('scheduled_at')->whereNotIn('status', ['cancelled'])->count();
        $overdue = (clone $query)->whereNotNull('scheduled_at')->whereNull('published_at')->where('status', '<>', 'cancelled')->where('scheduled_at', '<', $this->dbTime(now(self::TZ)))->count();
        $byCategory = (clone $query)->leftJoin('content_categories', 'content_categories.id', '=', 'content_plans.content_category_id')->selectRaw('COALESCE(content_categories.name, ?) as label, COUNT(*) as value', ['Tidak diketahui'])->groupBy('content_categories.name')->pluck('value', 'label')->all();
        $byChannel = (clone $query)->selectRaw('COALESCE(distribution_channel, ?) as label, COUNT(*) as value', ['Belum ditentukan'])->groupBy('distribution_channel')->pluck('value', 'label')->all();
        $trend = (clone $query)->selectRaw('DATE(scheduled_at) as day, COUNT(*) as planned, SUM(CASE WHEN status = ? AND published_at IS NOT NULL THEN 1 ELSE 0 END) as published', ['published'])->groupBy('day')->orderBy('day')->get()->keyBy('day');
        $labels = $plans = $publishedTrend = [];
        for ($day = $from; $day <= $to; $day = $day->addDay()) {
            $labels[] = $day->format('d/m');
            $plans[] = (int) ($trend[$day->toDateString()]->planned ?? 0);
            $publishedTrend[] = (int) ($trend[$day->toDateString()]->published ?? 0);
        }

        return ['planned' => $total, 'scheduled' => $scheduled, 'published' => $published, 'overdue' => $overdue,
            'publication_rate' => $this->rate($published, $scheduled), 'by_category' => collect($byCategory)->map(fn ($value, $label) => ['label' => $label, 'value' => (int) $value])->values()->all(),
            'by_channel' => collect($byChannel)->map(fn ($value, $label) => ['label' => $label, 'value' => (int) $value])->values()->all(),
            'trend' => ['labels' => $labels, 'planned' => $plans, 'published' => $publishedTrend]];
    }

    private function financeMetrics($leadIds, $applicationIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $plans = DB::table('payment_plans')->join('registrations', 'registrations.id', '=', 'payment_plans.registration_id')
            ->whereIn('registrations.application_id', $applicationIds)->whereNull('payment_plans.cancelled_at')
            ->select('payment_plans.*', 'registrations.application_id')->get();
        $planIds = $plans->pluck('id');
        $paidByPlan = DB::table('payments')->join('payment_installments', 'payment_installments.id', '=', 'payments.payment_installment_id')
            ->whereIn('payment_installments.payment_plan_id', $planIds)->whereIn('payments.status', ['verified', 'refunded'])
            ->selectRaw('payment_installments.payment_plan_id, SUM(CASE WHEN payments.status = ? THEN payments.amount ELSE -payments.amount END) as net_paid, SUM(CASE WHEN payments.status = ? THEN payments.amount ELSE 0 END) as verified, SUM(CASE WHEN payments.status = ? THEN payments.amount ELSE 0 END) as refunded', ['verified', 'verified', 'refunded'])
            ->groupBy('payment_installments.payment_plan_id')->get()->keyBy('payment_plan_id');
        $totalBilled = 0.0;
        $verified = 0.0;
        $receivable = 0.0;
        $paidCount = 0;
        $partial = 0;
        $unpaid = 0;
        $overdue = 0;
        foreach ($plans as $plan) {
            $gross = (float) $plan->tuition_fee + (float) $plan->registration_fee + (float) $plan->additional_fee;
            $discount = (float) $plan->discount_amount + (float) $plan->early_bird_discount + (float) $plan->scholarship_amount;
            $bill = max(0, $gross - $discount);
            $payment = $paidByPlan[$plan->id] ?? null;
            $net = max(0, (float) ($payment?->net_paid ?? 0));
            $totalBilled += $bill;
            $verified += $net;
            $receivable += max(0, $bill - $net);
            $paidCount += (int) ($bill === 0.0 || $net >= $bill);
            $partial += (int) ($net > 0 && $net < $bill);
            $unpaid += (int) ($net <= 0 && $bill > 0);
            if ($plan->payment_deadline && $plan->payment_deadline < now(self::TZ)->toDateString() && $net < $bill) {
                $overdue++;
            }
        }
        $payments = DB::table('payments')->join('payment_installments', 'payment_installments.id', '=', 'payments.payment_installment_id')
            ->whereIn('payment_installments.payment_plan_id', $planIds)->whereIn('payments.status', ['verified', 'refunded'])
            ->whereBetween('payments.verified_at', [$this->dbTime($from->startOfDay()), $this->dbTime($to->endOfDay())])
            ->selectRaw('SUM(CASE WHEN payments.status = ? THEN payments.amount ELSE -payments.amount END) as net', ['verified'])->value('net');

        return ['billed' => round($totalBilled, 2), 'verified_net' => round($verified, 2), 'outstanding' => round($receivable, 2),
            'fully_paid' => $paidCount, 'installments' => $partial, 'unpaid' => $unpaid, 'overdue' => $overdue,
            'collection_rate' => $totalBilled > 0 ? round(($verified / $totalBilled) * 100, 1) : null, 'verified_net_in_period' => round((float) ($payments ?? 0), 2)];
    }

    private function options(User $actor, Builder $leads): array
    {
        $options = [
            'pic' => (clone $leads)->join('users', 'users.id', '=', 'leads.assigned_user_id')->distinct()->orderBy('users.name')->pluck('users.name', 'users.id')->all(),
            'school' => (clone $leads)->whereNotNull('school_id')->join('schools', 'schools.id', '=', 'leads.school_id')->distinct()->orderBy('schools.name')->pluck('schools.name', 'schools.id')->all(),
            'province' => (clone $leads)->whereNotNull('province')->distinct()->orderBy('province')->pluck('province', 'province')->all(),
            'city' => (clone $leads)->whereNotNull('school_id')->join('schools', 'schools.id', '=', 'leads.school_id')->whereNotNull('schools.city')->distinct()->orderBy('schools.city')->pluck('schools.city', 'schools.city')->all(),
            'program' => (clone $leads)->whereNotNull('program_id')->join('programs', 'programs.id', '=', 'leads.program_id')->distinct()->orderBy('programs.name')->pluck('programs.name', 'programs.id')->all(),
            'period' => (clone $leads)->join('admission_periods', 'admission_periods.id', '=', 'leads.admission_period_id')->distinct()->orderByDesc('admission_periods.year')->pluck('admission_periods.name', 'admission_periods.id')->all(),
            'source' => (clone $leads)->whereNotNull('lead_source_id')->join('lead_sources', 'lead_sources.id', '=', 'leads.lead_source_id')->distinct()->orderBy('lead_sources.name')->pluck('lead_sources.name', 'lead_sources.id')->all(),
            'stage' => config('lead-pipeline.stages'),
            'applicant_status' => Application::STATUSES,
        ];
        if (! $actor->hasAnyRole('super_admin', 'marketing_manager')) {
            $options['pic'] = [$actor->id => $actor->name];
        }

        return $options;
    }

    private function comparison(User $actor, array $filters, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = $from->diffInDays($to) + 1;
        $previousTo = $from->subDay();
        $previousFrom = $previousTo->subDays($days - 1);
        $query = $this->leadQuery($actor, $filters, $previousFrom, $previousTo);
        $ids = (clone $query)->select('leads.id');
        $apps = DB::table('applications')->whereIn('lead_id', $ids)->when(filled($filters['program'] ?? null), fn ($q) => $q->where('program_id', $filters['program']))
            ->when(filled($filters['period'] ?? null), fn ($q) => $q->where('admission_period_id', $filters['period']))
            ->when(filled($filters['applicant_status'] ?? null), fn ($q) => $q->where('status', $filters['applicant_status']));
        $regs = DB::table('registrations')->whereIn('application_id', (clone $apps)->select('id'))->where('registrations.status', 'registered')
            ->join('applications', 'applications.id', '=', 'registrations.application_id')->distinct()->count('applications.lead_id');

        return ['leads' => $query->count(), 'applicants' => (clone $apps)->distinct('lead_id')->count('lead_id'), 'registrations' => $regs];
    }

    private function period(array $filters): array
    {
        $today = now(self::TZ)->toImmutable();
        $from = isset($filters['from']) && $filters['from'] !== '' ? CarbonImmutable::parse($filters['from'], self::TZ) : $today->startOfMonth();
        $to = isset($filters['to']) && $filters['to'] !== '' ? CarbonImmutable::parse($filters['to'], self::TZ) : $today->endOfDay();

        return [$from->startOfDay(), $to->startOfDay()];
    }

    private function dbTime(CarbonInterface $time): string
    {
        return $time->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }

    private function sourceFilters(array $filters): array
    {
        return array_filter(['from' => $filters['from'] ?? null, 'to' => $filters['to'] ?? null, 'pic' => $filters['pic'] ?? null,
            'school' => $filters['school'] ?? null, 'program' => $filters['program'] ?? null, 'period' => $filters['period'] ?? null,
            'source' => $filters['source'] ?? null, 'stage' => $filters['stage'] ?? null], fn ($value) => filled($value));
    }
}

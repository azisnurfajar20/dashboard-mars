<?php

namespace App\Http\Controllers;

use App\Models\AdmissionInterview;
use App\Models\User;
use App\Policies\MarsAccess;
use App\Services\AdmissionAssessment;
use App\Services\MarketingWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdmissionInterviewController extends Controller
{
    public function __construct(private AdmissionAssessment $assessment, private MarketingWorkspace $workspace, private MarsAccess $access) {}

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $rows = $this->listing($filters, $request->user());
        $calendar = ($filters['view'] ?? 'list') === 'calendar';
        $entries = $calendar ? $rows->get() : $rows->paginate(25)->withQueryString();
        $days = [];
        $month = null;
        if ($calendar) {
            $month = CarbonImmutable::parse($filters['date'] ?? 'today', MarketingWorkspace::TIMEZONE)->startOfMonth();
            $last = $month->endOfMonth()->endOfWeek()->startOfDay();
            for ($day = $month->startOfWeek(); $day->lte($last); $day = $day->addDay()) {
                $days[] = $day;
            }
        }

        return view('admission.interviews.index', ['entries' => $entries, 'filters' => $filters,
            'calendar' => $calendar, 'days' => $days, 'month' => $month,
            'interviewers' => $this->assessment->interviewers()->orderBy('name')->pluck('name', 'id')]);
    }

    public function export(Request $request)
    {
        $rows = $this->listing($this->filters($request), $request->user())->cursor()->map(fn (AdmissionInterview $entry) => [
            $entry->registration_number, $entry->full_name, $entry->program_name,
            $entry->starts_at?->setTimezone(MarketingWorkspace::TIMEZONE)->format('d/m/Y H:i'),
            $entry->interviewer_name, $entry->status, $entry->score, $entry->recommendation,
        ]);

        return $this->assessment->csv('hasil-interview.csv', ['Nomor pendaftaran', 'Nama', 'Program', 'Jadwal WIB', 'Interviewer', 'Status', 'Nilai', 'Rekomendasi'], $rows);
    }

    public function create(Request $request)
    {
        $selected = $request->validate(['application_id' => 'nullable|integer|exists:applications,id'])['application_id'] ?? null;
        $apps = $this->assessment->applications($request->user())->where(function ($query) {
            $query->whereIn('applications.status', ['verified', 'interview_scheduled', 'selection_process'])
                ->orWhere(fn ($legacy) => $legacy->where('applications.status', 'submitted')->whereNotNull('verified_at'));
        })->orderBy('leads.full_name')->get();

        return view('admission.interviews.create', ['apps' => $apps, 'selected' => $selected,
            'interviewers' => $this->assessment->interviewers()->orderBy('name')->pluck('name', 'id')]);
    }

    public function store(Request $request)
    {
        $fields = $this->scheduleFields($request, true);
        $interviews = DB::transaction(function () use ($request, $fields) {
            User::query()->lockForUpdate()->findOrFail($fields['interviewer_id']);
            $this->assertAvailability($fields);
            $ids = $fields['application_ids'];
            $apps = DB::table('applications')->whereIn('id', $ids)
                ->whereIn('applications.id', $this->access->applications($request->user())->select('applications.id'))
                ->orderBy('id')->lockForUpdate()->get();
            abort_unless($apps->count() === count($ids), 404);
            $group = count($ids) > 1 ? (string) Str::uuid() : null;
            $entries = [];

            foreach ($apps as $app) {
                $this->assertEligible($app);
                $this->assertApplicantAvailability($app->id, $fields);
                $entry = AdmissionInterview::query()->create(array_diff_key($fields, ['application_ids' => true]) + [
                    'application_id' => $app->id, 'group_key' => $group, 'status' => 'scheduled',
                ]);
                $this->assessment->transition($app, $request->user(), 'interview_scheduled');
                $this->workspace->log($entry, $request->user(), 'interview.scheduled', ['starts_at' => $fields['starts_at'], 'ends_at' => $fields['ends_at']]);
                $entries[] = $entry;
            }

            return $entries;
        }, 3);

        return count($interviews) === 1
            ? to_route('admission.interviews.show', $interviews[0])->with('status', 'Interview dijadwalkan.')
            : to_route('admission.interviews.index')->with('status', count($interviews).' peserta dijadwalkan pada sesi yang sama.');
    }

    public function show(AdmissionInterview $interview)
    {
        $application = $this->assessment->applications(request()->user())->where('applications.id', $interview->application_id)->firstOrFail();
        $history = DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.actor_id')
            ->where('subject_type', AdmissionInterview::class)->where('subject_id', (string) $interview->id)
            ->latest('audit_logs.id')->get(['audit_logs.*', 'users.name as actor_name']);

        return view('admission.interviews.show', [
            'interview' => $interview, 'application' => $application, 'history' => $history,
            'criteria' => $this->criteria($application->program_code),
            'interviewers' => $this->assessment->interviewers()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function reschedule(Request $request, AdmissionInterview $interview)
    {
        $this->assertInterviewAccess($request, $interview);
        $fields = $this->scheduleFields($request);
        DB::transaction(function () use ($request, $interview, $fields): void {
            // Lock both interviewers in ID order to synchronize schedule changes.
            User::query()->whereIn('id', array_filter([$interview->interviewer_id, $fields['interviewer_id']]))
                ->orderBy('id')->lockForUpdate()->get();
            $app = DB::table('applications')->where('id', $interview->application_id)->lockForUpdate()->first();
            $entry = AdmissionInterview::query()->lockForUpdate()->findOrFail($interview->id);
            abort_unless(in_array($entry->status, ['unscheduled', 'scheduled', 'rescheduled', 'no_show'], true), 409);
            $this->assertEligible($app);
            $this->assertAvailability($fields, $entry->id);
            $this->assertApplicantAvailability($entry->application_id, $fields, $entry->id);
            $previous = $entry->only(['starts_at', 'ends_at', 'interviewer_id', 'group_key']);
            $entry->update($fields + ['status' => 'rescheduled', 'group_key' => null, 'confirmed_at' => null]);
            $this->assessment->transition($app, $request->user(), 'interview_scheduled');
            $this->workspace->log($entry, $request->user(), 'interview.rescheduled', ['previous' => $previous,
                'starts_at' => $fields['starts_at'], 'ends_at' => $fields['ends_at']]);
        }, 3);

        return back()->with('status', 'Jadwal diperbarui.');
    }

    public function status(Request $request, AdmissionInterview $interview)
    {
        $this->assertInterviewAccess($request, $interview);
        $fields = $request->validate([
            'status' => 'required|in:in_progress,no_show,cancelled',
            'reason' => 'nullable|string|max:2000',
        ]);
        DB::transaction(function () use ($request, $interview, $fields): void {
            $app = DB::table('applications')->where('id', $interview->application_id)->lockForUpdate()->first();
            $entry = AdmissionInterview::query()->lockForUpdate()->findOrFail($interview->id);
            $this->requireInterviewer($request, $entry);
            abort_unless(in_array($entry->status, ['scheduled', 'rescheduled', 'in_progress'], true), 409);
            $this->assertEligible($app);
            $entry->update(['status' => $fields['status']]);
            if ($fields['status'] !== 'in_progress'
                && ! AdmissionInterview::query()->where('application_id', $app->id)
                    ->whereIn('status', ['scheduled', 'rescheduled', 'in_progress'])->exists()) {
                $hasCompleted = AdmissionInterview::query()->where('application_id', $app->id)->where('status', 'completed')->exists();
                $this->assessment->transition($app, $request->user(), $hasCompleted ? 'selection_process' : 'verified');
            }
            $this->workspace->log($entry, $request->user(), 'interview.'.$fields['status'], ['reason' => $fields['reason'] ?? null]);
        }, 3);

        return back()->with('status', 'Status interview diperbarui.');
    }

    public function assess(Request $request, AdmissionInterview $interview)
    {
        $this->assertInterviewAccess($request, $interview);
        $program = DB::table('applications')->join('programs', 'programs.id', '=', 'applications.program_id')
            ->where('applications.id', $interview->application_id)->value('programs.code');
        $criteria = $this->criteria($program);
        $rules = [
            'criteria' => 'required|array:'.implode(',', array_keys($criteria)),
            'recommendation' => ['required', Rule::in(array_keys(AdmissionInterview::RECOMMENDATIONS))],
            'notes' => 'nullable|string|max:8000',
        ];
        foreach ($criteria as $key => $item) {
            $rules['criteria.'.$key] = ['required', 'numeric', 'min:0', 'max:'.$item['maximum']];
        }
        $fields = $request->validate($rules);
        DB::transaction(function () use ($request, $interview, $criteria, $fields): void {
            $app = DB::table('applications')->where('id', $interview->application_id)->lockForUpdate()->first();
            $entry = AdmissionInterview::query()->lockForUpdate()->findOrFail($interview->id);
            $this->requireInterviewer($request, $entry);
            abort_unless(in_array($entry->status, ['scheduled', 'rescheduled', 'in_progress'], true), 409);
            $this->assertEligible($app);
            $snapshot = [];
            $weighted = 0;
            foreach ($criteria as $key => $item) {
                $score = (float) $fields['criteria'][$key];
                $snapshot[$key] = $item + ['score' => $score];
                $weighted += ($score / $item['maximum']) * $item['weight'];
            }
            $totalWeight = array_sum(array_column($criteria, 'weight'));
            $entry->update([
                'assessment' => $snapshot, 'score' => round(100 * $weighted / $totalWeight, 2),
                'recommendation' => $fields['recommendation'], 'notes' => $fields['notes'] ?? $entry->notes,
                'status' => 'completed', 'completed_at' => now(),
            ]);
            $this->assessment->transition($app, $request->user(), 'selection_process');
            $this->workspace->log($entry, $request->user(), 'interview.completed', ['score' => $entry->score, 'recommendation' => $entry->recommendation]);
        }, 3);

        return back()->with('status', 'Penilaian disimpan.');
    }

    private function requireInterviewer(Request $request, AdmissionInterview $entry): void
    {
        abort_unless($request->user()->id === $entry->interviewer_id || $request->user()->can('mars.admission.decide'), 403);
    }

    private function criteria(string $program): array
    {
        $criteria = config('admission-assessment.programs')[$program] ?? config('admission-assessment.criteria');
        abort_if($criteria === [] || array_sum(array_column($criteria, 'weight')) <= 0, 500, 'Konfigurasi penilaian tidak valid.');
        foreach ($criteria as $item) {
            abort_if($item['maximum'] <= 0 || $item['weight'] <= 0, 500, 'Skala penilaian tidak valid.');
        }

        return $criteria;
    }

    private function assertEligible(object $app): void
    {
        if ($app->archived_at || (! in_array($app->status, ['verified', 'interview_scheduled', 'selection_process'], true)
            && ! ($app->status === 'submitted' && $app->verified_at))) {
            throw ValidationException::withMessages(['application_ids' => 'Pendaftar harus terverifikasi dan belum menerima keputusan akhir.']);
        }
    }

    private function assertAvailability(array $fields, ?int $except = null): void
    {
        $busy = $this->overlap($fields, $except)->where('interviewer_id', $fields['interviewer_id'])->exists();

        if ($busy) {
            throw ValidationException::withMessages(['starts_at' => 'Interviewer memiliki jadwal yang bertabrakan.']);
        }
    }

    private function assertApplicantAvailability(int $application, array $fields, ?int $except = null): void
    {
        if ($this->overlap($fields, $except)->where('application_id', $application)->exists()) {
            throw ValidationException::withMessages(['application_ids' => 'Pendaftar sudah memiliki jadwal yang bertabrakan.']);
        }
    }

    private function overlap(array $fields, ?int $except): Builder
    {
        return AdmissionInterview::query()->when($except, fn ($q) => $q->where('id', '<>', $except))
            ->whereIn('status', ['scheduled', 'rescheduled', 'in_progress'])
            ->where('starts_at', '<', $fields['ends_at'])->where('ends_at', '>', $fields['starts_at']);
    }

    private function scheduleFields(Request $request, bool $create = false): array
    {
        $rules = [
            'interviewer_id' => ['required', 'integer', Rule::in($this->assessment->interviewers()->pluck('id')->all())],
            'mode' => ['required', Rule::in(array_keys(AdmissionInterview::MODES))],
            'starts_at' => 'required|date_format:Y-m-d\TH:i',
            'ends_at' => 'required|date_format:Y-m-d\TH:i|after:starts_at',
            'location_or_link' => ['required', 'string', 'max:512', Rule::when($request->input('mode') === 'online', 'url:http,https')],
            'notes' => 'nullable|string|max:8000',
        ];
        if ($create) {
            $rules['application_ids'] = 'required|array|min:1|max:50';
            $rules['application_ids.*'] = 'required|integer|distinct|exists:applications,id';
        }
        $fields = $request->validate($rules);
        $fields['starts_at'] = $this->workspace->localToStored($fields['starts_at']);
        $fields['ends_at'] = $this->workspace->localToStored($fields['ends_at']);

        return $fields;
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'q' => 'nullable|string|max:160', 'date' => 'nullable|date_format:Y-m-d', 'view' => 'nullable|in:list,calendar',
            'interviewer' => 'nullable|integer|exists:users,id', 'status' => ['nullable', Rule::in(array_keys(AdmissionInterview::STATUSES))],
        ]);
    }

    private function listing(array $filters, User $actor): Builder
    {
        $query = AdmissionInterview::query()->join('applications', 'applications.id', '=', 'interviews.application_id')
            ->whereIn('applications.id', $this->access->applications($actor)->select('applications.id'))
            ->whereNull('applications.archived_at')->join('leads', 'leads.id', '=', 'applications.lead_id')->join('programs', 'programs.id', '=', 'applications.program_id')
            ->leftJoin('users', 'users.id', '=', 'interviews.interviewer_id')
            ->select('interviews.*', 'applications.registration_number', 'leads.full_name', 'programs.name as program_name', 'users.name as interviewer_name')
            ->when($filters['q'] ?? null, fn ($q, $search) => $q->where(fn ($match) => $match
                ->whereLike('leads.full_name', '%'.$search.'%')->orWhereLike('applications.registration_number', '%'.$search.'%')))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('interviews.status', $status))
            ->when($filters['interviewer'] ?? null, fn ($q, $interviewer) => $q->where('interviews.interviewer_id', $interviewer));
        if (($filters['view'] ?? 'list') === 'calendar' || isset($filters['date'])) {
            $date = CarbonImmutable::parse($filters['date'] ?? 'today', MarketingWorkspace::TIMEZONE);
            $end = ($filters['view'] ?? 'list') === 'calendar' ? $date->startOfMonth()->addMonth() : $date->addDay();
            $start = ($filters['view'] ?? 'list') === 'calendar' ? $date->startOfMonth() : $date;
            $query->where('starts_at', '>=', $start->setTimezone(config('app.timezone'))->toDateTimeString())
                ->where('starts_at', '<', $end->setTimezone(config('app.timezone'))->toDateTimeString());
        }

        return $query->orderBy('starts_at')->orderBy('interviews.id');
    }

    private function assertInterviewAccess(Request $request, AdmissionInterview $interview): void
    {
        abort_unless($this->access->applications($request->user())->whereKey($interview->application_id)->exists(), 404);
    }
}

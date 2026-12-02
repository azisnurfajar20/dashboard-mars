<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveLeadRequest;
use App\Models\AdmissionPeriod;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadSource;
use App\Models\Program;
use App\Models\School;
use App\Policies\MarsAccess;
use App\Services\LeadWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LeadController extends Controller
{
    public function __construct(private MarsAccess $access, private LeadWorkflow $workflow) {}

    public function index(Request $request): View
    {
        $q = $request->query('q');
        $period = $request->query('period');
        $period = is_string($period) && ctype_digit($period) && strlen($period) <= 19 ? $period : null;
        $priority = $request->query('priority');
        $priority = in_array($priority, Lead::PRIORITIES, true) ? $priority : null;
        $query = $this->access->leads($request->user())->select([
            'id', 'full_name', 'admission_period_id', 'program_id', 'school_id', 'lead_source_id',
            'assigned_user_id', 'status', 'priority', 'do_not_contact_at', 'created_at',
        ])->with(['period', 'program', 'school', 'source', 'assignedUser:id,name']);

        if (is_string($q) && trim($q) !== '') {
            $pattern = strtr(mb_substr(trim($q), 0, 160), ['!' => '!!', '%' => '!%', '_' => '!_']);
            $query->whereRaw("LOWER(full_name) LIKE ? ESCAPE '!'", ['%'.mb_strtolower($pattern).'%']);
        }
        if ($period !== null) {
            $query->where('admission_period_id', $period);
        }
        if ($priority !== null) {
            $query->where('priority', $priority);
        }

        return view('leads.index', [
            'leads' => $query->latest('id')->paginate(20)->appends(array_filter([
                'q' => is_string($q) ? mb_substr($q, 0, 160) : null,
                'period' => $period,
                'priority' => $priority,
            ], fn ($value) => $value !== null && $value !== '')),
            'periods' => AdmissionPeriod::query()->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    public function create(): View
    {
        return view('leads.create', $this->options());
    }

    public function store(SaveLeadRequest $request): RedirectResponse
    {
        $lead = $this->workflow->create($request->user(), $request->validated());

        return to_route('leads.show', $lead)->with('status', 'Lead berhasil dibuat.');
    }

    public function show(Request $request, string $lead): View
    {
        $lead = $this->access->leads($request->user())
            ->with(['period', 'program', 'school', 'source', 'assignedUser:id,name'])->findOrFail($lead);
        $activities = LeadActivity::query()->where('lead_id', $lead->id)->with('actor:id,name')
            ->latest('occurred_at')->latest('id')->paginate(25);

        return view('leads.show', compact('lead', 'activities'));
    }

    public function edit(Request $request, string $lead): View
    {
        $lead = $this->access->leads($request->user())->findOrFail($lead);

        return view('leads.edit', ['lead' => $lead] + $this->options());
    }

    public function update(SaveLeadRequest $request, string $lead): RedirectResponse
    {
        $lead = $this->workflow->update($request->user(), $lead, $request->validated());

        return to_route('leads.show', $lead)->with('status', 'Lead berhasil diperbarui.');
    }

    private function options(): array
    {
        return [
            'periods' => AdmissionPeriod::query()->orderBy('name')->get(['id', 'code', 'name']),
            'programs' => Program::query()->orderBy('name')->get(['id', 'code', 'name']),
            'schools' => School::query()->orderBy('name')->get(['id', 'code', 'name']),
            'sources' => LeadSource::query()->orderBy('name')->get(['id', 'code', 'name']),
        ];
    }
}

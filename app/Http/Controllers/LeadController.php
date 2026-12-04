<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveLeadRequest;
use App\Models\AdmissionPeriod;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadSource;
use App\Models\Program;
use App\Models\Role;
use App\Models\School;
use App\Policies\MarsAccess;
use App\Services\LeadDirectory;
use App\Services\LeadWorkflow;
use App\Services\MarsSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class LeadController extends Controller
{
    public function __construct(
        private MarsAccess $access,
        private LeadWorkflow $workflow,
        private LeadDirectory $directory,
    ) {}

    public function index(Request $request): View
    {
        $filters = $this->directory->filters($request);
        $leads = $this->directory->query($request->user(), $filters)->select([
            'id', 'full_name', 'admission_period_id', 'program_id', 'lead_source_id', 'assigned_user_id',
            'status', 'priority', 'last_contact_at', 'next_follow_up_at',
        ])->with(['period', 'program', 'source', 'assignedUser:id,name'])->paginate(20)->appends($filters);

        return view('leads.index', compact('leads', 'filters') + $this->directory->options($request->user()));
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
            ->latest('occurred_at')->latest('id')->paginate(25)->withQueryString();
        $statusHistory = DB::table('lead_status_histories as history')->where('lead_id', $lead->id)
            ->leftJoin('users as actor', 'actor.id', '=', 'history.changed_by')
            ->select(['history.id', 'history.from_status', 'history.to_status', 'history.reason', 'history.changed_at', 'actor.name as actor'])
            ->latest('history.changed_at')->latest('history.id')->paginate(15, pageName: 'status_page')->withQueryString();
        $stages = config('lead-pipeline.stages');
        $pics = $request->user()->hasAnyRole(Role::SUPER_ADMIN, Role::MARKETING_MANAGER)
            ? $this->directory->pics()->get() : collect();

        return view('leads.show', compact('lead', 'activities', 'statusHistory', 'stages', 'pics'));
    }

    public function edit(Request $request, string $lead): View
    {
        $lead = $this->access->leads($request->user())->findOrFail($lead);

        return view('leads.edit', ['lead' => $lead] + $this->options($lead));
    }

    public function update(SaveLeadRequest $request, string $lead): RedirectResponse
    {
        $lead = $this->workflow->update($request->user(), $lead, $request->validated());

        return to_route('leads.show', $lead)->with('status', 'Lead berhasil diperbarui.');
    }

    private function options(?Lead $editingLead = null): array
    {
        return [
            'defaultLeadPriority' => app(MarsSettings::class)->get('marketing.default_lead_priority') ?: 'cold',
            'defaultLeadSourceId' => app(MarsSettings::class)->get('marketing.default_lead_source_id'),
            'defaultPeriodId' => app(MarsSettings::class)->get('admission.default_period_id'),
            'periods' => AdmissionPeriod::query()->where('is_active', true)
                ->when($editingLead, fn ($query) => $query->orWhereKey($editingLead->admission_period_id))
                ->orderBy('name')->get(['id', 'code', 'name']),
            'programs' => Program::query()->where('is_active', true)
                ->when($editingLead?->program_id, fn ($query) => $query->orWhereKey($editingLead->program_id))
                ->orderBy('name')->get(['id', 'code', 'name']),
            'schools' => School::query()->where('is_active', true)
                ->when($editingLead?->school_id, fn ($query) => $query->orWhereKey($editingLead->school_id))
                ->orderBy('name')->get(['id', 'code', 'name']),
            'sources' => LeadSource::query()->where('is_active', true)
                ->when($editingLead?->lead_source_id, fn ($query) => $query->orWhereKey($editingLead->lead_source_id))
                ->orderBy('name')->get(['id', 'code', 'name']),
        ];
    }
}

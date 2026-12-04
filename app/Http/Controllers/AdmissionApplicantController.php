<?php

namespace App\Http\Controllers;

use App\Models\AdmissionPeriod;
use App\Models\Application;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Program;
use App\Models\School;
use App\Models\User;
use App\Policies\MarsAccess;
use App\Services\AdmissionApplicantSpreadsheet;
use App\Services\AdmissionApplicantWorkflow;
use App\Services\AdmissionSpreadsheetExport;
use App\Services\MarketingWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdmissionApplicantController extends Controller
{
    public function __construct(private MarsAccess $access) {}

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $applicants = $this->search($filters)->paginate(25)->withQueryString();
        $overview = $this->access->applications($request->user())->whereNull('archived_at')->selectRaw('status, count(*) as total')
            ->groupBy('status')->pluck('total', 'status');

        return view('admission.applicants.index', $this->options() + compact('applicants', 'overview', 'filters'));
    }

    public function create(Request $request)
    {
        $input = $request->validate(['lead_id' => 'nullable|integer']);
        $lead = isset($input['lead_id']) ? $this->access->leads($request->user())->findOrFail($input['lead_id']) : new Lead;

        return view('admission.applicants.form', $this->options(null, $lead) + ['lead' => $lead, 'applicant' => new Application]);
    }

    public function store(Request $request, AdmissionApplicantWorkflow $workflow)
    {
        $input = $request->validate(['lead_id' => 'nullable|integer']);
        $lead = isset($input['lead_id']) ? $this->access->leads($request->user())->findOrFail($input['lead_id']) : null;
        $data = $request->validate($this->rules($lead !== null));
        $data['assigned_user_id'] ??= $request->user()->id;
        $applicant = $workflow->create($request->user(), $data, $lead);

        return to_route('admission.applicants.show', $applicant)->with('status', 'Pendaftaran dibuat.');
    }

    public function convert(Request $request, int $lead, AdmissionApplicantWorkflow $workflow)
    {
        $admission = Gate::allows('mars.admission');
        abort_unless($admission || Gate::allows('mars.leads'), 403);
        $source = $this->access->leads($request->user())->findOrFail($lead);
        $data = $request->validate(['program_id' => ['required', 'integer', Rule::exists('programs', 'id')->where('is_active', true)]]);
        $record = $workflow->create($request->user(), $data + ['admission_period_id' => $source->admission_period_id], $source);

        return $admission
            ? to_route('admission.applicants.show', $record)->with('status', 'Pendaftaran dibuat.')
            : to_route('leads.show', $source)->with('status', 'Pendaftaran '.$record->registration_number.' dibuat.');
    }

    public function show(Application $applicant)
    {
        $this->assertApplicantAccess($applicant);
        $applicant->load(['lead.school', 'lead.source', 'lead.assignedUser', 'period', 'program', 'assignee', 'documents']);
        $timeline = DB::table('audit_logs')->where('subject_type', Application::class)
            ->where('subject_id', (string) $applicant->id)->latest('occurred_at')->orderByDesc('id')->limit(30)->get();
        $communication = DB::table('lead_activities')->where('lead_id', $applicant->lead_id)->latest('occurred_at')->limit(15)->get();
        $interviews = DB::table('interviews')->where('application_id', $applicant->id)->latest('starts_at')->get();
        $registration = DB::table('registrations')->where('application_id', $applicant->id)->first();

        return view('admission.applicants.show', compact('applicant', 'timeline', 'communication', 'interviews', 'registration'));
    }

    public function edit(Application $applicant)
    {
        $this->assertApplicantAccess($applicant);
        abort_if($applicant->archived_at, 409);

        return view('admission.applicants.form', $this->options($applicant, $applicant->lead) + ['applicant' => $applicant, 'lead' => $applicant->lead]);
    }

    public function update(Request $request, Application $applicant, AdmissionApplicantWorkflow $workflow)
    {
        $this->assertApplicantAccess($applicant);
        $rules = Arr::except($this->rules(), ['program_id', 'admission_period_id']);
        foreach (['school_id' => $applicant->lead?->school_id, 'lead_source_id' => $applicant->lead?->lead_source_id] as $field => $current) {
            if ($current !== null && (string) $request->input($field) === (string) $current) {
                $table = $field === 'school_id' ? 'schools' : 'lead_sources';
                $rules[$field] = ['nullable', 'integer', Rule::exists($table, 'id')];
            }
        }
        $validated = $request->validate($rules);
        $workflow->update($applicant, $request->user(), $validated);

        return to_route('admission.applicants.show', $applicant)->with('status', 'Pendaftaran diperbarui.');
    }

    public function review(Request $request, Application $applicant, AdmissionApplicantWorkflow $workflow)
    {
        $this->assertApplicantAccess($applicant);
        $data = $request->validate(['action' => 'required|in:review,verify,withdraw']);
        DB::transaction(fn () => $workflow->review(Application::query()->lockForUpdate()->findOrFail($applicant->id), $request->user(), $data['action']), 3);

        return back()->with('status', 'Peninjauan disimpan.');
    }

    public function bulk(Request $request, AdmissionApplicantWorkflow $workflow)
    {
        $data = $request->validate(['applicants' => 'required|array|min:1|max:50', 'applicants.*' => 'required|integer|distinct']);
        DB::transaction(function () use ($request, $data, $workflow): void {
            $records = $this->access->applications($request->user())->whereKey($data['applicants'])
                ->orderBy('id')->lockForUpdate()->get();
            abort_unless($records->count() === count($data['applicants']), 404);
            foreach ($records as $record) {
                $workflow->review($record, $request->user(), 'review');
            }
        }, 3);

        return back()->with('status', 'Pendaftar terpilih masuk peninjauan.');
    }

    public function destroy(Request $request, Application $applicant, MarketingWorkspace $audit)
    {
        $this->assertApplicantAccess($applicant);
        DB::transaction(function () use ($request, $applicant, $audit): void {
            $record = Application::query()->lockForUpdate()->findOrFail($applicant->id);
            abort_if(DB::table('registrations')->where('application_id', $record->id)->exists()
                || DB::table('selection_results')->where('application_id', $record->id)->exists()
                || DB::table('interviews')->where('application_id', $record->id)->exists(), 409, 'Pendaftar memiliki riwayat penerimaan.');
            if (! $record->archived_at) {
                $record->forceFill(['archived_at' => now()])->save();
                $audit->log($record, $request->user(), 'application.archived');
            }
        }, 3);

        return to_route('admission.applicants.index')->with('status', 'Pendaftar diarsipkan.');
    }

    public function export(Request $request, AdmissionSpreadsheetExport $excel)
    {
        $request->validate(['format' => 'nullable|in:csv,xlsx']);
        $query = $this->search($this->filters($request));
        $headers = ['registration_number', 'full_name', 'program', 'period', 'status', 'submitted_at'];
        $rows = $query->lazy(200)->map(fn ($record) => [
            $record->registration_number, $record->lead?->full_name, $record->program?->name,
            $record->period?->name, $record->status, $record->submitted_at?->toDateTimeString(),
        ]);

        if ($request->query('format') === 'xlsx') {
            return $excel->download('mars-pendaftar.xlsx', $headers, $rows);
        }

        return response()->streamDownload(function () use ($headers, $rows): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, $headers, escape: '');
            foreach ($rows as $row) {
                fputcsv($output, array_map(fn ($value) => preg_match('/^[\s]*[=+\-@]/u', (string) $value) ? "'".$value : $value, $row), escape: '');
            }
            fclose($output);
        }, 'mars-pendaftar.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function import(Request $request, AdmissionApplicantSpreadsheet $spreadsheet, AdmissionApplicantWorkflow $workflow)
    {
        $request->validate(['spreadsheet' => 'required|file|max:4096|extensions:csv,xlsx']);
        $rows = $spreadsheet->rows($request->file('spreadsheet'));
        DB::transaction(function () use ($rows, $workflow, $request): void {
            foreach ($rows as $line => $row) {
                try {
                    $data = Validator::make($row, $this->rules())->validate();
                    $data['assigned_user_id'] ??= $request->user()->id;
                    $workflow->create($request->user(), $data);
                } catch (ValidationException $error) {
                    throw ValidationException::withMessages(['spreadsheet' => 'Baris '.$line.': '.$error->validator->errors()->first()]);
                }
            }
        }, 3);

        return to_route('admission.applicants.index')->with('status', count($rows).' pendaftar diimpor.');
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'q' => 'nullable|string|max:160', 'status' => ['nullable', Rule::in(array_keys(Application::STATUSES))],
            'program_id' => 'nullable|integer|exists:programs,id', 'admission_period_id' => 'nullable|integer|exists:admission_periods,id',
            'sort' => 'nullable|in:newest,oldest,number', 'archived' => 'nullable|in:0,1',
        ]);
    }

    private function search(array $filters): Builder
    {
        $term = $filters['q'] ?? null;

        return $this->access->applications(request()->user())->with(['lead', 'program', 'period', 'assignee'])
            ->when(($filters['archived'] ?? '0') === '1', fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->whereNull('archived_at'))
            ->when($term, fn ($query) => $query->where(fn ($match) => $match->whereLike('registration_number', '%'.$term.'%')
                ->orWhereHas('lead', fn ($lead) => $lead->whereLike('full_name', '%'.$term.'%'))))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['program_id'] ?? null, fn ($query, $id) => $query->where('program_id', $id))
            ->when($filters['admission_period_id'] ?? null, fn ($query, $id) => $query->where('admission_period_id', $id))
            ->when(($filters['sort'] ?? null) === 'number', fn ($query) => $query->orderBy('registration_number'),
                fn ($query) => $query->orderBy('submitted_at', ($filters['sort'] ?? null) === 'oldest' ? 'asc' : 'desc'))
            ->orderBy('id');
    }

    private function rules(bool $converting = false): array
    {
        $shared = [
            'program_id' => ['required', 'integer', Rule::exists('programs', 'id')->where('is_active', true)],
            'admission_period_id' => ['required', 'integer', Rule::exists('admission_periods', 'id')->where('is_active', true)],
            'assigned_user_id' => ['nullable', 'integer', Rule::in($this->assignees()->pluck('id')->all())],
            'birth_place' => 'nullable|string|max:120', 'birth_date' => 'nullable|date_format:Y-m-d|before_or_equal:today',
            'address' => 'nullable|string|max:4000', 'guardian_name' => 'nullable|string|max:160',
            'guardian_relation' => 'nullable|string|max:80', 'guardian_whatsapp' => 'nullable|string|max:24',
            'guardian_occupation' => 'nullable|string|max:120', 'desired_batch' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:8000',
        ];

        return $converting ? $shared : $shared + [
            'full_name' => 'required|string|max:160', 'gender' => 'nullable|string|max:16',
            'email' => 'nullable|email|max:254', 'whatsapp' => 'nullable|string|max:24',
            'school_id' => ['nullable', 'integer', Rule::exists('schools', 'id')->where('is_active', true)], 'school_major' => 'nullable|string|max:120',
            'graduation_year' => 'nullable|integer|min:1900|max:2200', 'domicile' => 'nullable|string|max:120',
            'province' => 'nullable|string|max:120', 'lead_source_id' => ['nullable', 'integer', Rule::exists('lead_sources', 'id')->where('is_active', true)],
        ];
    }

    private function assignees(): Builder
    {
        $query = User::query()->whereHas('roles', fn ($role) => $role->whereIn('code', [
            'super_admin', 'admission_staff', 'marketing_manager', 'marketing_staff',
        ]));
        $scope = $this->access->scopedUserIds(request()->user());

        return $scope === null ? $query : $query->whereIn('users.id', $scope);
    }

    private function assertApplicantAccess(Application $applicant): void
    {
        abort_unless($this->access->applications(request()->user())->whereKey($applicant->id)->exists(), 404);
    }

    private function options(?Application $editing = null, ?Lead $sourceLead = null): array
    {
        return [
            'programs' => Program::query()->where('is_active', true)
                ->when($editing?->program_id, fn ($query) => $query->orWhereKey($editing->program_id))
                ->orderBy('name')->pluck('name', 'id'),
            'periods' => AdmissionPeriod::query()->where('is_active', true)
                ->when($editing?->admission_period_id, fn ($query) => $query->orWhereKey($editing->admission_period_id))
                ->orderBy('name')->pluck('name', 'id'),
            'schools' => School::query()->where('is_active', true)
                ->when($sourceLead?->school_id, fn ($query) => $query->orWhereKey($sourceLead->school_id))
                ->orderBy('name')->pluck('name', 'id'),
            'sources' => LeadSource::query()->where('is_active', true)
                ->when($sourceLead?->lead_source_id, fn ($query) => $query->orWhereKey($sourceLead->lead_source_id))
                ->orderBy('name')->pluck('name', 'id'),
            'assignees' => $this->assignees()->orderBy('name')->pluck('name', 'id'),
        ];
    }
}

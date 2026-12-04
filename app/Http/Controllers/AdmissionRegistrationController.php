<?php

namespace App\Http\Controllers;

use App\Models\AdmissionBatch;
use App\Models\AdmissionRegistration;
use App\Models\Application;
use App\Models\Lead;
use App\Models\Program;
use App\Policies\MarsAccess;
use App\Services\AdmissionBilling;
use App\Services\LeadWorkflow;
use App\Services\MarketingWorkspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdmissionRegistrationController extends Controller
{
    public function __construct(private MarsAccess $access) {}

    public function index(Request $request)
    {
        return view('admission.registrations.index', [
            'rows' => $this->filtered($request)->paginate(25)->withQueryString(),
            'statuses' => config('mars_registration.statuses'),
            'overview' => AdmissionRegistration::query()
                ->whereIn('registrations.application_id', $this->access->applications($request->user())->select('applications.id'))
                ->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status'),
        ]);
    }

    public function create(Request $request)
    {
        $filter = $request->validate(['application_id' => 'nullable|integer']);
        $candidates = $this->access->applications($request->user())->whereIn('applications.status', ['accepted'])
            ->whereNotIn('id', AdmissionRegistration::query()->select('application_id'))
            ->when($filter['application_id'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->with('lead')->latest('id')->limit(150)->get();

        return view('admission.registrations.create', ['candidates' => $candidates, 'selected' => $filter['application_id'] ?? null]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['application_id' => 'required|integer', 'deadline' => 'nullable|date_format:Y-m-d']);
        $registration = DB::transaction(function () use ($data, $request) {
            $application = $this->access->applications($request->user())->whereNull('applications.archived_at')
                ->lockForUpdate()->findOrFail($data['application_id']);
            $existing = AdmissionRegistration::query()->where('application_id', $application->id)->first();
            if ($existing) {
                return $existing;
            }

            $this->eligible($application);
            $registration = AdmissionRegistration::create([
                'application_id' => $application->id, 'status' => 'pending', 'deadline' => $data['deadline'] ?? null,
            ]);
            $registration->update(['registration_number' => 'REG-'.$registration->id]);
            app(MarketingWorkspace::class)->log($registration, $request->user(), 'registration.created');

            return $registration;
        }, 3);

        return to_route('admission.registrations.edit', $registration)->with('status', 'Registrasi tersedia.');
    }

    public function show(AdmissionRegistration $registration)
    {
        return view('admission.registrations.show', $this->details($registration));
    }

    public function edit(AdmissionRegistration $registration)
    {
        $details = $this->details($registration);
        $application = $details['application'];

        return view('admission.registrations.form', $details + [
            'batches' => AdmissionBatch::query()->where('program_id', $application->program_id)
                ->where('admission_period_id', $application->admission_period_id)->where('is_active', true)
                ->when($details['registration']->admission_batch_id, fn ($query) => $query->orWhereKey($details['registration']->admission_batch_id))
                ->orderBy('name')->pluck('name', 'id'),
            'statuses' => config('mars_registration.statuses'),
        ]);
    }

    public function update(Request $request, AdmissionRegistration $registration)
    {
        $this->assertRegistrationAccess($request, $registration);
        $labels = config('mars_registration.checklist');
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(config('mars_registration.statuses')))],
            'deadline' => 'nullable|date_format:Y-m-d', 'admission_batch_id' => 'nullable|integer',
            'notes' => 'nullable|string|max:8000', 'reason' => 'required_if:status,cancelled,withdrawn,deferred|nullable|string|max:2000',
            'checklist' => 'nullable|array', 'checklist.*' => [Rule::in(array_keys($labels))],
        ]);

        DB::transaction(function () use ($request, $registration, $data) {
            $application = $this->access->applications($request->user())->lockForUpdate()->findOrFail($registration->application_id);
            $record = AdmissionRegistration::query()->lockForUpdate()->findOrFail($registration->id);
            $previous = $record->status;
            $target = $data['status'];
            $checked = $previous === 'registered' ? ($record->checklist ?? []) : array_values(array_unique($data['checklist'] ?? []));
            $batch = isset($data['admission_batch_id'])
                ? AdmissionBatch::query()->where('program_id', $application->program_id)
                    ->where('admission_period_id', $application->admission_period_id)
                    ->when((int) $data['admission_batch_id'] !== (int) $record->admission_batch_id, fn ($query) => $query->where('is_active', true))
                    ->lockForUpdate()->find($data['admission_batch_id'])
                : null;

            if (isset($data['admission_batch_id']) && ! $batch) {
                throw ValidationException::withMessages(['admission_batch_id' => 'Pilih batch pada program dan periode pendaftar.']);
            }
            if ($previous === 'registered' && $target !== 'registered') {
                throw ValidationException::withMessages(['status' => 'Registrasi final memerlukan prosedur koreksi terpisah.']);
            }
            if ($previous === 'registered' && $batch?->id !== $record->admission_batch_id) {
                throw ValidationException::withMessages(['admission_batch_id' => 'Batch final tidak dapat diubah melalui formulir ini.']);
            }
            if ($previous !== 'registered' && in_array($target, ['confirmed', 'in_progress', 'registered'], true)) {
                $this->eligible($application);
                if (! in_array('participation', $checked, true)) {
                    throw ValidationException::withMessages(['checklist' => 'Catat konfirmasi kesediaan peserta.']);
                }
            }

            if ($target === 'registered' && $previous !== 'registered') {
                Program::query()->lockForUpdate()->findOrFail($application->program_id);
                $policy = $this->policy($application);
                if (array_diff($policy['required'], $checked) !== [] || ! $batch || ! $application->verified_at) {
                    throw ValidationException::withMessages(['checklist' => 'Lengkapi verifikasi dokumen, checklist, dan batch sebelum finalisasi.']);
                }
                if ($batch->capacity !== null && AdmissionRegistration::query()->where('admission_batch_id', $batch->id)
                    ->where('status', 'registered')->whereKeyNot($record->id)->count() >= $batch->capacity) {
                    throw ValidationException::withMessages(['admission_batch_id' => 'Kapasitas batch telah penuh.']);
                }
                if ($policy['minimum_cents'] > 0 && app(AdmissionBilling::class)->verifiedForRegistration($record->id) < $policy['minimum_cents']) {
                    throw ValidationException::withMessages(['status' => 'Pembayaran awal terverifikasi belum memenuhi kebijakan program.']);
                }
                $record->student_number ??= 'MARS-'.$record->id;
                $record->registered_at ??= now();
                $application->status = 'registered';
                $application->save();
                $lead = Lead::withTrashed()->lockForUpdate()->findOrFail($application->lead_id);
                app(LeadWorkflow::class)->confirmAdmissionRegistration($request->user(), $lead);
            }

            $record->fill([
                'registration_number' => $record->registration_number ?? 'REG-'.$record->id,
                'status' => $target, 'deadline' => $data['deadline'] ?? null, 'checklist' => $checked,
                'admission_batch_id' => $batch?->id, 'notes' => $data['notes'] ?? null,
            ]);
            if ($record->isDirty()) {
                $record->save();
                app(MarketingWorkspace::class)->log($record, $request->user(), 'registration.updated', [
                    'before' => $previous, 'after' => $target, 'reason' => $data['reason'] ?? null,
                ]);
            }
        }, 3);

        return to_route('admission.registrations.show', $registration)->with('status', 'Registrasi disimpan.');
    }

    public function storeBatch(Request $request)
    {
        $data = $request->validate([
            'program_id' => ['required', 'integer', Rule::exists('programs', 'id')->where('is_active', true)],
            'admission_period_id' => ['required', 'integer', Rule::exists('admission_periods', 'id')->where('is_active', true)],
            'name' => ['required', 'string', 'max:100', Rule::unique('admission_batches')->where(
                fn ($q) => $q->where('program_id', $request->integer('program_id'))->where('admission_period_id', $request->integer('admission_period_id'))
            )],
            'capacity' => 'nullable|integer|min:1|max:65535',
        ]);
        DB::transaction(function () use ($data, $request) {
            $batch = AdmissionBatch::create($data);
            app(MarketingWorkspace::class)->log($batch, $request->user(), 'registration.batch_created');
        });

        return back()->with('status', 'Batch tersedia untuk program dan periode ini.');
    }

    public function storePolicy(Request $request)
    {
        $data = $request->validate([
            'program_id' => 'required|integer|exists:programs,id',
            'required' => 'nullable|array',
            'required.*' => [Rule::in(array_keys(config('mars_registration.checklist')))],
            'initial_payment' => 'required|integer|min:0|max:999999999999',
        ]);
        DB::transaction(function () use ($request, $data) {
            $program = Program::query()->lockForUpdate()->findOrFail($data['program_id']);
            $key = 'admission.registration.program.'.$program->id;
            $policy = [
                'required' => array_values(array_unique($data['required'] ?? [])),
                'initial_payment_cents' => $data['initial_payment'] * 100,
            ];
            DB::table('settings')->upsert([[
                'key' => $key, 'value' => json_encode($policy, JSON_THROW_ON_ERROR),
                'updated_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]], ['key'], ['value', 'updated_by', 'updated_at']);
            app(MarketingWorkspace::class)->log($program, $request->user(), 'registration.policy_updated', $policy);
        });

        return back()->with('status', 'Kebijakan registrasi program disimpan.');
    }

    public function confirmation(AdmissionRegistration $registration)
    {
        abort_unless($registration->status === 'registered', 404);

        return view('admission.registrations.confirmation', $this->details($registration));
    }

    public function export(Request $request)
    {
        $rows = $this->filtered($request);

        return response()->streamDownload(function () use ($rows) {
            $stream = fopen('php://output', 'w');
            fputcsv($stream, ['Nomor registrasi', 'Nama', 'Program', 'Batch', 'Status', 'Nomor induk'], ',', '"', '');
            foreach ($rows->lazy(150) as $row) {
                $fields = [$row->registration_number, $row->application->lead?->full_name, $row->application->program?->name,
                    $row->batch?->name, $row->status, $row->student_number];
                fputcsv($stream, array_map(fn ($value) => preg_match('/^[\s]*[=+\-@\t\r\n]/u', (string) $value) ? "'".$value : $value, $fields), ',', '"', '');
            }
            fclose($stream);
        }, 'registrasi-mars.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filtered(Request $request)
    {
        $filters = $request->validate(['q' => 'nullable|string|max:160', 'status' => ['nullable', Rule::in(array_keys(config('mars_registration.statuses')))]]);

        return AdmissionRegistration::query()->with(['application.lead', 'application.program', 'batch'])
            ->whereIn('registrations.application_id', $this->access->applications($request->user())->select('applications.id'))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when(filled($filters['q'] ?? null), function ($q) use ($filters) {
                $text = '%'.$filters['q'].'%';
                $q->where(fn ($search) => $search->whereLike('registration_number', $text)->orWhereLike('student_number', $text)
                    ->orWhereHas('application.lead', fn ($lead) => $lead->whereLike('full_name', $text)));
            })->orderByDesc('id');
    }

    private function details(AdmissionRegistration $registration): array
    {
        $application = $this->access->applications(request()->user())->with(['lead', 'program', 'period'])
            ->whereKey($registration->application_id)->firstOrFail();
        $lead = Lead::withTrashed()->findOrFail($application->lead_id);
        $phone = preg_replace('/\D/', '', $lead->whatsapp ?? '');
        $phone = str_starts_with($phone, '0') ? '62'.substr($phone, 1) : $phone;
        $invoiceId = DB::table('payment_plans')->where('registration_id', $registration->id)->value('id');
        $history = DB::table('audit_logs')->where('subject_type', AdmissionRegistration::class)
            ->where('subject_id', (string) $registration->id)->orderByDesc('id')->paginate(15);

        return [
            'registration' => $registration, 'application' => $application, 'lead' => $lead,
            'paymentVerified' => $invoiceId ? AdmissionBilling::rupiah(app(AdmissionBilling::class)->verifiedForRegistration($registration->id)) : null,
            'invoiceId' => $invoiceId, 'history' => $history, 'policy' => $this->policy($application),
            'whatsapp' => $lead->do_not_contact_at === null && preg_match('/^[1-9]\d{7,14}$/', $phone) ? $phone : null,
        ];
    }

    private function assertRegistrationAccess(Request $request, AdmissionRegistration $registration): void
    {
        abort_unless($this->access->applications($request->user())
            ->whereKey($registration->application_id)->exists(), 404);
    }

    private function eligible(Application $application): void
    {
        $decision = DB::table('selection_results')->where('application_id', $application->id)
            ->where(fn ($q) => $q->whereNotNull('approved_at')->orWhereNull('workflow_state'))
            ->orderByDesc('decided_at')->orderByDesc('id')->first();

        if ($application->archived_at || ! in_array($application->status, ['accepted', 'registered'], true) || ! $decision
            || ($decision->outcome !== 'accepted' && ($decision->outcome !== 'conditionally_accepted' || ! $decision->conditions_verified_at))) {
            throw ValidationException::withMessages(['status' => 'Peserta memerlukan keputusan seleksi disetujui dan seluruh syarat tambahan terverifikasi.']);
        }
    }

    private function policy(Application $application): array
    {
        $json = DB::table('settings')->where('key', 'admission.registration.program.'.$application->program_id)->value('value');
        $decoded = is_string($json) ? json_decode($json, true) : null;
        $custom = is_array($decoded) ? $decoded : [];
        $additional = is_array($custom['required'] ?? null) ? $custom['required'] : [];
        $required = array_merge(config('mars_registration.required'), array_intersect($additional, array_keys(config('mars_registration.checklist'))));

        return ['required' => array_unique($required), 'minimum_cents' => max(0, (int) ($custom['initial_payment_cents'] ?? 0))];
    }
}

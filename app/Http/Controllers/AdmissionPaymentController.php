<?php

namespace App\Http\Controllers;

use App\Models\AdmissionPayment;
use App\Models\AdmissionPaymentPlan;
use App\Policies\MarsAccess;
use App\Services\AdmissionBilling;
use App\Services\MarketingWorkspace;
use App\Support\WhatsApp;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdmissionPaymentController extends Controller
{
    public function __construct(private AdmissionBilling $billing, private MarsAccess $access) {}

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 20;
        $start = ($page - 1) * $perPage;
        $count = $billed = $verified = $outstanding = $paid = $partial = $unpaid = $overdue = $pending = 0;
        $visible = [];
        foreach ($this->rows($filters) as $row) {
            if ($count >= $start && count($visible) < $perPage) {
                $visible[] = $row;
            }
            $count++;
            if ($row['status'] !== 'cancelled') {
                $billed += $row['total'];
                $verified += $row['verified'];
                $outstanding += $row['balance'];
                $paid += (int) ($row['status'] === 'paid');
                $partial += (int) ($row['verified'] > 0 && $row['balance'] > 0);
                $unpaid += (int) ($row['verified'] === 0 && $row['balance'] > 0);
                $overdue += (int) ($row['status'] === 'overdue');
                $pending += $row['pending'];
            }
        }
        $totals = [
            'Beban tagihan' => AdmissionBilling::rupiah($billed),
            'Pembayaran terverifikasi' => AdmissionBilling::rupiah($verified),
            'Piutang' => AdmissionBilling::rupiah($outstanding),
            'Lunas' => $paid,
            'Dalam cicilan' => $partial,
            'Belum membayar' => $unpaid,
            'Jatuh tempo' => $overdue,
            'Menunggu verifikasi' => $pending,
        ];
        $plans = new LengthAwarePaginator($visible, $count, $perPage, $page, [
            'path' => $request->url(), 'query' => $filters,
        ]);
        $recent = AdmissionPayment::query()
            ->join('payment_installments', 'payment_installments.id', '=', 'payments.payment_installment_id')
            ->join('payment_plans', 'payment_plans.id', '=', 'payment_installments.payment_plan_id')
            ->join('registrations', 'registrations.id', '=', 'payment_plans.registration_id')
            ->join('applications', 'applications.id', '=', 'registrations.application_id')
            ->join('leads', 'leads.id', '=', 'applications.lead_id')
            ->whereNotNull('payment_plans.registration_id')
            ->when(($assignees = $this->access->scopedUserIds($request->user())) !== null,
                fn ($query) => $query->where(fn ($scope) => $scope
                    ->whereIn('applications.assigned_user_id', $assignees)
                    ->orWhereIn('leads.assigned_user_id', $assignees)))
            ->latest('payments.received_at')->orderByDesc('payments.id')
            ->limit(5)->get(['payments.*', 'payment_plans.id as plan_id']);

        $programs = DB::table('programs')->orderBy('name')->pluck('name', 'id');
        $periods = DB::table('admission_periods')->orderByDesc('year')->pluck('name', 'id');

        return view('admission.payments.index', compact('plans', 'totals', 'filters', 'recent', 'programs', 'periods'));
    }

    public function export(Request $request)
    {
        $filters = $this->filters($request);

        return response()->streamDownload(function () use ($filters): void {
            $stream = fopen('php://output', 'wb');
            fputcsv($stream, ['Invoice', 'Peserta', 'Program', 'Total', 'Terbayar', 'Sisa', 'Saldo lebih', 'Status'], escape: '');
            foreach ($this->rows($filters) as $row) {
                $plan = $row['plan'];
                $escaped = fn ($value) => preg_match('/^[\s\p{C}]*[=+\-@]/u', (string) $value) ? "'".$value : $value;
                fputcsv($stream, [
                    $escaped($plan->invoiceLabel()), $escaped($plan->participant), $escaped($plan->program_name),
                    AdmissionBilling::decimal($row['total']), AdmissionBilling::decimal($row['verified']),
                    AdmissionBilling::decimal($row['balance']), AdmissionBilling::decimal($row['surplus']), $row['status'],
                ], escape: '');
            }
            fclose($stream);
        }, 'laporan-pembayaran.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function create(Request $request)
    {
        $query = $request->validate(['registration_id' => 'nullable|integer|exists:registrations,id', 'tariff_id' => 'nullable|integer']);
        $registrations = $this->registrations()->whereNotIn('registrations.status', ['cancelled', 'withdrawn'])
            ->whereNotExists(fn ($plans) => $plans->selectRaw('1')->from('payment_plans')
                ->whereColumn('payment_plans.registration_id', 'registrations.id'))
            ->orderBy('leads.full_name')->get(['registrations.id', 'leads.full_name', 'programs.name as program_name']);
        $tariffs = $this->tariffQuery()->where('payment_plans.is_active', true)->orderBy('payment_plans.name')->get();
        $tariff = isset($query['tariff_id']) ? $tariffs->firstWhere('id', (int) $query['tariff_id']) : null;

        return view('admission.payments.form', [
            'plan' => null, 'registrations' => $registrations, 'selected' => $query['registration_id'] ?? null, 'tariffs' => $tariffs, 'tariff' => $tariff,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->invoiceRules() + [
            'registration_id' => 'required|integer|exists:registrations,id', 'tariff_id' => 'nullable|integer',
        ]);
        $plan = $this->billing->issue((int) $data['registration_id'], $data, $request->user());

        return to_route('admission.payments.show', $plan)->with('status', 'Tagihan berhasil dibuat.');
    }

    public function show(int $plan)
    {
        $plan = $this->plans()->with(['installments.payments.verifier'])->findOrFail($plan);
        $totals = $this->billing->totals($plan);
        $installments = $plan->installments->sortBy('sequence');
        $history = DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.actor_id')
            ->where(function ($query) use ($plan): void {
                $query->where(fn ($q) => $q->where('subject_type', AdmissionPaymentPlan::class)->where('subject_id', (string) $plan->id))
                    ->orWhere(fn ($q) => $q->where('subject_type', AdmissionPayment::class)
                        ->whereIn('subject_id', $this->billing->paymentQuery($plan)->pluck('id')->map(fn ($id) => (string) $id)));
            })->orderByDesc('audit_logs.id')->select('audit_logs.*', 'users.name as actor_name')->paginate(25);
        $reminder = null;
        if ($totals['balance'] > 0 && ! $plan->do_not_contact_at && $totals['status'] !== 'cancelled') {
            $message = "Halo {$plan->participant}, pengingat tagihan {$plan->invoiceLabel()}. Sisa tagihan "
                .AdmissionBilling::rupiah($totals['balance']).'. Silakan hubungi petugas untuk informasi lebih lanjut.';
            $reminder = WhatsApp::url($plan->whatsapp, $message);
        }
        $canRevise = ! $this->billing->paymentQuery($plan)->exists();

        return view('admission.payments.show', compact('plan', 'totals', 'installments', 'history', 'reminder', 'canRevise'));
    }

    public function edit(int $plan)
    {
        $plan = $this->find($plan);
        abort_if($plan->cancelled_at !== null || $this->billing->paymentQuery($plan)->exists(), 409);

        return view('admission.payments.form', compact('plan'));
    }

    public function update(Request $request, int $plan)
    {
        $record = $this->find($plan);
        $data = $request->validate($this->invoiceRules() + ['reason' => 'required|string|max:1000']);
        $this->billing->revise($record, $data, $request->user());

        return to_route('admission.payments.show', $record)->with('status', 'Tagihan diperbarui.');
    }

    public function reschedule(Request $request, int $plan, int $installment)
    {
        $record = $this->find($plan);
        $data = $request->validate(['due_on' => 'required|date_format:Y-m-d', 'reason' => 'required|string|max:1000']);
        $this->billing->moveDueDate($record, $installment, $data['due_on'], $data['reason'], $request->user());

        return to_route('admission.payments.show', $record)->with('status', 'Jadwal cicilan diperbarui.');
    }

    public function cancel(Request $request, int $plan)
    {
        $record = $this->find($plan);
        $data = $request->validate(['reason' => 'required|string|max:1000']);
        $this->billing->cancel($record, $data['reason'], $request->user());

        return to_route('admission.payments.show', $record)->with('status', 'Tagihan dibatalkan.');
    }

    public function record(Request $request, int $plan, int $installment)
    {
        $record = $this->find($plan);
        $data = $request->validate([
            'reference_number' => ['required', 'string', 'max:100', 'regex:/\A[\pL\pN][\pL\pN ._\/-]*\z/u', 'unique:payments,reference_number'],
            'amount' => ['required', 'regex:/\A\d{1,13}(?:\.\d{1,2})?\z/'],
            'method' => ['required', Rule::in(array_keys(AdmissionBilling::METHODS))],
            'received_at' => 'required|date_format:Y-m-d\TH:i',
            'proof' => 'nullable|file|mimes:pdf,jpeg,png,webp|max:10240',
            'notes' => 'nullable|string|max:4000',
        ]);
        $file = $request->file('proof');
        $path = $file?->store('admission/payment-proofs', 'local');
        if ($file && ! $path) {
            throw ValidationException::withMessages(['proof' => 'Bukti gagal disimpan.']);
        }

        try {
            $this->billing->record($record, $installment, $data, $path, $request->user());
        } catch (\Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            if ($error instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['reference_number' => 'Nomor referensi sudah dipakai.']);
            }
            throw $error;
        }

        return to_route('admission.payments.show', $record)->with('status', 'Pembayaran dicatat dan menunggu verifikasi.');
    }

    public function transition(Request $request, int $plan, int $payment)
    {
        $record = $this->find($plan);
        $data = $request->validate([
            'action' => 'required|in:verified,rejected,voided,refunded', 'reason' => 'nullable|string|max:1000',
        ]);
        $this->billing->transition($record, $payment, $data['action'], $data['reason'] ?? null, $request->user());

        return to_route('admission.payments.show', $record)->with('status', 'Status transaksi diperbarui.');
    }

    public function proof(int $plan, int $payment)
    {
        $transaction = $this->billing->paymentQuery($this->find($plan))->findOrFail($payment);
        abort_unless($transaction->proof_private_path && str_starts_with($transaction->proof_private_path, 'admission/payment-proofs/')
            && Storage::disk('local')->exists($transaction->proof_private_path), 404);

        return Storage::disk('local')->download($transaction->proof_private_path);
    }

    public function receipt(int $plan, int $payment)
    {
        $plan = $this->plans()->findOrFail($plan);
        $transaction = $this->billing->paymentQuery($plan)->with('verifier')->where('status', 'verified')->findOrFail($payment);

        return view('admission.payments.receipt', compact('plan', 'transaction'));
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'q' => 'nullable|string|max:160', 'status' => ['nullable', Rule::in(array_keys(AdmissionBilling::STATES))],
            'program_id' => 'nullable|integer|exists:programs,id', 'period_id' => 'nullable|integer|exists:admission_periods,id',
        ]);
    }

    private function rows(array $filters): iterable
    {
        $query = $this->plans()->with('installments.payments:id,payment_installment_id,amount,status')
            ->when(filled($filters['q'] ?? null), function ($query) use ($filters): void {
                $text = '%'.$filters['q'].'%';
                $query->where(fn ($search) => $search->whereLike('leads.full_name', $text)
                    ->orWhereLike('payment_plans.invoice_number', $text)->orWhereLike('payment_plans.name', $text));
            })
            ->when($filters['program_id'] ?? null, fn ($query, $id) => $query->where('payment_plans.program_id', $id))
            ->when($filters['period_id'] ?? null, fn ($query, $id) => $query->where('payment_plans.admission_period_id', $id))
            ->latest('payment_plans.id');
        foreach ($query->lazy(100) as $plan) {
            $totals = $this->billing->totals($plan);
            if (! isset($filters['status']) || $totals['status'] === $filters['status']) {
                yield ['plan' => $plan->withoutRelations()] + $totals;
            }
        }
    }

    private function registrations()
    {
        $query = DB::table('registrations')->join('applications', 'applications.id', '=', 'registrations.application_id')
            ->join('leads', 'leads.id', '=', 'applications.lead_id')->join('programs', 'programs.id', '=', 'applications.program_id');
        $assignees = $this->access->scopedUserIds(request()->user());

        return $assignees === null ? $query : $query->where(fn ($scope) => $scope
            ->whereIn('applications.assigned_user_id', $assignees)
            ->orWhereIn('leads.assigned_user_id', $assignees));
    }

    private function plans()
    {
        $query = AdmissionPaymentPlan::query()
            ->join('registrations', 'registrations.id', '=', 'payment_plans.registration_id')
            ->join('applications', 'applications.id', '=', 'registrations.application_id')
            ->join('leads', 'leads.id', '=', 'applications.lead_id')->join('programs', 'programs.id', '=', 'payment_plans.program_id')
            ->leftJoin('admission_batches', 'admission_batches.id', '=', 'registrations.admission_batch_id')
            ->select('payment_plans.*', 'leads.full_name as participant', 'leads.whatsapp', 'leads.do_not_contact_at',
                'programs.name as program_name', 'registrations.id as linked_registration_id', 'admission_batches.name as batch_name');
        $assignees = $this->access->scopedUserIds(request()->user());

        return $assignees === null ? $query : $query->where(fn ($scope) => $scope
            ->whereIn('applications.assigned_user_id', $assignees)
            ->orWhereIn('leads.assigned_user_id', $assignees));
    }

    private function find(int $id): AdmissionPaymentPlan
    {
        return $this->plans()->where('payment_plans.id', $id)->firstOrFail();
    }

    public function tariffs()
    {
        $plans = $this->tariffQuery()->orderBy('payment_plans.name')->paginate(20);
        $programs = DB::table('programs')->where('is_active', true)->orderBy('name')->pluck('name', 'id');
        $periods = DB::table('admission_periods')->where('is_active', true)->orderByDesc('year')->pluck('name', 'id');

        return view('admission.payments.tariffs', compact('plans', 'programs', 'periods'));
    }

    public function storeTariff(Request $request)
    {
        $rules = [
            'name' => 'required|string|max:120',
            'program_id' => ['required', 'integer', Rule::exists('programs', 'id')->where('is_active', true)],
            'admission_period_id' => ['required', 'integer', Rule::exists('admission_periods', 'id')->where('is_active', true)],
            'installment_count' => 'required|integer|min:1|max:60',
            'payment_deadline' => 'nullable|date_format:Y-m-d',
        ];
        foreach (array_keys(AdmissionBilling::COMPONENTS) as $key) {
            $rules[$key] = [$key === 'tuition_fee' ? 'required' : 'nullable', 'regex:/\\A\\d{1,13}(?:\\.\\d{1,2})?\\z/'];
        }
        $data = $request->validate($rules);
        foreach (array_keys(AdmissionBilling::COMPONENTS) as $key) {
            $data[$key] ??= '0';
        }
        $cents = fn ($key) => AdmissionBilling::cents($data[$key]);
        $total = $cents('tuition_fee') + $cents('registration_fee') + $cents('additional_fee')
            - $cents('discount_amount') - $cents('early_bird_discount') - $cents('scholarship_amount');
        if ($total < 0 || $total > 999999999999999) {
            throw ValidationException::withMessages(['discount_amount' => 'Total setelah potongan di luar batas yang didukung.']);
        }
        DB::transaction(function () use ($data, $request): void {
            $tariff = AdmissionPaymentPlan::create($data);
            app(MarketingWorkspace::class)->log($tariff, $request->user(), 'billing.tariff_created');
        });

        return to_route('admission.payments.tariffs')->with('status', 'Tarif program tersimpan.');
    }

    public function toggleTariff(Request $request, int $tariff)
    {
        $record = DB::transaction(function () use ($request, $tariff): AdmissionPaymentPlan {
            $record = AdmissionPaymentPlan::query()->whereNull('registration_id')->lockForUpdate()->findOrFail($tariff);
            $record->is_active = ! $record->is_active;
            $record->save();
            app(MarketingWorkspace::class)->log($record, $request->user(), $record->is_active ? 'billing.tariff_activated' : 'billing.tariff_deactivated');

            return $record;
        });

        return to_route('admission.payments.tariffs')->with('status', $record->is_active ? 'Tarif diaktifkan.' : 'Tarif dinonaktifkan untuk tagihan baru.');
    }

    private function tariffQuery()
    {
        return AdmissionPaymentPlan::query()->whereNull('registration_id')
            ->join('programs', 'programs.id', '=', 'payment_plans.program_id')
            ->join('admission_periods', 'admission_periods.id', '=', 'payment_plans.admission_period_id')
            ->select('payment_plans.*', 'programs.name as program_name', 'admission_periods.name as period_name');
    }

    private function invoiceRules(): array
    {
        $rules = [
            'name' => 'required|string|max:120', 'installment_count' => 'required|integer|min:1|max:60',
            'first_due_on' => 'required|date_format:Y-m-d',
            'payment_deadline' => 'required|date_format:Y-m-d|after_or_equal:first_due_on',
            'custom_amounts' => 'nullable|string|max:1000',
        ];
        foreach (array_keys(AdmissionBilling::COMPONENTS) as $key) {
            $rules[$key] = [$key === 'tuition_fee' ? 'required' : 'nullable', 'regex:/\A\d{1,13}(?:\.\d{1,2})?\z/'];
        }

        return $rules;
    }
}

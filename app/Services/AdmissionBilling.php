<?php

namespace App\Services;

use App\Models\AdmissionPayment;
use App\Models\AdmissionPaymentPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdmissionBilling
{
    public const COMPONENTS = [
        'tuition_fee' => 'Biaya pendidikan',
        'registration_fee' => 'Biaya pendaftaran / registrasi',
        'additional_fee' => 'Biaya tambahan',
        'discount_amount' => 'Potongan',
        'early_bird_discount' => 'Potongan Early Bird',
        'scholarship_amount' => 'Beasiswa / bantuan',
    ];

    public const METHODS = [
        'bank_transfer' => 'Transfer bank',
        'cash' => 'Tunai',
        'virtual_account' => 'Virtual account',
        'other' => 'Lainnya',
    ];

    public const STATES = [
        'unpaid' => 'Belum dibayar', 'partially_paid' => 'Dibayar sebagian', 'paid' => 'Lunas',
        'overdue' => 'Jatuh tempo', 'cancelled' => 'Dibatalkan',
    ];

    public const TRANSACTION_STATES = [
        'pending' => 'Menunggu verifikasi', 'verified' => 'Terverifikasi', 'rejected' => 'Ditolak',
        'voided' => 'Dibatalkan', 'refunded' => 'Dikembalikan',
    ];

    public function __construct(private MarketingWorkspace $audit) {}

    public static function cents(string|int|null $value): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) ($value ?? '0'), 2), 2, '');
        $amount = ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');

        return $amount;
    }

    public static function decimal(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function rupiah(int $cents): string
    {
        [$whole, $fraction] = explode('.', self::decimal($cents));
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole);

        return 'Rp'.$whole.($fraction === '00' ? '' : ','.$fraction);
    }

    public function verifiedForRegistration(int $registration): int
    {
        return AdmissionPayment::query()
            ->join('payment_installments', 'payment_installments.id', '=', 'payments.payment_installment_id')
            ->join('payment_plans', 'payment_plans.id', '=', 'payment_installments.payment_plan_id')
            ->where('payment_plans.registration_id', $registration)->whereNull('payment_plans.cancelled_at')
            ->where('payments.status', 'verified')->select('payments.*')
            ->cursor()->sum(fn (AdmissionPayment $payment) => self::cents($payment->amount));
    }

    public function totals(AdmissionPaymentPlan $plan): array
    {
        $plan->loadMissing('installments.payments');
        $charges = self::cents($plan->tuition_fee) + self::cents($plan->registration_fee) + self::cents($plan->additional_fee);
        $discount = self::cents($plan->discount_amount) + self::cents($plan->early_bird_discount) + self::cents($plan->scholarship_amount);
        $total = max(0, $charges - $discount);
        $verified = 0;
        $overdue = false;
        $pending = 0;
        $today = today(MarketingWorkspace::TIMEZONE)->toDateString();
        foreach ($plan->installments as $installment) {
            $paid = $installment->payments->where('status', 'verified')->sum(fn ($payment) => self::cents($payment->amount));
            $pending += $installment->payments->where('status', 'pending')->count();
            $verified += $paid;
            $overdue = $overdue || ($installment->due_on->toDateString() < $today && $paid < self::cents($installment->amount));
        }
        $balance = max(0, $total - $verified);

        return [
            'charges' => $charges, 'discount' => $discount, 'total' => $total, 'verified' => $verified,
            'balance' => $balance, 'surplus' => max(0, $verified - $total), 'pending' => $pending,
            'status' => match (true) {
                $plan->cancelled_at !== null => 'cancelled',
                $balance === 0 => 'paid',
                $overdue => 'overdue',
                $verified > 0 => 'partially_paid',
                default => 'unpaid',
            },
        ];
    }

    public function issue(int $registration, array $data, User $actor): AdmissionPaymentPlan
    {
        return DB::transaction(function () use ($registration, $data, $actor) {
            $record = DB::table('registrations')->where('id', $registration)->lockForUpdate()->first();
            abort_if(! $record, 404);
            $this->ensure(! in_array($record->status, ['withdrawn', 'cancelled'], true), 'registration_id', 'Registrasi ini sudah ditutup.');
            $this->ensure(! AdmissionPaymentPlan::where('registration_id', $registration)->exists(), 'registration_id', 'Tagihan sudah tersedia untuk registrasi ini.');
            $application = DB::table('applications')->where('id', $record->application_id)->first();
            abort_unless($application, 404);
            if (isset($data['tariff_id'])) {
                $tariff = AdmissionPaymentPlan::query()->whereNull('registration_id')
                    ->where('is_active', true)
                    ->where('admission_period_id', $application->admission_period_id)
                    ->where('program_id', $application->program_id)->lockForUpdate()->find($data['tariff_id']);
                $this->ensure($tariff !== null, 'tariff_id', 'Tarif ini tidak sesuai dengan program dan periode registrasi.');
                $this->ensure((int) $data['installment_count'] <= $tariff->installment_count, 'installment_count', 'Jumlah cicilan melebihi batas tarif.');
                $this->ensure(! $tariff->payment_deadline || $data['payment_deadline'] <= $tariff->payment_deadline->toDateString(),
                    'payment_deadline', 'Batas pelunasan tagihan melewati batas tarif.');
                $data = array_replace($data, $tariff->only(array_keys(self::COMPONENTS)));
            }
            $plan = AdmissionPaymentPlan::create([
                'registration_id' => $registration, 'admission_period_id' => $application->admission_period_id,
                'program_id' => $application->program_id, 'invoice_number' => 'INV-'.Str::ulid(),
                'name' => $data['name'],
            ] + $this->charges($data));
            $this->schedule($plan, $data);
            $this->audit->log($plan, $actor, 'billing.issued', ['invoice' => $plan->invoice_number, 'tariff_id' => $data['tariff_id'] ?? null]);

            return $plan;
        }, 3);
    }

    public function revise(AdmissionPaymentPlan $plan, array $data, User $actor): void
    {
        DB::transaction(function () use ($plan, $data, $actor) {
            $locked = $this->lockPlan($plan);
            $this->ensure($locked->cancelled_at === null && ! $this->hasTransactions($locked), 'reason', 'Nominal hanya dapat diubah sebelum transaksi dicatat.');
            $before = $locked->only(array_keys(self::COMPONENTS));
            $locked->fill(['name' => $data['name']] + $this->charges($data))->save();
            $locked->installments()->delete();
            $this->schedule($locked, $data);
            $this->audit->log($locked, $actor, 'billing.revised', [
                'reason' => $data['reason'], 'before' => $before, 'after' => $locked->only(array_keys(self::COMPONENTS)),
            ]);
        }, 3);
    }

    public function moveDueDate(AdmissionPaymentPlan $plan, int $installment, string $due, string $reason, User $actor): void
    {
        DB::transaction(function () use ($plan, $installment, $due, $reason, $actor) {
            $locked = $this->lockPlan($plan);
            $this->ensure($locked->cancelled_at === null, 'due_on', 'Tagihan sudah dibatalkan.');
            $item = $locked->installments()->lockForUpdate()->findOrFail($installment);
            $this->ensure(! $locked->payment_deadline || $due <= $locked->payment_deadline->toDateString(), 'due_on', 'Jatuh tempo melewati batas pelunasan.');
            $earlier = $locked->installments()->where('sequence', '<', $item->sequence)->max('due_on');
            $later = $locked->installments()->where('sequence', '>', $item->sequence)->min('due_on');
            $this->ensure((! $earlier || $due >= $earlier) && (! $later || $due <= $later), 'due_on', 'Urutan tanggal cicilan harus dipertahankan.');
            $previous = $item->due_on->toDateString();
            $item->update(['due_on' => $due]);
            $this->audit->log($locked, $actor, 'billing.installment_rescheduled', [
                'installment' => $item->sequence, 'before' => $previous, 'after' => $due, 'reason' => $reason,
            ]);
        }, 3);
    }

    public function cancel(AdmissionPaymentPlan $plan, string $reason, User $actor): void
    {
        DB::transaction(function () use ($plan, $reason, $actor) {
            $locked = $this->lockPlan($plan);
            $this->ensure($locked->cancelled_at === null, 'reason', 'Tagihan sudah dibatalkan.');
            $hasOpenPayments = $this->paymentQuery($locked)->whereIn('status', ['pending', 'verified'])->exists();
            $this->ensure(! $hasOpenPayments, 'reason', 'Tutup transaksi yang masih menunggu atau terverifikasi sebelum membatalkan tagihan.');
            $locked->update(['cancelled_at' => now()]);
            $this->audit->log($locked, $actor, 'billing.cancelled', ['reason' => $reason]);
        }, 3);
    }

    public function record(AdmissionPaymentPlan $plan, int $installment, array $data, ?string $proof, User $actor): void
    {
        DB::transaction(function () use ($plan, $installment, $data, $proof, $actor) {
            $locked = $this->lockPlan($plan);
            $this->ensure($locked->cancelled_at === null, 'amount', 'Tagihan sudah dibatalkan.');
            $this->ensure(self::cents($data['amount']) > 0, 'amount', 'Nominal harus lebih dari nol.');
            $item = $locked->installments()->lockForUpdate()->findOrFail($installment);
            $payment = $item->payments()->create([
                'amount' => $data['amount'], 'received_at' => $this->audit->localToStored($data['received_at']),
                'reference_number' => $data['reference_number'], 'method' => $data['method'],
                'notes' => $data['notes'] ?? null, 'status' => 'pending', 'recorded_by' => $actor->id,
                'proof_private_path' => $proof,
            ]);
            $this->audit->log($payment, $actor, 'payment.recorded', ['plan_id' => $locked->id]);
        }, 3);
    }

    public function transition(AdmissionPaymentPlan $plan, int $payment, string $target, ?string $reason, User $actor): void
    {
        DB::transaction(function () use ($plan, $payment, $target, $reason, $actor) {
            $locked = $this->lockPlan($plan);
            $this->ensure($locked->cancelled_at === null, 'action', 'Tagihan sudah dibatalkan.');
            $transaction = $this->paymentQuery($locked)->lockForUpdate()->findOrFail($payment);
            $from = $transaction->status;
            $allowed = match ($from) {
                'pending' => ['verified', 'rejected'],
                'verified' => ['voided', 'refunded'],
                default => [],
            };
            $this->ensure(in_array($target, $allowed, true), 'action', 'Transaksi sudah diproses atau perubahan status tidak sah.');
            $this->ensure($target === 'verified' || filled($reason), 'reason', 'Alasan wajib dituliskan untuk koreksi atau penolakan.');

            $changes = ['status' => $target];
            if ($target === 'verified') {
                $changes += ['verified_by' => $actor->id, 'verified_at' => now()];
            }
            $transaction->update($changes);
            $metadata = ['plan_id' => $locked->id, 'from' => $from, 'to' => $target, 'reason' => $reason];
            $this->audit->log($transaction, $actor, 'payment.'.$target, $metadata);
        }, 3);
    }

    public function paymentQuery(AdmissionPaymentPlan $plan)
    {
        return AdmissionPayment::query()->whereIn('payment_installment_id', $plan->installments()->select('id'));
    }

    private function lockPlan(AdmissionPaymentPlan $plan): AdmissionPaymentPlan
    {
        if ($plan->registration_id) {
            DB::table('registrations')->where('id', $plan->registration_id)->lockForUpdate()->first();
        }

        return AdmissionPaymentPlan::query()->lockForUpdate()->findOrFail($plan->id);
    }

    private function hasTransactions(AdmissionPaymentPlan $plan): bool
    {
        return $this->paymentQuery($plan)->exists();
    }

    private function charges(array $data): array
    {
        $components = [];
        foreach (self::COMPONENTS as $key => $label) {
            $components[$key] = $data[$key] ?? '0';
        }

        return $components + ['installment_count' => $data['installment_count'], 'payment_deadline' => $data['payment_deadline']];
    }

    private function schedule(AdmissionPaymentPlan $plan, array $data): void
    {
        $charges = self::cents($plan->tuition_fee) + self::cents($plan->registration_fee) + self::cents($plan->additional_fee);
        $discount = self::cents($plan->discount_amount) + self::cents($plan->early_bird_discount) + self::cents($plan->scholarship_amount);
        $sum = $charges - $discount;
        $this->ensure($sum >= 0 && $sum <= 999999999999999, 'discount_amount', 'Total tagihan setelah potongan di luar batas yang didukung.');
        $count = (int) $plan->installment_count;
        $firstDue = CarbonImmutable::parse($data['first_due_on'], MarketingWorkspace::TIMEZONE);
        $deadline = $plan->payment_deadline;
        $this->ensure($firstDue->toDateString() <= $deadline->toDateString(), 'first_due_on', 'Jatuh tempo pertama melewati batas pelunasan.');
        $this->ensure($sum === 0 ? $count === 1 : $sum >= $count, 'installment_count', 'Jumlah cicilan melebihi satuan nominal tagihan.');
        $custom = [];
        if (filled($data['custom_amounts'] ?? null)) {
            $values = preg_split('/\s+/', trim($data['custom_amounts']));
            $this->ensure(count($values) === $count, 'custom_amounts', 'Jumlah nominal harus sama dengan jumlah cicilan.');
            foreach ($values as $value) {
                $this->ensure(preg_match('/\A\d{1,13}(?:\.\d{1,2})?\z/', $value) === 1, 'custom_amounts', 'Gunakan angka dengan maksimal dua desimal untuk setiap cicilan.');
                $custom[] = self::cents($value);
            }
            $this->ensure(array_sum($custom) === $sum && ($sum === 0 || min($custom) > 0), 'custom_amounts', 'Gabungan cicilan harus sama dengan total tagihan dan tiap cicilan harus positif.');
        }
        $quotient = intdiv($sum, $count);
        $remainder = $sum % $count;
        $days = (int) $firstDue->diffInDays($deadline->toDateString());
        $schedule = [];
        for ($index = 0; $index < $count; $index++) {
            $due = $count === 1 ? $firstDue : $firstDue->addDays(intdiv($days * $index, $count - 1));
            $schedule[] = [
                'sequence' => $index + 1, 'amount' => self::decimal($custom[$index] ?? ($quotient + ($index < $remainder ? 1 : 0))),
                'due_on' => $due->toDateString(),
            ];
        }
        $plan->installments()->createMany($schedule);
    }

    private function ensure(bool $condition, string $field, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}

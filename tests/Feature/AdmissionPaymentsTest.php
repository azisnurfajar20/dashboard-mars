<?php

namespace Tests\Feature;

use App\Models\AdmissionPayment;
use App\Models\AdmissionPaymentPlan;
use App\Models\User;
use App\Services\AdmissionBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdmissionPaymentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_transactions_are_scoped_audited_and_applied_only_after_verification(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $registration = $this->registration();
        $finance = $this->user('super_admin');
        $admission = $this->user('admission_staff');
        $marketing = $this->user('marketing_staff');
        $fields = [
            'registration_id' => $registration, 'name' => 'Biaya Program A', 'tuition_fee' => '1000.05',
            'registration_fee' => '55.10', 'additional_fee' => '20', 'discount_amount' => '25.00',
            'early_bird_discount' => '5.05', 'scholarship_amount' => '10.00',
            'installment_count' => 2, 'first_due_on' => '2030-09-01', 'payment_deadline' => '2030-10-01',
            'custom_amounts' => '500.02 535.08',
        ];
        $this->actingAs($admission)->post(route('admission.payments.store'), $fields)->assertForbidden();
        $this->actingAs($marketing)->get(route('admission.payments.index'))->assertForbidden();
        $this->actingAs($finance)->get(route('admission.payments.create', ['registration_id' => $registration]))
            ->assertOk()->assertSee('Peserta Uji');
        $this->post(route('admission.payments.store'), array_replace($fields, ['custom_amounts' => '500.02 535.09']))
            ->assertSessionHasErrors('custom_amounts');
        $this->assertDatabaseCount('payment_plans', 0);
        $this->post(route('admission.payments.store'), $fields)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('admission.payments.store'), $fields)->assertSessionHasErrors('registration_id');
        $plan = AdmissionPaymentPlan::sole();
        $scopeOwner = $this->user('marketing_staff');
        $leadId = DB::table('applications')->where('id', DB::table('registrations')->where('id', $registration)->value('application_id'))->value('lead_id');
        DB::table('leads')->where('id', $leadId)->update(['assigned_user_id' => $scopeOwner->id]);
        $scopedFinance = $this->user('scoped_finance');
        $scopedFinanceRoleId = DB::table('roles')->where('code', 'scoped_finance')->value('id');
        DB::table('permission_role')->insert([
            'role_id' => $scopedFinanceRoleId,
            'permission_id' => DB::table('permissions')->where('code', 'admission.manage_billing')->value('id'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($scopedFinance)->get(route('admission.payments.index'))->assertOk()->assertDontSee('Biaya Program A');
        $this->get(route('admission.payments.show', $plan))->assertNotFound();
        $scopedExport = $this->get(route('admission.payments.export'))->assertOk();
        $this->assertStringNotContainsString('Biaya Program A', $scopedExport->streamedContent());
        $installment = $plan->installments()->orderBy('sequence')->firstOrFail();
        $this->assertSame('500.02', $installment->amount);
        $this->assertSame('2030-09-01', $installment->due_on->toDateString());
        $this->actingAs($admission)->get(route('admission.payments.index'))->assertForbidden();
        $this->get(route('admission.payments.show', $plan))->assertForbidden();
        $this->get(route('admission.payments.export', ['status' => 'unpaid']))->assertForbidden();
        $this->actingAs($finance)->get(route('admission.payments.index'))->assertOk()->assertSee('Biaya Program A');
        $this->get(route('admission.payments.show', $plan))->assertOk()->assertSee('Rp1.035,10');
        $csv = $this->get(route('admission.payments.export', ['status' => 'unpaid']))->assertOk()->assertDownload('laporan-pembayaran.csv');
        $this->assertStringContainsString('1035.10', $csv->streamedContent());
        $this->actingAs($finance);
        $this->patch(route('admission.payments.reschedule', [$plan, $installment]), ['due_on' => '2030-11-01', 'reason' => 'Penyesuaian'])
            ->assertSessionHasErrors('due_on');
        $this->patch(route('admission.payments.reschedule', [$plan, $installment]), ['due_on' => '2030-09-05', 'reason' => 'Penyesuaian'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('2030-09-05', $installment->fresh()->due_on->toDateString());

        $record = route('admission.payments.record', [$plan, $installment]);
        $payment = ['reference_number' => 'BANK-001', 'amount' => '1040.20', 'method' => 'bank_transfer', 'received_at' => '2030-09-03T13:00'];
        $this->post($record, $payment + ['proof' => UploadedFile::fake()->create('bukti.exe', 10)])->assertSessionHasErrors('proof');
        $this->post($record, $payment + ['proof' => UploadedFile::fake()->image('bukti.png')])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($record, $payment)->assertSessionHasErrors('reference_number');
        $transaction = AdmissionPayment::sole();
        $this->assertNotNull($transaction->proof_private_path);
        Storage::disk('local')->assertExists($transaction->proof_private_path);
        $this->assertSame(0, app(AdmissionBilling::class)->verifiedForRegistration($registration));
        $this->get(route('admission.payments.receipt', [$plan, $transaction]))->assertNotFound();
        $this->get(route('admission.payments.proof', [$plan, $transaction]))->assertDownload();
        $this->actingAs($admission)->get(route('admission.payments.proof', [$plan, $transaction]))->assertForbidden();

        $verify = route('admission.payments.transition', [$plan, $transaction]);
        $this->patch($verify, ['action' => 'verified'])->assertForbidden();
        $this->actingAs($finance)->patch($verify, ['action' => 'verified'])->assertRedirect();
        $this->patch($verify, ['action' => 'verified'])->assertSessionHasErrors('action');
        $this->assertSame(104020, app(AdmissionBilling::class)->verifiedForRegistration($registration));
        $this->assertSame(510, app(AdmissionBilling::class)->totals($plan->fresh())['surplus']);
        $this->get(route('admission.payments.receipt', [$plan, $transaction]))->assertOk()->assertSee('BANK-001');
        $this->patch($verify, ['action' => 'refunded'])->assertSessionHasErrors('reason');
        $this->patch($verify, ['action' => 'refunded', 'reason' => 'Pengembalian penuh'])->assertRedirect();
        $this->assertSame(0, app(AdmissionBilling::class)->verifiedForRegistration($registration));
        $this->get(route('admission.payments.receipt', [$plan, $transaction]))->assertNotFound();
        $this->assertDatabaseHas('payments', ['id' => $transaction->id, 'status' => 'refunded', 'verified_by' => $finance->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.refunded', 'subject_id' => (string) $transaction->id]);
    }

    public function test_program_tariff_is_copied_only_for_matching_registrations(): void
    {
        $this->withoutVite()->actingAs($this->user('super_admin'));
        $registration = $this->registration();
        $period = DB::table('admission_periods')->value('id');
        $program = DB::table('programs')->value('id');
        $tariffData = [
            'name' => 'Tarif reguler', 'program_id' => $program, 'admission_period_id' => $period,
            'tuition_fee' => '11775000.55', 'registration_fee' => '500000', 'discount_amount' => '100000',
            'installment_count' => 4, 'payment_deadline' => '2030-10-01',
        ];
        $this->post(route('admission.payments.tariffs.store'), $tariffData)->assertRedirect()->assertSessionHasNoErrors();
        $tariff = AdmissionPaymentPlan::sole();
        $this->get(route('admission.payments.tariffs'))->assertOk()->assertSee('Tarif reguler');
        $this->get(route('admission.payments.create', ['registration_id' => $registration, 'tariff_id' => $tariff->id]))
            ->assertOk()->assertSee('11775000.55');
        $invoice = [
            'registration_id' => $registration, 'name' => 'Invoice memakai tarif', 'tariff_id' => $tariff->id,
            'tuition_fee' => '0', 'registration_fee' => '0', 'installment_count' => 2,
            'first_due_on' => '2030-09-01', 'payment_deadline' => '2030-10-01',
        ];
        $this->post(route('admission.payments.store'), array_replace($invoice, ['installment_count' => 5]))
            ->assertSessionHasErrors('installment_count');
        $this->post(route('admission.payments.store'), $invoice)->assertRedirect()->assertSessionHasNoErrors();
        $plan = AdmissionPaymentPlan::where('registration_id', $registration)->sole();
        $this->assertSame('11775000.55', $plan->tuition_fee);
        $this->assertSame(1217500055, app(AdmissionBilling::class)->totals($plan)['total']);
        $this->assertNull($tariff->fresh()->registration_id);
        $this->assertDatabaseCount('payment_installments', 2);
    }

    public function test_deactivated_tariff_is_not_available_for_new_invoices(): void
    {
        $this->withoutVite()->actingAs($this->user('super_admin'));
        $registration = $this->registration();
        $tariffData = [
            'name' => 'Tarif nonaktif', 'program_id' => DB::table('programs')->value('id'),
            'admission_period_id' => DB::table('admission_periods')->value('id'), 'tuition_fee' => '1000',
            'installment_count' => 1,
        ];
        $this->post(route('admission.payments.tariffs.store'), $tariffData)->assertRedirect();
        $tariff = AdmissionPaymentPlan::sole();
        $this->patch(route('admission.payments.tariffs.toggle', $tariff->id))->assertRedirect();
        $this->assertDatabaseHas('payment_plans', ['id' => $tariff->id, 'is_active' => false]);
        $this->get(route('admission.payments.create', ['registration_id' => $registration, 'tariff_id' => $tariff->id]))
            ->assertOk()->assertDontSee('1000.00');
        $this->post(route('admission.payments.store'), [
            'registration_id' => $registration, 'name' => 'Invoice', 'tariff_id' => $tariff->id,
            'tuition_fee' => '1000', 'installment_count' => 1, 'first_due_on' => '2030-09-01',
            'payment_deadline' => '2030-10-01',
        ])->assertSessionHasErrors('tariff_id');
        $this->assertDatabaseCount('payment_plans', 1);
    }

    private function registration(): int
    {
        $period = DB::table('admission_periods')->insertGetId(['code' => 'PTEST', 'name' => 'Periode Uji', 'year' => 2030, 'starts_on' => '2030-01-01', 'ends_on' => '2030-12-31', 'is_active' => true]);
        $program = DB::table('programs')->insertGetId(['code' => 'PROGRAMT', 'name' => 'Program A']);
        $lead = DB::table('leads')->insertGetId(['admission_period_id' => $period, 'full_name' => 'Peserta Uji']);
        $application = DB::table('applications')->insertGetId([
            'lead_id' => $lead, 'admission_period_id' => $period, 'program_id' => $program, 'status' => 'accepted', 'submitted_at' => now(),
        ]);

        return DB::table('registrations')->insertGetId(['application_id' => $application, 'status' => 'pending']);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $id = DB::table('roles')->where('code', $role)->value('id')
            ?? DB::table('roles')->insertGetId(['code' => $role, 'name' => $role,
                'data_scope' => in_array($role, ['super_admin', 'admission_staff'], true) ? 'all' : 'own']);
        $user->roles()->attach($id);

        return $user;
    }
}

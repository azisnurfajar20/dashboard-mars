<?php

namespace Tests\Feature;

use App\Models\AdmissionRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdmissionRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_respects_selection_checklist_and_updates_pipeline_once(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create();
        $staff = User::factory()->create();
        foreach ([$admin->id => 'super_admin', $staff->id => 'admission_staff'] as $id => $code) {
            $role = DB::table('roles')->insertGetId(['code' => $code, 'name' => $code, 'data_scope' => 'all']);
            DB::table('role_user')->insert(['role_id' => $role, 'user_id' => $id]);
        }
        $period = DB::table('admission_periods')->insertGetId([
            'code' => 'QA-DAFTAR', 'name' => 'Penerimaan QA', 'year' => 2030, 'starts_on' => '2030-01-01', 'ends_on' => '2030-12-31',
        ]);
        $program = DB::table('programs')->insertGetId(['code' => 'QA-PROGRAM', 'name' => 'Program QA']);
        $lead = DB::table('leads')->insertGetId(['admission_period_id' => $period, 'program_id' => $program,
            'full_name' => 'Peserta QA', 'status' => 'applied']);
        $app = DB::table('applications')->insertGetId([
            'lead_id' => $lead, 'admission_period_id' => $period, 'program_id' => $program, 'status' => 'accepted',
            'submitted_at' => now(), 'verified_at' => now(),
        ]);
        $this->actingAs($staff)->post(route('admission.registrations.store'), ['application_id' => $app])->assertSessionHasErrors('status');
        $decision = DB::table('selection_results')->insertGetId([
            'application_id' => $app, 'decided_by' => $admin->id, 'outcome' => 'conditionally_accepted',
            'notes' => 'QA', 'decided_at' => now(), 'workflow_state' => 'approved', 'approved_at' => now(),
        ]);
        $this->post(route('admission.registrations.store'), ['application_id' => $app])->assertSessionHasErrors('status');
        DB::table('selection_results')->where('id', $decision)->update(['conditions_verified_at' => now()]);

        $this->post(route('admission.registrations.store'), ['application_id' => $app])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('admission.registrations.store'), ['application_id' => $app])->assertRedirect();
        $registration = AdmissionRegistration::query()->sole();
        $this->get(route('admission.registrations.show', $registration))->assertOk()->assertSee('Peserta QA');
        $batch = DB::table('admission_batches')->insertGetId([
            'program_id' => $program, 'admission_period_id' => $period, 'name' => 'Batch QA', 'capacity' => 1,
        ]);
        $fields = ['status' => 'registered', 'admission_batch_id' => $batch];
        $this->put(route('admission.registrations.update', $registration), $fields)->assertSessionHasErrors('checklist');

        $fields['checklist'] = ['participation', 'identity', 'documents', 'terms'];
        $policy = ['program_id' => $program, 'initial_payment' => 100];
        $this->post(route('admission.registrations.policy.store'), $policy)->assertForbidden();
        $this->actingAs($admin)->post(route('admission.registrations.policy.store'), $policy)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($staff)->put(route('admission.registrations.update', $registration), $fields)->assertSessionHasErrors('status');

        $this->actingAs($admin)->post(route('admission.payments.store'), [
            'registration_id' => $registration->id, 'name' => 'Tagihan QA', 'tuition_fee' => '400.00',
            'registration_fee' => '0', 'installment_count' => 1, 'first_due_on' => '2030-10-01', 'payment_deadline' => '2030-10-31',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $plan = DB::table('payment_plans')->where('registration_id', $registration->id)->value('id');
        $installment = DB::table('payment_installments')->where('payment_plan_id', $plan)->value('id');
        $this->post(route('admission.payments.record', [$plan, $installment]), [
            'reference_number' => 'REG-PAY-QA-1', 'amount' => '100', 'method' => 'cash', 'received_at' => '2030-08-01T12:00',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($staff)->put(route('admission.registrations.update', $registration), $fields)->assertSessionHasErrors('status');
        $payment = DB::table('payments')->where('payment_installment_id', $installment)->value('id');
        $this->actingAs($admin)->patch(route('admission.payments.transition', [$plan, $payment]), ['action' => 'verified'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($staff);
        $this->put(route('admission.registrations.update', $registration), $fields)->assertRedirect()->assertSessionHasNoErrors();
        $this->put(route('admission.registrations.update', $registration), $fields)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('applications', ['id' => $app, 'status' => 'registered']);
        $this->assertDatabaseHas('leads', ['id' => $lead, 'status' => 'registered']);
        $this->assertDatabaseCount('lead_status_histories', 1);
        $this->get(route('admission.registrations.confirmation', $registration))->assertOk()->assertSee('MARS-'.$registration->id);
        $this->actingAs(User::factory()->create())->get(route('admission.registrations.index'))->assertForbidden();
    }
}

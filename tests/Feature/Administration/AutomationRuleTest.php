<?php

namespace Tests\Feature\Administration;

use App\Models\Role;
use App\Models\User;
use App\Services\AutomationRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AutomationRuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_rule_preview_is_read_only_and_execution_is_idempotent(): void
    {
        $administrator = $this->administrator();
        $lead = $this->lead();
        $assignee = User::factory()->create(['account_status' => 'active']);
        $staffRoleId = DB::table('roles')->insertGetId([
            'code' => Role::MARKETING_STAFF, 'name' => 'Marketing Staff', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $assignee->roles()->attach($staffRoleId);
        $this->actingAs($administrator);
        $response = $this->post(route('administration.automation.store'), [
            'code' => 'manual-follow-up', 'name' => 'Manual follow-up', 'trigger' => 'manual', 'action' => 'create_follow_up_task',
        ]);
        $response->assertRedirect();
        $ruleId = DB::table('automation_rules')->value('id');

        $input = ['lead_id' => $lead, 'assigned_user_id' => $assignee->id, 'due_at' => now()->addDay()->format('Y-m-d\TH:i')];
        $this->post(route('administration.automation.dry-run', $ruleId), $input)
            ->assertOk()->assertSee('Belum ada data yang disimpan.')->assertSee('Lead Otomasi QA');
        $this->assertDatabaseCount('automation_logs', 0);
        $this->assertDatabaseCount('tasks', 0);

        DB::table('automation_rules')->where('id', $ruleId)->update(['is_enabled' => true]);
        $executionKey = (string) Str::uuid();
        $execution = $input + ['execution_key' => $executionKey];
        $this->post(route('administration.automation.execute', $ruleId), $execution)->assertRedirect();
        $this->post(route('administration.automation.execute', $ruleId), $execution)->assertRedirect();

        $this->assertDatabaseCount('automation_logs', 1);
        $this->assertDatabaseHas('automation_logs', ['automation_rule_id' => $ruleId, 'status' => 'success']);
        $this->assertDatabaseCount('tasks', 1);
    }

    public function test_scheduled_overdue_follow_up_rule_creates_one_task_and_records_versioned_retry_log(): void
    {
        $administrator = $this->administrator();
        $lead = $this->lead();
        $assignee = User::factory()->create(['account_status' => 'active']);
        $staffRoleId = DB::table('roles')->insertGetId([
            'code' => Role::MARKETING_STAFF, 'name' => 'Marketing Staff', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $assignee->roles()->attach($staffRoleId);
        DB::table('leads')->where('id', $lead)->update(['assigned_user_id' => $assignee->id]);
        $this->actingAs($administrator)->post(route('administration.automation.store'), [
            'code' => 'overdue-follow-up', 'name' => 'Pengingat follow-up', 'trigger' => 'overdue_follow_up',
            'action' => 'create_follow_up_task', 'interval_days' => 2,
        ])->assertRedirect();
        $ruleId = DB::table('automation_rules')->value('id');
        $this->patch(route('administration.automation.toggle', $ruleId))->assertRedirect();
        $followUpId = DB::table('follow_ups')->insertGetId([
            'lead_id' => $lead, 'assigned_user_id' => $assignee->id, 'status' => 'scheduled',
            'due_at' => now()->subDay(), 'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
        ]);

        $runner = app(AutomationRunner::class);
        $this->assertSame(1, $runner->processOverdueFollowUps());
        $this->assertSame(0, $runner->processOverdueFollowUps());
        $this->assertDatabaseCount('tasks', 1);
        $this->assertDatabaseHas('tasks', ['follow_up_id' => $followUpId, 'assigned_user_id' => $assignee->id]);
        $this->assertDatabaseHas('automation_logs', [
            'automation_rule_id' => $ruleId, 'status' => 'success', 'rule_version' => 1, 'retry_count' => 1,
        ]);
    }

    public function test_interview_reminder_rule_creates_a_deduplicated_internal_task(): void
    {
        $administrator = $this->administrator();
        $leadId = $this->lead();
        $assignee = User::factory()->create(['account_status' => 'active']);
        DB::table('leads')->where('id', $leadId)->update(['assigned_user_id' => $assignee->id]);
        $lead = DB::table('leads')->where('id', $leadId)->first();
        $applicationId = DB::table('applications')->insertGetId([
            'lead_id' => $leadId, 'admission_period_id' => $lead->admission_period_id,
            'program_id' => $lead->program_id, 'status' => 'submitted', 'submitted_at' => now(),
            'assigned_user_id' => $assignee->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $interviewId = DB::table('interviews')->insertGetId([
            'application_id' => $applicationId, 'interviewer_id' => $assignee->id, 'mode' => 'online',
            'status' => 'scheduled', 'starts_at' => now()->addDays(2), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($administrator)->post(route('administration.automation.store'), [
            'code' => 'interview-reminder', 'name' => 'Pengingat Wawancara', 'trigger' => 'interview_reminder',
            'action' => 'create_internal_reminder', 'interval_days' => 3,
        ])->assertRedirect();
        $ruleId = DB::table('automation_rules')->where('code', 'interview-reminder')->value('id');
        $this->patch(route('administration.automation.toggle', $ruleId))->assertRedirect();

        $runner = app(AutomationRunner::class);
        $this->assertSame(1, $runner->processScheduledReminders());
        $this->assertSame(0, $runner->processScheduledReminders());
        $this->assertDatabaseHas('tasks', ['interview_id' => $interviewId, 'assigned_user_id' => $assignee->id, 'category' => 'interview']);
        $this->assertDatabaseHas('automation_logs', ['automation_rule_id' => $ruleId, 'status' => 'success']);
    }

    public function test_payment_due_rule_creates_a_task_for_the_responsible_user(): void
    {
        $administrator = $this->administrator();
        $registration = $this->registration();
        $assignee = User::factory()->create(['account_status' => 'active']);
        $registrationRow = DB::table('registrations')->where('id', $registration)->first();
        $application = DB::table('applications')->where('id', $registrationRow->application_id)->first();
        DB::table('applications')->where('id', $application->id)->update(['assigned_user_id' => $assignee->id]);
        $planId = DB::table('payment_plans')->insertGetId([
            'registration_id' => $registration, 'admission_period_id' => $application->admission_period_id,
            'program_id' => $application->program_id, 'name' => 'Tagihan otomasi', 'tuition_fee' => '1000',
            'registration_fee' => '0', 'discount_amount' => '0', 'installment_count' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $installmentId = DB::table('payment_installments')->insertGetId([
            'payment_plan_id' => $planId, 'sequence' => 1, 'amount' => '1000',
            'due_on' => today()->addDay()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($administrator)->post(route('administration.automation.store'), [
            'code' => 'payment-due-reminder', 'name' => 'Pengingat Cicilan', 'trigger' => 'payment_reminder',
            'action' => 'create_internal_reminder', 'interval_days' => 3,
        ])->assertRedirect();
        $ruleId = DB::table('automation_rules')->where('code', 'payment-due-reminder')->value('id');
        $this->patch(route('administration.automation.toggle', $ruleId))->assertRedirect();

        $this->assertSame(1, app(AutomationRunner::class)->processScheduledReminders());
        $this->assertDatabaseHas('tasks', [
            'payment_installment_id' => $installmentId, 'assigned_user_id' => $assignee->id, 'category' => 'payment_reminder',
        ]);
    }

    public function test_scheduled_reminders_do_not_starve_candidates_after_the_first_thousand(): void
    {
        $assignee = User::factory()->create(['account_status' => 'active']);
        $categoryId = DB::table('content_categories')->insertGetId([
            'code' => 'SCALE-QA', 'name' => 'Scale QA', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $ruleId = DB::table('automation_rules')->insertGetId([
            'code' => 'scale-content-reminder', 'name' => 'Pengingat konten skala', 'is_enabled' => true,
            'configuration' => json_encode([
                'trigger' => 'content_reminder', 'action' => 'create_internal_reminder', 'interval_days' => 3,
            ], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $now = now();
        $rows = [];
        for ($index = 1; $index <= 1001; $index++) {
            $rows[] = [
                'content_category_id' => $categoryId, 'assigned_user_id' => $assignee->id,
                'title' => 'Konten skala '.$index, 'scheduled_at' => $now->copy()->addDays(2),
                'status' => 'scheduled', 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 250) as $batch) {
            DB::table('content_plans')->insert($batch);
        }
        $candidateIds = DB::table('content_plans')->orderBy('id')->pluck('id');
        $terminalLogs = [];
        foreach ($candidateIds->take(1000) as $candidateId) {
            $terminalLogs[] = [
                'automation_rule_id' => $ruleId,
                'execution_key' => 'scheduled:'.$ruleId.':content_reminder:'.$candidateId,
                'status' => 'success', 'executed_at' => $now, 'context' => '{}', 'error_message' => null,
                'rule_version' => 1, 'retry_count' => 1, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($terminalLogs, 250) as $batch) {
            DB::table('automation_logs')->insert($batch);
        }

        $this->assertSame(1, app(AutomationRunner::class)->processScheduledReminders());
        $this->assertDatabaseHas('tasks', [
            'content_plan_id' => $candidateIds->last(), 'assigned_user_id' => $assignee->id, 'category' => 'content',
        ]);
    }

    public function test_non_administrator_cannot_manage_automation_rules(): void
    {
        $staff = User::factory()->create(['account_status' => 'active']);
        $roleId = DB::table('roles')->insertGetId([
            'code' => Role::MARKETING_STAFF, 'name' => 'Marketing Staff', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $staff->roles()->attach($roleId);

        $this->actingAs($staff)->get(route('administration.automation.index'))->assertForbidden();
    }

    private function administrator(): User
    {
        $administrator = User::factory()->create(['account_status' => 'active']);
        $roleId = DB::table('roles')->insertGetId([
            'code' => Role::SUPER_ADMIN, 'name' => 'Super Administrator', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $administrator->roles()->attach($roleId);

        return $administrator;
    }

    private function lead(): int
    {
        $period = DB::table('admission_periods')->insertGetId([
            'code' => 'AUTO-QA', 'name' => 'Automation QA', 'year' => 2030, 'starts_on' => '2030-01-01',
            'ends_on' => '2030-12-31', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $program = DB::table('programs')->insertGetId([
            'code' => 'AUTO-QA', 'name' => 'Automation QA', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('leads')->insertGetId([
            'admission_period_id' => $period, 'program_id' => $program, 'full_name' => 'Lead Otomasi QA',
            'status' => 'new_lead', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function registration(): int
    {
        $leadId = $this->lead();
        $lead = DB::table('leads')->where('id', $leadId)->first();
        $applicationId = DB::table('applications')->insertGetId([
            'lead_id' => $leadId, 'admission_period_id' => $lead->admission_period_id,
            'program_id' => $lead->program_id, 'status' => 'submitted', 'submitted_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('registrations')->insertGetId([
            'application_id' => $applicationId, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

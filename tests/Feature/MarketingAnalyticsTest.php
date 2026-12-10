<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MarketingAnalytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MarketingAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_analytics_are_derived_from_unique_leads_and_respect_staff_scope(): void
    {
        $manager = $this->user('marketing_manager');
        $staff = $this->user('marketing_staff');
        $other = $this->user('marketing_staff');
        $period = $this->period();
        $programA = $this->program('A');
        $programB = $this->program('B');
        $source = DB::table('lead_sources')->insertGetId(['code' => 'web', 'name' => 'Website']);
        $school = DB::table('schools')->insertGetId(['name' => 'Sekolah Uji', 'city' => 'Jakarta']);
        $lead = DB::table('leads')->insertGetId([
            'admission_period_id' => $period, 'program_id' => $programA, 'school_id' => $school,
            'lead_source_id' => $source, 'assigned_user_id' => $staff->id, 'full_name' => 'Lead Uji',
            'status' => 'interested', 'last_contact_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $hiddenLead = DB::table('leads')->insertGetId([
            'admission_period_id' => $period, 'assigned_user_id' => $other->id, 'full_name' => 'Lead Privat',
            'status' => 'new_lead', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $firstApp = $this->application($lead, $programA, $period, 'verified');
        $secondApp = $this->application($lead, $programB, $period, 'verified');
        $this->application($hiddenLead, $programA, $period, 'submitted');
        DB::table('interviews')->insert([
            ['application_id' => $firstApp, 'status' => 'completed', 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['application_id' => $secondApp, 'status' => 'completed', 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('registrations')->insert([
            ['application_id' => $firstApp, 'status' => 'registered', 'registered_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['application_id' => $secondApp, 'status' => 'registered', 'registered_at' => now(), 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('selection_results')->insert([
            ['application_id' => $firstApp, 'decided_by' => $manager->id, 'outcome' => 'accepted', 'workflow_state' => 'published', 'decided_at' => now()->subMinute(), 'published_at' => now()->subMinute(), 'created_at' => now()->subMinute(), 'updated_at' => now()->subMinute()],
            ['application_id' => $firstApp, 'decided_by' => $manager->id, 'outcome' => 'rejected', 'workflow_state' => 'published', 'decided_at' => now(), 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['application_id' => $secondApp, 'decided_by' => $manager->id, 'outcome' => 'accepted', 'workflow_state' => 'published', 'decided_at' => now()->subMinute(), 'published_at' => now()->subMinute(), 'created_at' => now()->subMinute(), 'updated_at' => now()->subMinute()],
            ['application_id' => $secondApp, 'decided_by' => $manager->id, 'outcome' => 'rejected', 'workflow_state' => 'draft', 'decided_at' => now(), 'published_at' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $analytics = app(MarketingAnalytics::class);
        $staffData = $analytics->build($staff, ['from' => now('Asia/Jakarta')->toDateString(), 'to' => now('Asia/Jakarta')->toDateString()]);
        $this->assertSame(1, $staffData['metrics'][0]['value']);
        $this->assertSame(1, $staffData['admission']['applicants']);
        $this->assertSame(1, $staffData['admission']['registered']);
        $this->assertSame(100.0, $staffData['metrics'][9]['value']);
        $this->assertNull($staffData['finance']);
        $this->assertSame('not_configured', $staffData['targets']['status']);
        $this->assertSame(1, count($staffData['team']['rows']));
        $this->assertSame('Website', $staffData['sources'][0]['label']);
        $this->assertSame('Sekolah Uji', $staffData['schools'][0]['name']);

        $managerData = $analytics->build($manager, ['from' => now('Asia/Jakarta')->toDateString(), 'to' => now('Asia/Jakarta')->toDateString()]);
        $this->assertSame(2, $managerData['metrics'][0]['value']);
        $this->assertSame(2, $managerData['admission']['applicants']);
        $this->assertSame(1, $managerData['admission']['accepted']);
        $this->assertSame(1, collect($managerData['team']['rows'])->firstWhere('user_id', $staff->id)['accepted']);
    }

    public function test_zero_denominators_are_not_reported_as_zero_percent_and_finance_is_role_gated(): void
    {
        $user = $this->user('marketing_manager');
        $this->period();
        $analytics = app(MarketingAnalytics::class);
        $data = $analytics->build($user, ['from' => now('Asia/Jakarta')->toDateString(), 'to' => now('Asia/Jakarta')->toDateString()]);
        $this->assertNull($data['metrics'][9]['value']);
        $this->assertNull($data['metrics'][10]['value']);
        $this->assertNull($data['finance']);
        $this->assertSame([0], $data['trends']['leads']);

        $admin = $this->user('super_admin');
        $adminData = $analytics->build($admin, ['from' => now('Asia/Jakarta')->toDateString(), 'to' => now('Asia/Jakarta')->toDateString()]);
        $this->assertNotNull($adminData['finance']);
        $this->assertSame(0, $adminData['finance']['fully_paid']);
        $this->assertContains('fully_paid_students', array_column($adminData['metrics'], 'key'));
    }

    public function test_analytics_csv_is_available_to_marketing_roles_and_denied_to_unrelated_roles(): void
    {
        $this->withoutVite();
        $manager = $this->user('marketing_manager');
        $viewer = $this->user('viewer');
        $this->actingAs($viewer)->get(route('monitoring.analytics.index'))->assertForbidden();

        $response = $this->actingAs($manager)->get(route('monitoring.analytics.export', [
            'from' => now('Asia/Jakarta')->toDateString(), 'to' => now('Asia/Jakarta')->toDateString(),
        ]))->assertOk()->assertDownload();
        $this->assertStringContainsString('Total Leads', $response->streamedContent());
        $this->assertStringContainsString('Belum dikonfigurasi', $response->streamedContent());
    }

    public function test_funnel_uses_a_unique_lead_creation_cohort_and_cumulative_stage_progress(): void
    {
        $staff = $this->user('marketing_staff');
        $period = $this->period();
        $program = $this->program('COHORT');
        $today = now('Asia/Jakarta')->toDateString();
        $interestedLead = DB::table('leads')->insertGetId([
            'admission_period_id' => $period, 'assigned_user_id' => $staff->id, 'full_name' => 'Interested',
            'status' => 'interested', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $appliedLead = DB::table('leads')->insertGetId([
            'admission_period_id' => $period, 'assigned_user_id' => $staff->id, 'full_name' => 'Applied',
            'status' => 'applied', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $oldLead = DB::table('leads')->insertGetId([
            'admission_period_id' => $period, 'assigned_user_id' => $staff->id, 'full_name' => 'Older Cohort Applicant',
            'status' => 'applied', 'created_at' => now()->subDays(3), 'updated_at' => now(),
        ]);
        foreach ([$interestedLead, $appliedLead, $oldLead] as $leadId) {
            $this->application($leadId, $program, $period, 'submitted');
        }

        $data = app(MarketingAnalytics::class)->build($staff, ['from' => $today, 'to' => $today]);
        $this->assertSame(2, $data['metrics'][0]['value']);
        $this->assertSame(2, $data['metrics'][3]['value']);
        $this->assertSame(2, $data['metrics'][5]['value']);
        $this->assertSame(2, $data['funnel'][0]['value']);
        $this->assertSame(2, $data['funnel'][2]['value']);
        $this->assertSame(2, $data['funnel'][3]['value']);
        foreach ($data['funnel'] as $stage) {
            $this->assertTrue($stage['conversion_rate'] === null || $stage['conversion_rate'] <= 100);
            $this->assertTrue($stage['dropoff_rate'] === null || $stage['dropoff_rate'] >= 0);
        }
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $roleId = DB::table('roles')->where('code', $role)->value('id')
            ?? DB::table('roles')->insertGetId([
                'code' => $role, 'name' => $role,
                'data_scope' => in_array($role, ['super_admin', 'marketing_manager', 'admission_staff'], true) ? 'all' : 'own',
            ]);
        DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => $roleId]);

        return $user;
    }

    private function period(): int
    {
        return DB::table('admission_periods')->insertGetId([
            'code' => fake()->unique()->bothify('P####'), 'name' => 'Periode Uji', 'year' => 2026,
            'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'is_active' => true,
        ]);
    }

    private function program(string $suffix): int
    {
        return DB::table('programs')->insertGetId(['code' => 'PROGRAM-'.$suffix, 'name' => 'Program '.$suffix]);
    }

    private function application(int $lead, int $program, int $period, string $status): int
    {
        return DB::table('applications')->insertGetId([
            'lead_id' => $lead, 'program_id' => $program, 'admission_period_id' => $period,
            'status' => $status, 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

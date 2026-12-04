<?php

namespace Tests\Feature;

use App\Models\ManualMarketingActivity;
use App\Models\User;
use App\Services\ActivityReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ActivityReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_aggregates_existing_sources_with_filter_and_source_references(): void
    {
        $staff = $this->userWithRole('marketing_staff');
        $other = $this->userWithRole('marketing_staff');
        [$period, $program, $school] = $this->masters();
        $lead = DB::table('leads')->insertGetId([
            'admission_period_id' => $period, 'program_id' => $program, 'school_id' => $school,
            'assigned_user_id' => $staff->id, 'full_name' => 'Lead Scoped QA', 'status' => 'new_lead',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('follow_ups')->insert([
            'lead_id' => $lead, 'assigned_user_id' => $staff->id, 'status' => 'completed',
            'channel' => 'phone', 'due_at' => now()->subHour(), 'completed_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherLead = DB::table('leads')->insertGetId([
            'admission_period_id' => $period, 'program_id' => $program, 'school_id' => $school,
            'assigned_user_id' => $other->id, 'full_name' => 'Other Scoped QA', 'status' => 'new_lead',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('lead_activities')->insert([
            'lead_id' => $otherLead, 'actor_id' => $other->id, 'type' => 'call', 'occurred_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $manual = ManualMarketingActivity::query()->create([
            'created_by' => $staff->id, 'assigned_user_id' => $staff->id, 'school_id' => $school,
            'category' => 'school_visit', 'title' => 'Kunjungan QA', 'occurred_at' => now(),
            'participant_count' => 28, 'status' => 'completed',
        ]);

        $this->actingAs($staff);
        $report = app(ActivityReport::class);
        $filters = ['from' => now('Asia/Jakarta')->toDateString(), 'to' => now('Asia/Jakarta')->toDateString()];
        $rows = $report->page($staff, $filters)->getCollection();

        $this->assertGreaterThanOrEqual(3, $rows->count());
        $this->assertSame($rows->count(), $rows->pluck('reference')->unique()->count());
        $this->assertTrue($rows->contains(fn ($row) => $row->reference === 'lead:'.$lead));
        $this->assertTrue($rows->contains(fn ($row) => $row->source === 'follow_up'));
        $this->assertTrue($rows->contains(fn ($row) => $row->manual_activity_id !== null && (int) $row->participants === 28));
        $this->assertFalse($rows->contains(fn ($row) => $row->reference === 'lead:'.$otherLead));
        $summary = $report->summary($staff, $filters);
        $this->assertSame(1, $summary['follow_ups']);
        $this->assertSame(1, $summary['school_outreach']);
        $this->assertFalse($rows->contains(fn ($row) => $row->source === 'payment'));
        $trend = $report->trend($staff, $filters);
        $this->assertCount(1, $trend['labels']);
        $this->assertGreaterThan(0, $report->performance($staff, $filters)->count());

        $this->withoutVite()->get(route('monitoring.activities.index', $filters + [
            'pic' => $staff->id, 'school' => $school, 'program' => $program,
        ]))->assertOk()
            ->assertSee('Lead baru: Lead Scoped QA')
            ->assertSee('<option value="'.$staff->id.'" selected>'.e($staff->name).'</option>', false)
            ->assertSee('<option value="'.$school.'" selected>Sekolah Aktivitas QA</option>', false)
            ->assertSee('<option value="'.$program.'" selected>Program QA</option>', false);

        $this->get(route('monitoring.activities.create'))->assertOk()
            ->assertSee('Sekolah Aktivitas QA');
        $this->get(route('monitoring.activities.edit', $manual))->assertOk()
            ->assertSee('<option value="'.$school.'" selected>Sekolah Aktivitas QA</option>', false);
    }

    public function test_staff_can_record_private_activity_but_cannot_edit_another_staffs_record(): void
    {
        Storage::fake('local');
        $staff = $this->userWithRole('marketing_staff');
        $other = $this->userWithRole('marketing_staff');
        $this->withoutVite()->actingAs($staff);
        [$period, $program, $school] = $this->masters();

        $this->post(route('monitoring.activities.store'), [
            'category' => 'school_outreach', 'title' => 'Sosialisasi QA', 'occurred_at' => now('Asia/Jakarta')->format('Y-m-d\\TH:i'),
            'description' => 'Catatan kunjungan', 'assigned_user_id' => $other->id, 'school_id' => $school,
            'target_audience' => 'Siswa', 'participant_count' => 25, 'status' => 'completed',
            'result' => 'Terdata', 'notes' => 'Catatan internal', 'attachment' => UploadedFile::fake()->image('dokumentasi.png'),
        ])->assertSessionHasErrors('assigned_user_id');
        $this->post(route('monitoring.activities.store'), [
            'category' => 'school_outreach', 'title' => 'Sosialisasi QA', 'occurred_at' => now('Asia/Jakarta')->format('Y-m-d\\TH:i'),
            'description' => 'Catatan kunjungan', 'school_id' => $school,
            'target_audience' => 'Siswa', 'participant_count' => 25, 'status' => 'completed',
            'result' => 'Terdata', 'notes' => 'Catatan internal', 'attachment' => UploadedFile::fake()->image('dokumentasi.png'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $activity = ManualMarketingActivity::query()->sole();
        $this->assertSame($staff->id, $activity->created_by);
        $this->assertSame($staff->id, $activity->assigned_user_id);
        Storage::disk('local')->assertExists($activity->documentation_path);
        $this->get(route('monitoring.activities.document', $activity))->assertDownload('dokumentasi.png');

        $this->actingAs($other)->get(route('monitoring.activities.edit', $activity))->assertForbidden();
        $this->get(route('monitoring.activities.document', $activity))->assertForbidden();
        $this->patch(route('monitoring.activities.archive', $activity))->assertForbidden();
        $this->actingAs($staff)->patch(route('monitoring.activities.archive', $activity))->assertRedirect();
        $this->assertNotNull($activity->fresh()->archived_at);
        $this->assertDatabaseHas('audit_logs', ['subject_type' => ManualMarketingActivity::class, 'subject_id' => (string) $activity->id, 'action' => 'manual_activity.archived']);
    }

    public function test_csv_xlsx_and_pdf_exports_use_the_same_filtered_activity_rows(): void
    {
        $manager = $this->userWithRole('marketing_manager');
        ManualMarketingActivity::query()->create([
            'created_by' => $manager->id, 'assigned_user_id' => $manager->id,
            'category' => 'other', 'title' => 'Export activity QA', 'occurred_at' => now(), 'status' => 'completed',
        ]);
        $this->withoutVite()->actingAs($manager);
        $query = ['from' => now('Asia/Jakarta')->toDateString(), 'to' => now('Asia/Jakarta')->toDateString()];

        $csv = $this->get(route('monitoring.activities.export', $query + ['format' => 'csv']))->assertOk();
        $this->assertStringContainsString('Export activity QA', $csv->streamedContent());
        $this->get(route('monitoring.activities.export', $query + ['format' => 'xlsx']))
            ->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $pdf = $this->get(route('monitoring.activities.export', $query + ['format' => 'pdf']))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    public function test_admission_activity_rows_require_admission_access(): void
    {
        $manager = $this->userWithRole('marketing_manager');
        $marketingStaff = $this->userWithRole('marketing_staff');
        $admissionStaff = $this->userWithRole('admission_staff');
        [$period, $program, $school] = $this->masters();
        $lead = DB::table('leads')->insertGetId([
            'admission_period_id' => $period, 'program_id' => $program, 'school_id' => $school,
            'assigned_user_id' => $admissionStaff->id, 'full_name' => 'Confidential Applicant QA', 'status' => 'applied',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $application = DB::table('applications')->insertGetId([
            'lead_id' => $lead, 'admission_period_id' => $period, 'program_id' => $program,
            'assigned_user_id' => $admissionStaff->id, 'status' => 'submitted', 'submitted_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $report = app(ActivityReport::class);
        $filters = ['from' => now('Asia/Jakarta')->toDateString(), 'to' => now('Asia/Jakarta')->toDateString()];

        foreach ([$manager, $marketingStaff] as $marketingUser) {
            $rows = $report->page($marketingUser, $filters)->getCollection();
            $this->assertFalse($rows->contains(fn ($row) => in_array($row->source, ['admission', 'interview', 'selection', 'registration', 'payment'], true)));
            $this->assertFalse($rows->contains(fn ($row) => str_starts_with($row->title, 'Pendaftar baru:')));
        }

        $admissionRows = $report->page($admissionStaff, $filters)->getCollection();
        $this->assertTrue($admissionRows->contains(fn ($row) => $row->source === 'admission' && (int) $row->lead_id === $lead));
        $this->assertTrue($admissionRows->contains(fn ($row) => $row->url === '/admission/applicants/'.$application));
    }

    private function userWithRole(string $code): User
    {
        $user = User::factory()->create();
        $role = DB::table('roles')->where('code', $code)->value('id')
            ?? DB::table('roles')->insertGetId(['code' => $code, 'name' => str($code)->headline()]);
        $user->roles()->attach($role);

        return $user;
    }

    /** @return array{int, int, int} */
    private function masters(): array
    {
        $period = DB::table('admission_periods')->insertGetId([
            'code' => 'ACTIVITY-QA', 'name' => 'Periode Aktivitas QA', 'year' => 2030,
            'starts_on' => '2030-01-01', 'ends_on' => '2030-12-31', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $program = DB::table('programs')->insertGetId([
            'code' => 'ACT-QA', 'name' => 'Program QA', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $school = DB::table('schools')->insertGetId([
            'name' => 'Sekolah Aktivitas QA', 'city' => 'Bandung', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$period, $program, $school];
    }
}

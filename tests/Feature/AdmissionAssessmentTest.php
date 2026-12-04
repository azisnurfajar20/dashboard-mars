<?php

namespace Tests\Feature;

use App\Models\AdmissionInterview;
use App\Models\MessageTemplate;
use App\Models\SelectionDecision;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdmissionAssessmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_group_scheduling_prevents_conflicts_and_records_rescheduling(): void
    {
        $this->withoutVite();
        [$staff, $first, $second, $third] = $this->fixtures();
        $url = route('admission.interviews.store');
        $schedule = [
            'application_ids' => [$first, $second],
            'interviewer_id' => $staff->id,
            'mode' => 'offline',
            'starts_at' => '2030-08-12T10:00',
            'ends_at' => '2030-08-12T11:00',
            'location_or_link' => 'Ruang 1',
        ];

        $this->actingAs($staff)->get(route('admission.interviews.create', ['application_id' => $first]))->assertOk();
        $this->post($url, $schedule)->assertRedirect()->assertSessionHasNoErrors();
        $group = AdmissionInterview::query()->get();
        $this->assertCount(2, $group);
        $this->assertNotNull($group[0]->group_key);
        $this->assertSame($group[0]->group_key, $group[1]->group_key);
        $this->postJson($url, array_replace($schedule, ['application_ids' => [$third]]))
            ->assertUnprocessable()->assertJsonValidationErrors('starts_at');
        $entry = $group[0];
        $this->get(route('admission.interviews.show', $entry))->assertOk()->assertSee('Ruang 1');
        $this->patch(route('admission.interviews.reschedule', $entry), array_replace($schedule, [
            'starts_at' => '2030-08-12T12:00', 'ends_at' => '2030-08-12T13:00',
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('rescheduled', $entry->fresh()->status);
        $this->assertNull($entry->fresh()->group_key);
        $this->assertDatabaseHas('audit_logs', ['action' => 'interview.rescheduled']);
        $this->get(route('admission.interviews.index', ['view' => 'calendar', 'date' => '2030-08-12']))
            ->assertOk()->assertSee('12:00')->assertSee('10:00');
    }

    public function test_weighted_assessment_and_approval_precede_private_publication(): void
    {
        $this->withoutVite();
        [$staff, $application] = $this->fixtures();
        $admin = $this->user('super_admin');
        $interview = AdmissionInterview::query()->create([
            'application_id' => $application, 'interviewer_id' => $staff->id,
            'status' => 'scheduled', 'mode' => 'offline',
        ]);
        DB::table('applications')->where('id', $application)->update(['status' => 'interview_scheduled']);
        $scores = array_fill_keys(array_keys(config('admission-assessment.criteria')), 80);
        $scores['communication'] = 100;
        $this->actingAs($staff)->post(route('admission.interviews.assess', $interview), [
            'criteria' => $scores, 'recommendation' => 'with_conditions', 'notes' => 'Komentar internal wawancara',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('83.00', $interview->fresh()->score);
        $this->assertDatabaseHas('applications', ['id' => $application, 'status' => 'selection_process']);

        $this->get(route('admission.selection.index'))->assertOk()->assertSee('83');
        $this->get(route('admission.selection.show', $application))->assertOk()->assertSee('Komentar internal wawancara');
        $data = ['application_ids' => [$application], 'outcome' => 'conditionally_accepted', 'notes' => 'Catatan internal seleksi'];
        $this->postJson(route('admission.selection.draft'), $data)->assertUnprocessable()->assertJsonValidationErrors('conditions');
        $this->post(route('admission.selection.draft'), $data + ['conditions' => 'Verifikasi dokumen tambahan'])->assertRedirect();
        $decision = SelectionDecision::query()->sole();
        $this->get(route('admission.selection.announcement'))->assertOk()->assertDontSee('APP-1');
        $approval = ['decision_ids' => [$decision->id]];
        $this->post(route('admission.selection.approve'), $approval)->assertForbidden();
        $this->actingAs($admin)->post(route('admission.selection.approve'), $approval)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('applications', ['id' => $application, 'status' => 'accepted']);
        $this->assertNull($decision->fresh()->conditions_verified_at);
        $this->post(route('admission.selection.conditions', $decision), ['verification_note' => 'Sudah diperiksa'])->assertRedirect();
        $this->assertNotNull($decision->fresh()->conditions_verified_at);
        $this->postJson(route('admission.selection.publish', $decision), [])->assertUnprocessable();
        $this->post(route('admission.selection.publish', $decision), ['confirm_publish' => '1'])->assertRedirect();
        $this->get(route('admission.selection.announcement'))->assertOk()->assertSee('APP-1')
            ->assertDontSee('Komentar internal wawancara')->assertDontSee('Catatan internal seleksi');
        $this->get(route('admission.selection.announcement', ['format' => 'pdf', 'application_id' => $application]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('admission.selection.announcement', ['format' => 'xlsx']))
            ->assertOk()->assertDownload('pengumuman-seleksi.xlsx');
    }

    public function test_admission_staff_use_only_active_templates_for_their_admission_context(): void
    {
        $this->withoutVite();
        [$staff, $application] = $this->fixtures();
        $lead = DB::table('applications')->where('id', $application)->value('lead_id');
        DB::table('leads')->where('id', $lead)->update(['whatsapp' => '081234567890']);
        $interview = AdmissionInterview::query()->create([
            'application_id' => $application, 'interviewer_id' => $staff->id, 'status' => 'scheduled',
            'starts_at' => '2030-08-12 10:00:00',
        ]);
        $template = MessageTemplate::query()->create([
            'code' => 'INTERVIEW-INVITE', 'title' => 'Undangan', 'category' => 'event_invitation',
            'body' => 'Halo {{nama}}, interview pukul {{jam}}.', 'allowed_variables' => ['nama', 'jam'], 'is_active' => true,
        ]);
        $url = route('admission.interviews.message', ['interview' => $interview, 'template' => $template]);
        $this->actingAs($staff)->get(route('marketing.templates.index'))->assertForbidden();
        $this->get($url)->assertOk()->assertSee('Halo Peserta 1, interview pukul');
        $this->assertDatabaseMissing('audit_logs', ['action' => 'message_template_whatsapp_opened']);
        $this->post($url, ['action' => 'whatsapp'])->assertRedirectContains('https://wa.me/6281234567890?text=');
        $this->assertDatabaseHas('audit_logs', ['action' => 'message_template_whatsapp_opened', 'actor_id' => $staff->id]);
        $template->update(['is_active' => false]);
        $this->post($url, ['action' => 'copy'])->assertNotFound();
        DB::table('leads')->where('id', $lead)->update(['do_not_contact_at' => now()]);
        $this->get($url)->assertConflict();
    }

    private function fixtures(): array
    {
        $staff = $this->user('admission_staff');
        $period = DB::table('admission_periods')->insertGetId([
            'code' => 'ASSESS', 'name' => 'Periode Interview', 'year' => 2030, 'starts_on' => '2030-01-01', 'ends_on' => '2030-12-31',
        ]);
        $program = DB::table('programs')->insertGetId(['code' => 'ASSESS', 'name' => 'Program Interview']);
        $applications = [];
        foreach (range(1, 3) as $index) {
            $lead = DB::table('leads')->insertGetId(['admission_period_id' => $period, 'full_name' => 'Peserta '.$index]);
            $applications[] = DB::table('applications')->insertGetId([
                'registration_number' => 'APP-'.$index, 'lead_id' => $lead, 'admission_period_id' => $period,
                'program_id' => $program, 'status' => 'verified', 'submitted_at' => now(), 'verified_at' => now(),
            ]);
        }

        return [$staff, ...$applications];
    }

    private function user(string $code): User
    {
        $user = User::factory()->create();
        $role = DB::table('roles')->where('code', $code)->value('id')
            ?? DB::table('roles')->insertGetId(['code' => $code, 'name' => $code,
                'data_scope' => in_array($code, ['super_admin', 'admission_staff'], true) ? 'all' : 'own']);
        $user->roles()->attach($role);

        return $user;
    }
}

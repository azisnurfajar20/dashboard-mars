<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LeadPipelineTest extends TestCase
{
    use RefreshDatabase;

    public function test_board_and_list_are_scoped_and_registered_requires_confirmation_and_history(): void
    {
        $this->withoutVite();
        $owner = $this->user('marketing_staff');
        $other = $this->user('marketing_staff');
        $ownedId = $this->lead($owner, 'Owned Pipeline Lead', 'joined_group');
        $otherId = $this->lead($other, 'Private Pipeline Lead');
        $this->actingAs($owner)->get(route('marketing.pipeline.index', ['stage' => 'contacted']))
            ->assertOk()->assertSee('Owned Pipeline Lead')->assertDontSee('Private Pipeline Lead');
        $this->get(route('leads.index', ['stage' => 'contacted', 'sort' => 'name']))
            ->assertOk()->assertSee('Owned Pipeline Lead')->assertDontSee('Private Pipeline Lead');

        $this->patchJson(route('marketing.pipeline.stage', $otherId), ['stage' => 'interested'])->assertNotFound();
        $stage = route('marketing.pipeline.stage', $ownedId);
        $this->patchJson($stage, ['stage' => 'registered'])->assertUnprocessable()->assertJsonValidationErrors('stage');
        $this->assertDatabaseCount('lead_status_histories', 0);

        $body = ['stage' => 'registered', 'reason' => 'Pendaftaran dikonfirmasi oleh PIC', 'registration_confirmed' => true];
        $this->patchJson($stage, $body)->assertOk()->assertJsonPath('stage', 'registered');
        $this->patchJson($stage, $body)->assertOk();
        $this->assertDatabaseCount('lead_status_histories', 1);
        $this->assertDatabaseHas('lead_status_histories', [
            'lead_id' => $ownedId, 'from_status' => 'joined_group', 'to_status' => 'registered',
            'changed_by' => $owner->id, 'reason' => $body['reason'],
        ]);
        $this->assertDatabaseHas('lead_activities', ['lead_id' => $ownedId, 'type' => 'lead_stage_changed']);
        $this->get(route('leads.show', $ownedId))
            ->assertOk()->assertSee($body['reason'])
            ->assertSee(route('marketing.followups.create', ['lead_id' => $ownedId]), false)
            ->assertSee(route('marketing.templates.index', ['lead_id' => $ownedId]), false);
    }

    public function test_manager_can_reassign_owned_work_and_staff_can_archive_only_visible_leads(): void
    {
        $owner = $this->user('marketing_staff');
        $newOwner = $this->user('marketing_staff');
        $manager = $this->user('marketing_manager');
        $viewer = $this->user('viewer');
        $lead = $this->lead($owner, 'Lead assignment');
        $followUp = DB::table('follow_ups')->insertGetId([
            'assigned_user_id' => $owner->id, 'lead_id' => $lead, 'due_at' => now(),
        ]);
        $task = DB::table('tasks')->insertGetId([
            'assigned_user_id' => $owner->id, 'lead_id' => $lead, 'follow_up_id' => $followUp,
            'category' => 'follow_up', 'title' => 'Tindak lanjut', 'due_at' => now(),
        ]);

        $assign = route('marketing.pipeline.assign', $lead);
        $this->actingAs($owner)->patchJson($assign, ['assigned_user_id' => $newOwner->id])->assertForbidden();
        $this->actingAs($manager)->patchJson($assign, ['assigned_user_id' => $viewer->id])->assertUnprocessable();
        $this->patch($assign, ['assigned_user_id' => $newOwner->id])->assertRedirect();
        $this->assertDatabaseHas('leads', ['id' => $lead, 'assigned_user_id' => $newOwner->id]);
        $this->assertDatabaseHas('tasks', ['id' => $task, 'assigned_user_id' => $newOwner->id]);
        $this->assertDatabaseHas('follow_ups', ['id' => $followUp, 'assigned_user_id' => $newOwner->id]);

        $archive = route('marketing.pipeline.destroy', $lead);
        $this->actingAs($owner)->delete($archive)->assertNotFound();
        $this->actingAs($newOwner)->delete($archive)->assertRedirect(route('marketing.pipeline.index'));
        $this->assertSoftDeleted('leads', ['id' => $lead]);
        $this->assertDatabaseHas('tasks', ['id' => $task, 'status' => 'cancelled']);
        $this->assertDatabaseHas('follow_ups', ['id' => $followUp, 'status' => 'cancelled']);
    }

    public function test_csv_import_reuses_lead_creation_and_rejects_duplicate_contacts_atomically(): void
    {
        $this->withoutVite();
        $owner = $this->user('marketing_staff');
        $other = $this->user('marketing_staff');
        $this->lead($other, 'Private export record');
        $period = $this->period();
        $url = route('marketing.pipeline.import.store');
        $header = "full_name,admission_period_id,whatsapp,email,marketing_notes\n";
        $csv = $header."Imported Lead,$period,08123456789,first@example.test,=1+1\n";
        $this->actingAs($owner)->post($url, ['file' => $this->csv($csv)])
            ->assertRedirect(route('leads.index'));

        $this->assertDatabaseHas('leads', [
            'full_name' => 'Imported Lead', 'assigned_user_id' => $owner->id, 'marketing_notes' => '=1+1',
        ]);
        $this->assertDatabaseHas('tasks', ['assigned_user_id' => $owner->id, 'category' => 'follow_up']);

        $badCsv = $header."Rolled Back,$period,08987654321,another@example.test,Catatan\nNew Duplicate,$period,+62 812-3456-789,third@example.test,Catatan\n";
        $this->post($url, ['file' => $this->csv($badCsv)])->assertSessionHasErrors('file');
        $this->assertDatabaseMissing('leads', ['full_name' => 'Rolled Back']);
        $this->assertDatabaseCount('leads', 2);
        $this->assertDatabaseCount('tasks', 1);

        $response = $this->get(route('marketing.pipeline.export'))->assertOk();
        $output = $response->streamedContent();
        $this->assertStringContainsString('Imported Lead', $output);
        $this->assertStringContainsString("'=1+1", $output);
        $this->assertStringNotContainsString('Private export record', $output);
    }

    private function csv(string $contents): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('leads.csv', $contents);
    }

    private function user(string $code): User
    {
        $user = User::factory()->create();
        $role = DB::table('roles')->where('code', $code)->value('id')
            ?? DB::table('roles')->insertGetId(['code' => $code, 'name' => $code,
                'data_scope' => $code === 'marketing_manager' ? 'all' : 'own']);
        DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => $role]);

        return $user;
    }

    private function lead(User $owner, string $name, string $status = 'new_lead'): int
    {
        return DB::table('leads')->insertGetId([
            'assigned_user_id' => $owner->id, 'admission_period_id' => $this->period(),
            'full_name' => $name, 'status' => $status,
        ]);
    }

    private function period(): int
    {
        return DB::table('admission_periods')->insertGetId([
            'code' => fake()->unique()->bothify('period-####-????'), 'name' => 'Pipeline period',
            'year' => 2026, 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31',
            'is_active' => true,
        ]);
    }
}

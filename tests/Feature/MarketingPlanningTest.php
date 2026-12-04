<?php

namespace Tests\Feature;

use App\Models\ContentCategory;
use App\Models\ContentPlan;
use App\Models\MarketingEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MarketingPlanningTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_unprivileged_user_cannot_open_marketing_pages(): void
    {
        foreach (['pipeline', 'followups', 'calendar', 'content', 'templates'] as $menu) {
            $this->get(route("marketing.$menu.index"))->assertRedirect(route('login'));
        }
        $this->actingAs(User::factory()->create());
        foreach (['pipeline', 'followups', 'calendar', 'content', 'templates'] as $menu) {
            $this->get(route("marketing.$menu.index"))->assertForbidden();
        }
    }

    public function test_content_workflow_audits_changes_and_requires_publish_confirmation(): void
    {
        Storage::fake('local');
        $staff = $this->staff();
        $other = $this->staff();
        $this->withoutVite()->actingAs($staff);
        $data = [
            'title' => 'Simulasi konten', 'content_category_id' => ContentCategory::query()->firstOrFail()->id,
            'distribution_channel' => 'instagram', 'status' => 'scheduled', 'scheduled_at' => '2030-08-12T10:00',
            'caption' => "Dua baris\nkonten",
        ];
        $this->post(route('marketing.content.store'), $data + ['assigned_user_id' => $other->id])
            ->assertSessionHasErrors('assigned_user_id');
        $this->post(route('marketing.content.store'), $data + ['attachment' => UploadedFile::fake()->image('poster.png')])->assertRedirect()->assertSessionHasNoErrors();
        $plan = ContentPlan::query()->sole();
        $this->assertSame($staff->id, $plan->assigned_user_id);
        Storage::disk('local')->assertExists($plan->media_path);
        $this->get(route('marketing.content.attachment', $plan))->assertDownload('poster.png');
        $this->get(route('marketing.calendar.index', ['date' => '2030-08-12', 'source' => 'content']))
            ->assertOk()->assertSee('Simulasi konten')->assertSee('10:00');
        $published = array_replace($data, ['status' => 'published']);
        $this->put(route('marketing.content.update', $plan), $published)->assertSessionHasErrors('confirm_publish');
        $this->put(route('marketing.content.update', $plan), $published + ['confirm_publish' => '1'])->assertRedirect();
        $this->assertNotNull($plan->fresh()->published_at);
        $this->post(route('marketing.content.duplicate', $plan))->assertRedirect();
        $this->assertDatabaseHas('content_plans', ['title' => 'Simulasi konten (Salinan)', 'status' => 'draft', 'scheduled_at' => null, 'media_path' => null]);
        $this->actingAs($other)->get(route('marketing.content.attachment', $plan))->assertNotFound();
        $this->delete(route('marketing.content.destroy', $plan))->assertNotFound();
        $this->actingAs($staff)->delete(route('marketing.content.destroy', $plan))->assertRedirect();
        Storage::disk('local')->assertMissing($plan->media_path);
        $this->assertDatabaseHas('audit_logs', ['subject_id' => (string) $plan->id, 'action' => 'content.deleted']);
    }

    public function test_calendar_recurs_from_single_source_and_respects_owner_scope(): void
    {
        $actor = $this->staff();
        $other = $this->staff();
        $this->withoutVite()->actingAs($actor);
        $fields = [
            'title' => 'Kunjungan uji', 'kind' => 'school_visit', 'starts_at' => '2030-08-12T10:30',
            'ends_at' => '2030-08-12T11:30', 'status' => 'scheduled', 'recurrence' => 'weekly', 'recurs_until' => '2030-08-30',
        ];
        $this->post(route('marketing.calendar.store'), $fields)->assertRedirect();
        $event = MarketingEvent::query()->sole();
        $this->assertSame('2030-08-12 10:30', $event->starts_at->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'));
        $this->get(route('marketing.calendar.index', ['view' => 'day', 'date' => '2030-08-19']))
            ->assertOk()->assertSee('Kunjungan uji')->assertSee('10:30');
        $this->get(route('marketing.calendar.index', ['view' => 'day', 'date' => '2030-09-02']))
            ->assertOk()->assertDontSee('Kunjungan uji');
        $this->actingAs($other)->put(route('marketing.calendar.update', $event), $fields)->assertNotFound();
        $this->actingAs($actor)->delete(route('marketing.calendar.destroy', $event))->assertRedirect();
        $this->assertDatabaseCount('marketing_events', 0);
    }

    private function staff(): User
    {
        $user = User::factory()->create();
        $role = DB::table('roles')->where('code', 'marketing_staff')->value('id')
            ?? DB::table('roles')->insertGetId(['code' => 'marketing_staff', 'name' => 'Marketing Staff']);
        $user->roles()->attach($role);

        return $user;
    }
}

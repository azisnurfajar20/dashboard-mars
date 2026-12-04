<?php

namespace Tests\Feature;

use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\MessageTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MarketingEngagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_templates_render_scoped_lead_data_and_record_only_explicit_usage(): void
    {
        $this->withoutVite();
        $manager = $this->marketingUser('marketing_manager');
        $staff = $this->marketingUser('marketing_staff');
        $lead = $this->lead($staff);
        $this->actingAs($manager);
        $this->get(route('marketing.templates.create'))->assertOk();

        $payload = [
            'code' => 'INTRO', 'title' => 'Pesan pembuka', 'category' => 'first_contact',
            'body' => "Halo {{nama}}\nJam {{jam}}", 'is_active' => true,
        ];
        $this->post(route('marketing.templates.store'), array_replace($payload, ['body' => "{{exec('unsafe')}}"]))
            ->assertSessionHasErrors('body');
        $this->post(route('marketing.templates.store'), $payload)->assertRedirect();
        $template = MessageTemplate::sole();
        $this->assertSame(['nama', 'jam'], $template->allowed_variables);

        $this->actingAs($staff);
        $this->get(route('marketing.templates.index'))->assertOk()->assertSee('Pesan pembuka');
        $this->post(route('marketing.templates.store'), $payload)->assertForbidden();
        $this->get(route('marketing.templates.preview', ['template' => $template, 'lead_id' => $lead]))
            ->assertOk()->assertSee('Halo Contoh Lead')->assertSee('{{jam}}')->assertDontSee('Buka WhatsApp');
        $this->assertDatabaseCount('audit_logs', 0);

        $params = ['template' => $template, 'lead_id' => $lead, 'jam' => '13:45'];
        $this->get(route('marketing.templates.preview', $params))->assertOk()->assertSee('Jam 13:45')->assertSee('Buka WhatsApp');
        $this->post(route('marketing.templates.use', $params), ['action' => 'copy'])->assertNoContent();
        $this->post(route('marketing.templates.use', $params), ['action' => 'whatsapp'])
            ->assertRedirect('https://wa.me/628123456789?text=Halo%20Contoh%20Lead%0AJam%2013%3A45');
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $staff->id, 'action' => 'message_template_copied']);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $staff->id, 'action' => 'message_template_whatsapp_opened']);

        $this->post(route('marketing.templates.favorite', $template), ['favorite' => 1])->assertRedirect();
        $this->post(route('marketing.templates.favorite', $template), ['favorite' => 1])->assertRedirect();
        $this->assertDatabaseCount('message_template_favorites', 1);

        $this->actingAs($manager);
        $this->post(route('marketing.templates.duplicate', $template))->assertRedirect();
        $this->assertDatabaseHas('message_templates', ['title' => 'Pesan pembuka (salinan)', 'is_active' => false]);
        $this->delete(route('marketing.templates.destroy', $template))->assertRedirect();
        $this->actingAs($staff);
        $this->get(route('marketing.templates.preview', $params))->assertNotFound();
        $this->post(route('marketing.templates.use', $params), ['action' => 'whatsapp'])->assertNotFound();
    }

    public function test_followup_rescheduling_and_completion_keep_lead_history_and_next_date_consistent(): void
    {
        $this->withoutVite();
        $staff = $this->marketingUser('marketing_staff');
        $outsider = $this->marketingUser('marketing_staff');
        $lead = $this->lead($staff);
        $this->actingAs($staff);
        $this->get(route('marketing.followups.create', ['lead_id' => $lead]))->assertOk()->assertSee($lead->full_name);
        $this->post(route('marketing.followups.store'), [
            'lead_id' => $lead->id, 'channel' => 'phone', 'priority' => 'high',
            'due_at' => '2029-04-23T10:30', 'notes' => 'Hubungi setelah kelas.',
        ])->assertRedirect();
        $followup = FollowUp::sole();
        $editUrl = route('marketing.followups.edit', $followup);
        $this->get($editUrl)->assertOk()->assertSee('Hubungi setelah kelas.');
        $this->get(route('marketing.followups.index'))->assertOk()->assertSee($lead->full_name);

        $this->actingAs($outsider)->get($editUrl)->assertNotFound();

        $this->actingAs($staff);
        $this->patch(route('marketing.followups.update', $followup), [
            'channel' => 'phone', 'priority' => 'urgent', 'due_at' => '2029-04-24T12:00',
        ])->assertRedirect();
        $this->assertSame('2029-04-24 12:00:00', $lead->fresh()->next_follow_up_at->setTimezone('Asia/Jakarta')->toDateTimeString());
        $completion = ['result' => 'responded', 'communication_notes' => 'Minta brosur.', 'next_due_at' => '2029-04-25T09:15'];
        $this->patch(route('marketing.followups.complete', $followup), $completion)->assertRedirect();
        $this->patch(route('marketing.followups.complete', $followup), $completion)->assertRedirect();
        $this->assertDatabaseCount('follow_ups', 2);
        $this->assertDatabaseHas('follow_ups', ['id' => $followup->id, 'status' => 'completed', 'result' => 'responded']);
        $this->assertDatabaseHas('lead_activities', ['lead_id' => $lead->id, 'type' => 'follow_up_completed', 'notes' => "Merespons\nMinta brosur."]);
        $this->assertSame('2029-04-25 09:15:00', $lead->fresh()->next_follow_up_at->setTimezone('Asia/Jakarta')->toDateTimeString());
        $this->assertNotNull($lead->fresh()->last_contact_at);
        $next = FollowUp::where('status', 'scheduled')->sole();
        $this->patch(route('marketing.followups.cancel', $next))->assertRedirect();
        $this->assertNull($lead->fresh()->next_follow_up_at);

        $lead->forceFill(['do_not_contact_at' => now()])->save();
        $this->post(route('marketing.followups.store'), [
            'lead_id' => $lead->id, 'channel' => 'phone', 'priority' => 'normal', 'due_at' => '2029-04-27T09:15',
        ])->assertConflict();
    }

    private function marketingUser(string $code): User
    {
        $user = User::factory()->create();
        $role = DB::table('roles')->where('code', $code)->value('id')
            ?? DB::table('roles')->insertGetId(['code' => $code, 'name' => $code]);
        $user->roles()->attach($role);

        return $user;
    }

    private function lead(User $staff): Lead
    {
        $period = DB::table('admission_periods')->insertGetId([
            'code' => 'P2029', 'name' => 'Periode 2029', 'year' => 2029, 'starts_on' => '2029-01-01', 'ends_on' => '2029-12-31',
        ]);

        return Lead::forceCreate([
            'admission_period_id' => $period, 'full_name' => 'Contoh Lead',
            'assigned_user_id' => $staff->id, 'whatsapp' => '0812-3456-789',
        ]);
    }
}

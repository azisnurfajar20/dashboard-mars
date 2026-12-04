<?php

namespace Tests\Feature\Administration;

use App\Models\Role;
use App\Models\User;
use App\Services\MarsSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_update_settings_used_by_admission_messages(): void
    {
        $administrator = User::factory()->create();
        $roleId = DB::table('roles')->insertGetId([
            'code' => Role::SUPER_ADMIN, 'name' => 'Super Administrator', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $administrator->roles()->attach($roleId);

        $period = DB::table('admission_periods')->insertGetId([
            'code' => 'SETTING-PERIOD', 'name' => 'Periode setting', 'year' => 2030,
            'starts_on' => '2030-01-01', 'ends_on' => '2030-12-31', 'is_active' => true,
        ]);
        $source = DB::table('lead_sources')->insertGetId([
            'code' => 'SETTING-SOURCE', 'name' => 'Sumber setting', 'is_active' => true,
        ]);

        $this->actingAs($administrator)->put(route('administration.settings.update'), [
            'organization_name' => 'MARS Regional', 'registration_url' => 'https://example.test/daftar',
            'group_url' => 'https://example.test/grup', 'default_follow_up_interval_days' => 3,
            'default_lead_priority' => 'hot', 'default_lead_source_id' => $source, 'default_period_id' => $period,
        ])->assertRedirect();

        $settings = app(MarsSettings::class);
        $this->assertSame('MARS Regional', $settings->get('general.organization_name'));
        $this->assertSame('https://example.test/daftar', $settings->get('marketing.registration_url'));
        $this->assertSame(3, $settings->get('marketing.default_follow_up_interval_days'));
        $this->assertSame('hot', $settings->get('marketing.default_lead_priority'));
        $this->assertSame($source, $settings->get('marketing.default_lead_source_id'));
        $this->assertSame($period, $settings->get('admission.default_period_id'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.updated', 'subject_id' => 'messaging']);

        $this->withoutVite()->post(route('leads.store'), [
            'full_name' => 'Lead dengan interval', 'admission_period_id' => $period,
        ])->assertRedirect();
        $createdAt = CarbonImmutable::parse(DB::table('leads')->value('created_at'));
        $dueAt = CarbonImmutable::parse(DB::table('tasks')->value('due_at'));
        $this->assertSame($createdAt->addDays(3)->toDateString(), $dueAt->toDateString());
        $this->assertSame('hot', DB::table('leads')->value('priority'));
        $this->assertSame($source, (int) DB::table('leads')->value('lead_source_id'));
    }
}

<?php

namespace Tests\Feature\Administration;

use App\Models\Role;
use App\Models\User;
use App\Services\MarketingAnalytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_administrator_can_create_deactivate_and_delete_unused_school(): void
    {
        $administrator = User::factory()->create();
        $role = DB::table('roles')->insertGetId([
            'code' => Role::SUPER_ADMIN, 'name' => 'Super Administrator', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $administrator->roles()->attach($role);
        $this->withoutVite()->actingAs($administrator);

        $this->post(route('administration.master-data.store', 'schools'), [
            'name' => 'Sekolah Uji', 'code' => 'SCH-TEST', 'city' => 'Bandung', 'is_active' => '1',
        ])->assertRedirect(route('administration.master-data.index', 'schools'));

        $school = DB::table('schools')->where('code', 'SCH-TEST')->first();
        $this->assertNotNull($school);
        $this->assertDatabaseHas('audit_logs', ['action' => 'master_data.created', 'subject_id' => (string) $school->id]);
        $this->get(route('administration.master-data.export', ['schools', 'status' => 'active', 'page' => 2]))
            ->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->patch(route('administration.master-data.toggle', ['schools', $school->id]))
            ->assertRedirect(route('administration.master-data.index', 'schools'));
        $this->assertDatabaseHas('schools', ['id' => $school->id, 'is_active' => false]);

        $this->delete(route('administration.master-data.destroy', ['schools', $school->id]))
            ->assertRedirect(route('administration.master-data.index', 'schools'));
        $this->assertDatabaseMissing('schools', ['id' => $school->id]);
    }

    public function test_non_administrator_cannot_open_master_data(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('administration.master-data.index', 'schools'))->assertForbidden();
    }

    public function test_master_data_csv_import_requires_preview_then_imports_valid_rows(): void
    {
        Storage::fake('local');
        $administrator = User::factory()->create();
        $role = DB::table('roles')->insertGetId([
            'code' => Role::SUPER_ADMIN, 'name' => 'Super Administrator', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $administrator->roles()->attach($role);
        $this->actingAs($administrator)->withoutVite();

        $preview = $this->post(route('administration.master-data.import.preview', 'schools'), [
            'file' => UploadedFile::fake()->createWithContent('schools.csv', "code,name,city,is_active\nSCH-CSV,CSV School,Bandung,1\n"),
        ])->assertOk()->assertSee('Hasil preview')->assertSee('Konfirmasi import 1 baris');
        preg_match('/name="token" value="([^"]+)"/', $preview->getContent(), $matches);
        $this->assertNotEmpty($matches[1] ?? null);
        $this->assertDatabaseMissing('schools', ['code' => 'SCH-CSV']);

        $this->post(route('administration.master-data.import.confirm', 'schools'), ['token' => $matches[1]])
            ->assertRedirect(route('administration.master-data.index', 'schools'));
        $this->assertDatabaseHas('schools', ['code' => 'SCH-CSV', 'name' => 'CSV School', 'is_active' => true]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'master_data.imported', 'subject_type' => 'schools']);
    }

    public function test_content_categories_can_be_managed_and_inactive_categories_are_not_offered_for_new_content(): void
    {
        $administrator = User::factory()->create();
        $role = DB::table('roles')->insertGetId([
            'code' => Role::SUPER_ADMIN, 'name' => 'Super Administrator', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $administrator->roles()->attach($role);
        $this->withoutVite()->actingAs($administrator)->post(route('administration.master-data.store', 'content-categories'), [
            'code' => 'qa-special', 'name' => 'Kategori QA', 'is_active' => '1',
        ])->assertRedirect();
        $category = DB::table('content_categories')->where('code', 'qa-special')->firstOrFail();
        $this->patch(route('administration.master-data.toggle', ['content-categories', $category->id]))->assertRedirect();
        $this->assertDatabaseHas('content_categories', ['id' => $category->id, 'is_active' => false]);

        $this->get(route('marketing.content.create'))->assertOk()->assertDontSee('Kategori QA');
        $this->get(route('administration.master-data.index', 'content-categories'))->assertOk()->assertSee('Kategori QA');
    }

    public function test_a_school_referenced_by_a_lead_cannot_be_deleted(): void
    {
        $administrator = User::factory()->create();
        $role = DB::table('roles')->insertGetId([
            'code' => Role::SUPER_ADMIN, 'name' => 'Super Administrator', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $administrator->roles()->attach($role);
        $period = DB::table('admission_periods')->insertGetId([
            'code' => 'PERIOD-TEST', 'name' => 'Periode Uji', 'year' => 2030,
            'starts_on' => '2030-01-01', 'ends_on' => '2030-12-31', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $school = DB::table('schools')->insertGetId([
            'code' => 'SCH-USED', 'name' => 'Sekolah Terpakai', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('leads')->insert([
            'admission_period_id' => $period, 'school_id' => $school, 'full_name' => 'Lead Uji',
            'status' => 'new_lead', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($administrator)->delete(route('administration.master-data.destroy', ['schools', $school]))
            ->assertRedirect(route('administration.master-data.index', 'schools'))
            ->assertSessionHasErrors('delete');
        $this->assertDatabaseHas('schools', ['id' => $school, 'name' => 'Sekolah Terpakai']);
    }

    public function test_marketing_target_master_data_updates_monitoring_analytics(): void
    {
        $administrator = User::factory()->create();
        $role = DB::table('roles')->insertGetId([
            'code' => Role::SUPER_ADMIN, 'name' => 'Super Administrator', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $administrator->roles()->attach($role);
        $period = DB::table('admission_periods')->insertGetId([
            'code' => 'TARGET-PERIOD', 'name' => 'Periode Target', 'year' => 2030,
            'starts_on' => '2030-01-01', 'ends_on' => '2030-12-31', 'is_active' => true,
        ]);
        $program = DB::table('programs')->insertGetId(['code' => 'TARGET-PROGRAM', 'name' => 'Program Target', 'is_active' => true]);

        $this->actingAs($administrator)->post(route('administration.master-data.store', 'targets'), [
            'admission_period_id' => $period, 'program_id' => $program, 'metric' => 'leads',
            'window_starts_on' => '2030-06-01', 'window_ends_on' => '2030-06-30', 'target_value' => 10, 'is_active' => '1',
        ])->assertRedirect(route('administration.master-data.index', 'targets'));
        $this->assertDatabaseHas('marketing_targets', ['admission_period_id' => $period, 'program_id' => $program, 'metric' => 'leads', 'target_value' => 10]);

        DB::table('leads')->insert([
            'admission_period_id' => $period, 'program_id' => $program, 'assigned_user_id' => $administrator->id,
            'full_name' => 'Lead Target', 'status' => 'new_lead', 'created_at' => '2030-06-10 10:00:00', 'updated_at' => '2030-06-10 10:00:00',
        ]);
        $analytics = app(MarketingAnalytics::class)->build($administrator, [
            'from' => '2030-06-01', 'to' => '2030-06-30', 'period' => (string) $period, 'program' => (string) $program,
        ]);
        $this->assertSame('configured', $analytics['targets']['status']);
        $this->assertSame(1, $analytics['targets']['items'][0]['actual']);
        $this->assertSame(10.0, $analytics['targets']['achievement']);
    }
}

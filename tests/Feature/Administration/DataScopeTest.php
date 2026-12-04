<?php

namespace Tests\Feature\Administration;

use App\Models\User;
use App\Policies\MarsAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DataScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_lead_scope_filters_own_team_region_and_all_data_on_the_server(): void
    {
        $period = DB::table('admission_periods')->insertGetId([
            'code' => 'SCOPE-PERIOD', 'name' => 'Cakupan', 'year' => 2030,
            'starts_on' => '2030-01-01', 'ends_on' => '2030-12-31', 'is_active' => true,
        ]);
        $actor = $this->user('regional_staff', 'North', 'Team A', 'region');
        $own = $this->lead($actor, $period);
        $regional = $this->lead($this->user('north_team_b', 'North', 'Team B', 'own'), $period);
        $team = $this->lead($this->user('south_team_a', 'South', 'Team A', 'own'), $period);
        $outside = $this->lead($this->user('south_team_b', 'South', 'Team B', 'own'), $period);

        $this->assertEqualsCanonicalizing([$own, $regional], app(MarsAccess::class)->leads($actor)->pluck('leads.id')->all());

        $actor->roles()->sync([$this->role('team_manager', 'team')]);
        $this->assertEqualsCanonicalizing([$own, $team], app(MarsAccess::class)->leads($actor)->pluck('leads.id')->all());

        $actor->roles()->sync([$this->role('org_viewer', 'all')]);
        $this->assertEqualsCanonicalizing([$own, $regional, $team, $outside], app(MarsAccess::class)->leads($actor)->pluck('leads.id')->all());
    }

    public function test_application_scope_filters_own_team_region_and_all_records(): void
    {
        $period = DB::table('admission_periods')->insertGetId([
            'code' => 'APP-SCOPE', 'name' => 'Cakupan Pendaftar', 'year' => 2030,
            'starts_on' => '2030-01-01', 'ends_on' => '2030-12-31', 'is_active' => true,
        ]);
        $program = DB::table('programs')->insertGetId([
            'code' => 'APP-SCOPE', 'name' => 'Program Cakupan', 'is_active' => true,
        ]);
        $actor = $this->user('scope_actor', 'North', 'Team A', 'own');
        $regionalOwner = $this->user('scope_region', 'North', 'Team B', 'own');
        $teamOwner = $this->user('scope_team', 'South', 'Team A', 'own');
        $outsideOwner = $this->user('scope_outside', 'South', 'Team B', 'own');
        $own = $this->application($actor, $period, $program);
        $regional = $this->application($regionalOwner, $period, $program);
        $team = $this->application($teamOwner, $period, $program);
        $outside = $this->application($outsideOwner, $period, $program);
        $access = app(MarsAccess::class);

        $this->assertEqualsCanonicalizing([$own], $access->applications($actor)->pluck('applications.id')->all());
        $actor->roles()->sync([$this->role('region_scope', 'region')]);
        $this->assertEqualsCanonicalizing([$own, $regional], $access->applications($actor)->pluck('applications.id')->all());
        $actor->roles()->sync([$this->role('team_scope', 'team')]);
        $this->assertEqualsCanonicalizing([$own, $team], $access->applications($actor)->pluck('applications.id')->all());
        $actor->roles()->sync([$this->role('all_scope', 'all')]);
        $this->assertEqualsCanonicalizing([$own, $regional, $team, $outside], $access->applications($actor)->pluck('applications.id')->all());
    }

    private function user(string $code, string $region, string $team, string $scope): User
    {
        $user = User::factory()->create(['region' => $region, 'team' => $team]);
        $user->roles()->attach($this->role($code, $scope));

        return $user;
    }

    private function role(string $code, string $scope): int
    {
        return DB::table('roles')->insertGetId([
            'code' => $code, 'name' => str($code)->headline(), 'data_scope' => $scope,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function lead(User $owner, int $period): int
    {
        return DB::table('leads')->insertGetId([
            'assigned_user_id' => $owner->id, 'admission_period_id' => $period, 'full_name' => 'Lead '.$owner->id,
        ]);
    }

    private function application(User $owner, int $period, int $program): int
    {
        $lead = $this->lead($owner, $period);

        return DB::table('applications')->insertGetId([
            'lead_id' => $lead, 'admission_period_id' => $period, 'program_id' => $program,
            'assigned_user_id' => $owner->id, 'status' => 'submitted', 'submitted_at' => now(),
        ]);
    }
}

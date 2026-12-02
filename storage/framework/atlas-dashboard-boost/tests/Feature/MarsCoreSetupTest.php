<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MarsCoreSetupTest extends TestCase
{
    use RefreshDatabase;

    private function setupArguments(string $email): array
    {
        return ['email' => $email, '--role' => 'marketing_manager', '--period-code' => 'QA-2030', '--period-name' => 'Fixture QA', '--starts-on' => '2030-01-01', '--ends-on' => '2030-12-31', '--confirm' => true];
    }

    public function test_setup_grants_an_explicit_role_and_creates_only_the_requested_period_idempotently(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.test']);
        $options = $this->setupArguments($user->email);
        $this->artisan('mars:core-setup', $options)->assertSuccessful();
        $roleId = DB::table('roles')->where('code', 'marketing_manager')->value('id');
        $this->assertDatabaseHas('role_user', ['role_id' => $roleId, 'user_id' => $user->id]);
        $this->assertDatabaseHas('admission_periods', ['code' => 'QA-2030', 'year' => 2030, 'is_active' => true]);
        $this->artisan('mars:core-setup', $options)->assertSuccessful();
        $this->assertDatabaseCount('admission_periods', 1);
        $this->assertDatabaseCount('role_user', 1);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_setup_rejects_invalid_period_or_unknown_user_without_writes(): void
    {
        $user = User::factory()->create();
        $this->artisan('mars:core-setup', array_replace($this->setupArguments($user->email), ['--ends-on' => '2029-12-31']))->assertFailed();
        $this->artisan('mars:core-setup', $this->setupArguments('missing@example.test'))->assertFailed();
        $this->assertDatabaseCount('admission_periods', 0);
        $this->assertDatabaseCount('role_user', 0);
    }
}

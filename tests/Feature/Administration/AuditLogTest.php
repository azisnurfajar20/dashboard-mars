<?php

namespace Tests\Feature\Administration;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_administrator_can_view_audit_logs_and_other_users_are_forbidden(): void
    {
        $administrator = User::factory()->create();
        $roleId = DB::table('roles')->insertGetId([
            'code' => Role::SUPER_ADMIN, 'name' => 'Super Administrator',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $administrator->roles()->attach($roleId);
        $actor = User::factory()->create(['name' => 'Audit Actor']);
        DB::table('audit_logs')->insert([
            'actor_id' => $actor->id, 'action' => 'user.updated', 'subject_type' => User::class,
            'subject_id' => (string) $actor->id, 'request_id' => 'audit-test-request',
            'metadata' => json_encode(['password' => '[redacted]']), 'occurred_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($administrator)->get(route('administration.audit-logs.index'))
            ->assertOk()->assertSee('user.updated')->assertSee('Audit Actor')
            ->assertDontSee('[redacted]');
        $this->get(route('administration.audit-logs.show', 1))->assertOk()->assertSee('[redacted]');
        $this->get(route('administration.audit-logs.export'))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->actingAs($actor)->get(route('administration.audit-logs.index'))->assertForbidden();
        $this->get(route('administration.audit-logs.export'))->assertForbidden();
    }
}

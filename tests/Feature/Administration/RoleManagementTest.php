<?php

namespace Tests\Feature\Administration;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_assign_permissions_to_a_role_and_gates_use_them(): void
    {
        $administrator = User::factory()->create();
        $administrator->roles()->attach($this->role(Role::SUPER_ADMIN));
        $roleId = $this->role('regional_viewer');
        $user = User::factory()->create();
        $user->roles()->attach($roleId);
        $permissionId = (int) DB::table('permissions')->where('code', 'monitoring.view_activity_reports')->value('id');

        $this->actingAs($administrator)->put(route('administration.roles.update', $roleId), [
            'code' => 'regional_viewer', 'name' => 'Regional Viewer', 'data_scope' => 'region', 'permission_ids' => [$permissionId],
        ])->assertRedirect();

        $this->assertTrue(Gate::forUser($user)->allows('mars.monitoring'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.updated', 'subject_id' => (string) $roleId]);
        $this->assertDatabaseHas('roles', ['id' => $roleId, 'data_scope' => 'region']);
    }

    public function test_super_administrator_can_duplicate_role_configuration_without_assigning_users(): void
    {
        $administrator = User::factory()->create();
        $administrator->roles()->attach($this->role(Role::SUPER_ADMIN));
        $sourceId = $this->role('temporary_role');
        $permissionId = DB::table('permissions')->where('code', 'monitoring.view_activity_reports')->value('id');
        DB::table('roles')->where('id', $sourceId)->update(['data_scope' => 'team']);
        DB::table('permission_role')->insert([
            'role_id' => $sourceId, 'permission_id' => $permissionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($administrator)->post(route('administration.roles.duplicate', $sourceId))->assertRedirect();
        $copy = Role::query()->where('code', 'like', 'temporary_role_copy_%')->firstOrFail();
        $this->assertSame('team', $copy->data_scope);
        $this->assertSame([$permissionId], $copy->permissions()->pluck('permissions.id')->all());
        $this->assertSame(0, $copy->users()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.duplicated', 'subject_id' => (string) $copy->id]);
    }

    public function test_role_manager_cannot_grant_permissions_beyond_their_own_authority(): void
    {
        $actorRoleId = $this->role('role_operator');
        $manageRolesId = (int) DB::table('permissions')->where('code', 'administration.manage_roles')->value('id');
        $manageUsersId = (int) DB::table('permissions')->where('code', 'administration.manage_users')->value('id');
        DB::table('permission_role')->insert([
            'role_id' => $actorRoleId, 'permission_id' => $manageRolesId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $actor = User::factory()->create();
        $actor->roles()->attach($actorRoleId);

        $this->actingAs($actor)->put(route('administration.roles.update', $actorRoleId), [
            'code' => 'role_operator', 'name' => 'Role Operator', 'data_scope' => 'own',
            'permission_ids' => [$manageRolesId, $manageUsersId],
        ])->assertForbidden();

        $this->assertDatabaseHas('permission_role', ['role_id' => $actorRoleId, 'permission_id' => $manageRolesId]);
        $this->assertDatabaseMissing('permission_role', ['role_id' => $actorRoleId, 'permission_id' => $manageUsersId]);
    }

    private function role(string $code): int
    {
        return DB::table('roles')->insertGetId([
            'code' => $code, 'name' => str($code)->headline(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

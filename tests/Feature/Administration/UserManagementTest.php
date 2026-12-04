<?php

namespace Tests\Feature\Administration;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_create_user_with_a_hashed_password_and_role(): void
    {
        $administrator = User::factory()->create();
        $administrator->roles()->attach($this->role(Role::SUPER_ADMIN));
        $roleId = $this->role('marketing_staff');

        $this->actingAs($administrator)->post(route('administration.users.store'), [
            'name' => 'Staff Baru', 'email' => 'staff@example.test', 'username' => 'staff-baru',
            'account_status' => 'active', 'password' => 'Sandi-Aman-2026', 'role_ids' => [$roleId],
        ])->assertRedirect();

        $user = User::query()->where('email', 'staff@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('Sandi-Aman-2026', $user->password));
        $this->assertSame(['marketing_staff'], $user->roles()->pluck('roles.code')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.created', 'subject_id' => (string) $user->id]);
    }

    public function test_inactive_user_cannot_authenticate_and_non_administrator_cannot_open_user_list(): void
    {
        $inactive = User::factory()->create(['account_status' => 'inactive']);

        $this->from(route('login'))->post(route('login.store'), [
            'email' => $inactive->email, 'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->actingAs(User::factory()->create())->get(route('administration.users.index'))->assertForbidden();
    }

    public function test_super_administrator_can_view_user_detail_and_export_with_audit_record(): void
    {
        $administrator = User::factory()->create();
        $administrator->roles()->attach($this->role(Role::SUPER_ADMIN));
        $subject = User::factory()->create(['name' => 'Detail User']);
        $this->withoutVite()->actingAs($administrator)
            ->get(route('administration.users.show', $subject))->assertOk()->assertSee('Detail User')
            ->assertSee('Peran dan izin efektif');

        $this->get(route('administration.users.export', ['sort' => 'joined_at', 'direction' => 'desc', 'page' => 2]))->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertDatabaseHas('audit_logs', ['action' => 'users.exported', 'actor_id' => $administrator->id]);
        $this->actingAs($subject)->get(route('administration.users.export'))->assertForbidden();
    }

    public function test_user_administrator_cannot_browse_or_export_users_outside_their_data_scope(): void
    {
        $administrator = User::factory()->create(['team' => 'Team A', 'region' => 'North']);
        $roleId = DB::table('roles')->insertGetId([
            'code' => 'team_user_admin', 'name' => 'Team User Admin', 'data_scope' => 'team',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $permissionIds = DB::table('permissions')->whereIn('code', [
            'administration.manage_users', 'administration.export_users',
        ])->pluck('id');
        $permissionRows = $permissionIds->map(fn ($permissionId) => [
            'role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now(),
        ])->all();
        DB::table('permission_role')->insert($permissionRows);
        $administrator->roles()->attach($roleId);
        $sameTeam = User::factory()->create(['name' => 'Rekan Satu Tim', 'team' => 'Team A', 'region' => 'South']);
        $outside = User::factory()->create(['name' => 'Di Luar Cakupan', 'team' => 'Team B', 'region' => 'North']);

        $this->withoutVite()->actingAs($administrator)->get(route('administration.users.index'))
            ->assertOk()->assertSee('Rekan Satu Tim')->assertDontSee('Di Luar Cakupan');
        $this->get(route('administration.users.show', $outside))->assertNotFound();
        $export = $this->get(route('administration.users.export'))->assertOk();
        $this->assertStringContainsString('Rekan Satu Tim', $export->streamedContent());
        $this->assertStringNotContainsString('Di Luar Cakupan', $export->streamedContent());
    }

    public function test_user_administrator_cannot_assign_a_role_with_extra_permissions(): void
    {
        $administrator = User::factory()->create();
        $adminRole = DB::table('roles')->insertGetId([
            'code' => 'limited_user_admin', 'name' => 'Limited User Admin', 'data_scope' => 'own',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $userPermission = DB::table('permissions')->where('code', 'administration.manage_users')->value('id');
        DB::table('permission_role')->insert([
            'role_id' => $adminRole, 'permission_id' => $userPermission, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $administrator->roles()->attach($adminRole);

        $elevatedRole = DB::table('roles')->insertGetId([
            'code' => 'elevated_role', 'name' => 'Elevated Role', 'data_scope' => 'own', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('permission_role')->insert([
            'role_id' => $elevatedRole,
            'permission_id' => DB::table('permissions')->where('code', 'administration.manage_roles')->value('id'),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($administrator)->post(route('administration.users.store'), [
            'name' => 'Pengguna Terbatas', 'email' => 'terbatas@example.test', 'account_status' => 'active',
            'password' => 'Sandi-Aman-2026', 'role_ids' => [$elevatedRole],
        ])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'terbatas@example.test']);
    }

    public function test_administrator_can_upload_a_user_profile_photo(): void
    {
        Storage::fake('public');
        $administrator = User::factory()->create();
        $administrator->roles()->attach($this->role(Role::SUPER_ADMIN));

        $this->actingAs($administrator)->post(route('administration.users.store'), [
            'name' => 'Foto User', 'email' => 'foto@example.test', 'account_status' => 'active',
            'password' => 'Sandi-Aman-2026', 'role_ids' => [$this->role('marketing_staff')],
            'profile_photo' => UploadedFile::fake()->image('profile.webp'),
        ])->assertRedirect();

        $user = User::query()->where('email', 'foto@example.test')->firstOrFail();
        $this->assertNotNull($user->profile_photo_path);
        Storage::disk('public')->assertExists($user->profile_photo_path);
    }

    private function role(string $code): int
    {
        $existingId = DB::table('roles')->where('code', $code)->value('id');
        if ($existingId) {
            return (int) $existingId;
        }

        return DB::table('roles')->insertGetId([
            'code' => $code, 'name' => str($code)->headline(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

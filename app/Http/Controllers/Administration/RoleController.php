<?php

namespace App\Http\Controllers\Administration;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    public function index()
    {
        return view('administration.roles.index', [
            'roles' => Role::query()->withCount(['users', 'permissions'])->orderBy('name')->get(),
        ]);
    }

    public function create()
    {
        return view('administration.roles.form', ['role' => new Role, 'permissions' => Permission::query()->orderBy('code')->get()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $this->assertGrantablePermissions($request, $data['permission_ids']);
        $this->assertGrantableScope($request, $data['data_scope']);
        $permissionIds = $data['permission_ids'];
        unset($data['permission_ids']);
        $role = DB::transaction(function () use ($data, $permissionIds, $request): Role {
            $role = Role::query()->create($data);
            $role->permissions()->sync($permissionIds);
            $this->audit($request, 'role.created', $role, null);

            return $role;
        });

        return to_route('administration.roles.edit', $role)->with('status', 'Peran berhasil dibuat.');
    }

    public function duplicate(Request $request, Role $role)
    {
        $this->assertGrantablePermissions($request, $role->permissions()->pluck('permissions.id')->all());
        $this->assertGrantableScope($request, $role->data_scope ?? 'own');
        $copy = DB::transaction(function () use ($request, $role): Role {
            $code = $role->code.'_copy_'.str()->lower(str()->random(6));
            $copy = Role::query()->create([
                'code' => $code, 'name' => str()->limit($role->name.' (salinan)', 100),
                'data_scope' => $role->data_scope ?? 'own',
            ]);
            $copy->permissions()->sync($role->permissions()->pluck('permissions.id')->all());
            $this->audit($request, 'role.duplicated', $copy, ['source_role_id' => $role->id, 'source_code' => $role->code]);

            return $copy;
        });

        return to_route('administration.roles.edit', $copy)->with('status', 'Salinan peran dibuat; belum ada pengguna yang ditetapkan.');
    }

    public function edit(Role $role)
    {
        return view('administration.roles.form', [
            'role' => $role->load('permissions'), 'permissions' => Permission::query()->orderBy('code')->get(),
        ]);
    }

    public function update(Request $request, Role $role)
    {
        $data = $this->validated($request, $role);
        $this->assertGrantablePermissions($request, $data['permission_ids']);
        $this->assertGrantableScope($request, $data['data_scope']);
        abort_if($role->code === Role::SUPER_ADMIN && $data['code'] !== Role::SUPER_ADMIN, 422,
            'Kode peran Super Administrator dilindungi.');
        abort_if($role->code === Role::SUPER_ADMIN && $data['data_scope'] !== 'all', 422,
            'Cakupan data Super Administrator tidak dapat dibatasi.');
        if ($role->code === Role::SUPER_ADMIN) {
            $allPermissionIds = Permission::query()->pluck('id')->all();
            abort_unless(array_diff($allPermissionIds, $data['permission_ids']) === [], 422,
                'Permission inti Super Administrator tidak dapat dilepas.');
        }
        $permissionIds = $data['permission_ids'];
        unset($data['permission_ids']);
        $before = ['code' => $role->code, 'name' => $role->name, 'data_scope' => $role->data_scope, 'permissions' => $role->permissions->pluck('code')->all()];
        DB::transaction(function () use ($data, $permissionIds, $role, $request, $before): void {
            $role->fill($data)->save();
            $role->permissions()->sync($permissionIds);
            $this->audit($request, 'role.updated', $role, $before);
        });

        return to_route('administration.roles.edit', $role)->with('status', 'Hak akses peran diperbarui.');
    }

    public function destroy(Request $request, Role $role)
    {
        abort_if(in_array($role->code, [Role::SUPER_ADMIN, Role::MARKETING_MANAGER, Role::MARKETING_STAFF, 'admission_staff'], true),
            422, 'Peran inti sistem tidak dapat dihapus.');
        abort_if($role->users()->exists(), 409, 'Lepaskan pengguna dari peran ini sebelum menghapusnya.');
        $before = ['code' => $role->code, 'name' => $role->name, 'permissions' => $role->permissions->pluck('code')->all()];
        DB::transaction(function () use ($request, $role, $before): void {
            $this->audit($request, 'role.deleted', $role, $before);
            $role->delete();
        });

        return to_route('administration.roles.index')->with('status', 'Peran berhasil dihapus.');
    }

    private function validated(Request $request, ?Role $role = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:50', 'regex:/\A[a-z][a-z0-9_]*\z/', Rule::unique('roles', 'code')->ignore($role?->id)],
            'name' => ['required', 'string', 'max:100'],
            'data_scope' => ['required', Rule::in(['own', 'team', 'region', 'all'])],
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer', 'distinct', 'exists:permissions,id'],
        ]) + ['permission_ids' => []];
    }

    private function assertGrantablePermissions(Request $request, array $permissionIds): void
    {
        $actor = $request->user();
        if ($actor->hasAnyRole(Role::SUPER_ADMIN)) {
            return;
        }

        $allowedIds = $actor->roles()->with('permissions')->get()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('id'))
            ->map(fn ($id) => (int) $id)->unique()->all();
        abort_unless(array_diff(array_map('intval', $permissionIds), $allowedIds) === [], 403,
            'Anda tidak dapat memberikan izin yang tidak dimiliki.');
    }

    private function assertGrantableScope(Request $request, string $scope): void
    {
        $actor = $request->user();
        if ($actor->hasAnyRole(Role::SUPER_ADMIN)) {
            return;
        }

        $scopes = $actor->roles()->pluck('data_scope')->all();
        $allowed = in_array('all', $scopes, true)
            || $scope === 'own'
            || ($scope === 'team' && in_array('team', $scopes, true))
            || ($scope === 'region' && in_array('region', $scopes, true));
        abort_unless($allowed, 403, 'Cakupan peran melebihi cakupan yang dapat Anda kelola.');
    }

    private function audit(Request $request, string $action, Role $role, ?array $before): void
    {
        $now = now();
        DB::table('audit_logs')->insert([
            'actor_id' => $request->user()->id, 'action' => $action, 'subject_type' => Role::class,
            'subject_id' => (string) $role->id,
            'request_id' => substr((string) $request->headers->get('X-Request-ID'), 0, 64) ?: null,
            'metadata' => json_encode([
                'before' => $before,
                'after' => ['code' => $role->code, 'name' => $role->name, 'data_scope' => $role->data_scope, 'permissions' => $role->permissions()->pluck('code')->all()],
            ], JSON_THROW_ON_ERROR),
            'occurred_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }
}

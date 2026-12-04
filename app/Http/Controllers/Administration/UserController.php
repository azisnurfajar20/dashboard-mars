<?php

namespace App\Http\Controllers\Administration;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Policies\MarsAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserController extends Controller
{
    public function __construct(private MarsAccess $access) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'suspended'])],
            'role' => ['nullable', 'integer', 'exists:roles,id'],
            'sort' => ['nullable', Rule::in(['name', 'email', 'last_login_at', 'joined_at'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);
        $users = $this->filtered($filters)->paginate(25)->withQueryString();

        return view('administration.users.index', [
            'users' => $users, 'roles' => Role::query()->orderBy('name')->get(), 'filters' => $filters,
        ]);
    }

    public function show(User $user)
    {
        $this->assertUserAccess($user);
        $user->load('roles.permissions');
        $permissions = $user->roles->flatMap->permissions->unique('id')->sortBy('code')->values();
        $leads = DB::table('leads')->where('assigned_user_id', $user->id)->whereNull('deleted_at')
            ->latest('created_at')->limit(10)->get(['id', 'full_name', 'status', 'created_at']);
        $activities = DB::table('manual_marketing_activities')
            ->where(fn ($query) => $query->where('assigned_user_id', $user->id)->orWhere('created_by', $user->id))
            ->latest('occurred_at')->limit(10)->get(['id', 'title', 'category', 'status', 'occurred_at']);
        $history = DB::table('audit_logs')->where(fn ($query) => $query->where('actor_id', $user->id)
            ->orWhere(fn ($subject) => $subject->where('subject_type', User::class)->where('subject_id', (string) $user->id)))
            ->orderByDesc('occurred_at')->limit(20)->get(['action', 'subject_type', 'subject_id', 'occurred_at']);

        return view('administration.users.show', compact('user', 'permissions', 'leads', 'activities', 'history'));
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'suspended'])],
            'role' => ['nullable', 'integer', 'exists:roles,id'],
            'sort' => ['nullable', Rule::in(['name', 'email', 'last_login_at', 'joined_at'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = $this->filtered($filters);
        $this->recordExport($request, $filters);

        return response()->streamDownload(function () use ($query): void {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['ID', 'Nama', 'Email', 'Username', 'WhatsApp', 'Jabatan', 'Divisi', 'Tim', 'Wilayah', 'Peran', 'Status', 'Tanggal bergabung', 'Login terakhir']);
            $query->orderBy('users.id')->chunkById(500, function ($users) use ($stream): void {
                foreach ($users as $user) {
                    $values = [
                        $user->id, $user->name, $user->email, $user->username, $user->phone, $user->job_title,
                        $user->division, $user->team, $user->region, $user->roles->pluck('name')->join(', '),
                        $user->account_status, $user->joined_at?->toDateString(), $user->last_login_at?->toDateTimeString(),
                    ];
                    fputcsv($stream, array_map($this->csvSafe(...), $values));
                }
            }, 'users.id', 'id');
            fclose($stream);
        }, 'mars-users.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function create()
    {
        return view('administration.users.form', [
            'user' => new User(['account_status' => 'active', 'joined_at' => today()]),
            'roles' => Role::query()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, null);
        $this->assertGrantableRoles($request->user(), $data['role_ids']);
        if ($request->hasFile('profile_photo')) {
            $data['profile_photo_path'] = $request->file('profile_photo')->store('profile-photos', 'public');
        }
        $roleIds = $data['role_ids'];
        unset($data['role_ids']);
        $user = DB::transaction(function () use ($data, $roleIds, $request): User {
            $user = User::query()->create($data);
            $user->roles()->sync($roleIds);
            $this->audit($request->user(), 'user.created', $user, null);

            return $user;
        });

        return to_route('administration.users.edit', $user)->with('status', 'Pengguna berhasil dibuat.');
    }

    public function edit(User $user)
    {
        $this->assertUserAccess($user);

        return view('administration.users.form', [
            'user' => $user->load('roles'), 'roles' => Role::query()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $this->assertUserAccess($user);
        $data = $this->validated($request, $user);
        $this->assertGrantableRoles($request->user(), $data['role_ids']);
        $oldPhotoPath = $user->profile_photo_path;
        if ($request->hasFile('profile_photo')) {
            $data['profile_photo_path'] = $request->file('profile_photo')->store('profile-photos', 'public');
        }
        $roleIds = $data['role_ids'];
        unset($data['role_ids']);
        $roleCodes = Role::query()->whereKey($roleIds)->pluck('code')->all();
        abort_if($user->is($request->user()) && ! in_array(Role::SUPER_ADMIN, $roleCodes, true), 403);
        if ($data['account_status'] !== 'active' || ! in_array(Role::SUPER_ADMIN, $roleCodes, true)) {
            $lastAdmin = User::query()->where('account_status', 'active')->whereHas('roles', fn ($roles) => $roles
                ->where('roles.code', Role::SUPER_ADMIN))->where('id', '<>', $user->id)->doesntExist();
            abort_if($lastAdmin && $user->hasAnyRole(Role::SUPER_ADMIN), 422,
                'Administrator aktif terakhir tidak dapat dinonaktifkan atau kehilangan role.');
        }
        $before = $this->snapshot($user->load('roles'));
        DB::transaction(function () use ($data, $roleIds, $user, $request, $before): void {
            if (blank($data['password'] ?? null)) {
                unset($data['password']);
            }
            $user->fill($data)->save();
            $user->roles()->sync($roleIds);
            if ($user->account_status !== 'active') {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
            $this->audit($request->user(), 'user.updated', $user, $before);
        });
        if (isset($data['profile_photo_path']) && $oldPhotoPath) {
            Storage::disk('public')->delete($oldPhotoPath);
        }

        return to_route('administration.users.edit', $user)->with('status', 'Perubahan pengguna tersimpan.');
    }

    public function sendPasswordReset(Request $request, User $user)
    {
        $this->assertUserAccess($user);
        $status = Password::sendResetLink(['email' => $user->email]);
        $now = now();
        DB::table('audit_logs')->insert([
            'actor_id' => $request->user()->id, 'action' => 'user.password_reset_requested',
            'subject_type' => User::class, 'subject_id' => (string) $user->id,
            'request_id' => substr((string) $request->headers->get('X-Request-ID'), 0, 64) ?: null,
            'metadata' => json_encode(['email' => $user->email, 'result' => $status], JSON_THROW_ON_ERROR),
            'occurred_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);

        return back()->with('status', __($status));
    }

    private function validated(Request $request, ?User $user): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'profile_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'username' => ['nullable', 'string', 'max:80', Rule::unique('users', 'username')->ignore($user?->id)],
            'phone' => ['nullable', 'string', 'max:32'], 'job_title' => ['nullable', 'string', 'max:100'],
            'division' => ['nullable', 'string', 'max:100'], 'team' => ['nullable', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:120'], 'joined_at' => ['nullable', 'date_format:Y-m-d'],
            'account_status' => ['required', Rule::in(['active', 'inactive', 'suspended'])],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:12', 'max:72'],
            'role_ids' => ['required', 'array', 'min:1'], 'role_ids.*' => ['integer', 'distinct', 'exists:roles,id'],
        ]);
        $data['email'] = mb_strtolower($data['email']);
        unset($data['profile_photo']);

        return $data;
    }

    private function filtered(array $filters)
    {
        $column = $filters['sort'] ?? 'name';
        $direction = $filters['direction'] ?? 'asc';

        return $this->visibleUsers(request()->user())->with('roles')->when($filters['q'] ?? null, fn ($query, $term) => $query->where(fn ($search) => $search
            ->where('name', 'like', '%'.$term.'%')->orWhere('email', 'like', '%'.$term.'%')
            ->orWhere('username', 'like', '%'.$term.'%')))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('account_status', $status))
            ->when($filters['role'] ?? null, fn ($query, $role) => $query->whereHas('roles', fn ($roles) => $roles->whereKey($role)))
            ->orderBy('users.'.$column, $direction)->orderBy('users.id');
    }

    private function visibleUsers(User $actor)
    {
        $scope = $this->access->scopedUserIds($actor);

        return $scope === null ? User::query() : User::query()->whereIn('users.id', $scope);
    }

    private function assertUserAccess(User $user): void
    {
        abort_unless($this->visibleUsers(request()->user())->whereKey($user->id)->exists(), 404);
    }

    private function assertGrantableRoles(User $actor, array $roleIds): void
    {
        if ($actor->hasAnyRole(Role::SUPER_ADMIN)) {
            return;
        }

        $roles = Role::query()->with('permissions')->whereKey($roleIds)->get();
        $allowedPermissionIds = $actor->roles()->with('permissions')->get()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('id'))
            ->map(fn ($id) => (int) $id)->unique()->all();
        $actorScopes = $actor->roles()->pluck('data_scope')->all();
        $hasAllScope = in_array('all', $actorScopes, true);

        foreach ($roles as $role) {
            $requested = $role->permissions->pluck('id')->map(fn ($id) => (int) $id)->all();
            abort_unless(array_diff($requested, $allowedPermissionIds) === [], 403,
                'Anda tidak dapat menetapkan peran dengan izin di luar kewenangan Anda.');
            $scopeAllowed = $hasAllScope || $role->data_scope === 'own'
                || ($role->data_scope === 'team' && in_array('team', $actorScopes, true))
                || ($role->data_scope === 'region' && in_array('region', $actorScopes, true));
            abort_unless($scopeAllowed, 403, 'Anda tidak dapat menetapkan peran dengan cakupan data yang lebih luas.');
        }
    }

    private function csvSafe(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return preg_match('/^[\s]*[=+@\-]/', $text) ? "'".$text : $text;
    }

    private function recordExport(Request $request, array $filters): void
    {
        $now = now();
        DB::table('audit_logs')->insert([
            'actor_id' => $request->user()->id, 'action' => 'users.exported',
            'subject_type' => User::class, 'subject_id' => 'collection',
            'request_id' => substr((string) $request->headers->get('X-Request-ID'), 0, 64) ?: null,
            'metadata' => json_encode(['filters' => $filters], JSON_THROW_ON_ERROR),
            'occurred_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function snapshot(User $user): array
    {
        return [
            'name' => $user->name, 'email' => $user->email, 'username' => $user->username,
            'phone' => $user->phone, 'job_title' => $user->job_title, 'division' => $user->division,
            'profile_photo_path' => $user->profile_photo_path, 'team' => $user->team, 'region' => $user->region, 'account_status' => $user->account_status,
            'roles' => $user->roles->pluck('code')->all(),
        ];
    }

    private function audit(User $actor, string $action, User $subject, ?array $before): void
    {
        $now = now();
        DB::table('audit_logs')->insert([
            'actor_id' => $actor->id, 'action' => $action, 'subject_type' => User::class,
            'subject_id' => (string) $subject->id,
            'request_id' => substr((string) request()->headers->get('X-Request-ID'), 0, 64) ?: null,
            'metadata' => json_encode(['before' => $before, 'after' => $this->snapshot($subject->fresh('roles'))], JSON_THROW_ON_ERROR),
            'occurred_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        DB::table('permissions')->insertOrIgnore([
            'code' => 'administration.export_users', 'name' => 'Ekspor Daftar Pengguna',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $roleId = DB::table('roles')->where('code', 'super_admin')->value('id');
        $permissionId = DB::table('permissions')->where('code', 'administration.export_users')->value('id');
        if ($roleId && $permissionId) {
            DB::table('permission_role')->insertOrIgnore([
                'role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Keep the shared permission row and its assignments on rollback.
    }
};

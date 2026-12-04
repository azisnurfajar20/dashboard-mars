<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $permissions = [
            'dashboard.view' => 'Melihat Dashboard',
            'marketing.manage_leads' => 'Mengelola Lead',
            'marketing.manage_followups' => 'Mengelola Follow-up',
            'marketing.manage_calendar' => 'Mengelola Kalender Marketing',
            'marketing.manage_content' => 'Mengelola Content Planner',
            'marketing.manage_templates' => 'Mengelola Template Pesan',
            'marketing.assign_leads' => 'Menugaskan Lead',
            'marketing.export' => 'Ekspor Data Marketing',
            'admission.manage_applicants' => 'Mengelola Pendaftar',
            'admission.manage_interviews' => 'Mengelola Interview',
            'admission.submit_assessment' => 'Mengisi Penilaian Interview',
            'admission.manage_selection' => 'Mengelola Hasil Seleksi',
            'admission.manage_registration' => 'Mengelola Registrasi',
            'admission.manage_billing' => 'Mengelola Tagihan',
            'admission.verify_payment' => 'Memverifikasi Pembayaran',
            'admission.export' => 'Ekspor Data Penerimaan',
            'monitoring.view_analytics' => 'Melihat Analitik',
            'monitoring.view_activity_reports' => 'Melihat Laporan Aktivitas',
            'monitoring.view_financial' => 'Melihat Analitik Keuangan',
            'monitoring.manage_activities' => 'Mengelola Aktivitas Manual',
            'monitoring.export' => 'Ekspor Laporan Monitoring',
            'administration.manage_users' => 'Mengelola Pengguna',
            'administration.manage_roles' => 'Mengelola Peran dan Izin',
            'administration.manage_automation' => 'Mengelola Aturan Otomasi',
            'administration.execute_automation' => 'Menjalankan Aturan Otomasi',
            'administration.manage_master_data' => 'Mengelola Data Master',
            'administration.manage_settings' => 'Mengelola Pengaturan Sistem',
            'administration.view_audit_logs' => 'Melihat Log Audit',
            'administration.export_audit_logs' => 'Ekspor Log Audit',
        ];
        $now = now();
        $rows = [];
        foreach ($permissions as $code => $name) {
            $rows[] = ['code' => $code, 'name' => $name, 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('permissions')->insertOrIgnore($rows);

        $ids = DB::table('permissions')->pluck('id', 'code');
        $grants = [
            'super_admin' => array_keys($permissions),
            'marketing_manager' => [
                'dashboard.view', 'marketing.manage_leads', 'marketing.manage_followups',
                'marketing.manage_calendar', 'marketing.manage_content', 'marketing.manage_templates',
                'marketing.assign_leads', 'marketing.export', 'monitoring.view_analytics',
                'monitoring.view_activity_reports', 'monitoring.manage_activities', 'monitoring.export',
            ],
            'marketing_staff' => [
                'dashboard.view', 'marketing.manage_leads', 'marketing.manage_followups',
                'marketing.manage_calendar', 'marketing.manage_content', 'marketing.manage_templates',
                'monitoring.view_activity_reports', 'monitoring.manage_activities',
            ],
            'admission_staff' => [
                'dashboard.view', 'admission.manage_applicants', 'admission.manage_interviews',
                'admission.submit_assessment', 'admission.manage_selection', 'admission.manage_registration',
                'admission.export',
            ],
        ];
        $assignments = [];
        foreach ($grants as $roleCode => $permissionCodes) {
            $roleId = DB::table('roles')->where('code', $roleCode)->value('id');
            if (! $roleId) {
                continue;
            }
            foreach ($permissionCodes as $permissionCode) {
                if (isset($ids[$permissionCode])) {
                    $assignments[] = ['role_id' => $roleId, 'permission_id' => $ids[$permissionCode], 'created_at' => $now, 'updated_at' => $now];
                }
            }
        }
        if ($assignments !== []) {
            DB::table('permission_role')->insertOrIgnore($assignments);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Keep the shared permission catalog on rollback so existing role assignments are never cascaded away.
    }
};

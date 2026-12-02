<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SetupMarsCore extends Command
{
    protected $signature = 'mars:core-setup {email : Existing user email} {--role= : Role code} {--period-code= : Unique admission period code} {--period-name= : Admission period name} {--starts-on= : YYYY-MM-DD} {--ends-on= : YYYY-MM-DD} {--confirm : Explicitly authorize these database writes}';

    protected $description = 'Assign an existing MARS user a role and create an explicitly configured admission period';

    private const ROLES = [
        'super_admin' => 'Super Admin',
        'marketing_manager' => 'Marketing Manager',
        'marketing_staff' => 'Marketing Staff',
        'admission_staff' => 'Admission Staff',
        'viewer' => 'Viewer',
    ];

    public function handle(): int
    {
        if (! $this->option('confirm')) {
            $this->error('Periksa database tujuan, lalu tambahkan --confirm untuk menyimpan perubahan.');

            return self::FAILURE;
        }

        $input = [
            'email' => trim((string) $this->argument('email')),
            'role' => $this->option('role'),
            'period_code' => strtoupper(trim((string) $this->option('period-code'))),
            'period_name' => trim((string) $this->option('period-name')),
            'starts_on' => $this->option('starts-on'),
            'ends_on' => $this->option('ends-on'),
        ];
        $validator = Validator::make($input, [
            'email' => ['required', 'email', 'max:254'],
            'role' => ['required', Rule::in(array_keys(self::ROLES))],
            'period_code' => ['required', 'alpha_dash:ascii', 'max:32'],
            'period_name' => ['required', 'string', 'max:120'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $saved = DB::transaction(function () use ($input): bool {
            $user = User::query()->where('email', $input['email'])->lockForUpdate()->first();
            if ($user === null) {
                $this->error('Akun belum ada. Buat akun dengan mars:user:create terlebih dahulu.');

                return false;
            }

            $period = DB::table('admission_periods')->where('code', $input['period_code'])->lockForUpdate()->first();
            if ($period !== null && ($period->name !== $input['period_name'] || $period->starts_on !== $input['starts_on'] || $period->ends_on !== $input['ends_on'] || ! $period->is_active)) {
                $this->error('Kode periode sudah dipakai dengan konfigurasi berbeda. Tidak ada perubahan.');

                return false;
            }

            $now = now();
            $role = $input['role'];
            DB::table('roles')->upsert([['code' => $role, 'name' => self::ROLES[$role], 'created_at' => $now, 'updated_at' => $now]], ['code'], ['code']);
            $roleId = DB::table('roles')->where('code', $role)->value('id');
            DB::table('role_user')->upsert([['role_id' => $roleId, 'user_id' => $user->id, 'created_at' => $now, 'updated_at' => $now]], ['role_id', 'user_id'], ['role_id']);
            if ($period === null) {
                DB::table('admission_periods')->insert([
                    'code' => $input['period_code'], 'name' => $input['period_name'],
                    'year' => (int) substr($input['starts_on'], 0, 4), 'starts_on' => $input['starts_on'],
                    'ends_on' => $input['ends_on'], 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            return true;
        });

        if (! $saved) {
            return self::FAILURE;
        }

        $this->info('Peran dan periode penerimaan siap. Tidak ada akun baru yang dibuat.');

        return self::SUCCESS;
    }
}

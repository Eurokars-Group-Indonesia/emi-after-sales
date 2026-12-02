<?php

namespace Database\Seeders;

use App\Services\Afsel\AfselRbacService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * User ATPM After Sales awal dengan role Super Admin, supaya bisa login & mengatur Access Control
 * sebelum user WRS di-sync.
 *
 *   php artisan db:seed --class=AfselAdminUserSeeder
 *
 * Idempotent: user yang sudah ada tidak diubah (password tidak ditimpa), hanya dipastikan punya role Super Admin.
 * Jalankan AfselRbacSeeder lebih dulu (role super-admin harus sudah ada).
 *
 * Password default hanya dipakai di luar production. Di production wajib isi AFSEL_ADMIN_PASSWORD di .env,
 * jika kosong seeder dilewati supaya tidak ada akun Super Admin dengan password yang diketahui umum.
 */
class AfselAdminUserSeeder extends Seeder
{
    private const BY = 'SYSTEM-SEEDER';

    // Awalan 'L' = user manual (bukan dari sync WRS), sama dengan AfselUserAccessController::LOCAL_PREFIX
    private const KD_USER  = 'LADMINAFTERSALES';
    private const USERNAME = 'admin_aftersales';
    private const NAME     = 'Admin After Sales';
    private const DEFAULT_PASSWORD = 'Emi123';

    public function run(): void
    {
        $password = env('AFSEL_ADMIN_PASSWORD') ?: (app()->environment('production') ? null : self::DEFAULT_PASSWORD);
        if (!$password) {
            $this->command?->warn('AfselAdminUserSeeder dilewati: isi AFSEL_ADMIN_PASSWORD di .env untuk membuat user ' . self::USERNAME . ' di production.');
            return;
        }

        $rbac = app(AfselRbacService::class);
        $cfg  = $rbac->config('atpm');
        $now  = now();

        $roleId = DB::table($rbac->table('atpm', 'roles'))->where('slug', 'super-admin')->value('id');
        if (!$roleId) {
            $this->command?->error('Role super-admin belum ada. Jalankan AfselRbacSeeder dulu.');
            return;
        }

        $kdUser = DB::table($cfg['user_table'])->where('username', self::USERNAME)->value($cfg['user_key']);

        if (!$kdUser) {
            $kdUser = self::KD_USER;
            DB::table($cfg['user_table'])->insert([
                $cfg['user_key']        => $kdUser,
                $cfg['user_name']       => self::NAME,
                'username'              => self::USERNAME,
                'password'              => Hash::make($password),
                'is_active'             => true,
                'failed_login_attempts' => 0,
                'password_changed_at'   => $now,
                'created_by'            => self::BY,
                'date_created'          => $now,
            ]);
            $this->command?->info('User ' . self::USERNAME . ' dibuat.');
        }

        $where = [$cfg['user_key'] => $kdUser, 'role_id' => $roleId];
        if (!DB::table($rbac->table('atpm', 'user_roles'))->where($where)->exists()) {
            DB::table($rbac->table('atpm', 'user_roles'))->insert($where + [
                'assigned_by' => self::BY, 'assigned_at' => $now, 'expires_at' => null,
            ]);
        }

        $rbac->flushCache('atpm');
    }
}

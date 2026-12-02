<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Hapus permission After Sales ATPM milik halaman lama /aftersales/atpm/atpm-user (halaman & route sudah dihapus):
 *   atpm-user.view, atpm-user.sync, atpm-user.manage-access (+ ms_afsel_atpm_role_permissions).
 * Penggantinya di Access Control > User Access: rbac.user-role.manage, rbac.user.manage, rbac.user.sync.
 *
 * Hanya RBAC After Sales (ms_afsel_atpm_*); permission atpm-user.* milik Sales sudah dihapus terpisah (2026_11_24_000001).
 * Idempotent: aman dijalankan di database yang datanya sudah tidak ada.
 */
return new class extends Migration
{
    private const P           = 'ms_afsel_atpm_';
    private const PERMISSIONS = [
        'atpm-user.view'          => ['Lihat User ATPM', 'Administration'],
        'atpm-user.sync'          => ['Sync User ATPM dari WRS', 'Administration'],
        'atpm-user.manage-access' => ['Atur Menu & Permission User', 'Administration'],
    ];

    public function up(): void
    {
        $p = self::P;

        DB::transaction(function () use ($p) {
            $permIds = DB::table($p . 'permissions')->whereIn('slug', array_keys(self::PERMISSIONS))->pluck('id');
            DB::table($p . 'role_permissions')->whereIn('permission_id', $permIds)->delete();
            DB::table($p . 'permissions')->whereIn('id', $permIds)->delete();

            // Menu yang masih mensyaratkan permission tsb akan selalu tersembunyi → lepaskan syaratnya
            DB::table($p . 'menus')->whereIn('permission_slug', array_keys(self::PERMISSIONS))->update(['permission_slug' => null]);
        });

        $this->flushAfselRbacCache();
    }

    public function down(): void
    {
        $p   = self::P;
        $by  = 'SYSTEM-MIGRATION';
        $now = now();

        foreach (self::PERMISSIONS as $slug => [$name, $group]) {
            if (!DB::table($p . 'permissions')->where('slug', $slug)->exists()) {
                DB::table($p . 'permissions')->insert([
                    'slug' => $slug, 'name' => $name, 'group_name' => $group, 'created_by' => $by, 'date_created' => $now,
                ]);
            }
        }

        $this->flushAfselRbacCache();
    }

    private function flushAfselRbacCache(): void
    {
        foreach (['atpm', 'dealer'] as $type) {
            $key = "afsel_rbac_version_{$type}";
            Cache::forever($key, (int) Cache::get($key, 0) + 1);
        }
    }
};

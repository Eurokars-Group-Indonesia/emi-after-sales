<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Permission sync-msi.filter: mengubah tblsetting.filter_csi dari halaman Monitoring Sync MSI (CSI).
 * Dipisah dari sync-msi.run karena filter_csi adalah potongan SQL WHERE yang langsung dipakai query sync.
 * Diberikan ke role super-admin & admin (super-admin sebenarnya bypass). Idempotent. Sama dengan AfselRbacSeeder.
 */
return new class extends Migration
{
    private const BY   = 'SYSTEM-MIGRATION';
    private const P    = 'ms_afsel_atpm_';
    private const SLUG = 'sync-msi.filter';

    public function up(): void
    {
        DB::transaction(function () {
            $now = now();

            $permId = DB::table(self::P . 'permissions')->where('slug', self::SLUG)->value('id')
                ?: DB::table(self::P . 'permissions')->insertGetId([
                    'slug'        => self::SLUG,
                    'name'        => 'Ubah Filter CSI Sync MSI',
                    'group_name'  => 'Utility',
                    'description' => 'Mengubah tblsetting.filter_csi (potongan WHERE yang dipakai Sync MSI / Customer CSI).',
                    'created_by'  => self::BY,
                    'date_created' => $now,
                ]);

            foreach (DB::table(self::P . 'roles')->whereIn('slug', ['super-admin', 'admin'])->pluck('id') as $roleId) {
                if (!DB::table(self::P . 'role_permissions')->where(['role_id' => $roleId, 'permission_id' => $permId])->exists()) {
                    DB::table(self::P . 'role_permissions')->insert([
                        'role_id' => $roleId, 'permission_id' => $permId, 'created_by' => self::BY, 'date_created' => $now,
                    ]);
                }
            }
        });

        foreach (['atpm', 'dealer'] as $type) {
            $key = "afsel_rbac_version_{$type}";
            Cache::forever($key, (int) Cache::get($key, 0) + 1);
        }
    }

    /** Sengaja kosong: project ini tidak boleh menghapus data. */
    public function down(): void
    {
    }
};

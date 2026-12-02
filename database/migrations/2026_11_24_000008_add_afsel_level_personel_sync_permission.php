<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Tombol Sync di Personel After Sales > Level Personel (dari WRS After Sales tbllevel_personil_aftersales).
 * Permission baru ms_afsel_atpm_permissions.level-personel.sync, diberikan ke role yang sudah boleh
 * mengubah level personel (level-personel.edit). Super Admin otomatis bypass.
 */
return new class extends Migration
{
    private const BY   = 'SYSTEM-MIGRATION';
    private const SLUG = 'level-personel.sync';

    public function up(): void
    {
        $now = now();

        $permId = DB::table('ms_afsel_atpm_permissions')->where('slug', self::SLUG)->value('id');
        if (!$permId) {
            $permId = DB::table('ms_afsel_atpm_permissions')->insertGetId([
                'slug'         => self::SLUG,
                'name'         => 'Sync Level Personel After Sales dari WRS',
                'group_name'   => 'Personel After Sales',
                'created_by'   => self::BY,
                'date_created' => $now,
            ]);
        }

        $editPermId = DB::table('ms_afsel_atpm_permissions')->where('slug', 'level-personel.edit')->value('id');
        $roleIds = $editPermId
            ? DB::table('ms_afsel_atpm_role_permissions')->where('permission_id', $editPermId)->pluck('role_id')
            : collect();

        foreach ($roleIds as $roleId) {
            DB::table('ms_afsel_atpm_role_permissions')->insertOrIgnore([
                'role_id' => $roleId, 'permission_id' => $permId, 'created_by' => self::BY, 'date_created' => $now,
            ]);
        }

        $this->flushAfselRbacCache();
    }

    public function down(): void
    {
        $permId = DB::table('ms_afsel_atpm_permissions')->where('slug', self::SLUG)->value('id');
        if ($permId) {
            DB::table('ms_afsel_atpm_role_permissions')->where('permission_id', $permId)->delete();
            DB::table('ms_afsel_atpm_permissions')->where('id', $permId)->delete();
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

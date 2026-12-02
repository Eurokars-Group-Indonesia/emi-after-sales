<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Tombol Sync User (ATPM & Dealer dari WRS After Sales) di Access Control > User Access.
 * Permission baru: ms_afsel_atpm_permissions.rbac.user.sync.
 * Diberikan ke role yang sudah boleh sync user ATPM di halaman lama (atpm-user.sync).
 */
return new class extends Migration
{
    private const BY = 'SYSTEM-MIGRATION';
    private const SLUG = 'rbac.user.sync';

    public function up(): void
    {
        $now = now();

        $permId = DB::table('ms_afsel_atpm_permissions')->where('slug', self::SLUG)->value('id');
        if (!$permId) {
            $permId = DB::table('ms_afsel_atpm_permissions')->insertGetId([
                'slug'         => self::SLUG,
                'name'         => 'Sync User ATPM & Dealer dari WRS',
                'group_name'   => 'RBAC',
                'created_by'   => self::BY,
                'date_created' => $now,
            ]);
        }

        $oldPermId = DB::table('ms_afsel_atpm_permissions')->where('slug', 'atpm-user.sync')->value('id');
        $roleIds = $oldPermId
            ? DB::table('ms_afsel_atpm_role_permissions')->where('permission_id', $oldPermId)->pluck('role_id')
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

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Halaman Access Configuration After Sales (Per Role / Per User / Preview), sama dengan Sales.
 * Tanpa tabel baru — hanya 2 baris data:
 *   ms_afsel_atpm_permissions : rbac.menu-access.manage
 *   ms_afsel_atpm_menus       : access-control.menu-access (Access Control > Access Configuration)
 * Role yang sudah boleh mengelola menu (rbac.menu.manage) ikut mendapat permission & menu ini.
 * Data akses tetap disimpan di ms_afsel_{atpm|dealer}_menu_roles & ms_afsel_{atpm|dealer}_menu_users.
 */
return new class extends Migration
{
    private const BY = 'SYSTEM-MIGRATION';
    private const SLUG = 'rbac.menu-access.manage';
    private const MENU = 'access-control.menu-access';

    public function up(): void
    {
        $now = now();

        $permId = DB::table('ms_afsel_atpm_permissions')->where('slug', self::SLUG)->value('id');
        if (!$permId) {
            $permId = DB::table('ms_afsel_atpm_permissions')->insertGetId([
                'slug'         => self::SLUG,
                'name'         => 'Kelola Access Configuration (menu per role & per user)',
                'group_name'   => 'RBAC',
                'created_by'   => self::BY,
                'date_created' => $now,
            ]);
        }

        // Parent belum ada (database baru) → menu dibuat oleh AfselRbacSeeder
        $parentId = DB::table('ms_afsel_atpm_menus')->where('name', 'access-control')->value('id');
        $menuId   = DB::table('ms_afsel_atpm_menus')->where('name', self::MENU)->value('id');

        if ($parentId && !$menuId) {
            $menuId = DB::table('ms_afsel_atpm_menus')->insertGetId([
                'parent_id'       => $parentId,
                'name'            => self::MENU,
                'label'           => 'Access Configuration',
                'route_name'      => 'aftersales.atpm.access.menu-access',
                'icon'            => null,
                'permission_slug' => self::SLUG,
                'sort_order'      => 5,
                'is_active'       => true,
                'created_by'      => self::BY,
                'date_created'    => $now,
            ]);
        }

        $menuManagePermId = DB::table('ms_afsel_atpm_permissions')->where('slug', 'rbac.menu.manage')->value('id');
        $roleIds = $menuManagePermId
            ? DB::table('ms_afsel_atpm_role_permissions')->where('permission_id', $menuManagePermId)->pluck('role_id')
            : collect();

        foreach ($roleIds as $roleId) {
            DB::table('ms_afsel_atpm_role_permissions')->insertOrIgnore([
                'role_id' => $roleId, 'permission_id' => $permId, 'created_by' => self::BY, 'date_created' => $now,
            ]);
            if ($menuId) {
                DB::table('ms_afsel_atpm_menu_roles')->insertOrIgnore([
                    'role_id' => $roleId, 'menu_id' => $menuId, 'created_by' => self::BY, 'date_created' => $now,
                ]);
            }
        }

        $this->flushAfselRbacCache();
    }

    public function down(): void
    {
        $menuId = DB::table('ms_afsel_atpm_menus')->where('name', self::MENU)->value('id');
        if ($menuId) {
            DB::table('ms_afsel_atpm_menu_roles')->where('menu_id', $menuId)->delete();
            DB::table('ms_afsel_atpm_menu_users')->where('menu_id', $menuId)->delete();
            DB::table('ms_afsel_atpm_menus')->where('id', $menuId)->delete();
        }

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

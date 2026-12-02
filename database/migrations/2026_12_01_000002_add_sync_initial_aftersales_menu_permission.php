<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Sync Initial After Sales:
 *  - Menu System Setup > Monitoring Sync > Sync Initial After Sales   (aftersales.atpm.sync_initial_aftersales)
 *  - Permission sync-initial-aftersales.view & sync-initial-aftersales.run → role super-admin & admin
 *    (super-admin sebenarnya bypass; mapping diisi supaya tampilan Access Configuration konsisten).
 * Idempotent: aman dijalankan berulang. Sama dengan definisi di AfselRbacSeeder.
 */
return new class extends Migration
{
    private const BY = 'SYSTEM-MIGRATION';
    private const P  = 'ms_afsel_atpm_';

    private const PERMISSIONS = [
        'sync-initial-aftersales.view' => ['Lihat Sync Initial After Sales', 'Melihat status & riwayat Sync Initial After Sales (WRS After Sales → WRS Connect).'],
        'sync-initial-aftersales.run'  => ['Jalankan Sync Initial After Sales', 'Menjalankan Sync Initial After Sales: TRUNCATE lalu insert ulang tblmodel, tbldealer, tblcategory_vehicles, tblcategory_2_vehicles, tblcustomer, tblfaktur, tblfaktur_log, tblkpi.'],
    ];

    /** [name, label, parent, route, icon, sort_order, permission_slug] — parent dulu. */
    private const MENUS = [
        ['afsel.atpm.system-setup',          'System Setup',             null,                      null,                                     'bi bi-gear',         2, null],
        ['monitoring-sync',                  'Monitoring Sync',          'afsel.atpm.system-setup', null,                                     'bi bi-arrow-repeat', 2, null],
        ['monitoring.sync.initial-aftersales', 'Sync Initial After Sales', 'monitoring-sync',       'aftersales.atpm.sync_initial_aftersales', null,                 4, 'sync-initial-aftersales.view'],
    ];

    public function up(): void
    {
        DB::transaction(function () {
            $now = now();

            $permIds = [];
            foreach (self::PERMISSIONS as $slug => [$name, $desc]) {
                $permIds[] = DB::table(self::P . 'permissions')->where('slug', $slug)->value('id')
                    ?: DB::table(self::P . 'permissions')->insertGetId([
                        'slug' => $slug, 'name' => $name, 'group_name' => 'Utility', 'description' => $desc,
                        'created_by' => self::BY, 'date_created' => $now,
                    ]);
            }

            $menuIds = [];
            foreach (self::MENUS as [$name, $label, $parent, $route, $icon, $order, $perm]) {
                $menuId = DB::table(self::P . 'menus')->where('name', $name)->value('id');

                if ($menuId) {
                    if ($route) {
                        DB::table(self::P . 'menus')->where('id', $menuId)->update([
                            'parent_id' => $parent ? $menuIds[$parent] : null, 'route_name' => $route, 'url' => null,
                            'permission_slug' => $perm, 'updated_by' => self::BY, 'date_updated' => $now,
                        ]);
                    }
                } else {
                    $menuId = DB::table(self::P . 'menus')->insertGetId([
                        'parent_id' => $parent ? $menuIds[$parent] : null, 'name' => $name, 'label' => $label, 'route_name' => $route,
                        'icon' => $icon, 'sort_order' => $order, 'permission_slug' => $perm, 'is_active' => true,
                        'created_by' => self::BY, 'date_created' => $now,
                    ]);
                }

                $menuIds[$name] = (int) $menuId;
            }

            foreach (DB::table(self::P . 'roles')->whereIn('slug', ['super-admin', 'admin'])->pluck('id') as $roleId) {
                foreach ($permIds as $permId) {
                    if (!DB::table(self::P . 'role_permissions')->where(['role_id' => $roleId, 'permission_id' => $permId])->exists()) {
                        DB::table(self::P . 'role_permissions')->insert([
                            'role_id' => $roleId, 'permission_id' => $permId, 'created_by' => self::BY, 'date_created' => $now,
                        ]);
                    }
                }
                foreach ($menuIds as $menuId) {
                    if (!DB::table(self::P . 'menu_roles')->where(['role_id' => $roleId, 'menu_id' => $menuId])->exists()) {
                        DB::table(self::P . 'menu_roles')->insert([
                            'role_id' => $roleId, 'menu_id' => $menuId, 'created_by' => self::BY, 'date_created' => $now,
                        ]);
                    }
                }
            }
        });

        foreach (['atpm', 'dealer'] as $type) {
            $key = "afsel_rbac_version_{$type}";
            Cache::forever($key, (int) Cache::get($key, 0) + 1);
        }
    }

    /**
     * Sengaja kosong: project ini tidak boleh menghapus data.
     * Untuk menyembunyikan menu, non-aktifkan / cabut lewat halaman Access Control.
     */
    public function down(): void
    {
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Rapikan posisi menu After Sales ATPM (ms_afsel_atpm_menus) sesuai susunan terbaru
 * (hasil penataan lewat halaman Access Control oleh admin_aftersales, 2026-11-24):
 *
 *   Home
 *   System Setup
 *     ├ Access Control        > User Access, Role, Permission, Menu, Access Configuration
 *     ├ Monitoring Sync       > Sync WRS Sales (> Sync Inventory, Sync Faktur), Sync MSI (CSI)
 *     ├ Koneksi Database Sync
 *     └ Document Numbering
 *   Administration
 *     ├ Category Service      > Cat Service Vehicle 1, Cat Service Vehicle 2
 *     ├ Vehicle               > Model, Type, Color, Model Other
 *     ├ Sync Monitoring
 *     └ Personel After Sales  > Level Personel After Sales
 *   Vehicle                   > Service History
 *   Personel After Sales      > Dealer Personel After Sales
 *   Reports                   > Retention Report Old, Retention Report
 *
 *  - Menu dicari berdasarkan `name` (menu ber-route juga dicocokkan lewat route_name, lalu di-rename) → parent, label,
 *    route, icon, urutan & permission disamakan. Yang belum ada dibuat. is_active tidak diubah.
 *  - Grup lama "Utility" (utility) dihapus jika sudah tidak punya sub menu.
 *  - Seluruh menu di atas diberikan ke role "super-admin" (user admin_aftersales) & "admin".
 *    Super-admin (is_system) sebenarnya bypass, mapping diisi supaya tampilan Access Configuration konsisten.
 * Sama dengan definisi menu ATPM di AfselRbacSeeder. Idempotent: aman dijalankan berulang / di database baru.
 */
return new class extends Migration
{
    private const BY = 'SYSTEM-MIGRATION';
    private const P  = 'ms_afsel_atpm_';

    /** Grup lama yang dihapus bila sudah kosong. */
    private const OBSOLETE = ['utility'];

    /** [name, label, parent, route, icon, sort_order, permission_slug] — parent selalu lebih dulu. */
    private const MENUS = [
        ['home',                                   'Home',                        null,                                 'aftersales.atpm.home',                         'bi bi-house-fill',        1, null],

        ['afsel.atpm.system-setup',                'System Setup',                null,                                 null,                                           'bi bi-gear',              2, null],
        ['access-control',                         'Access Control',              'afsel.atpm.system-setup',            null,                                           'bi bi-shield-lock',       1, null],
        ['access-control.users',                   'User Access',                 'access-control',                     'aftersales.atpm.access.users',                 null,                      1, 'rbac.user-role.manage'],
        ['access-control.roles',                   'Role',                        'access-control',                     'aftersales.atpm.access.roles',                 null,                      2, 'rbac.role.manage'],
        ['access-control.permissions',             'Permission',                  'access-control',                     'aftersales.atpm.access.permissions',           null,                      3, 'rbac.permission.manage'],
        ['access-control.menus',                   'Menu',                        'access-control',                     'aftersales.atpm.access.menus',                 null,                      4, 'rbac.menu.manage'],
        ['access-control.menu-access',             'Access Configuration',        'access-control',                     'aftersales.atpm.access.menu-access',           null,                      5, 'rbac.menu-access.manage'],
        ['monitoring-sync',                        'Monitoring Sync',             'afsel.atpm.system-setup',            null,                                           'bi bi-arrow-repeat',      2, null],
        ['monitoring.sync.wrs-sales',              'Sync WRS Sales',              'monitoring-sync',                    null,                                           null,                      1, null],
        ['monitoring.sync.wrs-sales.inventory',    'Sync Inventory',              'monitoring.sync.wrs-sales',          'aftersales.atpm.sync_wrs.inventory',           null,                      1, 'sync-wrs.view'],
        ['monitoring.sync.wrs-sales.faktur',       'Sync Faktur',                 'monitoring.sync.wrs-sales',          'aftersales.atpm.sync_wrs.faktur',              null,                      2, 'sync-wrs.view'],
        ['monitoring.sync.msi',                    'Sync MSI (CSI)',              'monitoring-sync',                    'aftersales.atpm.sync_msi',                     null,                      3, 'sync-msi.view'],
        ['utility.sync-connection',                'Koneksi Database Sync',       'afsel.atpm.system-setup',            'aftersales.atpm.sync_connection',              null,                      3, 'sync-connection.view'],
        ['administration.document-number',         'Document Numbering',          'afsel.atpm.system-setup',            'aftersales.atpm.document_number',              null,                      4, 'document-number.view'],

        ['administration',                         'Administration',              null,                                 null,                                           'bi bi-building',          3, null],
        ['afsel.atpm.category-service',            'Category Service',            'administration',                     null,                                           'bi bi-tools',             1, null],
        ['afsel.atpm.category-service-vehicle-1',  'Cat Service Vehicle 1',       'afsel.atpm.category-service',        'aftersales.atpm.category_vehicle_1',           null,                      1, 'category-vehicle-1.view'],
        ['afsel.atpm.category-service-vehicle-2',  'Cat Service Vehicle 2',       'afsel.atpm.category-service',        'aftersales.atpm.category_vehicle_2',           null,                      2, 'category-vehicle-2.view'],
        ['administration.vehicle',                 'Vehicle',                     'administration',                     null,                                           'bi bi-car-front',         2, null],
        ['administration.model',                   'Model',                       'administration.vehicle',             'aftersales.atpm.vehicle_model',                null,                      1, 'vehicle-model.view'],
        ['administration.type',                    'Type',                        'administration.vehicle',             'aftersales.atpm.vehicle_type',                 null,                      2, 'vehicle-type.view'],
        ['administration.color',                   'Color',                       'administration.vehicle',             'aftersales.atpm.vehicle_color',                null,                      3, 'vehicle-color.view'],
        ['administration.model-other',             'Model Other',                 'administration.vehicle',             'aftersales.atpm.model_other',                  null,                      4, 'model-other.view'],
        ['administration.sync-monitoring',         'Sync Monitoring',             'administration',                     'aftersales.atpm.utility.sync_index',           null,                      3, 'sync-monitoring.view'],
        ['administration.personel-aftersales',     'Personel After Sales',        'administration',                     null,                                           'bi bi-person-badge-fill', 4, null],
        ['level-personel-aftersales',              'Level Personel After Sales',  'administration.personel-aftersales', 'aftersales.atpm.level_personel',               null,                      1, 'level-personel.view'],

        ['vehicle',                                'Vehicle',                     null,                                 null,                                           'bi bi-car-front',         4, null],
        ['vehicle.service-history',                'Service History',             'vehicle',                            'aftersales.atpm.vehicle_service_history',      null,                      1, 'service-history.view'],

        ['personel-after-sales',                   'Personel After Sales',        null,                                 null,                                           'bi bi-person-badge-fill', 5, null],
        ['dealer-personel-aftersales',             'Dealer Personel After Sales', 'personel-after-sales',               'aftersales.atpm.dealer_personel',              null,                      1, 'dealer-personel.view'],

        ['reports',                                'Reports',                     null,                                 null,                                           'bi bi-bar-chart-fill',    6, null],
        ['reports.retention-old',                  'Retention Report Old',        'reports',                            'aftersales.atpm.report.service-retention-old', null,                      1, 'report-retention-old.view'],
        ['reports.retention',                      'Retention Report',            'reports',                            'aftersales.atpm.report.service-retention',     null,                      2, 'report-retention.view'],
    ];

    public function up(): void
    {
        $t = self::P . 'menus';

        DB::transaction(function () use ($t) {
            $now     = now();
            $menuIds = [];

            foreach (self::MENUS as [$name, $label, $parent, $route, $icon, $order, $perm]) {
                $values = [
                    'parent_id'       => $parent ? $menuIds[$parent] : null,
                    'label'           => $label,
                    'route_name'      => $route,
                    'url'             => null,
                    'icon'            => $icon,
                    'sort_order'      => $order,
                    'permission_slug' => $perm,
                ];

                $menuId = DB::table($t)->where('name', $name)->value('id')
                    ?: ($route ? DB::table($t)->where('route_name', $route)->orderBy('id')->value('id') : null);

                if ($menuId) {
                    DB::table($t)->where('id', $menuId)->update($values + [
                        'name' => $name, 'updated_by' => self::BY, 'date_updated' => $now,
                    ]);
                } else {
                    $menuId = DB::table($t)->insertGetId(['name' => $name] + $values + [
                        'is_active' => true, 'created_by' => self::BY, 'date_created' => $now,
                    ]);
                }

                $menuIds[$name] = (int) $menuId;
            }

            // Grup lama yang sudah kosong (sub menunya dipindah di atas)
            $obsolete = DB::table($t)
                ->whereIn('name', self::OBSOLETE)
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from($t . ' as c')->whereColumn('c.parent_id', $t . '.id'))
                ->pluck('id')
                ->all();
            if ($obsolete) {
                DB::table(self::P . 'menu_roles')->whereIn('menu_id', $obsolete)->delete();
                DB::table(self::P . 'menu_users')->whereIn('menu_id', $obsolete)->delete();
                DB::table($t)->whereIn('id', $obsolete)->delete();
            }

            // Role super-admin & admin (definisi '*' di AfselRbacSeeder) dapat seluruh menu,
            // termasuk grup induk baru agar sub menu tidak hilang dari sidebar role admin.
            foreach (DB::table(self::P . 'roles')->whereIn('slug', ['super-admin', 'admin'])->pluck('id') as $roleId) {
                foreach ($menuIds as $menuId) {
                    DB::table(self::P . 'menu_roles')->insertOrIgnore([
                        'role_id' => $roleId, 'menu_id' => $menuId, 'created_by' => self::BY, 'date_created' => $now,
                    ]);
                }
            }
        });

        $this->flushAfselRbacCache();
    }

    /**
     * Sengaja kosong: hanya penataan ulang posisi menu, tidak di-rollback.
     * Posisi menu bisa diatur lagi lewat halaman Access Control > Menu.
     */
    public function down(): void
    {
    }

    private function flushAfselRbacCache(): void
    {
        foreach (['atpm', 'dealer'] as $type) {
            $key = "afsel_rbac_version_{$type}";
            Cache::forever($key, (int) Cache::get($key, 0) + 1);
        }
    }
};

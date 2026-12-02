<?php

namespace Database\Seeders;

use App\Services\Afsel\AfselRbacService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeder RBAC WRS Connect - After Sales (ATPM & Dealer).
 * Idempotent: aman dijalankan berulang. Hanya MENAMBAH data yang belum ada (berdasarkan slug / name),
 * data yang sudah ada tidak ditimpa.
 *
 *   php artisan db:seed --class=AfselRbacSeeder
 *
 * Menu, permission & role ATPM / Dealer sama dengan snapshot database local di migration
 * 2026_12_02_000001_sync_afsel_rbac_menu_permission_snapshot (staging / production cukup `php artisan migrate`).
 * Jika menu / permission diubah, ubah juga migration snapshot (atau buat migration baru) supaya tetap sama.
 * Mapping role → permission & menu diisi lengkap saat role baru dibuat.
 * Untuk role lama dengan definisi '*', hanya permission / menu BARU yang ditambahkan.
 */
class AfselRbacSeeder extends Seeder
{
    private const BY = 'SYSTEM-SEEDER';

    public function run(): void
    {
        $this->seedType('atpm', $this->atpmDefinition());
        $this->seedType('dealer', $this->dealerDefinition());

        app(AfselRbacService::class)->flushCache();
    }

    private function seedType(string $type, array $def): void
    {
        $rbac = app(AfselRbacService::class);
        $now  = now();
        $newPermIds = [];
        $newMenuIds = [];

        // ---------- permissions ----------
        foreach ($def['permissions'] as [$slug, $name, $group]) {
            if ($id = $this->insertIfMissing($rbac->table($type, 'permissions'), ['slug' => $slug], [
                'name' => $name, 'group_name' => $group,
            ], $now)) {
                $newPermIds[] = $id;
            }
        }
        $permIds = DB::table($rbac->table($type, 'permissions'))->pluck('id', 'slug');

        // ---------- menus (parent dulu, lalu child) ----------
        foreach ($def['menus'] as $menu) {
            $parentId = !empty($menu['parent'])
                ? DB::table($rbac->table($type, 'menus'))->where('name', $menu['parent'])->value('id')
                : null;

            if ($id = $this->insertIfMissing($rbac->table($type, 'menus'), ['name' => $menu['name']], [
                'parent_id'       => $parentId,
                'label'           => $menu['label'],
                'route_name'      => $menu['route'] ?? null,
                'icon'            => $menu['icon'] ?? null,
                'sort_order'      => $menu['order'],
                'permission_slug' => $menu['permission'] ?? null,
                'is_active'       => true,
            ], $now)) {
                $newMenuIds[] = $id;
            }
        }
        $menuIds = DB::table($rbac->table($type, 'menus'))->pluck('id', 'name');

        // ---------- roles ----------
        foreach ($def['roles'] as $role) {
            $table  = $rbac->table($type, 'roles');
            $roleId = $this->insertIfMissing($table, ['slug' => $role['slug']], [
                'name'        => $role['name'],
                'description' => $role['description'],
                'level'       => $role['level'],
                'is_system'   => $role['is_system'] ?? false,
                'is_active'   => true,
            ], $now);

            if ($roleId) {
                // Role baru → isi mapping lengkap
                $perms = $role['permissions'] === '*' ? $permIds->values()->all()
                    : collect($role['permissions'])->map(fn ($s) => $permIds[$s] ?? null)->filter()->values()->all();
                $menus = $role['menus'] === '*' ? $menuIds->values()->all()
                    : collect($role['menus'])->map(fn ($n) => $menuIds[$n] ?? null)->filter()->values()->all();

                $rbac->syncRolePermissions($type, $roleId, $perms, self::BY);
                $rbac->syncRoleMenus($type, $roleId, $menus, self::BY);
                continue;
            }

            // Role lama dengan definisi '*' → hanya TAMBAHKAN permission / menu yang baru dibuat
            $roleId = (int) DB::table($table)->where('slug', $role['slug'])->value('id');
            if ($role['permissions'] === '*') {
                $this->attach($rbac->table($type, 'role_permissions'), $roleId, 'permission_id', $newPermIds, $now);
            }
            if ($role['menus'] === '*') {
                $this->attach($rbac->table($type, 'menu_roles'), $roleId, 'menu_id', $newMenuIds, $now);
            }
        }
    }

    /**
     * Insert jika belum ada. Data yang sudah ada TIDAK ditimpa (bisa sudah diubah admin lewat halaman Access Control).
     * @return int|null id baru, atau null jika sudah ada
     */
    private function insertIfMissing(string $table, array $where, array $values, $now): ?int
    {
        if (DB::table($table)->where($where)->exists()) {
            return null;
        }

        return (int) DB::table($table)->insertGetId($where + $values + ['created_by' => self::BY, 'date_created' => $now]);
    }

    private function attach(string $table, int $roleId, string $col, array $ids, $now): void
    {
        foreach ($ids as $id) {
            DB::table($table)->insertOrIgnore([
                'role_id' => $roleId, $col => $id, 'created_by' => self::BY, 'date_created' => $now,
            ]);
        }
    }

    // =====================================================================
    // DEFINISI ATPM
    // =====================================================================
    private function atpmDefinition(): array
    {
        return [
            'permissions' => [
                // [slug, nama, group]
                // atpm-user.* dihapus bersama halaman /aftersales/atpm/atpm-user (lihat 2026_11_24_000005);
                // user & sync dikelola di Access Control > User Access (rbac.user-role.manage, rbac.user.sync)
                // document-number.*, sync-wrs.*, sync-connection.*, sync-msi.* juga dibuat migration 2026_11_11_000003, 2026_11_17_000006 & 2026_11_18_000005
                ['document-number.view',      'Lihat Document Numbering',     'System Setup'],
                ['document-number.manage',    'Kelola Document Numbering',    'System Setup'],
                ['sync-wrs.view',             'Lihat Monitoring Sync WRS Sales', 'System Setup > Monitoring Sync > Sync WRS Sales'],
                ['sync-wrs.run',              'Jalankan Sync WRS Sales',      'System Setup > Monitoring Sync > Sync WRS Sales'],
                ['sync-connection.view',      'Lihat Koneksi Database Sync',  'System Setup > Monitoring Sync'],
                ['sync-connection.manage',    'Kelola Koneksi Database Sync', 'System Setup > Monitoring Sync'],
                ['sync-msi.view',             'Lihat Monitoring Sync MSI',    'System Setup > Monitoring Sync'],
                ['sync-msi.run',              'Jalankan Sync MSI',            'System Setup > Monitoring Sync'],
                ['sync-msi.filter',           'Ubah Filter CSI Sync MSI',     'System Setup > Monitoring Sync'],   // juga migration 2026_12_01_000007
                ['sync-initial-aftersales.view', 'Lihat Sync Initial After Sales',    'System Setup > Monitoring Sync'],
                ['sync-initial-aftersales.run',  'Jalankan Sync Initial After Sales', 'System Setup > Monitoring Sync'],
                ['model-other.view',          'Lihat Model Other',            'Administration > Vehicle'],
                ['model-other.create',        'Tambah Model Other',           'Administration > Vehicle'],
                ['model-other.edit',          'Ubah Model Other',             'Administration > Vehicle'],
                ['sync-monitoring.view',      'Lihat Sync Monitoring',        'Administration'],
                ['service-history.view',      'Lihat Service History',        'Vehicle > Vehicle Service'],
                ['service-dashboard.view',    'Lihat Dashboard Vehicle Service', 'Vehicle > Vehicle Service'],   // juga migration 2026_12_01_000008
                ['vehicle-model.view',        'Lihat Master Model (tblmodel)', 'Administration > Vehicle'],
                ['vehicle-type.view',         'Lihat Master Type (tbltype)',   'Administration > Vehicle'],
                ['vehicle-color.view',        'Lihat Master Color (tblcolor)', 'Administration > Vehicle'],
                ['report-retention.view',     'Lihat Retention Report',       'Reports'],
                ['report-retention-old.view', 'Lihat Retention Report Old',   'Reports'],
                ['level-personel.view',       'Lihat Level Personel After Sales',  'Administration > Personel After Sales'],
                ['level-personel.create',     'Tambah Level Personel After Sales', 'Administration > Personel After Sales'],
                ['level-personel.edit',       'Ubah Level Personel After Sales',   'Administration > Personel After Sales'],
                ['level-personel.sync',       'Sync Level Personel After Sales dari WRS', 'Administration > Personel After Sales'],
                ['dealer-personel.view',      'Lihat Dealer Personel After Sales', 'Personel After Sales'],
                ['dealer-personel.sync',      'Sync Dealer Personel dari WRS',     'Personel After Sales'],
                ['dealer-personel.edit',      'Ubah Active & Black List EMI Dealer Personel', 'Personel After Sales'],
                ['category-vehicle-1.view',   'Lihat Cat Service Vehicle 1',  'Administration > Category Service'],
                ['category-vehicle-1.create', 'Tambah Cat Service Vehicle 1', 'Administration > Category Service'],
                ['category-vehicle-1.edit',   'Ubah Cat Service Vehicle 1',   'Administration > Category Service'],
                ['category-vehicle-1.delete', 'Hapus Cat Service Vehicle 1',  'Administration > Category Service'],
                ['category-vehicle-2.view',   'Lihat Cat Service Vehicle 2',  'Administration > Category Service'],
                ['category-vehicle-2.create', 'Tambah Cat Service Vehicle 2', 'Administration > Category Service'],
                ['category-vehicle-2.edit',   'Ubah Cat Service Vehicle 2',   'Administration > Category Service'],
                ['category-vehicle-2.delete', 'Hapus Cat Service Vehicle 2',  'Administration > Category Service'],
                ['rbac.role.manage',          'Kelola Role',                  'System Setup > Access Control'],
                ['rbac.permission.manage',    'Kelola Permission',            'System Setup > Access Control'],
                ['rbac.menu.manage',          'Kelola Menu',                  'System Setup > Access Control'],
                ['rbac.user-role.manage',     'Kelola Role User',             'System Setup > Access Control'],
                ['rbac.user.manage',          'Tambah & Ubah Data User',      'System Setup > Access Control'],
                ['rbac.menu-access.manage',   'Kelola Access Configuration (menu per role & per user)', 'System Setup > Access Control'],
                ['rbac.user.sync',            'Sync User ATPM & Dealer dari WRS', 'System Setup > Access Control'],
            ],

            // Susunan menu terbaru (sama dengan migration 2026_12_02_000001_sync_afsel_rbac_menu_permission_snapshot).
            // Urutan: parent selalu lebih dulu dari child. sort_order kembar diurutkan sidebar berdasarkan label.
            'menus' => [
                ['name' => 'home', 'label' => 'Home', 'route' => 'aftersales.atpm.home', 'icon' => 'bi bi-house-fill', 'order' => 1],

                // System Setup > Access Control (RBAC ATPM & Dealer), Monitoring Sync (+ Koneksi Database Sync), Document Numbering
                ['name' => 'afsel.atpm.system-setup',    'label' => 'System Setup',   'icon' => 'bi bi-gear', 'order' => 2],
                ['name' => 'access-control',             'label' => 'Access Control', 'parent' => 'afsel.atpm.system-setup', 'icon' => 'bi bi-shield-lock', 'order' => 1],
                ['name' => 'access-control.users',       'label' => 'User Access',          'parent' => 'access-control', 'route' => 'aftersales.atpm.access.users',       'order' => 1, 'permission' => 'rbac.user-role.manage'],
                ['name' => 'access-control.roles',       'label' => 'Role',                 'parent' => 'access-control', 'route' => 'aftersales.atpm.access.roles',       'order' => 2, 'permission' => 'rbac.role.manage'],
                ['name' => 'access-control.permissions', 'label' => 'Permission',           'parent' => 'access-control', 'route' => 'aftersales.atpm.access.permissions', 'order' => 3, 'permission' => 'rbac.permission.manage'],
                ['name' => 'access-control.menus',       'label' => 'Menu',                 'parent' => 'access-control', 'route' => 'aftersales.atpm.access.menus',       'order' => 4, 'permission' => 'rbac.menu.manage'],
                ['name' => 'access-control.menu-access', 'label' => 'Access Configuration', 'parent' => 'access-control', 'route' => 'aftersales.atpm.access.menu-access', 'order' => 5, 'permission' => 'rbac.menu-access.manage'],
                ['name' => 'monitoring-sync',                     'label' => 'Monitoring Sync', 'parent' => 'afsel.atpm.system-setup', 'icon' => 'bi bi-arrow-repeat', 'order' => 2],
                ['name' => 'monitoring.sync.wrs-sales',           'label' => 'Sync WRS Sales',  'parent' => 'monitoring-sync', 'order' => 1],
                ['name' => 'monitoring.sync.wrs-sales.inventory', 'label' => 'Sync Inventory',  'parent' => 'monitoring.sync.wrs-sales', 'route' => 'aftersales.atpm.sync_wrs.inventory', 'order' => 1, 'permission' => 'sync-wrs.view'],
                ['name' => 'monitoring.sync.wrs-sales.faktur',    'label' => 'Sync Faktur',     'parent' => 'monitoring.sync.wrs-sales', 'route' => 'aftersales.atpm.sync_wrs.faktur',    'order' => 2, 'permission' => 'sync-wrs.view'],
                ['name' => 'monitoring.sync.msi',                 'label' => 'Sync MSI (CSI)',  'parent' => 'monitoring-sync', 'route' => 'aftersales.atpm.sync_msi', 'order' => 3, 'permission' => 'sync-msi.view'],
                ['name' => 'monitoring.sync.initial-aftersales',  'label' => 'Sync Initial After Sales', 'parent' => 'monitoring-sync', 'route' => 'aftersales.atpm.sync_initial_aftersales', 'order' => 1, 'permission' => 'sync-initial-aftersales.view'],
                ['name' => 'utility.sync-connection',             'label' => 'Koneksi Database Sync', 'parent' => 'monitoring-sync', 'route' => 'aftersales.atpm.sync_connection', 'order' => 4, 'permission' => 'sync-connection.view'],
                ['name' => 'administration.document-number', 'label' => 'Document Numbering',    'parent' => 'afsel.atpm.system-setup', 'route' => 'aftersales.atpm.document_number', 'order' => 4, 'permission' => 'document-number.view'],

                // Administration > Category Service, Vehicle, Sync Monitoring, Personel After Sales
                // (ATPM > User dihapus, lihat 2026_11_24_000004; General Setting dihapus, lihat 2026_11_24_000006)
                ['name' => 'administration', 'label' => 'Administration', 'icon' => 'bi bi-building', 'order' => 3],
                ['name' => 'afsel.atpm.category-service',           'label' => 'Category Service',      'parent' => 'administration', 'icon' => 'bi bi-tools', 'order' => 2],
                ['name' => 'afsel.atpm.category-service-vehicle-1', 'label' => 'Cat Service Vehicle 1', 'parent' => 'afsel.atpm.category-service', 'route' => 'aftersales.atpm.category_vehicle_1', 'order' => 1, 'permission' => 'category-vehicle-1.view'],
                ['name' => 'afsel.atpm.category-service-vehicle-2', 'label' => 'Cat Service Vehicle 2', 'parent' => 'afsel.atpm.category-service', 'route' => 'aftersales.atpm.category_vehicle_2', 'order' => 2, 'permission' => 'category-vehicle-2.view'],
                ['name' => 'administration.vehicle',     'label' => 'Vehicle',     'parent' => 'administration', 'icon' => 'bi bi-car-front', 'order' => 2],
                ['name' => 'administration.model',       'label' => 'Model',       'parent' => 'administration.vehicle', 'route' => 'aftersales.atpm.vehicle_model', 'order' => 1, 'permission' => 'vehicle-model.view'],
                ['name' => 'administration.type',        'label' => 'Type',        'parent' => 'administration.vehicle', 'route' => 'aftersales.atpm.vehicle_type',  'order' => 2, 'permission' => 'vehicle-type.view'],
                ['name' => 'administration.color',       'label' => 'Color',       'parent' => 'administration.vehicle', 'route' => 'aftersales.atpm.vehicle_color', 'order' => 3, 'permission' => 'vehicle-color.view'],
                ['name' => 'administration.model-other', 'label' => 'Model Other', 'parent' => 'administration.vehicle', 'route' => 'aftersales.atpm.model_other',   'order' => 4, 'permission' => 'model-other.view'],
                ['name' => 'administration.sync-monitoring',     'label' => 'Sync Monitoring',      'parent' => 'administration', 'route' => 'aftersales.atpm.utility.sync_index', 'order' => 3, 'permission' => 'sync-monitoring.view'],
                ['name' => 'administration.personel-aftersales', 'label' => 'Personel After Sales', 'parent' => 'administration', 'icon' => 'bi bi-person-badge-fill', 'order' => 1],
                ['name' => 'level-personel-aftersales', 'label' => 'Level Personel After Sales', 'parent' => 'administration.personel-aftersales', 'route' => 'aftersales.atpm.level_personel', 'order' => 3, 'permission' => 'level-personel.view'],

                // Vehicle
                ['name' => 'vehicle',                 'label' => 'Vehicle',         'icon' => 'bi bi-car-front', 'order' => 3],
                ['name' => 'vehicle-service',           'label' => 'Vehicle Service', 'parent' => 'vehicle', 'icon' => 'bi bi-wrench', 'order' => 1],
                ['name' => 'vehicle.service-dashboard', 'label' => 'Dashboard',       'parent' => 'vehicle-service', 'route' => 'aftersales.atpm.vehicle_service_dashboard', 'order' => 1, 'permission' => 'service-dashboard.view'],
                ['name' => 'vehicle.service-history',   'label' => 'Service History', 'parent' => 'vehicle-service', 'route' => 'aftersales.atpm.vehicle_service_history',   'order' => 2, 'permission' => 'service-history.view'],

                // Personel After Sales
                ['name' => 'personel-after-sales',       'label' => 'Personel After Sales',        'icon' => 'bi bi-person-badge-fill', 'order' => 3],
                ['name' => 'dealer-personel-aftersales', 'label' => 'Dealer Personel After Sales', 'parent' => 'personel-after-sales', 'route' => 'aftersales.atpm.dealer_personel', 'order' => 3, 'permission' => 'dealer-personel.view'],

                // Reports
                ['name' => 'reports',               'label' => 'Reports',              'icon' => 'bi bi-bar-chart-fill', 'order' => 6],
                ['name' => 'reports.retention-old', 'label' => 'Retention Report Old', 'parent' => 'reports', 'route' => 'aftersales.atpm.report.service-retention-old', 'order' => 1, 'permission' => 'report-retention-old.view'],
                ['name' => 'reports.retention',     'label' => 'Retention Report',     'parent' => 'reports', 'route' => 'aftersales.atpm.report.service-retention',     'order' => 2, 'permission' => 'report-retention.view'],
            ],

            'roles' => [
                [
                    'slug' => 'super-admin', 'name' => 'Super Admin', 'level' => 1, 'is_system' => true,
                    'description' => 'Akses penuh ke seluruh menu & fitur (bypass RBAC).',
                    'permissions' => '*', 'menus' => '*',
                ],
                [
                    'slug' => 'admin', 'name' => 'Admin', 'level' => 10,
                    'description' => 'Administrator After Sales ATPM.',
                    'permissions' => '*', 'menus' => '*',
                ],
                [
                    'slug' => 'user', 'name' => 'User', 'level' => 50,
                    'description' => 'User ATPM: melihat data kendaraan & report.',
                    'permissions' => ['service-history.view', 'service-dashboard.view', 'report-retention.view', 'report-retention-old.view'],
                    'menus' => ['home', 'vehicle', 'vehicle-service', 'vehicle.service-dashboard', 'vehicle.service-history', 'reports', 'reports.retention', 'reports.retention-old'],
                ],
            ],
        ];
    }

    // =====================================================================
    // DEFINISI DEALER
    // =====================================================================
    private function dealerDefinition(): array
    {
        return [
            'permissions' => [
                ['report-retention.view', 'Lihat Retention Report', 'Reports'],
                ['customer-data.view',    'Lihat Customer Data',    'Customer Data'],
                ['customer-data.export',  'Download Excel Customer Data', 'Customer Data'],
                ['service-data.view',     'Lihat Data Service',     'Service'],
                ['service-data.export',   'Download Excel Data Service', 'Service'],
                ['service-data.upload',   'Upload Service',         'Service'], // juga dibuat migration 2026_11_11_000004; Dealer User juga dapat (2026_12_02_000001)
                ['personel.view',         'Lihat Dealer Personel',  'Personel After Sales'],
                ['personel.create',       'Tambah Dealer Personel', 'Personel After Sales'],
                ['personel.edit',         'Ubah Dealer Personel',   'Personel After Sales'],
                ['personel.status',       'Ubah Status & Data Keluar Personel', 'Personel After Sales'],
                ['personel.export',       'Download Excel Dealer Personel', 'Personel After Sales'],
            ],

            // Sama dengan migration 2026_12_02_000001_sync_afsel_rbac_menu_permission_snapshot.
            // sort_order kembar diurutkan sidebar berdasarkan label →
            // Home, Customer Data, Personel After Sales, Service (Upload Service, Data Service), Reports.
            'menus' => [
                ['name' => 'home',              'label' => 'Home',             'route' => 'aftersales.dealer.home',          'icon' => 'bi bi-house-fill',     'order' => 1],
                ['name' => 'customer',          'label' => 'Customer Data',                                                  'icon' => 'bi bi-people',         'order' => 2],
                ['name' => 'customer.index',    'label' => 'Customer',         'parent' => 'customer', 'route' => 'aftersales.dealer.customer.customer-data', 'order' => 1, 'permission' => 'customer-data.view'],
                ['name' => 'service',           'label' => 'Service',                                                        'icon' => 'bi bi-tools',          'order' => 2],
                ['name' => 'service.upload',    'label' => 'Upload Service',   'parent' => 'service', 'route' => 'aftersales.dealer.service.service-upload', 'order' => 1, 'permission' => 'service-data.upload'],
                ['name' => 'service.index',     'label' => 'Data Service',     'parent' => 'service', 'route' => 'aftersales.dealer.service.service-data', 'order' => 2, 'permission' => 'service-data.view'],
                ['name' => 'afsel.dealer.personel-after-sales',        'label' => 'Personel After Sales', 'icon' => 'bi bi-person-badge', 'order' => 2],
                ['name' => 'afsel.dealer.dealer-personel-after-sales', 'label' => 'Dealer Personel After Sales', 'parent' => 'afsel.dealer.personel-after-sales', 'route' => 'aftersales.dealer.personel.dealer-personel', 'order' => 1, 'permission' => 'personel.view'],
                ['name' => 'reports',           'label' => 'Reports',                                                        'icon' => 'bi bi-bar-chart-fill', 'order' => 3],
                ['name' => 'reports.retention', 'label' => 'Retention Report', 'parent' => 'reports', 'route' => 'dealer.report.service-retention', 'order' => 1, 'permission' => 'report-retention.view'],
            ],

            'roles' => [
                [
                    'slug' => 'admin', 'name' => 'Dealer Admin', 'level' => 10,
                    'description' => 'Administrator dealer.',
                    'permissions' => '*', 'menus' => '*',
                ],
                [
                    'slug' => 'user', 'name' => 'Dealer User', 'level' => 50,
                    'description' => 'User dealer.',
                    'permissions' => ['report-retention.view', 'customer-data.view', 'customer-data.export', 'service-data.view', 'service-data.export', 'service-data.upload', 'personel.view', 'personel.create', 'personel.edit', 'personel.status', 'personel.export'],
                    'menus' => ['home', 'customer', 'customer.index', 'service', 'service.upload', 'service.index', 'afsel.dealer.personel-after-sales', 'afsel.dealer.dealer-personel-after-sales', 'reports', 'reports.retention'],
                ],
            ],
        ];
    }
}

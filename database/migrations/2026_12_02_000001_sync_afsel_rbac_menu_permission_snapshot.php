<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Snapshot RBAC After Sales (ATPM & Dealer) dari database LOCAL per 2026-12-02,
 * termasuk posisi menu yang sudah dirapikan lewat Access Control. Cukup jalankan `php artisan migrate`
 * di staging / production, tidak perlu db:seed.
 *
 * Yang disamakan dengan snapshot:
 *  - Permission (by slug)  : dibuat jika belum ada; name, group_name & description (jika ada) disamakan.
 *  - Menu (by name)        : dibuat jika belum ada; parent, label, route, icon, sort_order & permission_slug disamakan.
 *                            Jika name belum ada tapi route_name sudah dipakai menu lain, menu itu yang dipakai & di-rename.
 *                            is_active TIDAK diubah untuk menu yang sudah ada.
 *  - Role (by slug / name) : dibuat jika belum ada.
 *  - Mapping role → permission & role → menu: hanya DITAMBAH (insertOrIgnore), tidak ada yang dihapus.
 *    '*' = semua permission / menu di snapshot ini.
 *
 * Perubahan dibanding AfselRbacSeeder / migration sebelumnya:
 *  ATPM  : top level Personel After Sales & Vehicle = 3; Administration > Personel After Sales = 1, Category Service = 2;
 *          Level Personel After Sales = 3; Dealer Personel After Sales = 3;
 *          Koneksi Database Sync dipindah ke System Setup > Monitoring Sync (4); Sync Initial After Sales = 1.
 *  Dealer: Personel After Sales = 2, Service = 2, Reports = 3; role Dealer User mendapat Upload Service
 *          (permission service-data.upload & menu service.upload).
 *
 * Idempotent: aman dijalankan di database baru maupun yang sudah berjalan. Sama dengan AfselRbacSeeder.
 */
return new class extends Migration
{
    private const BY = 'SYSTEM-MIGRATION';

    /**
     * permissions: [slug, name, group_name, description]
     * menus      : [name, parent name (null = top level), label, route_name, icon, sort_order, permission_slug] — parent selalu lebih dulu
     */
    private const SNAPSHOT = [
        'atpm' => [
            'permissions' => [
                ['document-number.view', 'Lihat Document Numbering', 'Administration', 'Melihat nomor urut dokumen (kd_customer, kd_kpi, dst).'],
                ['document-number.manage', 'Kelola Document Numbering', 'Administration', 'Menambah table_name & mengubah nomor urut terakhir.'],
                ['category-vehicle-1.view', 'Lihat Cat Service Vehicle 1', 'General Setting', 'Melihat master Category Service Vehicle 1 (tblcategory_vehicles).'],
                ['category-vehicle-1.create', 'Tambah Cat Service Vehicle 1', 'General Setting', 'Menambah Category Service Vehicle 1.'],
                ['category-vehicle-1.edit', 'Ubah Cat Service Vehicle 1', 'General Setting', 'Mengubah Category Service Vehicle 1.'],
                ['category-vehicle-1.delete', 'Hapus Cat Service Vehicle 1', 'General Setting', 'Menghapus Category Service Vehicle 1 yang belum dipakai.'],
                ['category-vehicle-2.view', 'Lihat Cat Service Vehicle 2', 'General Setting', 'Melihat master Category Service Vehicle 2 (tblcategory_2_vehicles).'],
                ['category-vehicle-2.create', 'Tambah Cat Service Vehicle 2', 'General Setting', 'Menambah Category Service Vehicle 2.'],
                ['category-vehicle-2.edit', 'Ubah Cat Service Vehicle 2', 'General Setting', 'Mengubah Category Service Vehicle 2.'],
                ['category-vehicle-2.delete', 'Hapus Cat Service Vehicle 2', 'General Setting', 'Menghapus Category Service Vehicle 2 yang belum dipakai.'],
                ['sync-wrs.view', 'Lihat Monitoring Sync WRS Sales', 'Utility', 'Melihat status & riwayat Sync Inventory / Sync Faktur dari WRS Sales.'],
                ['sync-wrs.run', 'Jalankan Sync WRS Sales', 'Utility', 'Menjalankan Sync Inventory / Sync Faktur secara manual.'],
                ['sync-connection.view', 'Lihat Koneksi Database Sync', 'Utility', 'Melihat setting koneksi database sumber sync.'],
                ['sync-connection.manage', 'Kelola Koneksi Database Sync', 'Utility', 'Menambah, mengubah & test koneksi database sumber sync.'],
                ['sync-msi.view', 'Lihat Monitoring Sync MSI', 'Utility', 'Melihat status & riwayat Sync MSI (Customer CSI).'],
                ['sync-msi.run', 'Jalankan Sync MSI', 'Utility', 'Menjalankan Sync MSI (Customer CSI) secara manual, termasuk memilih rentang tanggal.'],
                ['rbac.menu-access.manage', 'Kelola Access Configuration (menu per role & per user)', 'RBAC', null],
                ['rbac.user.sync', 'Sync User ATPM & Dealer dari WRS', 'RBAC', null],
                ['level-personel.sync', 'Sync Level Personel After Sales dari WRS', 'Personel After Sales', null],
                ['vehicle-model.view', 'Lihat Master Model (tblmodel)', 'Vehicle', null],
                ['vehicle-type.view', 'Lihat Master Type (tbltype)', 'Vehicle', null],
                ['vehicle-color.view', 'Lihat Master Color (tblcolor)', 'Vehicle', null],
                ['model-other.view', 'Lihat Model Other', 'Administration', null],
                ['model-other.create', 'Tambah Model Other', 'Administration', null],
                ['model-other.edit', 'Ubah Model Other', 'Administration', null],
                ['sync-monitoring.view', 'Lihat Sync Monitoring', 'Administration', null],
                ['service-history.view', 'Lihat Service History', 'Vehicle', null],
                ['report-retention.view', 'Lihat Retention Report', 'Reports', null],
                ['report-retention-old.view', 'Lihat Retention Report Old', 'Reports', null],
                ['level-personel.view', 'Lihat Level Personel After Sales', 'Personel After Sales', null],
                ['level-personel.create', 'Tambah Level Personel After Sales', 'Personel After Sales', null],
                ['level-personel.edit', 'Ubah Level Personel After Sales', 'Personel After Sales', null],
                ['dealer-personel.view', 'Lihat Dealer Personel After Sales', 'Personel After Sales', null],
                ['dealer-personel.sync', 'Sync Dealer Personel dari WRS', 'Personel After Sales', null],
                ['dealer-personel.edit', 'Ubah Active & Black List EMI Dealer Personel', 'Personel After Sales', null],
                ['rbac.role.manage', 'Kelola Role', 'RBAC', null],
                ['rbac.permission.manage', 'Kelola Permission', 'RBAC', null],
                ['rbac.menu.manage', 'Kelola Menu', 'RBAC', null],
                ['rbac.user-role.manage', 'Kelola Role User', 'RBAC', null],
                ['rbac.user.manage', 'Tambah & Ubah Data User', 'RBAC', null],
                ['sync-initial-aftersales.view', 'Lihat Sync Initial After Sales', 'Utility', 'Melihat status & riwayat Sync Initial After Sales (WRS After Sales → WRS Connect).'],
                ['sync-initial-aftersales.run', 'Jalankan Sync Initial After Sales', 'Utility', 'Menjalankan Sync Initial After Sales: TRUNCATE lalu insert ulang tblmodel, tbldealer, tblcategory_vehicles, tblcategory_2_vehicles, tblcustomer, tblfaktur, tblfaktur_log, tblkpi.'],
                ['sync-msi.filter', 'Ubah Filter CSI Sync MSI', 'Utility', 'Mengubah tblsetting.filter_csi (potongan WHERE yang dipakai Sync MSI / Customer CSI).'],
                ['service-dashboard.view', 'Lihat Dashboard Vehicle Service', 'Vehicle', 'Melihat dashboard jumlah service per dealer (tblkpi) & detailnya.'],
            ],
            'menus' => [
                ['home', null, 'Home', 'aftersales.atpm.home', 'bi bi-house-fill', 1, null],
                ['afsel.atpm.system-setup', null, 'System Setup', null, 'bi bi-gear', 2, null],
                ['administration', null, 'Administration', null, 'bi bi-building', 3, null],
                ['personel-after-sales', null, 'Personel After Sales', null, 'bi bi-person-badge-fill', 3, null],
                ['vehicle', null, 'Vehicle', null, 'bi bi-car-front', 3, null],
                ['reports', null, 'Reports', null, 'bi bi-bar-chart-fill', 6, null],
                ['administration.personel-aftersales', 'administration', 'Personel After Sales', null, 'bi bi-person-badge-fill', 1, null],
                ['afsel.atpm.category-service', 'administration', 'Category Service', null, 'bi bi-tools', 2, null],
                ['administration.vehicle', 'administration', 'Vehicle', null, 'bi bi-car-front', 2, null],
                ['administration.sync-monitoring', 'administration', 'Sync Monitoring', 'aftersales.atpm.utility.sync_index', null, 3, 'sync-monitoring.view'],
                ['access-control', 'afsel.atpm.system-setup', 'Access Control', null, 'bi bi-shield-lock', 1, null],
                ['monitoring-sync', 'afsel.atpm.system-setup', 'Monitoring Sync', null, 'bi bi-arrow-repeat', 2, null],
                ['administration.document-number', 'afsel.atpm.system-setup', 'Document Numbering', 'aftersales.atpm.document_number', null, 4, 'document-number.view'],
                ['vehicle-service', 'vehicle', 'Vehicle Service', null, 'bi bi-wrench', 1, null],
                ['dealer-personel-aftersales', 'personel-after-sales', 'Dealer Personel After Sales', 'aftersales.atpm.dealer_personel', null, 3, 'dealer-personel.view'],
                ['reports.retention-old', 'reports', 'Retention Report Old', 'aftersales.atpm.report.service-retention-old', null, 1, 'report-retention-old.view'],
                ['reports.retention', 'reports', 'Retention Report', 'aftersales.atpm.report.service-retention', null, 2, 'report-retention.view'],
                ['afsel.atpm.category-service-vehicle-1', 'afsel.atpm.category-service', 'Cat Service Vehicle 1', 'aftersales.atpm.category_vehicle_1', null, 1, 'category-vehicle-1.view'],
                ['afsel.atpm.category-service-vehicle-2', 'afsel.atpm.category-service', 'Cat Service Vehicle 2', 'aftersales.atpm.category_vehicle_2', null, 2, 'category-vehicle-2.view'],
                ['administration.model', 'administration.vehicle', 'Model', 'aftersales.atpm.vehicle_model', null, 1, 'vehicle-model.view'],
                ['administration.type', 'administration.vehicle', 'Type', 'aftersales.atpm.vehicle_type', null, 2, 'vehicle-type.view'],
                ['administration.color', 'administration.vehicle', 'Color', 'aftersales.atpm.vehicle_color', null, 3, 'vehicle-color.view'],
                ['administration.model-other', 'administration.vehicle', 'Model Other', 'aftersales.atpm.model_other', null, 4, 'model-other.view'],
                ['access-control.users', 'access-control', 'User Access', 'aftersales.atpm.access.users', null, 1, 'rbac.user-role.manage'],
                ['access-control.roles', 'access-control', 'Role', 'aftersales.atpm.access.roles', null, 2, 'rbac.role.manage'],
                ['access-control.permissions', 'access-control', 'Permission', 'aftersales.atpm.access.permissions', null, 3, 'rbac.permission.manage'],
                ['access-control.menus', 'access-control', 'Menu', 'aftersales.atpm.access.menus', null, 4, 'rbac.menu.manage'],
                ['access-control.menu-access', 'access-control', 'Access Configuration', 'aftersales.atpm.access.menu-access', null, 5, 'rbac.menu-access.manage'],
                ['monitoring.sync.initial-aftersales', 'monitoring-sync', 'Sync Initial After Sales', 'aftersales.atpm.sync_initial_aftersales', null, 1, 'sync-initial-aftersales.view'],
                ['monitoring.sync.wrs-sales', 'monitoring-sync', 'Sync WRS Sales', null, null, 1, null],
                ['monitoring.sync.msi', 'monitoring-sync', 'Sync MSI (CSI)', 'aftersales.atpm.sync_msi', null, 3, 'sync-msi.view'],
                ['utility.sync-connection', 'monitoring-sync', 'Koneksi Database Sync', 'aftersales.atpm.sync_connection', null, 4, 'sync-connection.view'],
                ['level-personel-aftersales', 'administration.personel-aftersales', 'Level Personel After Sales', 'aftersales.atpm.level_personel', null, 3, 'level-personel.view'],
                ['vehicle.service-dashboard', 'vehicle-service', 'Dashboard', 'aftersales.atpm.vehicle_service_dashboard', null, 1, 'service-dashboard.view'],
                ['vehicle.service-history', 'vehicle-service', 'Service History', 'aftersales.atpm.vehicle_service_history', null, 2, 'service-history.view'],
                ['monitoring.sync.wrs-sales.inventory', 'monitoring.sync.wrs-sales', 'Sync Inventory', 'aftersales.atpm.sync_wrs.inventory', null, 1, 'sync-wrs.view'],
                ['monitoring.sync.wrs-sales.faktur', 'monitoring.sync.wrs-sales', 'Sync Faktur', 'aftersales.atpm.sync_wrs.faktur', null, 2, 'sync-wrs.view'],
            ],
            'roles' => [
                ['slug' => 'super-admin', 'name' => 'Super Admin', 'level' => 1, 'is_system' => true,
                 'description' => 'Akses penuh ke seluruh menu & fitur (bypass RBAC).',
                 'permissions' => '*',
                 'menus' => '*'],
                ['slug' => 'admin', 'name' => 'Admin', 'level' => 10, 'is_system' => false,
                 'description' => 'Administrator After Sales ATPM.',
                 'permissions' => '*',
                 'menus' => '*'],
                ['slug' => 'user', 'name' => 'User', 'level' => 50, 'is_system' => false,
                 'description' => 'User ATPM: melihat data kendaraan & report.',
                 'permissions' => ['report-retention-old.view', 'report-retention.view', 'service-dashboard.view', 'service-history.view'],
                 'menus' => ['home', 'reports', 'reports.retention', 'reports.retention-old', 'vehicle', 'vehicle-service', 'vehicle.service-dashboard', 'vehicle.service-history']],
            ],
        ],
        'dealer' => [
            'permissions' => [
                ['customer-data.view', 'Lihat Customer Data', 'Customer', 'Melihat data customer milik dealer sendiri.'],
                ['customer-data.export', 'Download Excel Customer Data', 'Customer', 'Download data customer dealer sendiri ke Excel (.xlsx).'],
                ['service-data.view', 'Lihat Data Service', 'Service', 'Melihat data service di dealer sendiri.'],
                ['service-data.export', 'Download Excel Data Service', 'Service', 'Download data service dealer sendiri ke Excel (.xlsx).'],
                ['personel.view', 'Lihat Dealer Personel', 'Personel', 'Melihat data personel after sales dealer sendiri.'],
                ['personel.create', 'Tambah Dealer Personel', 'Personel', 'Menambah personel after sales baru (status awal nonaktif).'],
                ['personel.edit', 'Ubah Dealer Personel', 'Personel', 'Mengubah identitas, level, tanggal masuk & alamat personel.'],
                ['personel.status', 'Ubah Status & Data Keluar Personel', 'Personel', 'Menonaktifkan personel, tanggal & alasan keluar, blacklist dealer (aktivasi hanya oleh ATPM).'],
                ['personel.export', 'Download Excel Dealer Personel', 'Personel', 'Download data personel after sales dealer sendiri ke Excel (.xlsx).'],
                ['service-data.upload', 'Upload Service', 'Service', 'Upload data service (Excel) ke tblcustomer & tblkpi dealer sendiri.'],
                ['report-retention.view', 'Lihat Retention Report', 'Reports', null],
            ],
            'menus' => [
                ['home', null, 'Home', 'aftersales.dealer.home', 'bi bi-house-fill', 1, null],
                ['customer', null, 'Customer Data', null, 'bi bi-people', 2, null],
                ['afsel.dealer.personel-after-sales', null, 'Personel After Sales', null, 'bi bi-person-badge', 2, null],
                ['service', null, 'Service', null, 'bi bi-tools', 2, null],
                ['reports', null, 'Reports', null, 'bi bi-bar-chart-fill', 3, null],
                ['customer.index', 'customer', 'Customer', 'aftersales.dealer.customer.customer-data', null, 1, 'customer-data.view'],
                ['service.upload', 'service', 'Upload Service', 'aftersales.dealer.service.service-upload', null, 1, 'service-data.upload'],
                ['service.index', 'service', 'Data Service', 'aftersales.dealer.service.service-data', null, 2, 'service-data.view'],
                ['afsel.dealer.dealer-personel-after-sales', 'afsel.dealer.personel-after-sales', 'Dealer Personel After Sales', 'aftersales.dealer.personel.dealer-personel', null, 1, 'personel.view'],
                ['reports.retention', 'reports', 'Retention Report', 'dealer.report.service-retention', null, 1, 'report-retention.view'],
            ],
            'roles' => [
                ['slug' => 'admin', 'name' => 'Dealer Admin', 'level' => 10, 'is_system' => false,
                 'description' => 'Administrator dealer.',
                 'permissions' => '*',
                 'menus' => '*'],
                ['slug' => 'user', 'name' => 'Dealer User', 'level' => 50, 'is_system' => false,
                 'description' => 'User dealer.',
                 'permissions' => '*',
                 'menus' => '*'],
            ],
        ],
    ];

    public function up(): void
    {
        foreach (self::SNAPSHOT as $type => $def) {
            DB::transaction(fn () => $this->syncType("ms_afsel_{$type}_", $def));
        }

        foreach (array_keys(self::SNAPSHOT) as $type) {
            $key = "afsel_rbac_version_{$type}";
            Cache::forever($key, (int) Cache::get($key, 0) + 1);
        }
    }

    /** Sengaja kosong: project ini tidak boleh menghapus data. */
    public function down(): void
    {
    }

    private function syncType(string $p, array $def): void
    {
        $now = now();

        // ---------- permissions ----------
        foreach ($def['permissions'] as [$slug, $name, $group, $description]) {
            $values = ['name' => $name, 'group_name' => $group] + ($description !== null ? ['description' => $description] : []);
            $this->upsert($p . 'permissions', DB::table($p . 'permissions')->where('slug', $slug)->first(), ['slug' => $slug] + $values, $values, $now);
        }
        $permIds = DB::table($p . 'permissions')->pluck('id', 'slug');

        // ---------- menus ----------
        foreach ($def['menus'] as [$name, $parent, $label, $route, $icon, $order, $permission]) {
            $values = [
                'parent_id'       => $parent !== null ? DB::table($p . 'menus')->where('name', $parent)->value('id') : null,
                'label'           => $label,
                'route_name'      => $route,
                'icon'            => $icon,
                'sort_order'      => $order,
                'permission_slug' => $permission,
            ];

            $row = DB::table($p . 'menus')->where('name', $name)->first()
                ?: ($route !== null ? DB::table($p . 'menus')->where('route_name', $route)->orderBy('id')->first() : null);

            $this->upsert($p . 'menus', $row, ['name' => $name] + $values + ['url' => null, 'is_active' => true], ['name' => $name] + $values, $now);
        }
        $menuIds = DB::table($p . 'menus')->pluck('id', 'name');

        // ---------- roles & mapping ----------
        $snapshotPerms = array_column($def['permissions'], 0);
        $snapshotMenus = array_column($def['menus'], 0);

        foreach ($def['roles'] as $role) {
            $roleId = DB::table($p . 'roles')->where('slug', $role['slug'])->value('id')
                ?: DB::table($p . 'roles')->where('name', $role['name'])->value('id')
                ?: DB::table($p . 'roles')->insertGetId([
                    'slug' => $role['slug'], 'name' => $role['name'], 'description' => $role['description'],
                    'level' => $role['level'], 'is_system' => $role['is_system'], 'is_active' => true,
                    'created_by' => self::BY, 'date_created' => $now,
                ]);

            foreach ($role['permissions'] === '*' ? $snapshotPerms : $role['permissions'] as $slug) {
                DB::table($p . 'role_permissions')->insertOrIgnore([
                    'role_id' => $roleId, 'permission_id' => $permIds[$slug], 'created_by' => self::BY, 'date_created' => $now,
                ]);
            }
            foreach ($role['menus'] === '*' ? $snapshotMenus : $role['menus'] as $name) {
                DB::table($p . 'menu_roles')->insertOrIgnore([
                    'role_id' => $roleId, 'menu_id' => $menuIds[$name], 'created_by' => self::BY, 'date_created' => $now,
                ]);
            }
        }
    }

    /** Insert jika $row null, selain itu update kolom yang berbeda saja. */
    private function upsert(string $table, ?object $row, array $insert, array $update, $now): void
    {
        if ($row === null) {
            DB::table($table)->insert($insert + ['created_by' => self::BY, 'date_created' => $now]);

            return;
        }

        $changed = array_filter($update, fn ($v, $k) => (string) $row->{$k} !== (string) $v || ($row->{$k} === null) !== ($v === null), ARRAY_FILTER_USE_BOTH);
        if ($changed) {
            DB::table($table)->where('id', $row->id)->update($changed + ['updated_by' => self::BY, 'date_updated' => $now]);
        }
    }
};

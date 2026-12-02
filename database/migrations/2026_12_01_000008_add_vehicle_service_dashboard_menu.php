<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Vehicle > Vehicle Service > Dashboard (aftersales.atpm.vehicle_service_dashboard):
 *   Vehicle
 *     └ Vehicle Service   (grup, bi bi-wrench)
 *         ├ Dashboard        (service-dashboard.view)
 *         └ Service History  (service-history.view, dipindah ke grup ini)
 *
 *  - Menu "Dashboard" yang sudah dibuat manual lewat Access Control (name 'dashboard' di bawah 'vehicle-service')
 *    dipakai & di-rename menjadi 'vehicle.service-dashboard'. Yang belum ada dibuat. is_active tidak diubah.
 *  - Permission service-dashboard.view + menu → role super-admin & admin, juga setiap role yang sudah punya
 *    service-history.view (mis. role "user").
 * Idempotent. Sama dengan definisi di AfselRbacSeeder.
 */
return new class extends Migration
{
    private const BY    = 'SYSTEM-MIGRATION';
    private const P     = 'ms_afsel_atpm_';
    private const ROUTE = 'aftersales.atpm.vehicle_service_dashboard';

    public function up(): void
    {
        $t = self::P . 'menus';

        DB::transaction(function () use ($t) {
            $now = now();

            $permId = DB::table(self::P . 'permissions')->where('slug', 'service-dashboard.view')->value('id')
                ?: DB::table(self::P . 'permissions')->insertGetId([
                    'slug' => 'service-dashboard.view', 'name' => 'Lihat Dashboard Vehicle Service', 'group_name' => 'Vehicle',
                    'description' => 'Melihat dashboard jumlah service per dealer (tblkpi) & detailnya.',
                    'created_by' => self::BY, 'date_created' => $now,
                ]);

            $upsert = function (?int $id, string $name, array $values) use ($t, $now): int {
                if ($id) {
                    DB::table($t)->where('id', $id)->update(['name' => $name] + $values + ['updated_by' => self::BY, 'date_updated' => $now]);

                    return $id;
                }

                return (int) DB::table($t)->insertGetId(['name' => $name] + $values + [
                    'url' => null, 'is_active' => true, 'created_by' => self::BY, 'date_created' => $now,
                ]);
            };

            $vehicleId = DB::table($t)->where('name', 'vehicle')->value('id');
            $vehicleId = $vehicleId ?: $upsert(null, 'vehicle', [
                'parent_id' => null, 'label' => 'Vehicle', 'route_name' => null, 'icon' => 'bi bi-car-front', 'sort_order' => 4,
                'permission_slug' => null,
            ]);

            $groupId = $upsert(DB::table($t)->where('name', 'vehicle-service')->value('id'), 'vehicle-service', [
                'parent_id' => $vehicleId, 'label' => 'Vehicle Service', 'route_name' => null, 'icon' => 'bi bi-wrench',
                'sort_order' => 1, 'permission_slug' => null,
            ]);

            $dashboardId = DB::table($t)->where('name', 'vehicle.service-dashboard')->value('id')
                ?: DB::table($t)->where('route_name', self::ROUTE)->orderBy('id')->value('id')
                ?: DB::table($t)->where('name', 'dashboard')->where('parent_id', $groupId)->orderBy('id')->value('id');
            $dashboardId = $upsert($dashboardId ? (int) $dashboardId : null, 'vehicle.service-dashboard', [
                'parent_id' => $groupId, 'label' => 'Dashboard', 'route_name' => self::ROUTE, 'icon' => null,
                'sort_order' => 1, 'permission_slug' => 'service-dashboard.view',
            ]);

            DB::table($t)->where('name', 'vehicle.service-history')->update([
                'parent_id' => $groupId, 'sort_order' => 2, 'updated_by' => self::BY, 'date_updated' => $now,
            ]);

            $historyPermId = DB::table(self::P . 'permissions')->where('slug', 'service-history.view')->value('id');
            $roleIds = DB::table(self::P . 'roles')->whereIn('slug', ['super-admin', 'admin'])->pluck('id')
                ->merge($historyPermId ? DB::table(self::P . 'role_permissions')->where('permission_id', $historyPermId)->pluck('role_id') : [])
                ->unique();

            foreach ($roleIds as $roleId) {
                DB::table(self::P . 'role_permissions')->insertOrIgnore([
                    'role_id' => $roleId, 'permission_id' => $permId, 'created_by' => self::BY, 'date_created' => $now,
                ]);
                foreach ([$vehicleId, $groupId, $dashboardId] as $menuId) {
                    DB::table(self::P . 'menu_roles')->insertOrIgnore([
                        'role_id' => $roleId, 'menu_id' => $menuId, 'created_by' => self::BY, 'date_created' => $now,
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

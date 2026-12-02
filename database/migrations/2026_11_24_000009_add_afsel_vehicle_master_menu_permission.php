<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Administration > Vehicle > Model / Type / Color (ATPM After Sales, daftar read only).
 *
 *  - ms_afsel_atpm_permissions : vehicle-model.view, vehicle-type.view, vehicle-color.view
 *  - ms_afsel_atpm_menus       : menu administration.model / .type / .color (sudah dibuat lewat Access Control)
 *                                dihubungkan ke route & permission; jika belum ada → dibuat di bawah
 *                                Administration > Vehicle (administration.vehicle).
 *  - Permission & menu (beserta induknya) diberikan ke role ATPM "admin". Super Admin otomatis bypass.
 * Database baru (menu Administration belum ada) → menu dibuat AfselRbacSeeder.
 */
return new class extends Migration
{
    private const BY = 'SYSTEM-MIGRATION';
    private const P  = 'ms_afsel_atpm_';

    /** [menu name, label, route, permission slug, permission name, sort] */
    private const ITEMS = [
        ['administration.model', 'Model', 'aftersales.atpm.vehicle_model', 'vehicle-model.view', 'Lihat Master Model (tblmodel)', 1],
        ['administration.type',  'Type',  'aftersales.atpm.vehicle_type',  'vehicle-type.view',  'Lihat Master Type (tbltype)',   2],
        ['administration.color', 'Color', 'aftersales.atpm.vehicle_color', 'vehicle-color.view', 'Lihat Master Color (tblcolor)', 3],
    ];

    public function up(): void
    {
        $now     = now();
        $roleIds = DB::table(self::P . 'roles')->where('slug', 'admin')->pluck('id');
        $grantMenus = [];

        foreach (self::ITEMS as [$menu, $label, $route, $slug, $permName, $sort]) {
            $permId = DB::table(self::P . 'permissions')->where('slug', $slug)->value('id')
                ?: DB::table(self::P . 'permissions')->insertGetId([
                    'slug' => $slug, 'name' => $permName, 'group_name' => 'Vehicle',
                    'created_by' => self::BY, 'date_created' => $now,
                ]);

            foreach ($roleIds as $roleId) {
                DB::table(self::P . 'role_permissions')->insertOrIgnore([
                    'role_id' => $roleId, 'permission_id' => $permId, 'created_by' => self::BY, 'date_created' => $now,
                ]);
            }

            $menuId = DB::table(self::P . 'menus')->where('name', $menu)->value('id');
            if ($menuId) {
                // Menu buatan admin: hanya isi route & permission (label, urutan, ikon tidak diubah)
                DB::table(self::P . 'menus')->where('id', $menuId)->update([
                    'route_name' => $route, 'url' => null, 'permission_slug' => $slug,
                    'updated_by' => self::BY, 'date_updated' => $now,
                ]);
            } elseif ($parentId = $this->vehicleGroupId($now)) {
                $menuId = DB::table(self::P . 'menus')->insertGetId([
                    'parent_id' => $parentId, 'name' => $menu, 'label' => $label, 'route_name' => $route,
                    'permission_slug' => $slug, 'sort_order' => $sort, 'is_active' => true,
                    'created_by' => self::BY, 'date_created' => $now,
                ]);
            }

            if ($menuId) {
                $grantMenus = array_merge($grantMenus, $this->withAncestors((int) $menuId));
            }
        }

        foreach ($roleIds as $roleId) {
            foreach (array_unique($grantMenus) as $menuId) {
                DB::table(self::P . 'menu_roles')->insertOrIgnore([
                    'role_id' => $roleId, 'menu_id' => $menuId, 'created_by' => self::BY, 'date_created' => $now,
                ]);
            }
        }

        $this->flushAfselRbacCache();
    }

    /** Menu tidak dihapus (dibuat admin lewat Access Control); hanya route & permission dilepas. */
    public function down(): void
    {
        $slugs = array_column(self::ITEMS, 3);

        DB::table(self::P . 'menus')->whereIn('name', array_column(self::ITEMS, 0))
            ->update(['route_name' => null, 'permission_slug' => null, 'updated_by' => self::BY, 'date_updated' => now()]);

        $permIds = DB::table(self::P . 'permissions')->whereIn('slug', $slugs)->pluck('id');
        DB::table(self::P . 'role_permissions')->whereIn('permission_id', $permIds)->delete();
        DB::table(self::P . 'permissions')->whereIn('id', $permIds)->delete();

        $this->flushAfselRbacCache();
    }

    /** Id grup Administration > Vehicle; dibuat jika belum ada. Null jika menu Administration belum ada. */
    private function vehicleGroupId($now): ?int
    {
        $id = DB::table(self::P . 'menus')->where('name', 'administration.vehicle')->value('id');
        if ($id) {
            return (int) $id;
        }

        $adminId = DB::table(self::P . 'menus')->where('name', 'administration')->value('id');
        if (!$adminId) {
            return null;
        }

        return (int) DB::table(self::P . 'menus')->insertGetId([
            'parent_id' => $adminId, 'name' => 'administration.vehicle', 'label' => 'Vehicle', 'icon' => 'bi bi-car-front',
            'sort_order' => 2, 'is_active' => true, 'created_by' => self::BY, 'date_created' => $now,
        ]);
    }

    /** Menu + seluruh induknya (agar sub menu tidak hilang dari sidebar role). */
    private function withAncestors(int $id): array
    {
        $ids = [];
        $guard = 0;
        while ($id && $guard++ < 20) {
            $ids[] = $id;
            $id = (int) DB::table(self::P . 'menus')->where('id', $id)->value('parent_id');
        }

        return $ids;
    }

    private function flushAfselRbacCache(): void
    {
        foreach (['atpm', 'dealer'] as $type) {
            $key = "afsel_rbac_version_{$type}";
            Cache::forever($key, (int) Cache::get($key, 0) + 1);
        }
    }
};

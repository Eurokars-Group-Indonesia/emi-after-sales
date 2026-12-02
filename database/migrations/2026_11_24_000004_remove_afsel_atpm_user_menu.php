<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Hapus menu After Sales ATPM "Administration > ATPM > User" (user dikelola di Access Control > User Access).
 *
 *  - ms_afsel_atpm_menus       : menu route aftersales.atpm.atpm_user + grup induknya (ATPM) jika jadi kosong
 *  - ms_afsel_atpm_menu_roles  : relasi menu tsb ke role
 *  - ms_afsel_atpm_menu_users  : override menu tsb per user
 *
 * Hanya menu. Permission atpm-user.* dihapus di 2026_11_24_000005 (halaman /aftersales/atpm/atpm-user juga sudah dihapus).
 * Hanya RBAC After Sales (ms_afsel_atpm_*); menu Sales tidak disentuh.
 * Idempotent: aman dijalankan di database yang datanya sudah tidak ada.
 */
return new class extends Migration
{
    private const P     = 'ms_afsel_atpm_';
    private const ROUTE = 'aftersales.atpm.atpm_user';

    public function up(): void
    {
        $p = self::P;

        DB::transaction(function () use ($p) {
            $menus     = DB::table($p . 'menus')->where('route_name', self::ROUTE)->get(['id', 'parent_id']);
            $parentIds = $menus->pluck('parent_id')->filter()->unique()->all();

            $this->deleteMenus($menus->pluck('id')->all());

            // Grup induk (ATPM) ikut dihapus jika sekarang tidak punya sub menu & bukan halaman
            $emptyParents = DB::table($p . 'menus')
                ->whereIn('id', $parentIds)
                ->whereNull('route_name')
                ->whereNull('url')
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from($p . 'menus as c')->whereColumn('c.parent_id', $p . 'menus.id'))
                ->pluck('id')
                ->all();
            $this->deleteMenus($emptyParents);
        });

        $this->flushAfselRbacCache();
    }

    public function down(): void
    {
        $p   = self::P;
        $by  = 'SYSTEM-MIGRATION';
        $now = now();

        $adminId = DB::table($p . 'menus')->where('name', 'administration')->value('id');
        if ($adminId && !DB::table($p . 'menus')->where('route_name', self::ROUTE)->exists()) {
            $atpmId = DB::table($p . 'menus')->where('name', 'administration.atpm')->value('id')
                ?? DB::table($p . 'menus')->insertGetId([
                    'parent_id' => $adminId, 'name' => 'administration.atpm', 'label' => 'ATPM', 'icon' => 'bi bi-people',
                    'sort_order' => 1, 'is_active' => true, 'created_by' => $by, 'date_created' => $now,
                ]);

            DB::table($p . 'menus')->insert([
                'parent_id' => $atpmId, 'name' => 'administration.atpm.user', 'label' => 'User', 'route_name' => self::ROUTE,
                'permission_slug' => 'atpm-user.view', 'sort_order' => 1, 'is_active' => true,
                'created_by' => $by, 'date_created' => $now,
            ]);
        }

        $this->flushAfselRbacCache();
    }

    private function deleteMenus(array $ids): void
    {
        if (!$ids) {
            return;
        }

        DB::table(self::P . 'menu_roles')->whereIn('menu_id', $ids)->delete();
        DB::table(self::P . 'menu_users')->whereIn('menu_id', $ids)->delete();
        DB::table(self::P . 'menus')->whereIn('id', $ids)->delete();
    }

    private function flushAfselRbacCache(): void
    {
        foreach (['atpm', 'dealer'] as $type) {
            $key = "afsel_rbac_version_{$type}";
            Cache::forever($key, (int) Cache::get($key, 0) + 1);
        }
    }
};

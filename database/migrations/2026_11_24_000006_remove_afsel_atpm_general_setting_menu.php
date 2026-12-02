<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Hapus menu grup After Sales ATPM "General Setting" (afsel.atpm.general-setting).
 * Sub menu-nya (Category Service > Cat Service Vehicle 1 & 2) TIDAK dihapus: dipindah ke Administration.
 *
 *  - ms_afsel_atpm_menus       : menu General Setting (sub menu dipindah ke Administration lebih dulu)
 *  - ms_afsel_atpm_menu_roles  : relasi menu tsb ke role
 *  - ms_afsel_atpm_menu_users  : override menu tsb per user
 *
 * Halaman, route, dan permission category-vehicle-* tidak berubah. Hanya RBAC After Sales (ms_afsel_atpm_*).
 * Idempotent: aman dijalankan di database yang datanya sudah tidak ada.
 */
return new class extends Migration
{
    private const P      = 'ms_afsel_atpm_';
    private const MENU   = 'afsel.atpm.general-setting';
    private const TARGET = 'administration';

    public function up(): void
    {
        $p = self::P;

        DB::transaction(function () use ($p) {
            $menuId = DB::table($p . 'menus')->where('name', self::MENU)->value('id');
            if (!$menuId) {
                return;
            }

            $targetId = DB::table($p . 'menus')->where('name', self::TARGET)->value('id');
            DB::table($p . 'menus')->where('parent_id', $menuId)->update([
                'parent_id' => $targetId, 'updated_by' => 'SYSTEM-MIGRATION', 'date_updated' => now(),
            ]);

            DB::table($p . 'menu_roles')->where('menu_id', $menuId)->delete();
            DB::table($p . 'menu_users')->where('menu_id', $menuId)->delete();
            DB::table($p . 'menus')->where('id', $menuId)->delete();
        });

        $this->flushAfselRbacCache();
    }

    /** Hanya membuat ulang grup General Setting (kosong); sub menu tetap di Administration. */
    public function down(): void
    {
        $p = self::P;

        if (!DB::table($p . 'menus')->where('name', self::MENU)->exists()) {
            DB::table($p . 'menus')->insert([
                'parent_id' => null, 'name' => self::MENU, 'label' => 'General Setting', 'icon' => 'bi bi-gear',
                'sort_order' => 3, 'is_active' => true, 'created_by' => 'SYSTEM-MIGRATION', 'date_created' => now(),
            ]);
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

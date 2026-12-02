<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Rapikan sort_order menu RBAC Sales yang bentrok (nilai sama di parent yang sama).
 * Sidebar diurutkan sort_order lalu label (RbacEngine::calculateMenuAccess), sehingga nilai kembar
 * membuat posisi menu ikut abjad, bukan susunan yang diinginkan. Contoh sebelumnya:
 *  - Sales : Access Control > "Access Configuration" (2) tampil sebelum "Role" (2)
 *
 * Posisi menu After Sales (ATPM & Dealer) TIDAK diatur di sini, tapi di migration
 * 2026_12_02_000001_sync_afsel_rbac_menu_permission_snapshot (snapshot posisi dari database local).
 * Hanya mengubah menu yang parent-nya masih sesuai (menu yang sudah dipindah admin lewat Access Control tidak disentuh).
 * Idempotent: aman di database baru (migrate:fresh) maupun database yang sudah berjalan.
 */
return new class extends Migration
{
    private const BY = 'SYSTEM-MIGRATION';

    /** tabel menu => [name, parent name (null = top level), sort_order] */
    private const ORDERS = [
        'ms_sales_atpm_menus' => [
            ['access-control.users',                'access-control',                     1],
            ['access-control.roles',                'access-control',                     2],
            ['access-control.permissions',          'access-control',                     3],
            ['access-control.menus',                'access-control',                     4],
            ['access-control.menu-access',          'access-control',                     5],
        ],
    ];

    public function up(): void
    {
        $now = now();

        DB::transaction(function () use ($now) {
            foreach (self::ORDERS as $table => $rows) {
                $ids = DB::table($table)->pluck('id', 'name');

                foreach ($rows as [$name, $parent, $order]) {
                    if (!isset($ids[$name]) || ($parent !== null && !isset($ids[$parent]))) {
                        continue;
                    }

                    DB::table($table)
                        ->where('id', $ids[$name])
                        ->where(fn ($q) => $parent === null ? $q->whereNull('parent_id') : $q->where('parent_id', $ids[$parent]))
                        ->where('sort_order', '!=', $order)
                        ->update(['sort_order' => $order, 'updated_by' => self::BY, 'date_updated' => $now]);
                }
            }
        });

        foreach (['sales_rbac_version_atpm', 'sales_rbac_version_dealer'] as $key) {
            Cache::forever($key, (int) Cache::get($key, 0) + 1);
        }
    }

    /** Perbaikan data posisi menu, tidak di-rollback. */
    public function down(): void
    {
    }
};

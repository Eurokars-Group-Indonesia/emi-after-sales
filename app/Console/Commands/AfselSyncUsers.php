<?php

namespace App\Console\Commands;

use App\Services\Afsel\AfselRbacService;
use App\Services\Afsel\AfselUserSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sync user After Sales dari database WRS (Postgres, schema master_aftersales)
 * ke tabel lokal ms_afsel_atpm_user / ms_afsel_dealer_user.
 * Logika sync ada di AfselUserSyncService (dipakai juga tombol Sync di Access Control > User Access).
 *
 * Contoh:
 *   php artisan afsel:sync-users atpm --default-role=user
 *   php artisan afsel:sync-users dealer --default-role=user
 *
 * Password user yang sudah ada tidak pernah ditimpa (hanya user baru yang mendapat password dari WRS).
 */
class AfselSyncUsers extends Command
{
    protected $signature = 'afsel:sync-users
        {type : atpm | dealer}
        {--default-role= : Slug role yang di-assign ke user yang belum punya role}';

    protected $description = 'Sync user After Sales (ATPM/Dealer) dari WRS ke tabel lokal ms_afsel_*_user';

    public function handle(AfselRbacService $rbac, AfselUserSyncService $sync): int
    {
        $type = $this->argument('type');
        if (!isset(AfselUserSyncService::SOURCES[$type])) {
            $this->error('Type harus atpm atau dealer.');
            return self::FAILURE;
        }

        $defaultRoleId = null;
        if ($slug = $this->option('default-role')) {
            $defaultRoleId = DB::table($rbac->table($type, 'roles'))->where('slug', $slug)->value('id');
            if (!$defaultRoleId) {
                $this->error("Role '{$slug}' tidak ditemukan di {$rbac->table($type, 'roles')}. Jalankan AfselRbacSeeder dulu.");
                return self::FAILURE;
            }
        }

        try {
            $r = $sync->sync($type, 'SYSTEM-SYNC', $defaultRoleId ? (int) $defaultRoleId : null);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        $this->info("Sync {$type} selesai: {$r['inserted']} baru, {$r['updated']} diperbarui, {$r['unchanged']} tidak berubah, {$r['assigned']} user diberi role default, {$r['skipped']} dilewati (tanpa username).");

        return self::SUCCESS;
    }
}

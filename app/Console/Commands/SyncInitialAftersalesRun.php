<?php

namespace App\Console\Commands;

use App\Services\SyncInitialAftersales\SyncInitialAftersalesRunner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sync Initial After Sales: WRS After Sales (PostgreSQL) → WRS Connect (MySQL). TRUNCATE + INSERT per tabel.
 *
 *   php artisan sync-initial-aftersales:run           # jalankan langsung (minta konfirmasi)
 *   php artisan sync-initial-aftersales:run --force   # jalankan langsung tanpa konfirmasi
 *   php artisan sync-initial-aftersales:run --queued  # eksekusi permintaan dari menu (dipanggil scheduler tiap menit)
 *   php artisan sync-initial-aftersales:run --unlock  # lepas lock jika proses mati di tengah jalan
 */
class SyncInitialAftersalesRun extends Command
{
    protected $signature = 'sync-initial-aftersales:run
                            {--queued : Jalankan permintaan dari menu yang menunggu di antrean}
                            {--force : Jalankan tanpa konfirmasi}
                            {--unlock : Lepas lock yang macet & tandai log RUNNING sebagai FAILED}';

    protected $description = 'Load awal data After Sales dari WRS After Sales ke WRS Connect (TRUNCATE + INSERT)';

    public function handle(SyncInitialAftersalesRunner $runner): int
    {
        @set_time_limit(0);
        DB::connection()->disableQueryLog();

        $echo = fn (string $line) => $this->line($line);

        if ($this->option('unlock')) {
            $runner->forceUnlock();
            $this->info('Lock Sync Initial After Sales dilepas.');

            return self::SUCCESS;
        }

        if ($this->option('queued')) {
            $n = $runner->processQueue($echo);
            if ($n > 0) {
                $this->info("{$n} antrean Sync Initial After Sales diproses.");
            }

            return self::SUCCESS;
        }

        $tables = implode(', ', $runner->targets());
        if (!$this->option('force') && !$this->confirm("TRUNCATE lalu insert ulang tabel WRS Connect: {$tables}. Lanjutkan?")) {
            return self::FAILURE;
        }

        $logId = $runner->run('console', get_current_user() ?: 'console', null, $echo);
        if ($logId === null) {
            $this->warn('Tidak dijalankan: sync lain masih berjalan.');

            return self::FAILURE;
        }

        $log = DB::table(SyncInitialAftersalesRunner::LOG)->where('id', $logId)->first();
        $this->info("Sync Initial After Sales selesai: {$log->status} (log #{$logId}). {$log->message}");

        return $log->status === SyncInitialAftersalesRunner::SUCCESS ? self::SUCCESS : self::FAILURE;
    }
}

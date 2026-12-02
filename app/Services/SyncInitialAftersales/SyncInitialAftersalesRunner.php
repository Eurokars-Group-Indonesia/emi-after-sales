<?php

namespace App\Services\SyncInitialAftersales;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Database\LostConnectionDetector;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Sync Initial After Sales: WRS After Sales (PostgreSQL) → WRS Connect (MySQL), TRUNCATE + INSERT per tabel.
 * Definisi tabel di config/sync_initial_aftersales.php.
 *
 *  - Permintaan dari menu disimpan sebagai log QUEUED, lalu dieksekusi scheduler
 *    (sync-initial-aftersales:run --queued tiap menit). Web request tidak pernah menjalankan truncate langsung.
 *  - Hanya satu proses pada satu waktu (Cache lock "sync-initial-aftersales"). Lock Sync WRS Sales & Sync MSI ikut
 *    dipegang (config block_locks); selama salah satunya masih berjalan, antrean tetap QUEUED.
 *  - Pre-check (koneksi, tabel & kolom sumber / target) dijalankan sebelum ada tabel yang di-truncate.
 *  - Step gagal fatal → step berikutnya SKIPPED (tidak di-truncate). Baris gagal insert dicatat (jumlah + contoh error).
 *  - Log RUNNING yang tertinggal (proses mati) otomatis ditandai FAILED & lock dilepas setelah stale_minutes.
 */
class SyncInitialAftersalesRunner
{
    public const LOG    = 'tr_sync_initial_afsel_log';
    public const DETAIL = 'tr_sync_initial_afsel_log_detail';

    public const QUEUED  = 'QUEUED';
    public const PENDING = 'PENDING';
    public const RUNNING = 'RUNNING';
    public const SUCCESS = 'SUCCESS';
    public const PARTIAL = 'PARTIAL';
    public const FAILED  = 'FAILED';
    public const SKIPPED = 'SKIPPED';

    private const LOCK = 'sync-initial-aftersales';

    /** Batas placeholder per statement INSERT (MySQL maks 65.535). */
    private const MAX_PLACEHOLDERS = 60000;

    /** @var array<string, Lock> lock yang sedang dipegang proses ini */
    private array $held = [];

    public function steps(): array
    {
        return (array) config('sync_initial_aftersales.steps', []);
    }

    public function connectionName(): string
    {
        return (string) config('sync_initial_aftersales.connection', 'db_wrs_aftersales');
    }

    public function targets(): array
    {
        return array_values(array_map(fn ($s) => $s['target'], $this->steps()));
    }

    /** Teks filter sumber untuk ditampilkan, mis. "tanggal_faktur >= 2017-01-01 00:00:00"; null = semua baris. */
    public function filterLabel(array $step): ?string
    {
        $parts = array_map(fn ($w) => "{$w[0]} {$w[1]} {$w[2]}", (array) ($step['where'] ?? []));

        return $parts ? implode(' AND ', $parts) : null;
    }

    /** Query SELECT ke tabel sumber (hanya baca) beserta filter 'where' dari config. */
    private function sourceQuery(string $source, array $step): \Illuminate\Database\Query\Builder
    {
        $query = DB::connection($source)->table($step['source']);
        foreach ((array) ($step['where'] ?? []) as [$column, $operator, $value]) {
            $query->where($column, $operator, $value);
        }

        return $query;
    }

    /** Antrekan eksekusi dari menu. */
    public function requestManual(string $by): int
    {
        return DB::transaction(function () use ($by) {
            $pending = DB::table(self::LOG)->whereIn('status', [self::QUEUED, self::RUNNING])->lockForUpdate()->first();
            if ($pending) {
                throw new RuntimeException($pending->status === self::RUNNING
                    ? 'Sync Initial After Sales sedang berjalan. Tunggu sampai selesai.'
                    : 'Sync Initial After Sales sudah ada di antrean dan akan dijalankan scheduler dalam ±1 menit.');
            }

            return $this->insertLog('manual', $by, self::QUEUED, ['queued_at' => now()]);
        });
    }

    /** Jalankan permintaan yang masih QUEUED (dipanggil scheduler tiap menit). */
    public function processQueue(?callable $output = null): int
    {
        $this->recoverStale();
        $count = 0;

        foreach (DB::table(self::LOG)->where('status', self::QUEUED)->orderBy('id')->get() as $log) {
            $output && $output("Menjalankan antrean #{$log->id}");
            if ($this->run('manual', $log->triggered_by, $log->id, $output) !== null) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @return int|null id log; null jika belum bisa jalan karena sync lain masih berjalan (antrean tetap QUEUED)
     */
    public function run(string $trigger = 'console', ?string $by = null, ?int $logId = null, ?callable $output = null): ?int
    {
        $owner   = Str::random(32);
        $blocker = $this->acquireLocks($owner);

        if ($blocker !== null) {
            $msg = "Menunggu {$blocker} selesai sebelum Sync Initial dijalankan.";
            if ($logId) {
                DB::table(self::LOG)->where('id', $logId)->update(['message' => $msg, 'date_updated' => now()]);
            }
            $output && $output($msg);

            return null;
        }

        $source = $this->connectionName();

        try {
            $this->markStaleRuns();

            $start = [
                'status'          => self::RUNNING,
                'started_at'      => now(),
                'finished_at'     => null,
                'connection_name' => $source,
                'lock_owner'      => $owner,
                'total_steps'     => count($this->steps()),
                'host'            => gethostname() ?: null,
                'message'         => 'Pre-check koneksi & tabel ...',
                'date_updated'    => now(),
            ];
            if ($logId) {
                DB::table(self::LOG)->where('id', $logId)->update($start);
            } else {
                $logId = $this->insertLog($trigger, $by, self::RUNNING, $start);
            }

            $detailIds = $this->createDetails($logId);

            // ---------- Pre-check: belum ada tabel yang disentuh ----------
            $output && $output('Pre-check koneksi & tabel ...');
            try {
                $plan = $this->precheck($source, $detailIds);
            } catch (Throwable $e) {
                $msg = 'Pre-check gagal, tidak ada tabel yang di-truncate: ' . Str::limit($e->getMessage(), 1000);
                DB::table(self::DETAIL)->where('log_id', $logId)->update([
                    'status' => self::SKIPPED, 'message' => 'Tidak dijalankan (pre-check gagal).', 'date_updated' => now(),
                ]);
                $this->finishLog($logId, self::FAILED, $msg);
                Log::error('[sync-initial-aftersales] ' . $msg);

                return $logId;
            }

            DB::table(self::LOG)->where('id', $logId)->update([
                'total_source' => array_sum(array_column($plan, 'source_count')), 'message' => null, 'date_updated' => now(),
            ]);

            // ---------- Eksekusi per step ----------
            $totals  = ['read' => 0, 'inserted' => 0, 'failed' => 0];
            $aborted = null;
            $partial = [];

            foreach ($this->steps() as $code => $step) {
                $detailId = $detailIds[$code];

                if ($aborted !== null) {
                    DB::table(self::DETAIL)->where('id', $detailId)->update([
                        'status' => self::SKIPPED, 'message' => 'Tidak dijalankan (step sebelumnya gagal); tabel tidak di-truncate.',
                        'date_updated' => now(),
                    ]);
                    continue;
                }

                $output && $output("[{$code}] {$step['source']} → {$step['target']} (" . number_format($plan[$code]['source_count']) . ' baris)');

                try {
                    $stats = $this->runStep($logId, $detailId, $source, $step, $plan[$code]['meta'], $totals, $output);
                    if ($stats['failed'] > 0) {
                        $partial[] = "{$step['target']} ({$stats['failed']} baris gagal)";
                    }
                } catch (Throwable $e) {
                    $aborted = "Step {$step['target']} gagal: " . Str::limit($e->getMessage(), 800);
                    $this->finishDetail($detailId, self::FAILED, $aborted);
                    Log::error('[sync-initial-aftersales] ' . $aborted, ['exception' => $e]);
                    $output && $output('  ! ' . $aborted);
                }
            }

            $status = match (true) {
                $aborted !== null => self::FAILED,
                $partial !== []   => self::PARTIAL,
                default           => self::SUCCESS,
            };
            $msg = match ($status) {
                self::FAILED  => $aborted . ' Step berikutnya tidak dijalankan.',
                self::PARTIAL => 'Selesai, ada baris yang gagal di-insert: ' . implode(', ', $partial) . '. Lihat detail.',
                default       => 'Selesai tanpa error. ' . number_format($totals['inserted']) . ' baris di-insert ke ' . count($this->steps()) . ' tabel.',
            };

            $this->finishLog($logId, $status, $msg, $totals);
            $output && $output("Selesai: {$status}. {$msg}");

            return $logId;
        } catch (Throwable $e) {
            if ($logId) {
                $this->finishLog($logId, self::FAILED, Str::limit($e->getMessage(), 1000));
            }
            Log::error('[sync-initial-aftersales] ' . $e->getMessage(), ['exception' => $e]);

            return $logId;
        } finally {
            DB::purge($source);
            $this->releaseLocks();
        }
    }

    /**
     * Cek koneksi, tabel & kolom sumber / target. Tidak mengubah data apa pun.
     *
     * @return array<string, array{source_count: int, meta: array}>
     */
    private function precheck(string $source, array $detailIds): array
    {
        $this->assertSafeTarget($source);
        DB::purge($source);
        DB::connection($source)->select('select 1');

        $plan = [];
        foreach ($this->steps() as $code => $step) {
            $src = DB::connection($source);

            // Memastikan tabel & semua kolom sumber ada (dan filter valid)
            $this->sourceQuery($source, $step)->select($step['columns'])->limit(1)->get();
            $count = (int) $this->sourceQuery($source, $step)->count();

            if (!Schema::hasTable($step['target'])) {
                throw new RuntimeException("Tabel target {$step['target']} tidak ada di WRS Connect.");
            }
            $meta    = $this->columnMeta($step['target']);
            $missing = array_diff($step['columns'], array_keys($meta));
            if ($missing) {
                throw new RuntimeException("Kolom tidak ada di {$step['target']}: " . implode(', ', $missing));
            }

            DB::table(self::DETAIL)->where('id', $detailIds[$code])->update([
                'source_count'  => $count,
                'target_before' => DB::table($step['target'])->count(),
                'date_updated'  => now(),
            ]);

            $plan[$code] = ['source_count' => $count, 'meta' => array_intersect_key($meta, array_flip($step['columns']))];
        }

        return $plan;
    }

    /**
     * PENGAMAN: database WRS After Sales (PostgreSQL) adalah production nasional dealer → DILARANG truncate / tulis.
     * Koneksi sumber hanya dipakai untuk SELECT. Semua TRUNCATE / INSERT memakai koneksi default aplikasi, dan koneksi
     * itu wajib MySQL/MariaDB, bukan koneksi sumber, dan bukan host+database yang sama dengan sumber.
     */
    private function assertSafeTarget(string $source): void
    {
        $target = DB::connection();
        $srcCfg = (array) config("database.connections.{$source}", []);
        $tgtCfg = $target->getConfig();

        $blocked = match (true) {
            !in_array($target->getDriverName(), ['mysql', 'mariadb'], true) => "driver target {$target->getDriverName()} (harus MySQL)",
            $target->getName() === $source                                => "koneksi target sama dengan sumber ({$source})",
            ($srcCfg['driver'] ?? null) === $target->getDriverName()
                && ($srcCfg['host'] ?? null) === ($tgtCfg['host'] ?? null)
                && ($srcCfg['database'] ?? null) === ($tgtCfg['database'] ?? null) => 'host & database target sama dengan sumber',
            default => null,
        };

        if ($blocked !== null) {
            throw new RuntimeException("DIBLOKIR: truncate / insert hanya boleh ke WRS Connect (MySQL). Penyebab: {$blocked}.");
        }
    }

    /** @return array{read: int, inserted: int, failed: int} */
    private function runStep(int $logId, int $detailId, string $source, array $step, array $meta, array &$totals,
        ?callable $output): array
    {
        $readChunk   = max(100, (int) config('sync_initial_aftersales.read_chunk', 2000));
        $insertChunk = max(1, min((int) config('sync_initial_aftersales.insert_chunk', 500),
            intdiv(self::MAX_PLACEHOLDERS, max(1, count($step['columns'])))));
        $maxSamples  = (int) config('sync_initial_aftersales.max_error_samples', 20);

        $stats   = ['read' => 0, 'inserted' => 0, 'failed' => 0];
        $samples = [];
        $key     = $step['key'];

        DB::table(self::DETAIL)->where('id', $detailId)->update([
            'status' => self::RUNNING, 'started_at' => now(), 'date_updated' => now(),
        ]);
        DB::table(self::LOG)->where('id', $logId)->update(['current_step' => $step['target'], 'date_updated' => now()]);

        // ---------- TRUNCATE (hanya di WRS Connect / MySQL, dicek ulang tepat sebelum eksekusi) ----------
        $this->assertSafeTarget($source);
        DB::table($step['target'])->truncate();
        DB::table(self::DETAIL)->where('id', $detailId)->update(['truncated_at' => now(), 'date_updated' => now()]);
        $output && $output("  truncate {$step['target']} OK");

        // ---------- INSERT (keyset pagination pada kolom key) ----------
        $last = null;
        do {
            $query = $this->sourceQuery($source, $step)->select($step['columns'])->orderBy($key)->limit($readChunk);
            if ($last !== null) {
                $query->where($key, '>', $last);
            }
            $rows = $query->get();
            if ($rows->isEmpty()) {
                break;
            }

            $last = $rows->last()->{$key};
            $stats['read'] += $rows->count();

            $batch = [];
            foreach ($rows as $row) {
                $batch[] = $this->normalizeRow((array) $row, $meta);
            }
            foreach (array_chunk($batch, $insertChunk) as $chunk) {
                $this->insertChunk($step['target'], $key, $chunk, $stats, $samples, $maxSamples);
            }

            $this->heartbeat($logId, $detailId, $stats, $totals, $samples);
            $output && $output('  ... ' . number_format($stats['read']) . ' baris');
        } while ($rows->count() === $readChunk);

        $totals['read']     += $stats['read'];
        $totals['inserted'] += $stats['inserted'];
        $totals['failed']   += $stats['failed'];

        $after = DB::table($step['target'])->count();
        DB::table(self::DETAIL)->where('id', $detailId)->update([
            'total_read'     => $stats['read'],
            'total_inserted' => $stats['inserted'],
            'total_failed'   => $stats['failed'],
            'target_after'   => $after,
            'error_samples'  => $samples ? json_encode($samples, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null,
        ]);

        $this->finishDetail($detailId, $stats['failed'] > 0 ? self::PARTIAL : self::SUCCESS, sprintf(
            'Dibaca %s, insert %s, gagal %s. Jumlah baris %s sekarang %s.',
            number_format($stats['read']), number_format($stats['inserted']), number_format($stats['failed']),
            $step['target'], number_format($after)
        ));
        $output && $output(sprintf('  read=%d insert=%d fail=%d target=%d', $stats['read'], $stats['inserted'], $stats['failed'], $after));

        return $stats;
    }

    /** Insert satu blok; jika gagal, ulang per baris supaya hanya baris bermasalah yang dicatat gagal. */
    private function insertChunk(string $target, string $key, array $chunk, array &$stats, array &$samples, int $maxSamples): void
    {
        try {
            DB::table($target)->insert($chunk);
            $stats['inserted'] += count($chunk);

            return;
        } catch (QueryException $e) {
            if ($this->isLostConnection($e)) {
                throw $e;
            }
        }

        foreach ($chunk as $row) {
            try {
                DB::table($target)->insert($row);
                $stats['inserted']++;
            } catch (QueryException $e) {
                if ($this->isLostConnection($e)) {
                    throw $e;
                }
                $stats['failed']++;
                if (count($samples) < $maxSamples) {
                    $samples[] = [
                        'key'   => (string) ($row[$key] ?? ''),
                        'error' => Str::limit($e->getPrevious()?->getMessage() ?? $e->getMessage(), 400),
                    ];
                }
            }
        }
    }

    /**
     * Sesuaikan nilai PostgreSQL dengan tipe kolom MySQL (strict mode):
     *  - boolean → 1 / 0
     *  - NULL ke kolom NOT NULL → default kolom, atau 0 (numerik) / '' (teks)
     *  - numeric berdesimal ke kolom integer → dibulatkan
     *  - teks non UTF-8 (database sumber SQL_ASCII) → dikonversi dari Windows-1252
     */
    private function normalizeRow(array $row, array $meta): array
    {
        foreach ($row as $col => $v) {
            $m = $meta[$col];

            if (is_bool($v)) {
                $v = $v ? 1 : 0;
            } elseif ($v === null) {
                if (!$m['nullable']) {
                    $v = $m['default'] ?? ($m['numeric'] ? 0 : ($m['string'] ? '' : null));
                }
            } elseif (is_string($v)) {
                if ($m['integer'] && is_numeric($v) && !preg_match('/^-?\d+$/', $v)) {
                    $v = preg_match('/^(-?\d+)\.0*$/', $v, $mm) ? $mm[1] : (string) (int) round((float) $v);
                } elseif (!mb_check_encoding($v, 'UTF-8')) {
                    $v = mb_convert_encoding($v, 'UTF-8', 'Windows-1252');
                }
            } elseif (is_float($v) && $m['integer']) {
                $v = (int) round($v);
            }

            $row[$col] = $v;
        }

        return $row;
    }

    /** @return array<string, array{nullable: bool, default: mixed, numeric: bool, integer: bool, string: bool}> */
    private function columnMeta(string $table): array
    {
        $rows = DB::select(
            'select column_name as c, data_type as t, is_nullable as n, column_default as d
               from information_schema.columns where table_schema = database() and table_name = ?',
            [$table]
        );

        $meta = [];
        foreach ($rows as $r) {
            $type    = strtolower((string) $r->t);
            $integer = in_array($type, ['tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint'], true);
            $numeric = $integer || in_array($type, ['decimal', 'numeric', 'float', 'double', 'real'], true);
            $string  = in_array($type, ['char', 'varchar', 'text', 'tinytext', 'mediumtext', 'longtext'], true);
            $default = $r->d;
            if (is_string($default) && preg_match("/^'(.*)'$/s", $default, $mm)) {
                $default = $mm[1];
            }
            if (is_string($default) && strtoupper($default) === 'NULL') {
                $default = null;
            }

            $meta[$r->c] = [
                'nullable' => strtoupper((string) $r->n) === 'YES',
                'default'  => $default,
                'numeric'  => $numeric,
                'integer'  => $integer,
                'string'   => $string,
            ];
        }

        return $meta;
    }

    /** @return array<string, int> [step code => detail id] */
    private function createDetails(int $logId): array
    {
        $ids = [];
        $no  = 0;
        foreach ($this->steps() as $code => $step) {
            $ids[$code] = DB::table(self::DETAIL)->insertGetId([
                'log_id'       => $logId,
                'step_no'      => ++$no,
                'step'         => $code,
                'label'        => $step['label'] ?? $code,
                'source_table' => $step['source'],
                'target_table' => $step['target'],
                'status'       => self::PENDING,
                'date_created' => now(),
            ]);
        }

        return $ids;
    }

    private function heartbeat(int $logId, int $detailId, array $stats, array $totals, array $samples): void
    {
        DB::table(self::DETAIL)->where('id', $detailId)->update([
            'total_read' => $stats['read'], 'total_inserted' => $stats['inserted'], 'total_failed' => $stats['failed'],
            'date_updated' => now(),
        ]);
        DB::table(self::LOG)->where('id', $logId)->update([
            'total_read'     => $totals['read'] + $stats['read'],
            'total_inserted' => $totals['inserted'] + $stats['inserted'],
            'total_failed'   => $totals['failed'] + $stats['failed'],
            'date_updated'   => now(),
        ]);
    }

    private function finishDetail(int $detailId, string $status, ?string $message): void
    {
        $row = DB::table(self::DETAIL)->where('id', $detailId)->first(['started_at']);
        $now = now();

        DB::table(self::DETAIL)->where('id', $detailId)->update([
            'status'       => $status,
            'finished_at'  => $now,
            'duration_sec' => $row && $row->started_at ? (int) abs($now->diffInSeconds(Carbon::parse($row->started_at))) : null,
            'message'      => $message,
            'date_updated' => $now,
        ]);
    }

    private function insertLog(string $trigger, ?string $by, string $status, array $extra = []): int
    {
        return DB::table(self::LOG)->insertGetId($extra + [
            'trigger_type'    => $trigger,
            'triggered_by'    => $by,
            'connection_name' => $this->connectionName(),
            'status'          => $status,
            'total_steps'     => count($this->steps()),
            'host'            => gethostname() ?: null,
            'date_created'    => now(),
        ]);
    }

    private function finishLog(int $logId, string $status, ?string $message, array $totals = []): void
    {
        $log = DB::table(self::LOG)->where('id', $logId)->first(['started_at', 'total_read', 'total_inserted', 'total_failed']);
        $now = now();

        DB::table(self::LOG)->where('id', $logId)->update([
            'status'         => $status,
            'finished_at'    => $now,
            'duration_sec'   => $log && $log->started_at ? (int) abs($now->diffInSeconds(Carbon::parse($log->started_at))) : null,
            'message'        => $message,
            'current_step'   => null,
            'total_read'     => $totals['read'] ?? $log->total_read ?? 0,
            'total_inserted' => $totals['inserted'] ?? $log->total_inserted ?? 0,
            'total_failed'   => $totals['failed'] ?? $log->total_failed ?? 0,
            'date_updated'   => $now,
        ]);
    }

    // =====================================================================
    // Lock
    // =====================================================================

    /** @return string|null nama proses yang menghalangi; null = semua lock didapat */
    private function acquireLocks(string $owner): ?string
    {
        $ttl  = (int) config('sync_initial_aftersales.lock_seconds', 28800);
        $main = Cache::lock(self::LOCK, $ttl, $owner);

        if (!$main->get() && !$this->releaseStaleLock($main)) {
            return 'Sync Initial After Sales lain';
        }
        $this->held = [self::LOCK => $main];

        foreach ((array) config('sync_initial_aftersales.block_locks', []) as $name) {
            $lock = Cache::lock($name, $ttl, $owner);
            if (!$lock->get()) {
                $this->releaseLocks();

                return $this->lockLabel($name);
            }
            $this->held[$name] = $lock;
        }

        return null;
    }

    private function releaseLocks(): void
    {
        foreach (array_reverse($this->held) as $lock) {
            $lock->release();
        }
        $this->held = [];
    }

    private function lockLabel(string $name): string
    {
        return match (true) {
            str_starts_with($name, 'sync-wrs:') => 'Sync WRS Sales (' . Str::after($name, 'sync-wrs:') . ')',
            $name === 'sync-msi'                => 'Sync MSI',
            default                             => $name,
        };
    }

    /** Lock utama masih dipegang: proses lama masih hidup? (heartbeat date_updated per blok). */
    private function releaseStaleLock(Lock $lock): bool
    {
        if (!$this->recoverStale()) {
            return false;
        }

        return $lock->get();
    }

    /** RUNNING tanpa progres > stale_minutes dianggap mati → log FAILED & lock dilepas. */
    public function recoverStale(): bool
    {
        $running = DB::table(self::LOG)->where('status', self::RUNNING)->orderByDesc('id')->first();
        if (!$running) {
            return false;
        }

        $heartbeat = Carbon::parse($running->date_updated ?? $running->started_at ?? $running->date_created);
        if ($heartbeat->gt(now()->subMinutes((int) config('sync_initial_aftersales.stale_minutes', 30)))) {
            return false;
        }

        Log::warning("[sync-initial-aftersales] lock dilepas paksa: log #{$running->id} tidak ada progres sejak {$heartbeat}.");
        $this->forceUnlock();

        return true;
    }

    /** Lepas lock (termasuk lock Sync WRS / MSI milik proses ini) & tandai log RUNNING sebagai FAILED. */
    public function forceUnlock(): void
    {
        foreach (DB::table(self::LOG)->where('status', self::RUNNING)->whereNotNull('lock_owner')->pluck('lock_owner') as $owner) {
            foreach ((array) config('sync_initial_aftersales.block_locks', []) as $name) {
                Cache::restoreLock($name, $owner)->release(); // hanya terlepas jika masih milik proses tsb
            }
        }
        Cache::lock(self::LOCK)->forceRelease();
        $this->markStaleRuns();
    }

    /** Lock utama sudah kita pegang → log RUNNING lain pasti sisa proses yang mati. */
    private function markStaleRuns(): void
    {
        $stale = DB::table(self::LOG)->where('status', self::RUNNING)->pluck('id');
        if ($stale->isEmpty()) {
            return;
        }

        DB::table(self::DETAIL)->whereIn('log_id', $stale)->whereIn('status', [self::PENDING, self::RUNNING])->update([
            'status' => self::FAILED, 'message' => 'Proses terhenti sebelum selesai.', 'date_updated' => now(),
        ]);
        DB::table(self::LOG)->whereIn('id', $stale)->update([
            'status' => self::FAILED, 'finished_at' => now(), 'current_step' => null,
            'message' => 'Proses terhenti sebelum selesai (container restart / proses dimatikan). Tabel yang sedang di-load bisa belum lengkap, jalankan ulang.',
            'date_updated' => now(),
        ]);
    }

    private function isLostConnection(Throwable $e): bool
    {
        for ($ex = $e; $ex; $ex = $ex->getPrevious()) {
            if ((new LostConnectionDetector)->causedByLostConnection($ex)) {
                return true;
            }
            if ($ex instanceof \PDOException && str_starts_with((string) $ex->getCode(), '08')) {
                return true;
            }
        }

        return false;
    }
}

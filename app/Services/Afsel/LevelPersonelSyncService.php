<?php

namespace App\Services\Afsel;

use App\Services\Afsel\Concerns\WrsAftersalesConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sync Level Personel After Sales dari WRS After Sales
 *   master_aftersales.tbllevel_personil_aftersales (db_wrs_aftersales)
 * → afsel_dealer_level_personel (lokal).
 *
 * Aturan (tanpa truncate / hapus data):
 *  - Koneksi ke WRS dicek dulu; jika gagal / terputus → AfselSyncConnectionException (pesan singkat).
 *  - Level baru → insert. Level lama → update hanya jika nama / status / jenis berubah.
 *  - Level yang dibuat manual di WRS Connect / tidak ada lagi di WRS tidak dihapus atau diubah.
 *  - Nama yang sudah dipakai level lain (kode berbeda) dilewati agar nama tetap unik.
 */
class LevelPersonelSyncService
{
    use WrsAftersalesConnection;

    public const SOURCE = 'master_aftersales.tbllevel_personil_aftersales';
    public const TARGET = 'afsel_dealer_level_personel';
    private const LAST_SYNC_CACHE_KEY = 'afsel_level_personel_last_sync';

    /** Jumlah level di WRS (sekaligus memastikan tabel sumber bisa dibaca). */
    public function sourceCount(): int
    {
        try {
            $this->checkConnection();

            return DB::connection(self::WRS_CONNECTION)->table(self::SOURCE)->count();
        } catch (Throwable $e) {
            $this->rethrowAsConnectionError($e);
        }
    }

    /**
     * @return array{inserted: int, updated: int, unchanged: int, skipped: array<int, string>, total: int, synced_by: string, synced_at: string}
     * @throws AfselSyncConnectionException koneksi ke WRS gagal / terputus
     * @throws \RuntimeException            sync lain sedang berjalan
     */
    public function sync(string $by): array
    {
        $lock = Cache::lock('afsel_level_personel_sync', 300);
        if (!$lock->get()) {
            throw new \RuntimeException('Sync level personel sedang berjalan. Coba lagi beberapa saat lagi.');
        }

        try {
            $this->checkConnection();

            $rows = DB::connection(self::WRS_CONNECTION)->table(self::SOURCE)
                ->select(['kd_level_personil_aftersales as id', 'nm_level_personil_aftersales as name', 'is_active', 'jenis'])
                ->orderBy('kd_level_personil_aftersales')
                ->get();

            $result = DB::transaction(fn () => $this->apply($rows));
        } catch (Throwable $e) {
            $this->rethrowAsConnectionError($e);
        } finally {
            $lock->release();
        }

        $result += ['total' => $rows->count(), 'synced_by' => $by, 'synced_at' => now()->toDateTimeString()];
        Cache::forever(self::LAST_SYNC_CACHE_KEY, $result);

        return $result;
    }

    public function lastSync(): ?array
    {
        return Cache::get(self::LAST_SYNC_CACHE_KEY);
    }

    private function apply($rows): array
    {
        $count    = ['inserted' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => []];
        $existing = DB::table(self::TARGET)->get()->keyBy('dealer_level_personel_id');
        // nama (lowercase) → kode, untuk menjaga nama tetap unik
        $names    = $existing->mapWithKeys(fn ($r) => [mb_strtolower($r->dealer_level_personel) => $r->dealer_level_personel_id])->all();

        foreach ($rows as $row) {
            $id   = trim((string) $row->id);
            $name = $this->text($row->name);
            if ($id === '' || $name === '') {
                $count['skipped'][] = ($id ?: '-') . ' (kode / nama kosong)';
                continue;
            }

            $data = [
                'dealer_level_personel' => $name,
                'is_active'             => (bool) $row->is_active,
                'jenis'                 => $this->text($row->jenis) ?: null,
            ];

            $owner = $names[mb_strtolower($name)] ?? null;
            if ($owner !== null && $owner !== $id) {
                $count['skipped'][] = "{$name} (nama sudah dipakai kode {$owner})";
                continue;
            }

            $current = $existing->get($id);
            if (!$current) {
                DB::table(self::TARGET)->insert(['dealer_level_personel_id' => $id] + $data);
                $count['inserted']++;
            } else {
                $changes = array_filter($data, fn ($v, $col) => $this->same($v, $current->$col) === false, ARRAY_FILTER_USE_BOTH);
                if ($changes) {
                    DB::table(self::TARGET)->where('dealer_level_personel_id', $id)->update($changes);
                    $count['updated']++;
                    unset($names[mb_strtolower($current->dealer_level_personel)]);
                } else {
                    $count['unchanged']++;
                }
            }

            $names[mb_strtolower($name)] = $id;
        }

        return $count;
    }

    private function same(mixed $a, mixed $b): bool
    {
        if (is_bool($a)) {
            return $a === (bool) $b;
        }

        return (string) ($a ?? '') === (string) ($b ?? '');
    }

    /** UTF-8 valid + trim (termasuk non-breaking space). */
    private function text(mixed $value): string
    {
        $value = (string) ($value ?? '');
        if (!mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
        }

        return (string) preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $value);
    }
}

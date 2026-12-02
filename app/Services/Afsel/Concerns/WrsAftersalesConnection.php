<?php

namespace App\Services\Afsel\Concerns;

use App\Services\Afsel\AfselSyncConnectionException;
use Illuminate\Database\LostConnectionDetector;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Pengecekan koneksi ke database WRS After Sales (PostgreSQL, koneksi db_wrs_aftersales) untuk proses sync.
 * Dipakai AfselUserSyncService & LevelPersonelSyncService agar pesan ke user seragam dan singkat.
 */
trait WrsAftersalesConnection
{
    public const WRS_CONNECTION = 'db_wrs_aftersales';

    public const WRS_CONNECTION_MESSAGE = 'Koneksi ke WRS After Sales terputus. Silakan coba lagi.';

    /**
     * Pastikan database WRS bisa dihubungi.
     * @throws AfselSyncConnectionException
     */
    public function checkConnection(): void
    {
        try {
            DB::purge(self::WRS_CONNECTION); // koneksi lama yang sudah putus tidak dipakai ulang
            DB::connection(self::WRS_CONNECTION)->select('select 1');
        } catch (Throwable $e) {
            report($e);
            throw new AfselSyncConnectionException(self::WRS_CONNECTION_MESSAGE, 0, $e);
        }
    }

    /** Error karena koneksi ke database WRS (bukan database lokal) gagal / terputus. */
    protected function isWrsConnectionError(Throwable $e): bool
    {
        if ($e instanceof AfselSyncConnectionException) {
            return true;
        }
        if ($e instanceof QueryException && $e->getConnectionName() !== self::WRS_CONNECTION) {
            return false;
        }

        for ($ex = $e; $ex; $ex = $ex->getPrevious()) {
            if ((new LostConnectionDetector)->causedByLostConnection($ex)) {
                return true;
            }
            // SQLSTATE kelas 08 = connection exception
            if ($ex instanceof \PDOException && str_starts_with((string) $ex->getCode(), '08')) {
                return true;
            }
        }

        return false;
    }

    /** Ubah error koneksi WRS menjadi AfselSyncConnectionException (pesan singkat); error lain diteruskan. */
    protected function rethrowAsConnectionError(Throwable $e): never
    {
        if ($e instanceof AfselSyncConnectionException) {
            throw $e;
        }
        if ($this->isWrsConnectionError($e)) {
            report($e);
            throw new AfselSyncConnectionException(self::WRS_CONNECTION_MESSAGE, 0, $e);
        }

        throw $e;
    }
}

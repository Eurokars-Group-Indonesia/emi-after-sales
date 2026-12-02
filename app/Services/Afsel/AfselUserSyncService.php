<?php

namespace App\Services\Afsel;

use App\Services\Afsel\Concerns\WrsAftersalesConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Sync user After Sales dari database WRS (PostgreSQL, koneksi db_wrs_aftersales, schema master_aftersales)
 * ke tabel lokal ms_afsel_atpm_user / ms_afsel_dealer_user.
 * Dipakai oleh command `afsel:sync-users` dan tombol Sync di Access Control > User Access.
 *
 * Aturan (tanpa truncate / hapus data):
 *  - Koneksi ke WRS dicek dulu (trait WrsAftersalesConnection); jika gagal / terputus → AfselSyncConnectionException (pesan singkat).
 *  - User baru → insert (password hash WRS ikut disalin).
 *  - User lama → update HANYA kolom yang berubah; jika tidak ada perubahan, baris tidak disentuh.
 *    Password tidak pernah di-update.
 *    Email yang sudah diganti user lewat Profile (email_changed_at terisi) tidak ditimpa.
 *  - User tanpa username dilewati (tidak bisa login).
 *  - User yang tidak ada lagi di WRS dan user manual (dibuat di WRS Connect) tidak dihapus / diubah.
 *  - Role tidak diubah; hanya user yang belum punya role diberi $defaultRoleId (jika diisi).
 */
class AfselUserSyncService
{
    use WrsAftersalesConnection; // checkConnection(), rethrowAsConnectionError()

    public const CONNECTION = self::WRS_CONNECTION;

    public const SOURCES = [
        'atpm' => [
            'table'   => 'master_aftersales.tblatpm_user',
            'columns' => ['kd_atpm_user', 'nm_atpm_user', 'username', 'password', 'fk_atpm_level', 'fk_atpm_department', 'email', 'picture', 'is_active', 'picture_ext', 'tgl_masuk'],
        ],
        'dealer' => [
            'table'   => 'master_aftersales.tbldealer_user',
            'columns' => ['kd_dealer_user', 'nm_dealer_user', 'fk_dealer', 'fk_dealer_level', 'username', 'password', 'email', 'is_active'],
        ],
    ];

    public function __construct(private AfselRbacService $rbac) {}

    /**
     * @return array{inserted: int, updated: int, unchanged: int, assigned: int, skipped: int}
     * @throws AfselSyncConnectionException koneksi ke WRS gagal / terputus
     * @throws \RuntimeException            sync tipe yang sama sedang berjalan
     */
    public function sync(string $type, string $by, ?int $defaultRoleId = null): array
    {
        if (!isset(self::SOURCES[$type])) {
            throw new \InvalidArgumentException('Tipe user harus atpm atau dealer.');
        }

        // Cegah dua sync tipe yang sama berjalan bersamaan (mis. tombol diklik dua kali / command & tombol)
        $lock = Cache::lock("afsel_user_sync_{$type}", 600);
        if (!$lock->get()) {
            throw new \RuntimeException('Sync user ' . strtoupper($type) . ' sedang berjalan. Coba lagi beberapa saat lagi.');
        }

        try {
            $this->checkConnection();

            return $this->run($type, $by, $defaultRoleId);
        } catch (Throwable $e) {
            $this->rethrowAsConnectionError($e);
        } finally {
            $lock->release();
            $this->rbac->flushCache($type);
        }
    }

    private function run(string $type, string $by, ?int $defaultRoleId): array
    {
        $cfg    = $this->rbac->config($type);
        $source = self::SOURCES[$type];
        $key    = $cfg['user_key'];
        $ur     = $this->rbac->table($type, 'user_roles');
        $now    = now();
        $hasEmailFlag = Schema::hasColumn($cfg['user_table'], 'email_changed_at');
        $localColumns = array_values(array_diff($source['columns'], ['password']));
        $count  = ['inserted' => 0, 'updated' => 0, 'unchanged' => 0, 'assigned' => 0, 'skipped' => 0];

        DB::connection(self::CONNECTION)
            ->table($source['table'])
            ->select($source['columns'])
            ->orderBy($key)
            ->chunk(500, function ($rows) use ($cfg, $key, $ur, $by, $now, $defaultRoleId, $hasEmailFlag, $localColumns, &$count) {
                // Data lokal saat ini untuk dibandingkan (tanpa password)
                $existing = DB::table($cfg['user_table'])
                    ->whereIn($key, $rows->pluck($key)->all())
                    ->get(array_merge($localColumns, $hasEmailFlag ? ['email_changed_at'] : []))
                    ->keyBy($key);

                DB::transaction(function () use ($rows, $cfg, $key, $ur, $by, $now, $defaultRoleId, $existing, &$count) {
                    foreach ($rows as $row) {
                        // User tanpa username tidak bisa login → dilewati
                        if (trim((string) $row->username) === '') {
                            $count['skipped']++;
                            continue;
                        }

                        $data = collect((array) $row)->except([$key])
                            ->map(fn ($v, $col) => $col === 'password' ? $v : $this->cleanText($v))
                            ->all();
                        $data['is_active'] = (bool) $row->is_active;
                        $data['password']  = (string) $row->password; // NOT NULL; hash kosong = tidak bisa login
                        $data[$cfg['user_name']] = (string) ($data[$cfg['user_name']] ?? '');

                        $current = $existing->get($row->$key);

                        if (!$current) {
                            DB::table($cfg['user_table'])
                                ->insert([$key => $row->$key] + $data + ['created_by' => $by, 'date_created' => $now]);
                            $count['inserted']++;
                        } else {
                            unset($data['password']); // password user lama tidak pernah di-update
                            if (!empty($current->email_changed_at)) {
                                unset($data['email']);
                            }

                            // Hanya kolom yang nilainya berbeda
                            $changes = array_filter($data, fn ($v, $col) => $this->normalize($v) !== $this->normalize($current->$col ?? null), ARRAY_FILTER_USE_BOTH);

                            if ($changes) {
                                DB::table($cfg['user_table'])->where($key, $row->$key)
                                    ->update($changes + ['updated_by' => $by, 'date_updated' => $now]);
                                $count['updated']++;
                            } else {
                                $count['unchanged']++;
                            }
                        }

                        if ($defaultRoleId && !DB::table($ur)->where($key, $row->$key)->exists()) {
                            DB::table($ur)->insert([
                                $key          => $row->$key,
                                'role_id'     => $defaultRoleId,
                                'assigned_by' => $by,
                                'assigned_at' => $now,
                            ]);
                            $count['assigned']++;
                        }
                    }
                });
            });

        return $count;
    }

    /**
     * Samakan format nilai PostgreSQL (WRS) & MySQL (lokal) sebelum dibandingkan:
     * bool true/1 → '1', kosong/null → null, datetime → 'Y-m-d H:i:s'.
     */
    private function normalize(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}:\d{2})/', $value, $m)) {
            return "{$m[1]} {$m[2]}";
        }

        return $value;
    }

    /**
     * Data WRS kadang berisi byte non-UTF-8 (mis. \xA0 NBSP Latin-1) → konversi ke UTF-8 valid.
     */
    private function cleanText(mixed $value): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        if (!mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
        }

        return trim(str_replace("\xC2\xA0", ' ', $value));
    }
}

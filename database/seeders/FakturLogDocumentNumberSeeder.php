<?php

namespace Database\Seeders;

use App\Services\Afsel\DocumentNumberService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Daftarkan counter Document Numbering untuk tblfaktur_log.pk_id_log (format yyyymmdd + 20 digit, reset harian).
 * Idempotent: baris yang sudah ada (beserta last_number-nya) tidak diubah.
 *
 * Dipanggil otomatis oleh migration 2026_12_01_000006_create_tblfaktur_log_table, bisa juga manual:
 *     php artisan db:seed --class=FakturLogDocumentNumberSeeder
 */
class FakturLogDocumentNumberSeeder extends Seeder
{
    public const TABLE_NAME = 'tblfaktur_log';

    public function run(): void
    {
        if (!Schema::hasTable(DocumentNumberService::TABLE)) {
            return;
        }

        DB::table(DocumentNumberService::TABLE)->insertOrIgnore([
            'table_name'   => self::TABLE_NAME,
            'last_number'  => 0,      // nomor pertama yang dipakai = 1
            'last_date'    => null,
            'created_by'   => 'SYSTEM-SEEDER',
            'date_created' => now(),
        ]);
    }
}

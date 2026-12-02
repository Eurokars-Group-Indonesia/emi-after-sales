<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Perbaikan performa sp_rpt_retention_report_old (menu Reports > Retention Report Old → 504 Gateway Time-out).
 *
 * Versi lama menghitung service terakhir (MAX(tanggal_faktur) per fk_customer + fk_category_1_vehicles) untuk SELURUH
 * tblkpi (±1,46 juta baris) baru kemudian difilter dealer & model → ±145 detik.
 * Versi baru menyaring customer dealer & model yang dipilih lebih dulu (tmp_custScope), lalu menghitung service terakhir
 * hanya untuk customer tersebut (tmp_lastKpi). Logika & hasil laporan tidak berubah (grouping tetap per fk_customer).
 * tblkpi yang dipakai dibatasi tanggal_faktur >= 2017-01-01 (v_minTanggalKpi), sama dengan batas Sync Initial After Sales.
 *
 *  - database/sql/sp_rpt_retention_report_old.sql                     : versi baru
 *  - database/sql/sp_rpt_retention_report_old.before_2026_12_01.sql   : versi sebelumnya (dipakai down())
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->install('sp_rpt_retention_report_old.sql');
    }

    public function down(): void
    {
        $this->install('sp_rpt_retention_report_old.before_2026_12_01.sql');
    }

    private function install(string $file): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS sp_rpt_retention_report_old');
        DB::unprepared(file_get_contents(database_path("sql/{$file}")));
    }
};

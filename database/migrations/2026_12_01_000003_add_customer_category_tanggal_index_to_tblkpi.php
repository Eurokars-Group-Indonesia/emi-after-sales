<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retention Report (sp_rpt_retention_report_old) mengambil service terakhir per customer & kategori:
 *   SELECT fk_customer, fk_category_1_vehicles, MAX(tanggal_faktur) FROM tblkpi GROUP BY fk_customer, fk_category_1_vehicles
 * lalu join balik ke tblkpi pada ketiga kolom itu. Tanpa index gabungan, MySQL memindai & mengurutkan seluruh tblkpi
 * (±1,46 juta baris, ±100 detik) → 504 Gateway Time-out. Index ini tetap ada setelah TRUNCATE oleh Sync Initial After Sales.
 */
return new class extends Migration
{
    private const INDEX = 'tblkpi_fk_customer_category_1_tanggal_faktur_index';

    public function up(): void
    {
        if (!Schema::hasIndex('tblkpi', self::INDEX)) {
            Schema::table('tblkpi', fn (Blueprint $t) => $t->index(['fk_customer', 'fk_category_1_vehicles', 'tanggal_faktur'], self::INDEX));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('tblkpi', self::INDEX)) {
            Schema::table('tblkpi', fn (Blueprint $t) => $t->dropIndex(self::INDEX));
        }
    }
};

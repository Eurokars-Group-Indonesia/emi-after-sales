<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dashboard Vehicle Service (Vehicle > Vehicle Service > Dashboard):
 *   SELECT fk_dealer, COUNT(*) FROM tblkpi WHERE tanggal_faktur BETWEEN ? AND ? GROUP BY fk_dealer
 * Index gabungan (tanggal_faktur, fk_dealer) = covering index: query cukup membaca index untuk rentang tanggal,
 * tanpa membuka baris tblkpi (±1 juta baris).
 */
return new class extends Migration
{
    private const INDEX = 'tblkpi_tanggal_faktur_fk_dealer_index';

    public function up(): void
    {
        if (!Schema::hasIndex('tblkpi', self::INDEX)) {
            Schema::table('tblkpi', fn (Blueprint $t) => $t->index(['tanggal_faktur', 'fk_dealer'], self::INDEX));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('tblkpi', self::INDEX)) {
            Schema::table('tblkpi', fn (Blueprint $t) => $t->dropIndex(self::INDEX));
        }
    }
};

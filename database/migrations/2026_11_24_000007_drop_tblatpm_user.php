<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hapus tabel lokal tblatpm_user (MySQL). Dulu dipakai halaman lama /aftersales/atpm/atpm-user yang sudah dihapus;
 * user ATPM After Sales sekarang ada di ms_afsel_atpm_user (sync dari WRS lewat Access Control > User Access).
 * Migration pembuatnya (2026_03_29_092858_create_tblatpm_user) juga dihapus.
 *
 * Catatan: tblatpm_user milik database WRS Sales (PostgreSQL, koneksi db_wrs_sales) yang dipakai login Sales
 * TIDAK terpengaruh — migration ini hanya ke koneksi default.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('tblatpm_user');
    }

    /** Membuat ulang struktur tabel (kosong) seperti migration pembuat aslinya. */
    public function down(): void
    {
        if (Schema::hasTable('tblatpm_user')) {
            return;
        }

        Schema::create('tblatpm_user', function (Blueprint $table) {
            $table->string('kd_atpm_user')->primary();
            $table->text('nm_atpm_user');
            $table->text('username');
            $table->text('password');
            $table->text('fk_atpm_level');
            $table->text('fk_atpm_department');
            $table->text('email')->nullable();
            $table->text('picture')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('picture_ext')->nullable();
            $table->datetime('tgl_masuk')->nullable();

            $table->index('kd_atpm_user');
        });
    }
};

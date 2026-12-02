<?php

use Database\Seeders\FakturLogDocumentNumberSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * tblfaktur_log (dari WRS After Sales lama, transaksi_sales.tblfaktur_log).
 * Snapshot tblfaktur setiap kali faktur berubah, plus info aksi (log_action_*). Di sumber ±30 ribu baris
 * sejak 2019-04-30, seluruhnya log_action_mode 'DL'.
 *
 * Diisi pertama kali oleh Sync Initial After Sales (step faktur_log, TRUNCATE + INSERT setelah step faktur).
 *
 * Tipe kolom data faktur mengikuti tblfaktur di WRS Connect. Perubahan dari DDL sumber (semua text di PostgreSQL),
 * supaya bisa di-index & lebih hemat:
 *  - pk_id_log         : VARCHAR(28) PRIMARY KEY (sumber: text DEFAULT nextserial(...), unik, selalu 28 char)
 *  - no_faktur_request, fk_dealer, fk_spk, fk_vin, fk_model, fk_type, fk_color, status : VARCHAR (sama dengan tblfaktur)
 *  - log_action_userid VARCHAR(28), log_action_username VARCHAR(255), log_action_date DATETIME (sama dengan tblcustomer_log)
 *
 * pk_id_log baru diisi dari Document Numbering (table_name = tblfaktur_log, format yyyymmdd + 20 digit, reset harian):
 *     app(DocumentNumberService::class)->next('tblfaktur_log')
 * Baris counter didaftarkan oleh FakturLogDocumentNumberSeeder (dipanggil juga dari migration ini).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tblfaktur_log')) {
            Schema::create('tblfaktur_log', function (Blueprint $t) {
                $t->string('pk_id_log', 28)->primary()->comment('Document Numbering: tblfaktur_log');

                $t->string('no_faktur_request')->nullable();
                $t->date('tgl_faktur_request')->nullable();
                $t->string('fk_dealer')->nullable();

                $t->boolean('is_sama_customer')->nullable();
                $t->boolean('is_sama_pemilik')->nullable();
                $t->boolean('is_sama_pemesan')->nullable();

                $t->text('pemakai_nm_customer')->nullable();
                $t->text('pemakai_kd_telp')->nullable();
                $t->text('pemakai_no_telp')->nullable();
                $t->text('pemakai_kd_hp')->nullable();
                $t->text('pemakai_no_hp')->nullable();
                $t->text('pemakai_alamat')->nullable();
                $t->text('pemakai_fk_kelurahan')->nullable();
                $t->date('pemakai_tgl_lahir')->nullable();
                $t->text('pemakai_jenis_kelamin')->nullable();
                $t->text('pemakai_status_perkawinan')->nullable();
                $t->text('pemakai_agama')->nullable();
                $t->text('pemakai_warga_negara')->nullable();
                $t->text('pemakai_no_id')->nullable();
                $t->text('pemakai_no_kitas')->nullable();
                $t->text('pemakai_nm_negara')->nullable();
                $t->text('pemakai_fk_occupation')->nullable();
                $t->text('pemakai_penghasilan_perbulan')->nullable();
                $t->text('pemakai_status')->nullable();
                $t->text('pemakai_status_mobil')->nullable();
                $t->text('pemakai_jml_mobil_sebelumnya')->nullable();
                $t->text('pemakai_merek_tambahan1')->nullable();
                $t->text('pemakai_type_tambahan1')->nullable();
                $t->text('pemakai_merek_tambahan2')->nullable();
                $t->text('pemakai_merek_tambahan3')->nullable();
                $t->text('pemakai_type_tambahan2')->nullable();
                $t->text('pemakai_type_tambahan3')->nullable();
                $t->text('pemakai_merek_pengganti')->nullable();
                $t->text('pemakai_type_pengganti')->nullable();
                $t->text('pemakai_alasan')->nullable();
                $t->text('pemakai_alasan_lainnya')->nullable();

                $t->string('fk_spk')->nullable();
                $t->string('fk_vin')->nullable();
                $t->string('fk_model')->nullable();
                $t->string('fk_type')->nullable();
                $t->string('fk_color')->nullable();

                $t->date('tgl_berlaku_faktur')->nullable();
                $t->text('alasan_reprint')->nullable();

                $t->text('fk_customer_perorangan')->nullable();
                $t->text('fk_customer_perusahaan')->nullable();
                $t->text('fk_customer_pemerintah')->nullable();

                $t->text('fk_user_tandatangan_faktur')->nullable();
                $t->dateTime('tgl_print_faktur')->nullable();
                $t->dateTime('tgl_direct')->nullable();
                $t->dateTime('kita_pickup')->nullable();
                $t->dateTime('cimb_sent')->nullable();

                $t->text('remark')->nullable();

                $t->text('fk_user_approval')->nullable();
                $t->dateTime('tgl_approval')->nullable();
                $t->text('status_approval')->nullable();
                $t->text('note_approval')->nullable();

                $t->string('status')->nullable();

                $t->text('fk_dealer_handover')->nullable();
                $t->dateTime('tanggal_handover')->nullable();

                $t->string('log_action_userid', 28);
                $t->string('log_action_username', 255);
                $t->dateTime('log_action_date');
                $t->string('log_action_mode', 2);

                $t->index('log_action_date');
                $t->index(['no_faktur_request', 'log_action_date']);
                $t->index('fk_vin');
                $t->index('fk_dealer');
            });
        }

        (new FakturLogDocumentNumberSeeder)->run();

        // Deskripsi permission Sync Initial ikut menyebut tblfaktur_log
        DB::table('ms_afsel_atpm_permissions')->where('slug', 'sync-initial-aftersales.run')->update([
            'description'  => 'Menjalankan Sync Initial After Sales: TRUNCATE lalu insert ulang tblmodel, tbldealer, tblcategory_vehicles, tblcategory_2_vehicles, tblcustomer, tblfaktur, tblfaktur_log, tblkpi.',
            'updated_by'   => 'SYSTEM-MIGRATION',
            'date_updated' => now(),
        ]);
    }

    /** Sengaja tidak drop table: project ini tidak boleh menghapus data. */
    public function down(): void
    {
    }
};

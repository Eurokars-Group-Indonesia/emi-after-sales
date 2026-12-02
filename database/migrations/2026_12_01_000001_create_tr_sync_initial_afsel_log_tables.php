<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Log Sync Initial After Sales (WRS After Sales → WRS Connect, truncate + insert).
 *  - tr_sync_initial_afsel_log        : satu baris per eksekusi (manual dari menu / console)
 *  - tr_sync_initial_afsel_log_detail : satu baris per step (tabel) per eksekusi
 *
 * Status log   : QUEUED (diminta dari menu, menunggu scheduler) | RUNNING | SUCCESS | PARTIAL | FAILED
 * Status detail: PENDING | RUNNING | SUCCESS | PARTIAL | FAILED | SKIPPED
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tr_sync_initial_afsel_log')) {
            Schema::create('tr_sync_initial_afsel_log', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->string('trigger_type', 20)->default('manual')->comment('manual | console');
                $t->string('triggered_by', 255)->nullable();
                $t->string('connection_name', 100)->nullable();
                $t->string('status', 20)->default('QUEUED');
                $t->dateTime('queued_at')->nullable();
                $t->dateTime('started_at')->nullable();
                $t->dateTime('finished_at')->nullable();
                $t->unsignedInteger('duration_sec')->nullable();
                $t->unsignedInteger('total_steps')->default(0);
                $t->unsignedBigInteger('total_source')->default(0)->comment('Jumlah baris sumber (hasil pre-check)');
                $t->unsignedBigInteger('total_read')->default(0);
                $t->unsignedBigInteger('total_inserted')->default(0);
                $t->unsignedBigInteger('total_failed')->default(0);
                $t->string('current_step', 50)->nullable();
                $t->string('lock_owner', 64)->nullable()->comment('Token pemilik Cache lock (untuk melepas lock bila proses mati)');
                $t->text('message')->nullable();
                $t->string('host', 100)->nullable();
                $t->dateTime('date_created');
                $t->dateTime('date_updated')->nullable();

                $t->index('status');
                $t->index('started_at');
            });
        }

        if (!Schema::hasTable('tr_sync_initial_afsel_log_detail')) {
            Schema::create('tr_sync_initial_afsel_log_detail', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('log_id');
                $t->unsignedSmallInteger('step_no');
                $t->string('step', 50);
                $t->string('label', 100)->nullable();
                $t->string('source_table', 150);
                $t->string('target_table', 100);
                $t->string('status', 20)->default('PENDING');
                $t->unsignedBigInteger('source_count')->nullable();
                $t->unsignedBigInteger('target_before')->nullable()->comment('Jumlah baris target sebelum truncate');
                $t->unsignedBigInteger('target_after')->nullable();
                $t->unsignedBigInteger('total_read')->default(0);
                $t->unsignedBigInteger('total_inserted')->default(0);
                $t->unsignedBigInteger('total_failed')->default(0);
                $t->dateTime('truncated_at')->nullable();
                $t->dateTime('started_at')->nullable();
                $t->dateTime('finished_at')->nullable();
                $t->unsignedInteger('duration_sec')->nullable();
                $t->text('message')->nullable();
                $t->longText('error_samples')->nullable()->comment('JSON: contoh baris gagal [{key, error}]');
                $t->dateTime('date_created');
                $t->dateTime('date_updated')->nullable();

                $t->index(['log_id', 'step_no']);
            });
        }
    }

    /** Sengaja tidak drop table: project ini tidak boleh menghapus data. */
    public function down(): void
    {
    }
};

<?php

use App\Services\Afsel\AfselRbacService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Activity Log After Sales (ATPM & Dealer).
 *  - Tabel tr_afsel_activity_log: login / gagal login / logout / ganti role + setiap proses user
 *    (tambah, ubah, hapus, sync / upload / jalankan, export) dicatat otomatis oleh middleware afsel.activity.
 *  - Permission activity-log.view + menu System Setup > Activity Log (ATPM).
 *    Tidak di-mapping ke role mana pun: hanya Super Admin (is_system) yang otomatis bisa melihat.
 *    Jika role lain perlu, centang lewat Access Control > Role > Akses.
 *
 * Idempotent; down() sengaja kosong (project ini tidak boleh menghapus data).
 */
return new class extends Migration
{
    private const BY = 'SYSTEM-MIGRATION';

    public function up(): void
    {
        if (!Schema::hasTable('tr_afsel_activity_log')) {
            Schema::create('tr_afsel_activity_log', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->string('user_type', 10)->nullable()->comment('atpm | dealer');
                $t->string('user_id', 50)->nullable()->comment('kd_atpm_user / kd_dealer_user');
                $t->string('username', 100)->nullable();
                $t->string('user_name', 150)->nullable();
                $t->string('kd_dealer', 50)->nullable();
                $t->string('role_name', 100)->nullable()->comment('role aktif saat aksi');
                $t->string('action', 20)->comment('LOGIN, LOGIN_FAILED, LOGOUT, SWITCH_ROLE, CREATE, UPDATE, DELETE, PROCESS, EXPORT');
                $t->string('module', 200)->nullable()->comment('jalur menu, mis. Administration > Category Service > Cat Service Vehicle 1');
                $t->string('route_name', 150)->nullable();
                $t->string('method', 10)->nullable();
                $t->string('url', 500)->nullable();
                $t->string('subject_id', 100)->nullable()->comment('id / kode data yang diproses (parameter route)');
                $t->string('description', 500)->nullable()->comment('pesan hasil proses');
                $t->longText('request_data')->nullable()->comment('input request (JSON, tanpa password / token)');
                $t->unsignedSmallInteger('status_code')->nullable();
                $t->string('ip_address', 45)->nullable();
                $t->string('user_agent', 500)->nullable();
                $t->string('session_id', 100)->nullable();
                $t->dateTime('date_created');

                $t->index('date_created', 'tr_afsel_activity_log_date_created_index');
                $t->index(['user_type', 'user_id', 'date_created'], 'tr_afsel_activity_log_user_index');
                $t->index(['action', 'date_created'], 'tr_afsel_activity_log_action_index');
            });
        }

        $p   = 'ms_afsel_atpm_';
        $now = now();

        if (!DB::table($p . 'permissions')->where('slug', 'activity-log.view')->exists()) {
            DB::table($p . 'permissions')->insert([
                'slug' => 'activity-log.view', 'name' => 'Lihat Activity Log', 'group_name' => 'System Setup',
                'description' => 'Melihat log aktivitas (login & proses) seluruh user ATPM & Dealer After Sales.',
                'created_by' => self::BY, 'date_created' => $now,
            ]);
        }

        $parentId = DB::table($p . 'menus')->where('name', 'afsel.atpm.system-setup')->value('id');

        if (!DB::table($p . 'menus')->where('name', 'system-setup.activity-log')->exists()) {
            DB::table($p . 'menus')->insert([
                'parent_id'       => $parentId,
                'name'            => 'system-setup.activity-log',
                'label'           => 'Activity Log',
                'route_name'      => 'aftersales.atpm.activity_log',
                'url'             => null,
                'icon'            => 'bi bi-clock-history',
                'sort_order'      => 5,
                'permission_slug' => 'activity-log.view',
                'is_active'       => true,
                'created_by'      => self::BY,
                'date_created'    => $now,
            ]);
        }

        $rbac = app(AfselRbacService::class);
        $rbac->syncPermissionGroups('atpm', self::BY);
        $rbac->flushCache('atpm');
    }

    public function down(): void
    {
    }
};

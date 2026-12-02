<?php

use App\Services\Afsel\AfselRbacService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Samakan group_name permission After Sales (ATPM & Dealer) dengan struktur menu sidebar terbaru.
 *
 * Sebelumnya group_name masih nama lama (General Setting, Utility, Customer, Personel, ...) sehingga
 * panel Permission di halaman Akses Role tidak sejalan dengan panel Menu Sidebar. Nama grup dihitung dari
 * jalur parent menu pemilik permission (AfselRbacService::permissionGroups), contoh:
 *   category-vehicle-1.*  → "Administration > Category Service"
 *   sync-msi.*            → "System Setup > Monitoring Sync"
 *   rbac.*                → "System Setup > Access Control"
 * Permission yang tidak terhubung ke menu tidak diubah.
 *
 * Hanya UPDATE kolom group_name; tidak ada data yang dihapus. Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        $rbac = app(AfselRbacService::class);

        // Logika sama dengan yang dipanggil otomatis saat menu / permission disimpan di Access Control
        foreach (array_keys(AfselRbacService::TYPES) as $type) {
            $rbac->syncPermissionGroups($type, 'SYSTEM-MIGRATION');
        }

        $rbac->flushCache();
    }

    /** Sengaja kosong: project ini tidak boleh menghapus / mengembalikan data. */
    public function down(): void
    {
    }
};

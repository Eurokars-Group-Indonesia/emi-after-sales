# Sync WRS Sales → WRS Connect After Sales

Menggantikan script lama `sync_color.php`, `sync_model.php`, `sync_model_color.php`, `sync_type.php`,
`sync_spk.php`, `sync_inventory.php` dan `sync_faktur.php`.

## Ringkasan

| Job | Jadwal (WIB) | Tabel (urutan) |
|---|---|---|
| `inventory` | setiap hari 03:00 | tblcolor, tblmodel, tblmodel_color, tblsamsat_jenis, tblsamsat_model, tblsamsat_type, tbltype, tblspk_retail, tblinventory |
| `faktur` | 07:00 lalu tiap jam s/d 23:00 | tblfaktur |

- Sumber: database di tabel `ms_sync_db_connection` (baris `WRS_SALES`), dikelola di menu
  **Administration › Utility › Koneksi Database Sync**. Password tersimpan terenkripsi dengan `APP_KEY`.
- Target: database default aplikasi (MySQL).
- **Tidak ada DELETE.** Hanya insert baris baru & update kolom yang berubah. Baris yang hilang di sumber dibiarkan.
- Baris berstatus `Canceled` tidak di-insert, tetapi kalau sudah ada di target status-nya ikut di-update.
- Definisi kolom per tabel ada di `config/sync_wrs.php`.

## Cara kerja

1. Scheduler (`php artisan schedule:work`) memanggil `sync-wrs:run inventory|faktur --trigger=schedule`.
2. Job mengambil Cache lock `sync-wrs:{job}` → satu job hanya jalan satu proses. Jadwal yang bentrok dicatat `SKIPPED`.
3. Untuk setiap tabel: sumber dibaca per 1.000 baris (keyset pagination berdasarkan key), dicocokkan dengan target,
   lalu ditulis per blok dalam 1 transaksi. Jika satu blok gagal, blok dibagi dua terus sampai baris bermasalah
   ketemu; baris lain tetap masuk, baris gagal dicatat (maks 20 contoh) → status `PARTIAL`.
4. Hasil dicatat di `tr_sync_wrs_log` (per eksekusi) & `tr_sync_wrs_log_detail` (per tabel), tampil di menu
   **Utility › Monitoring Sync WRS Sales › Sync Inventory / Sync Faktur**.
5. Tombol **Jalankan Sekarang** tidak menjalankan sync di web request; ia membuat log `QUEUED` yang dieksekusi
   `sync-wrs:run --queued` (dijadwalkan tiap menit).

Aturan kompatibilitas dengan script lama: string `''` dan `'0'` disimpan `NULL` (kecuali kolom NOT NULL);
`pemakai_tgl_lahir` & `pemakai_jenis_kelamin` di tblfaktur hanya diisi saat insert; kolom After Sales
(`fk_dealer_handover`, `tanggal_handover`) tidak disentuh. Nilai numerik di luar jangkauan `DECIMAL(20,2)`
disimpan NULL dan dicatat sebagai peringatan di detail log.

## Perintah

```bash
php artisan sync-wrs:run faktur --dry-run     # hitung insert/update + contoh perubahan, tanpa menulis
php artisan sync-wrs:run inventory            # jalankan manual dari console
php artisan sync-wrs:run inventory --unlock   # lepas lock jika proses mati di tengah jalan
php artisan schedule:list                     # cek jadwal & next due
```

## Scheduler per environment

Tombol **Jalankan Sekarang** (Sync WRS & Sync MSI) hanya membuat antrean `QUEUED`. Antrean baru dijalankan oleh
**scheduler Laravel** (`sync-wrs:run --queued` / `sync-msi:run --queued` tiap menit). Jika scheduler tidak berjalan,
halaman monitoring menampilkan *"Menunggu scheduler menjalankan antrean #…"* terus-menerus.

| Environment | OS | Yang menjalankan scheduler | Perlu tindakan? |
|---|---|---|---|
| Lokal developer | Windows (Herd) | Tidak ada (Windows tidak punya cron) | Ya, jalankan manual (lihat di bawah) |
| Staging | Linux (Docker) | `supervisord` → program `laravel-scheduler` (`schedule:work`) di container `emi_retention_app` | Tidak, otomatis jalan saat container hidup |
| Production | Linux (Docker) | Sama dengan staging | Tidak, otomatis jalan saat container hidup |

### Lokal (Windows)

Pilih salah satu, dari folder project:

```powershell
php artisan sync-wrs:run --queued          # proses antrean dari tombol "Jalankan Sekarang" sekali saja (disarankan)
php artisan sync-wrs:run inventory         # jalankan langsung tanpa tombol / antrean
php artisan sync-wrs:run inventory --dry-run
php artisan schedule:work                  # scheduler terus-menerus, terminal harus tetap terbuka
```

> **Hati-hati dengan `schedule:work` di lokal**: ikut menjalankan SEMUA jadwal di `routes/console.php`, termasuk
> **Email Scheduler CKD 16:00** (mengirim email sungguhan sesuai konfigurasi mail di `.env`) dan **Sync MSI 21:00**.
> Untuk lokal cukup `sync-wrs:run --queued` saat dibutuhkan.

### Staging & production (Linux, Docker)

Scheduler sudah jalan otomatis lewat `docker/supervisord.conf` (lihat bagian Docker). Antrean manual diproses
paling lambat ±1 menit setelah tombol diklik. Jika antrean tetap `QUEUED`:

```bash
docker exec -it emi_retention_app supervisorctl status laravel-scheduler   # harus RUNNING
docker exec -it emi_retention_app tail -n 50 storage/logs/scheduler.log
docker exec -it emi_retention_app php artisan schedule:list
docker exec -it emi_retention_app supervisorctl restart laravel-scheduler  # jika STOPPED / FATAL
docker compose up -d --build app                                          # jika program laravel-scheduler belum ada (image lama)
```

Catatan untuk server Linux:

- **Jangan menambah cron `schedule:run` di host** jika container sudah menjalankan `laravel-scheduler`, agar job
  (termasuk email CKD) tidak berjalan dobel. Cron hanya dipakai jika aplikasi dijalankan **tanpa Docker**:
  `* * * * * cd /path/ke/wrs-connect && php artisan schedule:run >> /dev/null 2>&1` (user yang sama dengan web server).
- Jadwal memakai zona waktu `Asia/Jakarta` dari config (`sync_wrs.timezone`), bukan zona waktu server/container.
- Setelah mengubah `.env` / jadwal (`SYNC_WRS_*_CRON`), restart container (entrypoint menjalankan `config:cache`) atau
  `php artisan config:cache` lalu `supervisorctl restart laravel-scheduler`.
- Pastikan `APP_ENV` di `.env.docker` server berisi `production` / `staging` (bukan `local`) dan `APP_DEBUG=false`.

## Docker

`docker/supervisord.conf` sekarang punya program `laravel-scheduler` (`php artisan schedule:work`, user www-data,
log di `storage/logs/scheduler.log`). Karena file itu di-COPY saat build, image harus di-build ulang:

```bash
docker compose up -d --build app
docker exec -it emi_retention_app supervisorctl status          # php-fpm & laravel-scheduler RUNNING
docker exec -it emi_retention_app php artisan schedule:list
```

Catatan: sebelum ini container tidak menjalankan scheduler sama sekali, jadi Email Scheduler CKD (16:00)
juga baru akan jalan setelah perubahan ini (kecuali selama ini ada cron di host — jika ya, matikan salah satunya
agar tidak dobel).

## Maintenance

- **Pantau** menu monitoring: status `FAILED`/`PARTIAL`, kolom Gagal, dan pesan peringatan.
- **Ganti host/password DB WRS Sales**: ubah di menu Koneksi Database Sync, klik *Test Koneksi*. Tidak perlu redeploy.
- **APP_KEY diganti** → password koneksi tidak bisa didekripsi; isi ulang password di menu.
- **Container restart di tengah sync** → log tetap `RUNNING`. Jika tidak ada progres > 30 menit (`SYNC_WRS_STALE_MINUTES`),
  run berikutnya otomatis melepas lock & menandai log lama `FAILED`. Bisa juga manual dengan `--unlock`.
- **Ubah jadwal**: `.env` / `.env.docker` → `SYNC_WRS_INVENTORY_CRON`, `SYNC_WRS_FAKTUR_CRON`, lalu restart container
  (entrypoint menjalankan `config:cache`).
- **Tambah kolom yang disinkron**: tambah kolom di migration baru (tanpa drop), lalu tambahkan di `config/sync_wrs.php`.
- **Tahan (hold) tabel tertentu**: `SYNC_WRS_HOLD_STEPS` berisi kode step dipisah koma (default `spk_retail`, yaitu
  SPK Retail `tblspk_retail`). Step yang ditahan tidak dibaca / ditulis, dicatat `SKIPPED` di detail log, dan diberi tanda
  **HOLD** di halaman monitoring; step lain tetap jalan dan status akhir tidak jadi `PARTIAL` karenanya.
  Melepas hold: `SYNC_WRS_HOLD_STEPS=` (kosong) di `.env` / `.env.docker`, lalu `php artisan config:cache` / restart container.
- Tabel log tidak pernah dibersihkan otomatis (±20 baris/hari) sesuai aturan tanpa hapus data.
- **Sumber data**: tblspk_retail dan tblfaktur **tidak pernah dibuat di After Sales** — sumbernya selalu WRS Sales,
  dan di WRS Connect keduanya hanya salinan hasil sync. Karena itu nomor dokumen (no_spk_mmi, no_faktur_request)
  tidak akan bentrok dengan data lokal.
- **Document Numbering**: tblmodel_color, tbltype (pk_id), tblspk_retail, tblinventory (pk_id) sudah terdaftar.
  Nomor lokal otomatis melewati nomor yang sudah ada hari ini.

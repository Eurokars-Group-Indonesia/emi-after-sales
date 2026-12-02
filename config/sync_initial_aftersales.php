<?php

/*
|--------------------------------------------------------------------------
| Sync Initial After Sales: WRS After Sales (PostgreSQL) → WRS Connect (MySQL)
|--------------------------------------------------------------------------
| Load awal data master & transaksi After Sales. Dijalankan MANUAL dari menu
| System Setup > Monitoring Sync > Sync Initial After Sales (cukup sekali).
|
| Per step (berurutan):
|   1. TRUNCATE tabel target di WRS Connect
|   2. INSERT seluruh baris dari tabel sumber WRS After Sales (dibaca per blok, keyset pada kolom key)
|
| Pengaman:
|  - Sebelum ada tabel yang di-truncate, koneksi & SEMUA tabel sumber / target dicek dulu. Pre-check gagal → tidak ada
|    tabel yang disentuh.
|  - Step gagal fatal (mis. koneksi putus) → step berikutnya TIDAK dijalankan (tabelnya tidak di-truncate).
|  - Baris yang gagal di-insert (mis. data terlalu panjang) dicatat sebagai gagal + contoh error, step lain jalan terus.
|  - Selama berjalan, lock Sync WRS Sales (inventory / faktur) & Sync MSI ikut dipegang supaya job terjadwal itu
|    tidak menulis / membaca tabel yang sedang di-load (jadwalnya dicatat SKIPPED di monitoring masing-masing).
|
| Definisi step:
|  source  : tabel sumber (schema.tabel) di WRS After Sales
|  target  : tabel tujuan di database default aplikasi (wrs_connect)
|  key     : kolom unik di sumber untuk pembacaan per blok (primary key sumber)
|  columns : kolom yang disalin (nama sama di sumber & target)
|  where   : (opsional) filter sumber [[kolom, operator, nilai], ...] — baris di luar filter tidak disalin
*/

return [

    'label'      => 'Sync Initial After Sales',

    // Koneksi Laravel ke database WRS After Sales (config/database.php → .env DB_WRSAFTERSALES_*)
    'connection' => env('SYNC_INITIAL_AFSEL_CONNECTION', 'db_wrs_aftersales'),

    'timezone'   => env('SYNC_INITIAL_AFSEL_TIMEZONE', 'Asia/Jakarta'),

    // Jumlah baris yang dibaca dari sumber per query
    'read_chunk'   => (int) env('SYNC_INITIAL_AFSEL_READ_CHUNK', 2000),

    // Jumlah baris maksimal per statement INSERT (dibatasi juga oleh jumlah kolom, maks ±60.000 placeholder)
    'insert_chunk' => (int) env('SYNC_INITIAL_AFSEL_INSERT_CHUNK', 500),

    // Batas waktu lock (detik). Jika proses mati, lock otomatis lepas setelah waktu ini.
    'lock_seconds'  => (int) env('SYNC_INITIAL_AFSEL_LOCK_SECONDS', 8 * 3600),

    // Proses RUNNING tanpa progres (heartbeat) lebih dari ini dianggap mati → lock dilepas otomatis
    'stale_minutes' => (int) env('SYNC_INITIAL_AFSEL_STALE_MINUTES', 30),

    // Maksimal contoh baris gagal yang disimpan per step
    'max_error_samples' => 20,

    // Lock job sync lain yang ikut dipegang selama Sync Initial berjalan
    'block_locks' => ['sync-wrs:inventory', 'sync-wrs:faktur', 'sync-msi'],

    'steps' => [

        'model' => [
            'label'   => 'Model',
            'source'  => 'public.tblmodel',
            'target'  => 'tblmodel',
            'key'     => 'kd_model',
            'columns' => [
                'kd_model', 'nm_model', 'jenis_kendaraan', 'is_wrs', 'model_year', 'engine_type', 'vehicle_type', 'wmi',
                'hand_over_picture', 'hand_over_picture_ext', 'is_wrs_aftersales',
            ],
        ],

        'dealer' => [
            'label'   => 'Dealer',
            'source'  => 'public.tbldealer',
            'target'  => 'tbldealer',
            'key'     => 'kd_dealer',
            'columns' => ['kd_dealer', 'nm_dealer', 'fk_dealer_region', 'fk_dealer_group', 'is_active'],
        ],

        'category_vehicles' => [
            'label'   => 'Category Vehicle 1',
            'source'  => 'master_aftersales.tblcategory_vehicles',
            'target'  => 'tblcategory_vehicles',
            'key'     => 'kd_category_vehicles',
            'columns' => ['kd_category_vehicles', 'nm_category_vehicles', 'is_active', 'jenis'],
        ],

        'category_2_vehicles' => [
            'label'   => 'Category Vehicle 2',
            'source'  => 'master_aftersales.tblcategory_2_vehicles',
            'target'  => 'tblcategory_2_vehicles',
            'key'     => 'kd_category_2_vehicles',
            'columns' => ['kd_category_2_vehicles', 'nm_category_2_vehicles', 'fk_category_vehicles', 'is_active'],
        ],

        'customer' => [
            'label'   => 'Customer',
            'source'  => 'master_aftersales.tblcustomer',
            'target'  => 'tblcustomer',
            'key'     => 'kd_customer',
            'columns' => [
                'kd_customer', 'nomor_polisi', 'type_customer', 'nama_customer', 'telephone_1', 'telephone_2', 'alamat', 'email',
                'no_vin', 'no_mesin', 'fk_model', 'fk_type', 'fk_color', 'tahun', 'tanggal_penyerahan', 'tanggal_last_service',
                'fk_dealer', 'status_customer', 'nm_pemakai', 'fk_user_approval', 'tgl_approval', 'status_approval',
                'note_approval', 'last_odo_meter', 'fk_religion', 'nm_dpn_pemakai', 'nm_dpn_customer', 'tanggal_lahir',
                'counter_repurchase',
            ],
        ],

        'faktur' => [
            'label'   => 'Faktur',
            'source'  => 'transaksi_sales.tblfaktur',
            'target'  => 'tblfaktur',
            'key'     => 'no_faktur_request',
            'columns' => [
                'no_faktur_request', 'tgl_faktur_request', 'fk_dealer', 'is_sama_customer', 'is_sama_pemilik', 'is_sama_pemesan',
                'pemakai_nm_customer', 'pemakai_kd_telp', 'pemakai_no_telp', 'pemakai_kd_hp', 'pemakai_no_hp', 'pemakai_alamat',
                'pemakai_fk_kelurahan', 'pemakai_tgl_lahir', 'pemakai_jenis_kelamin', 'pemakai_status_perkawinan',
                'pemakai_agama', 'pemakai_warga_negara', 'pemakai_no_id', 'pemakai_no_kitas', 'pemakai_nm_negara',
                'pemakai_fk_occupation', 'pemakai_penghasilan_perbulan', 'pemakai_status', 'pemakai_status_mobil',
                'pemakai_jml_mobil_sebelumnya', 'pemakai_merek_tambahan1', 'pemakai_type_tambahan1', 'pemakai_merek_tambahan2',
                'pemakai_merek_tambahan3', 'pemakai_type_tambahan2', 'pemakai_type_tambahan3', 'pemakai_merek_pengganti',
                'pemakai_type_pengganti', 'pemakai_alasan', 'pemakai_alasan_lainnya', 'fk_spk', 'fk_vin', 'fk_model', 'fk_type',
                'fk_color', 'tgl_berlaku_faktur', 'alasan_reprint', 'fk_customer_perorangan', 'fk_customer_perusahaan',
                'fk_customer_pemerintah', 'fk_user_tandatangan_faktur', 'tgl_print_faktur', 'tgl_direct', 'kita_pickup',
                'cimb_sent', 'remark', 'fk_user_approval', 'tgl_approval', 'status_approval', 'note_approval', 'status',
                'fk_dealer_handover', 'tanggal_handover',
            ],
        ],

        // Langsung setelah tblfaktur: TRUNCATE tblfaktur_log lalu insert ulang dari transaksi_sales.tblfaktur_log.
        // pk_id_log unik di sumber (format Document Numbering yyyymmdd + 20 digit) → dipakai sebagai key pembacaan per blok.
        'faktur_log' => [
            'label'   => 'Faktur Log',
            'source'  => 'transaksi_sales.tblfaktur_log',
            'target'  => 'tblfaktur_log',
            'key'     => 'pk_id_log',
            'columns' => [
                'pk_id_log',
                'no_faktur_request', 'tgl_faktur_request', 'fk_dealer', 'is_sama_customer', 'is_sama_pemilik', 'is_sama_pemesan',
                'pemakai_nm_customer', 'pemakai_kd_telp', 'pemakai_no_telp', 'pemakai_kd_hp', 'pemakai_no_hp', 'pemakai_alamat',
                'pemakai_fk_kelurahan', 'pemakai_tgl_lahir', 'pemakai_jenis_kelamin', 'pemakai_status_perkawinan',
                'pemakai_agama', 'pemakai_warga_negara', 'pemakai_no_id', 'pemakai_no_kitas', 'pemakai_nm_negara',
                'pemakai_fk_occupation', 'pemakai_penghasilan_perbulan', 'pemakai_status', 'pemakai_status_mobil',
                'pemakai_jml_mobil_sebelumnya', 'pemakai_merek_tambahan1', 'pemakai_type_tambahan1', 'pemakai_merek_tambahan2',
                'pemakai_merek_tambahan3', 'pemakai_type_tambahan2', 'pemakai_type_tambahan3', 'pemakai_merek_pengganti',
                'pemakai_type_pengganti', 'pemakai_alasan', 'pemakai_alasan_lainnya', 'fk_spk', 'fk_vin', 'fk_model', 'fk_type',
                'fk_color', 'tgl_berlaku_faktur', 'alasan_reprint', 'fk_customer_perorangan', 'fk_customer_perusahaan',
                'fk_customer_pemerintah', 'fk_user_tandatangan_faktur', 'tgl_print_faktur', 'tgl_direct', 'kita_pickup',
                'cimb_sent', 'remark', 'fk_user_approval', 'tgl_approval', 'status_approval', 'note_approval', 'status',
                'fk_dealer_handover', 'tanggal_handover',
                'log_action_userid', 'log_action_username', 'log_action_date', 'log_action_mode',
            ],
        ],

        'kpi' => [
            'label'   => 'KPI',
            'source'  => 'transaksi_aftersales.tblkpi',
            'target'  => 'tblkpi',
            'key'     => 'kd_kpi',
            // Hanya KPI mulai tanggal ini (tanggal_faktur kosong tidak ikut). Sama dengan batas di sp_rpt_retention_report_old.
            'where'   => [['tanggal_faktur', '>=', env('SYNC_INITIAL_AFSEL_KPI_FROM', '2017-01-01') . ' 00:00:00']],
            'columns' => [
                'kd_kpi', 'fk_work_planning', 'fk_dealer', 'fk_customer', 'fk_category_1_vehicles', 'fk_category_2_vehicles',
                'washing', 'customer_request', 'tanggal_faktur',
                'labor_sales', 'part_sales', 'fk_engine_oli', 'qty_engine_oli', 'total_engine_oli', 'fk_transmisi_oli',
                'qty_transmisi_oli', 'total_transmisi_oli', 'qty_tire_sales', 'hrg_tire_sales', 'qty_battery_sales',
                'hrg_battery_sales', 'aksesoris', 'chemical_sales', 'other_sales', 'srt', 'tgl_selesai_aktual',
                'labor_sales_2', 'part_sales_2', 'fk_engine_oli_2', 'qty_engine_oli_2', 'total_engine_oli_2', 'fk_transmisi_oli_2',
                'qty_transmisi_oli_2', 'total_transmisi_oli_2', 'qty_tire_sales_2', 'hrg_tire_sales_2', 'qty_battery_sales_2',
                'hrg_battery_sales_2', 'aksesoris_2', 'chemical_sales_2', 'other_sales_2', 'srt_2', 'tgl_selesai_aktual_2',
                'labor_sales_3', 'part_sales_3', 'fk_engine_oli_3', 'qty_engine_oli_3', 'total_engine_oli_3', 'fk_transmisi_oli_3',
                'qty_transmisi_oli_3', 'total_transmisi_oli_3', 'qty_tire_sales_3', 'hrg_tire_sales_3', 'qty_battery_sales_3',
                'hrg_battery_sales_3', 'aksesoris_3', 'chemical_sales_3', 'other_sales_3', 'srt_3', 'tgl_selesai_aktual_3',
                'pro_active_customer_contact', 'fixed_appointments_before_customer_visit', 'interactive_reception',
                'fixed_repair_price_before_service', 'part_pre_picking_before_scheduled_service',
                'all_parts_available_from_warehouse', 'invoice_ready_before_vehicles_return',
                'explanation_of_work_done_on_vehicle', 'follow_up_call_within_5_days', 'repeated_repair',
                'counter_follow_up', 'counter_reminder', 'tgl_follow_up', 'status_konfirmasi_1_follow_up', 'return_job_booking',
                'fk_booking', 'status_konfirmasi_2_follow_up', 'catatan_follow_up', 'tgl_reminder', 'status_konfirmasi_reminder',
                'fk_booking_reminder', 'alasan_1_reminder', 'alasan_2_reminder', 'catatan_reminder', 'reschedule_reminder',
                'tgl_akan_di_follow_dari', 'tgl_akan_di_follow_sampai', 'tgl_akan_di_reminder', 'odo_reminder',
                'no_polisi_terakhir', 'is_backdate_kpi', 'catatan_service',
                'pertanyaan_1', 'pertanyaan_2', 'pertanyaan_3', 'pertanyaan_4', 'pertanyaan_5', 'pertanyaan_6', 'pertanyaan_7',
                'pertanyaan_8', 'pertanyaan_9', 'pertanyaan_10',
                'jawaban_1', 'jawaban_2', 'jawaban_3', 'jawaban_4', 'jawaban_5', 'jawaban_6', 'jawaban_7', 'jawaban_8',
                'jawaban_9', 'jawaban_10',
                'jenis_jawaban_1', 'jenis_jawaban_2', 'jenis_jawaban_3', 'jenis_jawaban_4', 'jenis_jawaban_5',
                'jenis_jawaban_6', 'jenis_jawaban_7', 'jenis_jawaban_8', 'jenis_jawaban_9', 'jenis_jawaban_10',
                'status_update_nomor_tlp', 'service_type', 'uploaded_to_msi',
            ],
        ],
    ],
];

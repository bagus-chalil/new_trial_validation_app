<?php

// Master data terpusat FG / Bulk / Packaging Material (Trial Validation v2.0 Tahap M).
return [
    'head_title' => 'Master FG, Bulk, PM',
    'title' => 'Master FG, Bulk, dan Packaging Material',
    'description' => 'Satu sumber data untuk kode FG, Bulk, dan PM. IPC memakai data yang sama dan menulis ke sini lewat halaman Master Produk-nya.',
    'readonly_note' => 'Anda dapat melihat data ini. Hanya PIE dan Admin yang dapat mengubahnya.',

    'tabs' => ['fg' => 'Finished Good', 'bulk' => 'Bulk', 'pm' => 'Packaging Material'],

    'filters' => [
        'search' => 'Cari kode atau nama',
        'status' => 'Status',
        'all' => 'Semua',
        'active' => 'Aktif',
        'inactive' => 'Nonaktif',
        'unverified' => 'Belum terverifikasi',
        'apply' => 'Terapkan',
    ],

    'columns' => [
        'fg_code' => 'Kode FG',
        'name' => 'Nama',
        'brand_customer' => 'Brand',
        'product_type' => 'Tipe Produk',
        'bulks' => 'Bulk',
        'pms' => 'PM',
        'bom' => 'BOM',
        'status' => 'Status',
        'source' => 'Sumber',
        'action' => 'Aksi',
        'bulk_code' => 'Kode Bulk',
        'fg_count' => 'Dipakai di FG',
        'pm_code' => 'Kode PM',
        'pm_type' => 'Jenis',
        'supplier' => 'Supplier',
        'uom' => 'Satuan',
        'description' => 'Deskripsi / spesifikasi',
    ],

    'status' => [
        'active' => 'Aktif',
        'inactive' => 'Nonaktif',
        'verified' => 'Terverifikasi iERP',
        'unverified' => 'Belum terverifikasi',
    ],

    'source' => ['manual' => 'Input manual', 'ipc_seed' => 'Awal dari IPC', 'ierp' => 'iERP', 'ipc_app' => 'Aplikasi IPC'],
    'pm_types' => ['primary' => 'Primer', 'secondary' => 'Sekunder', 'tertiary' => 'Tersier'],

    'actions' => [
        'add_fg' => 'Tambah FG',
        'add_bulk' => 'Tambah Bulk',
        'add_pm' => 'Tambah PM',
        'edit' => 'Ubah',
        'save' => 'Simpan',
        'activate' => 'Aktifkan',
        'deactivate' => 'Nonaktifkan',
    ],

    'form' => [
        'fg_title_create' => 'Tambah Finished Good',
        'fg_title_edit' => 'Ubah Finished Good',
        'bulk_title_create' => 'Tambah Bulk',
        'bulk_title_edit' => 'Ubah Bulk',
        'pm_title_create' => 'Tambah Packaging Material',
        'pm_title_edit' => 'Ubah Packaging Material',
        'bulk_codes' => 'Kode Bulk',
        'bulk_codes_hint' => 'Pisahkan dengan koma, spasi, atau baris baru. Kode yang belum ada dibuat otomatis. Kode pertama menjadi bulk utama.',
        'pm_codes' => 'Packaging Material',
        'pm_placeholder' => 'Pilih PM',
        'pm_search' => 'Cari PM',
        'pm_empty' => 'PM tidak ditemukan. Tambahkan dulu di tab Packaging Material.',
        'bom' => 'Summarize BOM',
        'bom_hint' => 'Bulk pertama menjadi bulk utama. Kode Bulk/PM yang belum ada di master dibuat otomatis saat BOM ditempel dari iERP; pada input per baris, kode PM dipilih dari tab Packaging Material.',
        'bom_mode_paste' => 'Tempel dari iERP',
        'bom_mode_rows' => 'Input per baris',
        'bom_paste_placeholder' => "Tempel BOM dari iERP di sini, contoh:\n6729050033 MOL Moell ... Sunscreen\n6729050087S0 MOL Moell ... 30g #Master Box",
        'bom_paste_hint' => 'Kode Bulk (10 digit) dan PM (12 karakter) dibaca otomatis; teks setelah # menjadi komponen PM.',
        'bom_paste_replace_hint' => 'Kalau diisi, BOM FG ini diganti dengan hasil tempelan. Biarkan kosong untuk mempertahankan BOM sekarang.',
        'bom_kind' => 'Jenis',
        'bom_bulk' => 'Bulk',
        'bom_pm' => 'PM',
        'bom_code' => 'Kode',
        'bom_bulk_placeholder' => 'Kode bulk',
        'bom_add_bulk' => 'Tambah Bulk',
        'bom_add_pm' => 'Tambah PM',
        'bom_remove' => 'Hapus baris',
        'bom_empty' => 'Belum ada Bulk / PM.',
        'bom_more' => '+:count PM lainnya',
        'code_locked' => 'Kode tidak dapat diubah.',
        'unverified_hint' => 'FG baru berstatus belum terverifikasi sampai kodenya cocok dengan daftar resmi iERP.',
        'none' => 'Belum diatur',
    ],

    'toast' => [
        'created' => ':code ditambahkan.',
        'saved' => ':code disimpan.',
    ],

    'validation' => [
        'dummy_fg' => 'Kode FG dummy tidak boleh masuk master.',
        'fg_exists' => 'Kode FG ini sudah ada.',
        'bulk_exists' => 'Kode Bulk ini sudah ada.',
        'pm_exists' => 'Kode PM ini sudah ada.',
        'code_locked' => 'Kode tidak dapat diubah saat mengubah data.',
    ],

    'empty' => 'Belum ada data.',
    'item_label' => 'data',
    'add_from_assessment' => 'FG belum ada? Tambahkan di Master FG',
    'add_from_assessment_ask' => 'FG belum ada? Minta PIE / Admin menambahkannya di Master FG.',
];

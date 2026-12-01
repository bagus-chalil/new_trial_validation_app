<?php

// Strings shared across the whole UI (navigation, header, statuses, generic
// actions). Page-specific strings live in their own group file.
return [
    'language' => 'Bahasa',

    'nav' => [
        'overview' => 'Ringkasan',
        'validation' => 'Validasi',
        'numbering' => 'Penomoran',
        'trials' => 'Trial',
        'results' => 'Hasil',
        'report' => 'Laporan',
        'master_data' => 'Master Data',
        'user_management' => 'Manajemen Pengguna',
        'system' => 'Sistem',
        'dashboard' => 'Dashboard',
        'monitoring' => 'Seluruh Trial',
        'journey' => 'Product Journey',
        'assessment' => 'Validation Assessment',
        'validation_plan' => 'Validation Plan',
        'improve_next' => 'Improve Next Batch',
        'my_work' => 'Pekerjaan Saya',
        'tracking' => 'Pemantauan Proses',
        'need_review' => 'Perlu Ditinjau',
        'need_approval' => 'Perlu Disetujui',
        'need_revision' => 'Perlu Revisi',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
        'reports' => 'Laporan',
        'central_master' => 'Master FG, Bulk, PM',
        'machines' => 'Master Mesin',
        'products' => 'Produk',
        'parameters' => 'Parameter',
        'masters' => 'Master',
        'users' => 'Pengguna',
        'access_rights' => 'Hak Akses',
        'line_configuration' => 'Konfigurasi Line',
        'notifications' => 'Notifikasi',
        'trash' => 'Tempat Sampah',
        'archive' => 'Arsip',
        'activity_logs' => 'Log Aktivitas',
        'bot_questions' => 'Pertanyaan Bot',
        'projects' => 'Project',
        'project_portfolio' => 'Portofolio',
        'project_quotations' => 'Keuangan',
        'project_tab_quotations' => 'Quotation',
        'project_tab_list' => 'Daftar',
        'project_toolings_menu' => 'Check Tooling',
        'project_purchase_orders' => 'Purchase Order',
        'project_tab_dashboard' => 'Dashboard',
        'project_gantt' => 'Gantt',
        'project_improvements' => 'Improvement',
        'project_toolings' => 'Check Tooling',
        'project_tooling_report' => 'Check Tooling Report',
        'project_tooling_queue' => 'Antrean Cek Tooling',
        'old_app' => 'Aplikasi Lama',
        'open_old_app' => 'Buka Aplikasi Lama',
    ],

    'user_menu' => [
        'settings' => 'Pengaturan',
        'logout' => 'Keluar',
    ],

    'breadcrumb' => [
        'trials' => 'Trial',
        'status_trials' => 'Trial :status',
        'new_trial' => 'Trial Baru',
        'edit_trial' => 'Ubah Formulir Trial',
        'validation' => 'Validasi',
        'attachments' => 'Lampiran',
        'review' => 'Peninjauan',
        'trial_report' => 'Laporan Trial',
        'trial_detail' => 'Detail Trial',
        'settings' => 'Pengaturan',
    ],

    // Workflow status values stored in trials_header.progress_status. The
    // stored values never change (shared with the legacy app); only the label.
    'status' => [
        'draft' => 'Draft',
        'in_review' => 'In Review',
        'ready_for_approval' => 'Ready for Approval',
        'approved' => 'Approved',
        'need_revision' => 'Need Revision',
        'rejected' => 'Rejected',
    ],

    'process' => [
        'revision_back_to_draft' => 'Revisi (kembali ke Draft)',
    ],

    'wizard' => [
        'header' => 'Informasi Header',
        'validation' => 'Validasi',
        'weighing_packaging' => 'Penimbangan (Packaging)',
        'weighing_filling' => 'Penimbangan (Filling)',
        'attachments' => 'Lampiran',
        'review' => 'Tinjau & Kirim',
        'completed' => 'Formulir selesai',
        'step_of' => 'Langkah :current dari :total',
    ],

    'actions' => [
        'row_actions' => 'Aksi',
        'search' => 'Cari',
        'reset' => 'Atur Ulang',
        'cancel' => 'Batal',
        'confirm' => 'Konfirmasi',
        'previous' => 'Sebelumnya',
        'next' => 'Berikutnya',
        'back' => 'Kembali',
        'view_all' => 'Lihat semua',
        'view_detail' => 'Lihat Detail',
    ],

    'filter' => [
        'search_placeholder' => 'Cari...',
        'all' => 'Semua :label',
        'active' => 'Filter aktif:',
        'remove' => 'Hapus filter :label',
    ],

    'combobox' => [
        'placeholder' => 'Pilih...',
        'search' => 'Cari...',
        'empty' => 'Tidak ada hasil.',
        'remove' => 'Hapus :label',
        'selected' => ':count dipilih',
    ],

    'image_preview' => [
        'view' => 'Lihat detail gambar :name',
        'zoom' => 'Perbesar gambar',
        'close_hint' => 'Klik di luar gambar atau tekan Escape untuk menutup.',
        'zoom_out' => 'Perkecil',
        'zoom_in' => 'Perbesar',
        'fit' => 'Pas',
        'fit_title' => 'Sesuaikan dengan layar',
        'reset' => 'Atur Ulang',
        'reset_title' => 'Kembalikan ke tampilan awal (pas layar, tanpa rotasi)',
        'rotate_left' => 'Putar kiri',
        'rotate_right' => 'Putar kanan',
    ],

    'pagination' => [
        'summary' => 'Halaman :current dari :last (:total :items)',
    ],
];

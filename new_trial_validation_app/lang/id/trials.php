<?php

// Trial lists (per-status + tracking), the shared trials table, and the
// Need Review / Need Approval queues.
return [
    'legacy_badge' => 'Data lama',
    'table' => [
        'trial_code' => 'Kode Trial',
        'product_name' => 'Nama Produk',
        'finish_good_code' => 'Finish Good Code',
        'product_type' => 'Packaging Type',
        'validation_scope' => 'Jenis Trial',
        'status' => 'Status',
        'progress' => 'Progres',
        'created_at' => 'Tanggal Dibuat',
        'pending_with' => 'Menunggu Tindakan',
        'actions' => 'Aksi',
        'edit' => 'Ubah',
        'delete' => 'Hapus',
        'delete_title' => 'Hapus draft trial ini?',
        'delete_description' => ':code akan dipindahkan ke Tempat Sampah. Admin dapat memulihkannya dari menu Tempat Sampah.',
        'delete_pending' => 'Pending delete',
        'delete_req' => 'Ajukan hapus',
        'delete_req_title' => 'Ajukan penghapusan trial ini?',
        'delete_req_desc' => ':code sudah keluar dari Draft, sehingga penghapusan perlu disetujui Admin.',
        'delete_reason' => 'Alasan (wajib)',
        'delete_approve' => 'Setujui hapus',
        'delete_reject' => 'Tolak hapus',
        'delete_ap_title' => 'Setujui penghapusan trial ini?',
        'delete_ap_desc' => ':code akan dipindahkan ke Tempat Sampah. Admin dapat memulihkannya dari menu Tempat Sampah.',
        'delete_rj_title' => 'Tolak permintaan hapus?',
        'delete_rj_desc' => ':code tetap seperti semula.',
        'archive' => 'Arsipkan',
        'archive_title' => 'Arsipkan trial ini?',
        'archive_description' => ':code akan disembunyikan dari daftar trial biasa. Data tetap utuh dan bisa dikeluarkan lagi dari menu Arsip.',
        'empty' => 'Tidak ada trial yang sesuai dengan filter ini.',
        'item_label' => 'trial',
    ],

    'list' => [
        'new_trial' => 'Trial Baru',
        'search_placeholder' => 'Kode trial, produk, kode FG, jenis trial, mesin',
        'empty' => 'Tidak ada trial pada halaman ini.',
        'filters' => [
            'search' => 'Pencarian',
            'status' => 'Status',
            'product_type' => 'Packaging Type',
            'validation_scope' => 'Jenis Trial',
            'all_validation_scopes' => 'Semua jenis trial',
            'date_from' => 'Tanggal Dari',
            'date_to' => 'Tanggal Sampai',
            'chip_from' => 'Dari',
            'chip_to' => 'Sampai',
        ],
        'groups' => [
            'approved' => [
                'title' => 'Trial Approved',
                'subtitle' => 'Daftar trial yang telah disetujui.',
            ],
            'tracking' => [
                'title' => 'Pemantauan Proses',
                'subtitle' => 'Pantau seluruh trial yang sedang berjalan (In Review dan Ready for Approval). Halaman ini hanya untuk pemantauan; tindakan review dan approval dilakukan melalui menu Perlu Ditinjau dan Perlu Disetujui.',
            ],
            'need_revision' => [
                'title' => 'Trial Need Revision',
                'subtitle' => 'Trial yang dikembalikan kepada Staff untuk direvisi.',
            ],
            'rejected' => [
                'title' => 'Trial Rejected',
                'subtitle' => 'Trial yang telah ditolak secara final.',
            ],
            'draft' => [
                'title' => 'Trial Draft',
                'subtitle' => 'Trial yang masih berstatus draft.',
            ],
        ],
    ],

    'queue' => [
        'search_placeholder' => 'Cari kode trial atau produk',
        'trial' => 'Trial',
        'product' => 'Produk',
        'product_type' => 'Packaging Type',
        'status' => 'Status',
    ],

    'reviews' => [
        'title' => 'Perlu Ditinjau',
        'description' => 'Trial yang perlu ditinjau oleh departemen Anda. Seluruh departemen yang terlibat dapat melakukan review melalui halaman ini.',
        'round' => 'Putaran',
        'reviewer' => 'Peninjau',
        'comment' => 'Komentar',
        'action' => 'Tinjau & Review',
        'empty' => 'Tidak ada review yang tertunda.',
        'item_label' => 'review',
        'status' => [
            'pending' => 'Pending',
            'reviewed' => 'Reviewed',
        ],
    ],

    'approvals' => [
        'title' => 'Perlu Disetujui',
        'description' => 'Daftar trial yang menunggu tindakan Anda sebagai approver. Trial yang sudah Anda putuskan atau ditugaskan ke orang lain tidak ditampilkan.',
        'approver' => 'Approver',
        'action' => 'Tinjau & Putuskan',
        'line_config_title' => 'Line Configuration menunggu tanda tangan Anda',
        'line_config_description' => 'Trial yang laporan Line Configuration-nya menunggu tanda tangan Anda.',
        'line_config_stage' => 'Menunggu tanda tangan Anda',
        'line_config_stage_badge' => 'Giliran Anda: :stage',
        'final_title' => 'Trial menunggu keputusan akhir Anda',
        'final_description' => 'Hanya trial yang ditugaskan kepada Anda sebagai approver yang tampil di sini.',
        'sign_action' => 'Tinjau & Tanda Tangan',
        'summary' => ':count menunggu tindakan Anda',
        'empty' => 'Tidak ada trial yang menunggu approval dari Anda.',
    ],

    'mixing_queue' => [
        'title' => 'Mixing menunggu Anda',
        'description' => 'Mixing yang menunggu tindakan Anda di antrean ini.',
        'action' => 'Buka Mixing',
        'batch' => 'Batch',
    ],
];

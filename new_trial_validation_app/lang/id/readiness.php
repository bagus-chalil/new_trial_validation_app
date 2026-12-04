<?php

return [
    'title' => 'Kesiapan Produk',
    'description' => 'Satu baris per FG Code: kesiapan PIE, Trial, IM, dan IPC. Klik sel atau buka baris untuk melihat dokumen sumbernya.',
    'search' => 'Cari FG Code atau nama produk',
    'ipc_unavailable' => 'Data IPC tidak dapat dibaca saat ini. Kolom IPC tidak ditampilkan lengkap.',
    'empty' => 'Belum ada FG yang cocok dengan filter ini.',
    'cards' => [
        'tracked' => 'FG dipantau',
        'trial_in_review' => 'Trial berjalan',
        'im_effective' => 'IM efektif',
        'ipc_active' => 'IPC aktif',
    ],
    'columns' => [
        'fg' => 'FG Code',
        'pie' => 'Validasi',
        'trial' => 'Trial',
        'im' => 'IM',
        'ipc' => 'IPC',
    ],
    'filters' => [
        'risk' => 'Risk',
        'cohort' => 'Kohort',
    ],
    'cohort' => [
        'eligible' => 'Eligible',
        'historical' => 'Historis',
    ],
    'state' => [
        'pie' => [
            'na' => 'N/A',
            'none' => 'Belum ada plan',
            'in_progress' => 'Berjalan',
            'ready' => 'Siap',
        ],
        'trial' => [
            'na' => 'N/A',
            'pending' => 'Belum disubmit',
            'in_review' => 'Dalam review',
            'revision' => 'Perlu revisi',
            'rejected' => 'Ditolak',
            'waiting_client' => 'Menunggu client',
            'fail' => 'Fail',
            'pass' => 'Pass',
            'pass_client' => 'Pass dengan approval client',
        ],
        'im' => [
            'not_issued' => 'Belum terbit',
            'draft' => 'Draft',
            'in_review' => 'Dalam review',
            'scheduled' => 'Terjadwal',
            'effective' => 'Efektif',
            'superseded' => 'Digantikan',
        ],
        'ipc' => [
            'unavailable' => 'Tidak tersedia',
            'not_started' => 'Belum mulai',
            'active' => 'Aktif',
            'complete' => 'Selesai',
        ],
    ],
    'detail' => [
        'cases' => 'Case',
        'trials' => 'Trial',
        'attempts' => ':count percobaan',
        'im_revisions' => 'Revisi IM',
        'ipc_batches' => 'Batch IPC',
        'ipc_summary' => ':total batch, :active aktif',
        'ipc_last' => 'Terakhir: :batch (:stage)',
        'ipc_issues' => 'Outcome IM: :fail FAIL, :review REVIEW',
        'ipc_note' => 'Detail batch dan Run ID ada di halaman Case.',
        'none' => 'Tidak ada data sumber.',
    ],

    'low_risk' => [
        'title' => 'Low Risk (dikelola terpisah)',
        'total' => 'FG Low Risk',
        'no_trial' => 'Tanpa trial',
        'avoided' => 'Validasi dikurangi',
        'hint' => 'Dikurangi = FG Low Risk tanpa trial yang sudah dipakai (IM efektif atau ada batch IPC).',
    ],
    'loops_open' => ':count loop terbuka',
];

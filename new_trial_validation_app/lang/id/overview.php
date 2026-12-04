<?php

// Quality Overview. The `facts.*` sentences are sent (as facts) to the Vision Service, so keep them
// plain, one statement each, and free of names of people.
return [
    'title' => 'Quality Overview',
    'subtitle' => 'Satu layar untuk seluruh siklus mutu: PIE, Trial, IM, dan IPC. Semua angka dihitung dari transaksi sumber.',
    'open_readiness' => 'Buka Kesiapan Produk',
    'open_journey' => 'Product Journey',
    'ipc_unavailable' => 'Data IPC tidak dapat dibaca saat ini. Angka IPC belum lengkap.',
    'updated' => 'Diperbarui :time',

    'kpi' => [
        'tracked' => 'FG dipantau',
        'trial' => 'Trial berjalan',
        'im' => 'IM efektif',
        'ipc' => 'IPC aktif',
        'attention' => 'Perlu perhatian',
        'loops' => 'Feedback loop terbuka',
        'ipc_issue' => 'Hasil IPC FAIL / REVIEW',
        'low_risk' => 'Low Risk tanpa trial penuh',
    ],

    'lifecycle' => [
        'title' => 'Siklus mutu',
        'subtitle' => 'Sebaran status FG di tiap tahap. Klik tahap untuk membuka matriks yang sudah terfilter.',
        'pie' => 'PIE Project',
        'trial' => 'Trial Validation',
        'im' => 'Instruksi Mutu (QA)',
        'ipc' => 'In-Process Control',
        'feedback' => 'Quality Surveillance: Deviation / NCR → Assessment → Improvement → Revalidasi → Revisi IM (bersyarat)',
    ],

    'health' => [
        'title' => 'Kesehatan alur',
        'hint' => 'Rata-rata porsi FG yang sudah melewati tiap gerbang. Alat bantu baca, bukan KPI resmi.',
        'gate' => [
            'pie' => 'Plan siap',
            'trial' => 'Trial lulus',
            'im' => 'IM efektif',
            'ipc' => 'IPC berjalan',
        ],
    ],

    'attention' => [
        'title' => 'Perlu perhatian',
        'subtitle' => 'Aturan sederhana yang dihitung dari data, bukan tebakan AI.',
        'empty' => 'Tidak ada hal yang perlu perhatian saat ini.',
        'more' => '+:count FG lain',
        'severity' => ['high' => 'Tinggi', 'medium' => 'Sedang', 'low' => 'Info'],
        'ipc_fail' => [
            'title' => 'Hasil IPC FAIL',
            'hint' => 'Ada run IPC dengan hasil aturan IM FAIL. Periksa dan pertimbangkan feedback loop.',
        ],
        'ipc_without_im' => [
            'title' => 'IPC berjalan tanpa IM efektif',
            'hint' => 'Run aktif, tetapi tidak ada IM efektif untuk dipin.',
        ],
        'loop_open' => [
            'title' => 'Feedback loop terbuka',
            'hint' => 'Ada tindak lanjut mutu yang belum ditutup.',
        ],
        'trial_stuck' => [
            'title' => 'Trial perlu tindak lanjut',
            'hint' => 'Trial terakhir perlu revisi, ditolak, atau fail.',
        ],
        'ready_for_im' => [
            'title' => 'Siap dibuatkan IM',
            'hint' => 'Trial sudah lulus, tetapi IM belum terbit.',
        ],
        'ready_for_ipc' => [
            'title' => 'IM efektif, IPC belum mulai',
            'hint' => 'Produk siap diproduksi dengan IM efektif.',
        ],
    ],

    'ai' => [
        'title' => 'Pantauan AI',
        'subtitle' => 'Membaca angka di atas dalam bahasa biasa. Hanya membantu membaca; AI tidak menghitung dan tidak memutuskan.',
        'button' => 'Tulis ringkasan AI',
        'button_again' => 'Tulis ulang',
        'busy' => 'AI sedang membaca...',
        'wait_hint' => 'Bisa sampai 1-2 menit (server AI memproses satu per satu).',
        'label' => 'Ringkasan AI (saran)',
        'disabled' => 'Ringkasan AI belum diaktifkan di server ini. Daftar "Perlu perhatian" tetap berlaku.',
        'cached' => 'Dari ringkasan terakhir (data belum berubah)',
    ],

    'facts' => [
        'tracked' => 'Ada :count FG yang dipantau.',
        'stages' => 'Trial berjalan di :trial FG, IM efektif di :im FG, dan IPC aktif di :ipc FG.',
        'health' => 'Skor kesehatan alur (rata-rata porsi FG yang lolos tiap gerbang) adalah :score dari 100.',
        'ipc_unavailable' => 'Data IPC tidak dapat dibaca saat ini, sehingga angka IPC belum lengkap.',
        'loops' => 'Ada :count feedback loop mutu yang masih terbuka.',
        'ipc_outcomes' => 'Hasil IPC terhadap IM: :fail FAIL dan :review REVIEW.',
        'attention' => ':label: :count FG (contoh kode: :codes).',
        'no_attention' => 'Tidak ada FG yang memenuhi aturan perhatian.',
        'watch' => ':count trial menunggu lebih lama dari batas lambat yang dipelajari dari riwayat (contoh kode: :codes).',
    ],

    // Pemantau proses: advisory saja, tanpa notifikasi otomatis.
    'watch' => [
        'title' => 'Pemantau proses',
        'subtitle' => 'Trial yang menunggu lebih lama dari 90% kasus sebelumnya di tahap yang sama. Hanya catatan untuk dilihat, tidak mengirim notifikasi.',
        'empty' => 'Tidak ada trial yang menunggu lebih lama dari biasanya.',
        'no_baseline' => 'Belum ada riwayat yang cukup untuk membandingkan lama proses.',
        'review' => 'Menunggu review :department',
        'approval' => 'Menunggu approval akhir',
        'waited' => 'sudah :hours jam',
        'usual' => 'batas lambat :slow jam, biasanya :typical jam',
        'more' => '+:count trial lain',
        'stalled' => 'Macet lama: :count trial menunggu lebih dari :ratio kali batas lambat (sering data lama, perlu dibersihkan atau dicek).',
        'stalled_more' => '+:count trial macet lain',
        'empty_recent' => 'Tidak ada trial yang baru melewati batas lambat.',
    ],
];

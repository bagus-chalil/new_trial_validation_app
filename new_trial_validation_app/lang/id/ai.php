<?php

// Rule-based trial bot: answer templates (App\Services\Ai\Bot\BotAnswerComposer).
// Placeholders use :name. Every key must exist in id/en/ko.
return [
    'title' => 'Asisten Trial',

    'answers' => [
        'my_queue' => [
            'intro' => 'Ringkasan pekerjaan Anda saat ini:',
            'draft' => ':count trial Draft yang perlu Anda lanjutkan.',
            'need_revision' => ':count trial Need Revision yang perlu Anda perbaiki.',
            'in_progress' => ':count trial Anda sedang berjalan (In Review / Ready for Approval), tidak ada aksi dari Anda.',
            'pending_reviews' => ':count review menunggu Anda.',
            'pending_approvals' => ':count trial menunggu approval Anda.',
            'empty' => 'Tidak ada pekerjaan yang menunggu Anda saat ini.',
        ],

        'trials_by_status' => [
            'total' => 'Ada :total trial:filter.',
            'none' => 'Tidak ada trial yang cocok:filter.',
            'latest' => 'Terbaru:',
            'filter_status' => ' dengan status :status',
            'filter_type' => ' untuk jenis produk :type',
            'more' => '(menampilkan :shown teratas)',
        ],

        'trial_status' => [
            'found' => 'Trial :code (:product): status :status, tahap :step.',
            'pending_with' => 'Saat ini menunggu :who.',
            'revision' => 'Revisi ke-:no.',
            'not_found' => 'Trial :code tidak ditemukan atau Anda tidak memiliki akses.',
        ],

        'stuck_trials' => [
            'total' => 'Ada :total trial yang tidak bergerak lebih dari :days hari.',
            'none' => 'Tidak ada trial yang tertahan lebih dari :days hari.',
            'item' => ':code (:product) - :status, menunggu :who, terakhir diperbarui :date',
            'nobody' => 'belum ada penerima',
        ],

        'not_ok_hotspots' => [
            'intro' => 'Parameter yang paling sering NOT OK:',
            'item' => ':type / :parameter: :count dari :total trial (:rate%)',
            'none' => 'Belum ada pola NOT OK yang cukup kuat untuk dilaporkan (butuh minimal 5 trial per kelompok).',
            'scope' => 'Berdasarkan pembelajaran otomatis dari data trial lampau.',
        ],

        'weighing_norm' => [
            'found' => 'Untuk :type bagian :section, sebaran normal antar sampel timbangan (koefisien variasi) sekitar :median%. Di atas :high% dianggap tidak wajar. Berdasarkan :n trial, keyakinan :confidence.',
            'none' => 'Belum ada norma timbangan yang cukup andal untuk :type bagian :section (butuh minimal 5 trial yang benar-benar menimbang).',
            'need_type' => 'Sebutkan jenis produk dan bagiannya, contoh: "sebaran timbangan Tube Packaging".',
        ],

        'summary' => [
            'intro' => 'Ringkasan trial yang bisa Anda lihat: total :total (:filling filling, :mixing mixing).',
            'none' => 'Belum ada trial yang bisa Anda lihat.',
        ],

        'my_trials' => [
            'total' => 'Anda membuat :total trial:filter.',
            'none' => 'Anda belum membuat trial:filter.',
        ],

        'latest_trials' => [
            'intro' => ':count trial terbaru:filter:',
            'none' => 'Tidak ada trial yang cocok:filter.',
        ],

        'search_trials' => [
            'total' => ':total trial cocok dengan ":keyword":',
            'none' => 'Tidak ada trial yang cocok dengan ":keyword" (atau Anda tidak punya akses).',
        ],

        'trial_not_ok' => [
            'intro' => 'Trial :code punya :count parameter NOT OK dari :total yang diperiksa:',
            'item' => ':parameter - hasil: :result; catatan: :remark',
            'none' => 'Trial :code tidak punya parameter NOT OK.',
            'not_validated' => 'Trial :code belum memiliki hasil validasi.',
        ],

        'trial_reviews' => [
            'intro' => 'Status review trial :code (putaran :round):',
            'done' => ':dept: sudah direview oleh :who pada :date',
            'pending' => ':dept: belum direview, menunggu :who',
            'none' => 'Trial :code belum diajukan untuk review.',
        ],

        'step_duration' => [
            'intro' => 'Lama proses tiap tahap (dipelajari dari trial lampau, biasanya / lambat):',
            'item' => ':stage:scope: biasanya :typical, dianggap lambat di atas :slow (:n trial)',
            'stages' => [
                'prepare' => 'Persiapan trial (dibuat sampai diajukan)',
                'review' => 'Review department',
                'approval' => 'Approval akhir',
            ],
            'hours' => ':n jam',
            'days' => ':n hari',
            'none' => 'Belum ada data durasi yang cukup andal (butuh minimal 5 trial per tahap).',
            'scope' => 'Berdasarkan pembelajaran otomatis dari data trial lampau.',
        ],

        'how_to' => [
            'choose' => 'Cara apa yang ingin Anda ketahui? Coba salah satu contoh ini:',
            'topics' => [
                'create_trial' => "Cara membuat trial baru:\n1. Buka menu Trials > New Trial.\n2. Isi data header (produk, scope, mesin, batch, dll.) lalu klik Simpan & Lanjutkan.\n3. Lanjutkan berurutan: Validation, Weighing Packaging, Weighing Filling, Attachments, lalu Review & Submit.",
                'validation' => "Cara mengisi Validation:\n1. Pilih keputusan tiap parameter: OK, NOT OK, atau N/A.\n2. Untuk NOT OK, hasil dan catatan wajib diisi.\n3. Semua parameter harus terisi, lalu Simpan.",
                'weighing' => "Cara mengisi Weighing (Packaging lalu Filling):\n1. Isi berat tiap sampel (angka, tidak negatif). Gunakan Add Sample bila perlu lebih banyak.\n2. Bila bagian ini tidak ditimbang, centang Skip.\n3. Simpan untuk lanjut ke bagian berikutnya.",
                'attachments' => "Cara melampirkan foto:\n1. Buka langkah Attachments, pilih kategori.\n2. Pilih foto (JPG/PNG/WEBP/GIF, maks. 10 MB per file) lalu Upload.\n3. Foto bisa dihapus selama trial masih bisa diedit.",
                'submit_review' => "Cara mengajukan review:\n1. Pastikan Validation sudah lengkap, lalu buka langkah Review & Submit.\n2. Centang department reviewer dan pilih orang yang mereview, lalu pilih approver.\n3. Klik Submit for Review.",
                'do_review' => "Cara melakukan review:\n1. Buka menu Need Review dan klik trial yang menunggu Anda.\n2. Pelajari data di halaman Report Summary.\n3. Tulis komentar review di bagian review lalu kirim.",
                'approve' => "Cara memberi approval:\n1. Buka menu Need Approval dan klik trial yang ditugaskan kepada Anda.\n2. Setelah membaca Report Summary, pilih Approve, Need Revision, atau Reject.\n3. Isi komentar dan password akun Anda sebagai tanda tangan elektronik.",
                'revision' => "Cara menangani Need Revision:\n1. Buka menu Need Revision dan klik trial Anda.\n2. Perbaiki data sesuai komentar approver.\n3. Ajukan lagi lewat Review & Submit.",
            ],
        ],

        'quality_overview' => [
            'denied' => 'Anda belum punya akses ke data siklus mutu.',
            'unavailable' => 'Data siklus mutu belum bisa dibaca saat ini. Coba lagi nanti.',
            'intro' => 'Ringkasan siklus mutu (PIE, Trial, IM, IPC) yang bisa Anda lihat:',
        ],

        'ipc_without_im' => [
            'none' => 'Tidak ada FG yang IPC-nya berjalan tanpa IM efektif saat ini.',
            'found' => 'Ada :count FG yang IPC-nya sedang berjalan padahal belum ada IM efektif:',
            'more' => '…dan :count FG lainnya (lihat Quality Overview).',
        ],

        'process_watch' => [
            'none' => 'Tidak ada trial yang menunggu lebih lama dari biasanya.',
            'no_baseline' => 'Belum ada riwayat yang cukup untuk membandingkan lama proses.',
            'found' => 'Ada :count trial yang menunggu lebih lama dari batas lambat (90% kasus sebelumnya):',
            'line' => ':code, :stage, sudah :hours jam (batas :slow jam)',
            'review' => 'menunggu review :department',
            'approval' => 'menunggu approval akhir',
            'more' => '…dan :count trial lainnya (lihat Quality Overview).',
            'none_recent' => 'Tidak ada trial yang baru melewati batas lambat.',
            'stalled' => 'Selain itu, :count trial macet sangat lama (lebih dari 4 kali batas lambat, sering data lama); lihat Quality Overview.',
        ],

        'fg_readiness' => [
            'not_found' => 'FG :code tidak ditemukan di data siklus mutu.',
            'found' => 'Kesiapan FG :code:name:',
            'journeys' => 'Journey: :list',
            'risk' => 'Risiko tertinggi: :risk',
            'trials' => ':count percobaan trial, terakhir :code',
        ],

        'im_not_effective' => [
            'denied' => 'Draf dan review IM hanya terlihat oleh tim QA, jadi saya tidak bisa menjawab ini untuk akun Anda.',
            'none' => 'Tidak ada FG yang IM-nya sudah dibuat tetapi belum efektif saat ini.',
            'found' => 'Ada :count FG yang IM-nya sudah dibuat tetapi belum efektif:',
            'more' => '…dan :count FG lainnya (lihat Instruksi Mutu).',
        ],

        'journey_status' => [
            'not_found' => 'Journey :no tidak ditemukan atau Anda tidak punya akses.',
            'found' => 'Posisi Journey :no:name:',
            'status' => 'Status Case',
            'risk' => 'Risk Assessment',
            'risk_final' => 'final, risiko :risk',
            'risk_open' => 'masih berjalan',
            'risk_none' => 'belum ada',
            'no_fg' => 'Kode FG belum ada, jadi status IM dan IPC belum bisa dibaca.',
        ],

        'help' => [
            'text' => 'Saya asisten trial. Saya bisa menjawab hal-hal berikut, coba salah satu contoh ini:',
        ],

        'unknown' => [
            'text' => 'Hmm, saya belum menangkap maksudnya. Saya paling paham soal trial, review, approval, dan siklus mutu. Pertanyaan tadi saya catat supaya admin bisa mengajari saya. Sementara itu, coba salah satu ini:',
        ],

        'unknown_did_you_mean' => [
            'text' => 'Hmm, saya belum yakin maksudnya. Pertanyaan tadi saya catat supaya admin bisa mengajari saya. Apakah maksud Anda salah satu ini?',
        ],

        'smalltalk' => [
            'greeting' => [
                'Halo! Saya asisten trial. Mau cek pekerjaan Anda, status trial, atau trial yang tertahan?',
                'Hai! Ada yang bisa saya bantu soal trial hari ini?',
                'Halo, senang bertemu Anda. Tanyakan saja soal trial, review, atau approval.',
            ],
            'test' => [
                'Saya di sini dan siap membantu. Coba tanyakan salah satu ini:',
                'Terdengar jelas! Silakan tanya soal trial, misalnya:',
            ],
            'thanks' => [
                'Sama-sama! Kabari saya kalau ada yang ingin dicek lagi.',
                'Senang bisa membantu. Tanya lagi kapan saja ya.',
            ],
            'bye' => [
                'Sampai jumpa! Saya di sini kalau Anda butuh lagi.',
                'Dadah, semoga lancar kerjanya!',
            ],
            'ack' => [
                'Siap! Ada lagi yang mau dicek?',
                'Oke. Kalau ada pertanyaan lain, tanya saja.',
            ],
        ],
    ],

    'widget' => [
        'reading' => 'AI sedang membaca data untuk Anda…',
        'row_hint' => 'Tekan baris untuk melihat rinciannya',
        'understood_as' => 'Cara saya memahami pertanyaan Anda',
        'more' => 'dan :n lainnya',
        'thanks_up' => 'Terima kasih. Jawaban ini saya jadikan bahan belajar.',
        'thanks_down' => 'Maaf, jawabannya belum pas. Sudah saya catat dan akan saya perbaiki. Coba tulis dengan kata lain, atau tekan salah satu contoh.',
        'restart' => 'Mulai percakapan baru',
        'placeholder' => 'Tanya apa saja soal data…',
        'send' => 'Kirim',
        'close' => 'Tutup',
        'open' => 'Buka asisten',
        'helpful' => 'Membantu',
        'not_helpful' => 'Kurang membantu',
        'thanks' => 'Terima kasih atas masukannya.',
        'error' => 'Terjadi kesalahan. Coba lagi.',
        'try_asking' => 'Coba tanyakan:',
        'greeting' => 'Halo! Saya bisa mencari dan membaca data di aplikasi ini sesuai akses Anda: trial, mixing, assessment, tooling, project, IM, QCO, master FG / bulk / PM, customer, mesin, dan IPC. Tulis saja dengan bahasa sehari-hari, atau tekan salah satu contoh ini.',
        'open_trial' => 'Buka trial',
        'ai_interpreted' => 'Ditafsirkan AI',
        'ai_interpreted_hint' => 'Pertanyaan ini tidak cocok dengan aturan bot, jadi AI memilih jenis pertanyaan yang paling mendekati. Datanya tetap dari sistem, bukan karangan AI.',
        'explain' => 'Jelaskan lebih natural',
        'explaining' => 'AI sedang merangkai jawaban…',
        'explain_failed' => 'AI belum bisa merangkai jawaban ini. Jawaban di atas tetap berlaku.',
        'explain_expired' => 'Jawaban ini sudah terlalu lama. Tanyakan lagi untuk dijelaskan.',
        'explained_by_ai' => 'Dirangkai AI dari fakta di atas',
        'explained_by_ai_hint' => 'AI hanya merangkai ulang fakta dari sistem menjadi kalimat; angka dan kode tidak ditambah atau diubah.',
        'scan_by_ai' => 'Dibaca AI dari baris data di bawah',
        'scan_by_ai_hint' => 'AI hanya membaca baris data yang ditemukan sistem. Silakan cocokkan dengan data di bawah.',
        'scan_reading' => 'AI sedang membaca data yang ditemukan…',
        'row_details' => 'Lihat rincian baris ini',
        'next_steps' => 'Langkah berikutnya:',
    ],

    'followups' => [
        'ask' => [
            'trial_status' => 'Status trial ini',
            'trial_not_ok' => 'Kenapa ada NOT OK?',
            'trial_reviews' => 'Siapa yang belum review?',
            'process_watch' => 'Trial menunggu lebih lama',
            'ipc_without_im' => 'IPC tanpa IM efektif',
            'im_not_effective' => 'IM yang belum efektif',
            'quality_overview' => 'Ringkasan siklus mutu',
            'step_duration' => 'Biasanya berapa lama tiap tahap?',
            'stuck_trials' => 'Trial yang tertahan',
        ],
        'questions' => [
            'trial_status' => 'Status :code',
            'trial_not_ok' => 'Kenapa :code NOT OK?',
            'trial_reviews' => 'Siapa yang belum review :code?',
            'process_watch' => 'Trial mana yang menunggu lebih lama dari biasanya?',
            'ipc_without_im' => 'FG mana yang IPC-nya berjalan tanpa IM efektif?',
            'im_not_effective' => 'IM mana yang belum efektif?',
            'quality_overview' => 'Ringkas kondisi siklus mutu',
            'step_duration' => 'Berapa lama biasanya review?',
            'stuck_trials' => 'Trial mana yang tertahan lebih dari 14 hari?',
        ],
        'link' => [
            'report' => 'Buka Report Summary',
            'readiness' => 'Buka Kesiapan Produk',
            'overview' => 'Buka Quality Overview',
        ],
    ],

    'confidence' => [
        'rendah' => 'rendah',
        'sedang' => 'sedang',
        'tinggi' => 'tinggi',
    ],

    'examples' => [
        'table_search' => 'Cari packaging material tube 50 ml',
        'data_types' => 'Berapa trial per jenis kemasan bulan ini?',
        'data_customers' => 'Customer mana yang paling banyak assessment?',
        'data_machines' => 'Mesin apa yang paling sering dipakai trial tahun ini?',
        'my_queue' => 'Apa tugas saya hari ini?',
        'trials_by_status' => 'Berapa trial yang sedang In Review?',
        'trial_status' => 'Status TRIAL-20260914-124439-QF1D',
        'stuck_trials' => 'Trial mana yang macet lebih dari 14 hari?',
        'not_ok_hotspots' => 'Parameter apa yang paling sering NOT OK?',
        'weighing_norm' => 'Sebaran timbangan Tube Packaging normalnya berapa?',
        'summary' => 'Berikan ringkasan semua trial',
        'my_trials' => 'Tampilkan trial saya yang masih Draft',
        'latest_trials' => 'Tampilkan 5 trial terbaru',
        'search_trials' => 'Cari trial Tube',
        'trial_not_ok' => 'Kenapa TRIAL-20260914-124439-QF1D NOT OK?',
        'trial_reviews' => 'Siapa yang belum review TRIAL-20260914-124439-QF1D?',
        'step_duration' => 'Berapa lama proses review biasanya?',
        'quality_overview' => 'Ringkas kondisi siklus mutu',
        'process_watch' => 'Trial mana yang menunggu lebih lama dari biasanya?',
        'ipc_without_im' => 'FG mana yang IPC-nya jalan tanpa IM efektif?',
        'fg_readiness' => 'Bagaimana kesiapan FG 605705010?',
        'im_not_effective' => 'IM mana yang belum efektif?',
        'journey_status' => 'PJ-NPD-2612-001 sudah sampai mana?',
        'how_to' => 'Bagaimana cara membuat trial baru?',
    ],

    'how_to_examples' => [
        'create_trial' => 'Bagaimana cara membuat trial baru?',
        'validation' => 'Cara mengisi validasi?',
        'weighing' => 'Cara mengisi timbangan?',
        'attachments' => 'Cara upload foto lampiran?',
        'submit_review' => 'Cara submit review?',
        'do_review' => 'Cara melakukan review?',
        'approve' => 'Cara memberi approval?',
        'revision' => 'Cara menangani revisi?',
    ],
];

<?php

// Forms the chatbot fills in by asking (App\Services\Ai\Bot\Forms). Every key must exist in id/en/ko.
return [
    'started' => 'Baik, kita isi bersama di sini: :title.',
    'confirm' => 'Mohon periksa datanya. Kalau sudah benar, tekan Simpan. Kalau ada yang salah, tekan Ubah di barisnya atau tulis saja perbaikannya.',
    'confirm_unclear' => 'Saya belum menangkap bagian mana yang ingin diubah. Tekan Ubah di barisnya, atau tulis misalnya "kodenya KKI-MJU".',
    'cancelled' => 'Baik, dibatalkan. Tidak ada data yang disimpan.',
    'expired' => 'Isian ini sudah terlalu lama sehingga ditutup, dan belum ada data yang disimpan. Silakan mulai lagi.',
    'required' => 'Bagian ini wajib diisi.',
    'not_found' => 'Saya tidak menemukan ":value". Coba tulis kata lain atau pilih dari daftar.',
    'choose_one' => 'Ada beberapa yang cocok. Pilih salah satu.',
    'save_failed' => 'Data belum tersimpan karena ada gangguan. Coba tekan Simpan sekali lagi. Kalau masih gagal, isi lewat halamannya.',

    'forms' => [
        'add_customer' => [
            'title' => 'Tambah customer',
            'denied' => 'Akun Anda belum punya akses untuk menambah customer. Mintalah bantuan PRNI, QA, atau Admin.',
            'fields' => [
                'code' => ['label' => 'Kode customer', 'ask' => 'Apa kode customer-nya?', 'hint' => 'Singkatan perusahaan, misalnya AIT atau KKI-CES. Hanya huruf, angka, dan tanda hubung.'],
                'name' => ['label' => 'Nama perusahaan', 'ask' => 'Apa nama lengkap perusahaannya?', 'hint' => 'Tulis seperti di dokumen resmi, misalnya PT Avo Innovation Technology.'],
                'brands' => ['label' => 'Brand', 'ask' => 'Apa saja brand miliknya?', 'hint' => 'Pisahkan dengan koma kalau lebih dari satu. Boleh dilewati dan ditambahkan nanti.'],
            ],
            'same_code' => 'Kode :code sudah dipakai oleh: :names. Kode yang sama memang boleh, tetapi pastikan ini bukan customer yang sama.',
            'done' => 'Customer :name (:code) sudah tersimpan dan bisa langsung dipilih di form lain.',
            'link' => 'Lihat di Customer & Brand',
        ],
        'add_brand' => [
            'title' => 'Tambah brand',
            'denied' => 'Akun Anda belum punya akses untuk menambah brand. Mintalah bantuan PRNI, QA, atau Admin.',
            'fields' => [
                'customer' => ['label' => 'Customer', 'ask' => 'Brand ini milik customer yang mana?', 'hint' => 'Tulis sebagian nama atau kode customer, nanti saya carikan.'],
                'brand' => ['label' => 'Nama brand', 'ask' => 'Apa nama brand-nya?', 'hint' => 'Satu brand dulu. Brand lain bisa ditambahkan sesudahnya.'],
            ],
            'exists' => 'Brand :brand sudah terdaftar di customer ini, jadi tidak perlu ditambahkan lagi.',
            'done' => 'Brand :brand sudah ditambahkan ke :name.',
            'link' => 'Lihat di Customer & Brand',
        ],
        'submit_improvement' => [
            'title' => 'Ajukan improvement',
            'denied' => 'Akun Anda hanya bisa melihat, belum bisa mengajukan improvement.',
            'fields' => [
                'title' => ['label' => 'Judul', 'ask' => 'Apa judul usulannya?', 'hint' => 'Singkat dan jelas, misalnya "Tutup botol sering miring di line 3".'],
                'issue' => ['label' => 'Masalah', 'ask' => 'Apa masalah yang terjadi sekarang?', 'hint' => 'Ceritakan di mana, kapan, dan seberapa sering terjadi.'],
                'background' => ['label' => 'Latar belakang', 'ask' => 'Bagaimana kondisi atau prosesnya sekarang?', 'hint' => 'Misalnya cara kerja saat ini dan sejak kapan masalahnya muncul.'],
                'purpose' => ['label' => 'Tujuan', 'ask' => 'Apa hasil yang diharapkan?', 'hint' => 'Boleh dilewati.'],
                'department' => ['label' => 'Department', 'ask' => 'Dari department mana usulan ini?', 'hint' => ''],
                'type' => ['label' => 'Jenis', 'ask' => 'Termasuk jenis improvement apa?', 'hint' => 'Boleh dilewati, nanti PIE yang menentukan.'],
            ],
            'done' => 'Isian ":title" sudah siap, tetapi belum terkirim. Buka form, tambahkan foto atau video kondisi aktualnya, lalu klik Ajukan.',
            'link' => 'Buka form dan tambah foto',
        ],
        'fill_weighing' => [
            'title' => 'Isi hasil timbangan',
            'denied' => 'Akun Anda belum punya akses untuk mengisi timbangan. Yang mengisi adalah pembuat trial.',
            'no_trial' => 'Belum ada trial yang bisa Anda isi timbangannya. Yang bisa diisi adalah trial Anda yang berstatus Draft atau Need Revision.',
            'fields' => [
                'trial' => ['label' => 'Trial', 'ask' => 'Trial yang mana?', 'hint' => 'Pilih dari daftar, atau tulis sebagian kode atau nama produknya.'],
                'section' => ['label' => 'Bagian', 'ask' => 'Bagian mana yang ditimbang?', 'hint' => ''],
                'samples' => ['label' => 'Berat sampel (gram)', 'ask' => 'Tulis atau tempel semua berat sampelnya.', 'hint' => 'Pisahkan dengan spasi atau baris baru, misalnya: 2,14 2,15 2,16. Bisa disalin langsung dari Excel.'],
            ],
            'sections' => ['Packaging' => 'Packaging (kemasan kosong)', 'Filling' => 'Filling (setelah diisi)'],
            'section_unclear' => 'Pilih Packaging atau Filling.',
            'stats' => ':count sampel, rata-rata :avg, terkecil :min, terbesar :max',
            'replaces' => 'Bagian ini sudah berisi :count sampel. Kalau disimpan, isinya diganti dengan angka yang baru.',
            'not_a_number' => '":value" bukan angka berat. Perbaiki lalu kirim lagi semua angkanya.',
            'ambiguous' => '":value" bisa dibaca dua cara. Pisahkan angkanya dengan spasi, lalu kirim lagi semuanya.',
            'empty' => 'Saya tidak menemukan angka. Contoh: 2,14 2,15 2,16.',
            'too_many' => 'Paling banyak :max sampel sekali kirim.',
            'done' => ':count sampel :section sudah tersimpan di :code.',
            'link_packaging' => 'Lanjut ke Filling',
            'link_filling' => 'Lanjut ke lampiran foto',
        ],
    ],
];

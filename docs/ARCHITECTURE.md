# Arsitektur QAC Super Apps

Diperbarui: 30 Desember 2026. Dokumen ini menjelaskan bagaimana semua aplikasi di repo ini saling terhubung.
Isi tiap aplikasi ada di dokumennya sendiri:

- [Arsitektur Trial Validation](../new_trial_validation_app/docs/ARCHITECTURE.md)
- [Arsitektur IPC](../ipc_app/docs/ARCHITECTURE.md)

## 1. Komponen

| Komponen | Folder | Teknologi | Fungsi |
|---|---|---|---|
| **Portal** | `portal/` | HTML + JS statis, PWA | Pintu masuk tunggal. Pengguna memilih Trial Validation atau IPC. Tidak punya login, backend, atau database. |
| **Trial Validation** | `new_trial_validation_app/` | Laravel 13, Inertia 3, React 19 | Seluruh rantai validasi produk: Journey, Assessment, Trial, Mixing, IM, Project, master data. |
| **IPC** | `ipc_app/` | Laravel 13, Inertia 2, React 19 | Pemeriksaan mutu selama produksi: Startup, Filling, Packing, Finished Good, Approval. |
| **Aplikasi lama** | `app/`, `public/`, `config/`, `database/` | PHP tanpa framework | Trial Validation versi pertama. **Login ditutup sejak 30 Desember 2026** (lihat bagian 5). |
| **Data warehouse** | `warehouse/` | Skrip SQL PostgreSQL | Menarik data dari MySQL secara baca-saja. Dijalankan manual, tidak ikut deploy aplikasi. |
| **Vision Service** | repo terpisah | Python, model AI lokal (Ollama) | Membaca foto (OCR) dan menulis atau memahami teks untuk kedua aplikasi. |

## 2. Gambaran besar

```mermaid
flowchart LR
    user([Pengguna]) --> portal["Portal"]
    legacy["Aplikasi lama<br/>login ditutup"] -- "dialihkan" --> portal
    portal --> trial["Trial Validation"]
    portal --> ipc["IPC"]
    ipc -- "API internal" --> trial
    trial --> trialdb[("DB Trial Validation")]
    ipc --> ipcdb[("DB IPC")]
    trial --> vision["Vision Service<br/>AI"]
    ipc --> vision
```

Selain yang digambar:

- Trial Validation dan IPC saling membaca database lewat koneksi baca-saja (bagian 4).
- Aplikasi lama memakai database dan folder foto (`public/uploads`) yang sama dengan Trial Validation.
- Data warehouse menarik data dari kedua database.

## 3. Siapa pemilik data apa

Setiap data punya satu aplikasi pemilik. Aplikasi lain hanya membaca, atau menulis lewat pemiliknya.

| Data | Pemilik | Aplikasi lain |
|---|---|---|
| Finished Good, Bulk, Packaging Material (`md_*`) | Trial Validation | IPC menyimpan salinan di `master_products`, disegarkan tiap 10 menit. Perubahan dari IPC dikirim dulu ke Trial Validation lewat API internal. |
| Shelf life dan formula coding per produk | IPC | Tidak dikirim ke pusat dan tidak ditimpa sinkronisasi. |
| Line dan mesin (`mc_*`) | Trial Validation (Master Line) | IPC menyimpan salinan di `master_lines`, disegarkan tiap jam. |
| Instruksi Mutu / IM (`vd_im_*`) | Trial Validation, dikelola QA | IPC membaca revisi yang berstatus Effective dan menyimpan salinannya per batch. |
| Batch produksi dan hasil pemeriksaan | IPC | Trial Validation membaca untuk Product Journey dan Kesiapan Produk. |
| Akun pengguna | Masing-masing aplikasi | Tidak ada akun bersama antara Trial Validation dan IPC. |
| Struktur organisasi (Division, Team, Part) | VendorHub | Trial Validation menyimpan salinannya di `org_units` dengan ID VendorHub, dan menambah `work_team` untuk hak akses. Belum ada sinkronisasi otomatis. |

## 4. Hubungan antar aplikasi

### Koneksi database baca-saja

| Dari | Nama koneksi | Variabel `.env` | Yang dibaca |
|---|---|---|---|
| Trial Validation | `ipc_system` | `IPC_DB_*` | Batch, tahap, dan hasil aturan IM |
| IPC | `machine_master` | `MACHINE_MASTER_DB_*` | `mc_*`, `md_*`, `vd_im_*` |

Bila koneksi ini putus, bagian yang bergantung padanya tampil "tidak tersedia" dan pekerjaan utama tetap jalan.

### API internal Trial Validation

Semua permintaan memakai header `X-Internal-Token` dan hanya diterima dari IP yang terdaftar.

| Endpoint | Dipakai untuk |
|---|---|
| `GET /api/internal/trial-status` | IPC menampilkan status trial suatu produk |
| `POST /api/internal/master-data/finished-goods` | IPC menambah atau mengubah satu FG beserta Bulk-nya |
| `POST /api/internal/master-data/finished-goods/batch` | Impor Excel IPC, per 500 baris |

Token diatur di `INTERNAL_API_TOKEN` (Trial Validation) dan `TRIAL_API_TOKEN` (IPC); nilainya harus sama.
Token kosong berarti endpoint mati (503).

Alur saat Master Produk diubah dari IPC:

```mermaid
sequenceDiagram
    actor Admin as Admin IPC
    participant IPC
    participant TV as Trial Validation
    participant DB as DB Trial Validation
    Admin->>IPC: Simpan produk
    IPC->>TV: POST finished-goods + token
    TV->>DB: Tulis master dan catatan perubahan
    alt berhasil
        TV-->>IPC: OK
        IPC->>DB: Baca ulang FG tersebut
        IPC->>IPC: Perbarui salinan lokal, simpan shelf life
        IPC-->>Admin: Tersimpan
    else pusat tidak bisa dihubungi atau menolak
        TV-->>IPC: Gagal
        IPC-->>Admin: Pesan gagal, tidak ada yang tersimpan
    end
```

### Vision Service

Kedua aplikasi hanya mengirim data dan menerima jawaban. Prompt dan model ada di Vision Service. Hasil AI bersifat saran:
tidak pernah menyetujui, menolak, atau mengunci dokumen.

| Endpoint | Dipakai oleh | Fungsi |
|---|---|---|
| `/api/analyze` | IPC | Membaca foto: label bulk, dokumen IM, coding / EXP |
| `/api/insights/summarize` | Keduanya | Ringkasan dan draf teks dari fakta yang sudah dianonimkan |
| `/api/insights/route`, `/query`, `/scan`, `/guide`, `/fill` | Trial Validation | Chatbot: memahami pertanyaan, mencari data, panduan, dan mengisi form |

## 5. Login dan aplikasi lama

- Titik awal pengguna adalah **Portal**. Dari sana mereka masuk ke Trial Validation atau IPC dengan akun aplikasi tersebut.
- **Aplikasi lama tidak menerima login lagi.** Alamat `/login` dan `/sso/consume`, serta halaman apa pun yang dibuka tanpa sesi,
  dialihkan ke Portal. Tautan "Aplikasi Lama" di Trial Validation sudah dihapus.
- Orang yang sesinya masih terbuka saat penutupan dapat menyelesaikan pekerjaannya, lalu pindah lewat **Buka Aplikasi Baru**
  (tiket sekali pakai, berlaku 30 detik, tabel `sso_tickets`). Setelah logout atau browser ditutup, ia masuk lewat Portal.
- Folder aplikasi lama **belum boleh dihapus**: foto trial di `public/uploads` masih dipakai Trial Validation.

Alamat Portal diambil dari `portal_url` di `config/sso.php`. Bila tidak diisi, dipakai host yang sama di port bawaan
(production) atau port 8443 (development).

## 6. Server dan port

Semua aplikasi berjalan di satu server dan dibedakan lewat port. MySQL ada di server terpisah.

| Aplikasi | Production (HTTPS) | Development (HTTPS) | Lokal |
|---|---|---|---|
| Portal | 443 | 8443 | 9003 |
| Trial Validation | 9011 | 9013 | 9001 |
| IPC | 9021 | 9023 | 9002 |
| Aplikasi lama | 9001 | 9003 | 8000 |

Perhatikan bahwa port lokal dan port server berbeda arti: 9001 adalah Trial Validation di komputer pengembang, tetapi aplikasi
lama di server.

HTTPS memakai CA internal QAC. Perangkat harus memasang sertifikatnya agar Portal bisa diinstal sebagai aplikasi; panduannya
ada di halaman `sertifikat.html` di Portal.

### Proses latar belakang

| Aplikasi | Proses | Akibat bila mati |
|---|---|---|
| Trial Validation | Cron `schedule:run` tiap menit | IM tidak berubah menjadi Effective, Validation Plan tidak terbawa ke minggu berikutnya, chatbot tidak belajar |
| IPC | Cron `schedule:run` tiap menit | Salinan produk dan line tidak ikut perubahan pusat |
| IPC | `ipc-app-queue` (systemd) | Impor Excel tidak diproses |
| IPC | `ipc-app-vision-queue` (systemd) | Foto Startup tidak dibaca AI |

## 7. Alur rilis

```mermaid
flowchart LR
    push["Push ke GitHub"] --> mirror["Mirror ke GitLab"]
    mirror --> test["test<br/>Pest Trial Validation"]
    test --> deploy["deploy<br/>rsync seluruh repo"]
    deploy --> build["build_apps<br/>composer, npm build,<br/>migrate --force"]
```

- Branch `development` merilis ke lingkungan development, `production` ke production. Branch lain tidak dirilis.
- Tahap `test` hanya untuk Trial Validation dan hanya bila filenya berubah. **Tes IPC tidak dijalankan di pipeline GitLab**, jadi
  jalankan sebelum push.
- Tahap `build_apps` hanya berjalan untuk aplikasi yang filenya berubah. Migrasi dijalankan otomatis di tahap ini.
- File berikut tidak pernah ditimpa deploy dan harus diubah langsung di server: `.env` kedua aplikasi, `config/database.php`,
  `config/sso.php`, `portal/config.js`, `storage/`, `public/uploads/`.

Langkah lengkap, termasuk rollback, ada di [deploy/README.md](../deploy/README.md).

## 8. Aturan perubahan

- Database production sudah dipakai harian. Perubahan skema bersifat menambah; jangan menjalankan `migrate:fresh`,
  `migrate:refresh`, atau `db:wipe`.
- Perubahan data juga lewat migrasi dan pipeline, bukan diketik langsung di database.
- Bila perubahan menyentuh kedua aplikasi, rilis **Vision Service dulu, lalu Trial Validation, lalu IPC**, karena IPC membaca dari
  keduanya.

## 9. Batasan yang diketahui

- Trial Validation masih membaca foto dari folder aplikasi lama (`LEGACY_UPLOADS_PATH`). Folder ini harus dipindahkan sebelum
  aplikasi lama benar-benar dihapus.
- Foto di `public/uploads` bisa dibuka lewat URL langsung di port aplikasi lama tanpa login. Penutupan login tidak mengubah hal ini.
- Vision Service belum memakai autentikasi dan diakses lewat HTTP di jaringan internal.
- Portal bisa diinstal sebagai aplikasi, tetapi Trial Validation dan IPC terbuka dari Portal dengan bilah alamat browser karena
  port-nya berbeda.

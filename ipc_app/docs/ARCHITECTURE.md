# Arsitektur IPC (In Process Control)

Diperbarui: 30 Desember 2026. Hubungan dengan aplikasi lain, server, dan alur rilis ada di
[arsitektur sistem](../../docs/ARCHITECTURE.md).

## 1. Ringkasan

IPC mencatat pemeriksaan mutu selama produksi, dari persiapan line sampai persetujuan laporan. Aplikasi ini menggantikan aplikasi Power Apps
dan dipakai terutama dari tablet di lantai produksi.

| Lapisan | Teknologi |
|---|---|
| Backend | PHP 8.3 ke atas, Laravel 13 |
| Frontend | React 19 lewat Inertia 2, Tailwind 4.1, Vite 6, Ziggy (nama rute di JavaScript) |
| Database | MySQL, milik IPC sendiri |
| PDF | Browsershot (Chromium headless) dari template Blade |
| Excel | Laravel Excel |
| Antrean | Tabel `jobs`, dua worker systemd |

IPC punya akun, sesi, dan database sendiri. Tidak ada login bersama dengan Trial Validation.

## 2. Alur batch

Satu batch melewati tahap sesuai **tipe alur** yang dipilih saat dibuat.

```mermaid
flowchart LR
    new["Batch Baru"] --> startup["Startup Check<br/>+ Start Inspection"]
    startup --> filling["Filling Check"]
    startup -- "Packing + FG" --> packing["Packing Check"]
    filling -- "Fillpack" --> packing
    packing --> finished["Finished Good<br/>AQL"]
    filling -- "Filling Saja" --> approval["Approval<br/>L1 lalu L2"]
    finished --> approval
    approval --> done["Selesai"]
```

| Tipe alur | Tahap pemeriksaan | Bagian yang harus disetujui |
|---|---|---|
| Fillpack (`full`) | Startup, Filling, Packing, Finished | Startup, Filling, Packing, Finished |
| Filling Saja (`filling`) | Startup, Filling | Filling |
| Packing + FG (`packing_fg`) | Startup, Packing, Finished | Startup, Packing, Finished |

Tahap aktif disimpan di `ipc_batches.current_stage`. Mencetak laporan bukan tahap; pencetakan hanya dicatat di `ipc_print_logs`.

### Ronde TH Progress

Filling, Packing, dan Finished diperiksa berulang selama produksi, paling banyak 10 ronde per tahap.

- Tiap simpan membuat satu baris baru di tabel `*_revisions`. Ronde lama tidak ditimpa.
- Packing bisa dimulai setelah Filling punya satu simpanan, dan Finished setelah Packing punya satu simpanan.
- **Simpan & Selesaikan** mengunci tahap dan harus berurutan.

### Approval

```mermaid
stateDiagram-v2
    [*] --> MenungguL1
    MenungguL1 --> MenungguL2 : L1 menyetujui
    MenungguL1 --> DitolakL1 : L1 menolak
    MenungguL1 --> Revisi : L1 minta revisi
    Revisi --> MenungguL1 : operator selesai koreksi
    DitolakL1 --> MenungguL2 : L1 menyetujui
    MenungguL2 --> Disetujui : L2 menyetujui
    MenungguL2 --> MenungguL1 : L2 menolak
    Disetujui --> [*]
```

- Setiap bagian butuh dua level: L1 (QC Verifikator) lalu L2 (Team Leader / Supervisor). Orangnya harus berbeda.
- Hanya L1 yang bisa **Minta Revisi**, dan bisa menunjuk ronde yang salah. Koreksi disimpan bersama nilai sebelum dan sesudahnya di
  `ipc_round_corrections`.
- Batch menjadi Selesai setelah semua bagian wajib disetujui kedua level.

## 3. Struktur kode

| Folder | Isi |
|---|---|
| `app/Http/Controllers` | Satu controller per tahap, ditambah approval, cetak, master, dan admin |
| `app/Http/Requests` | Validasi. Saat Selesaikan, semua isian wajib diperiksa. |
| `app/Actions` | Proses yang menulis data, misalnya `SaveFillingCheck`, `SaveApproval` |
| `app/Services/CentralMaster` | Baca dan tulis master produk pusat, baca IM |
| `app/Services/MachineMaster` | Sinkronisasi line dari Master Line |
| `app/Services/ImRules` | Salinan IM per batch dan penilaian PASS / FAIL / REVIEW |
| `app/Services/Vision` | Pemanggil Vision Service dan aturan pembandingnya |
| `app/Services/Insights` | Pola temuan NOT OK dan ringkasan untuk approver |
| `app/Jobs` | Impor Excel (periksa, lalu simpan) dan pembacaan foto Startup |
| `resources/js/pages`, `resources/js/components/ipc` | Halaman dan komponen khusus IPC |

Rute dipisah menjadi `batches`, `masters`, `users`, `vision`, `settings`, `auth`, dan `web`.

## 4. Data inti

```mermaid
erDiagram
    master_products ||--o{ ipc_batches : "diproduksi"
    master_products ||--o{ master_product_bulk_codes : "memakai"
    master_lines ||--o{ ipc_batches : "berjalan di"
    ipc_fg_batches |o--o{ ipc_batches : "nomor FG batch"
    ipc_batches ||--o| startup_checks : ""
    ipc_batches ||--o| startup_inspections : ""
    ipc_batches ||--o| filling_checks : ""
    ipc_batches ||--o| packing_checks : ""
    ipc_batches ||--o| finished_checks : ""
    filling_checks ||--o{ filling_check_revisions : "ronde"
    packing_checks ||--o{ packing_check_revisions : "ronde"
    finished_checks ||--o{ finished_check_revisions : "ronde"
    ipc_batches ||--o{ ipc_attachments : "foto"
    ipc_batches ||--o{ ipc_approvals : "satu per bagian"
    ipc_approvals ||--o{ ipc_approval_revisions : "riwayat keputusan"
    ipc_batches ||--o{ ipc_round_corrections : "koreksi ronde"
    ipc_batches ||--o| ipc_batch_im_snapshots : "IM yang dipakai"
    ipc_batches ||--o{ ipc_batch_im_outcomes : "hasil aturan IM"
    ipc_batches ||--o{ ipc_print_logs : "cetak"
    ipc_batches ||--o{ ipc_logs : "hasil baca AI"
```

- Tabel tahap (`filling_checks` dan seterusnya) menyimpan keadaan terakhir; riwayat resmi ada di `*_revisions`. Laporan membaca riwayat.
- Keputusan L1 dan L2 ada di baris `ipc_approvals` yang sama. Kolom L2 berawalan `l2_`.
- `run_id` (`RUN-YYYY-NNNNN`) hanya ada pada batch yang dibuat sejak Desember 2026.
- Tabel `micro_*` berasal dari tahap Microbiologist yang sudah tidak dipakai. Tabel disimpan karena berisi data; jangan dihapus.

## 5. Pengguna dan hak akses

| Peran | Hak |
|---|---|
| `staff` | Membuat batch dan mengisi semua pemeriksaan |
| `approver` | Approval Level 1, konfirmasi hasil aturan IM. Hanya melihat batch yang sudah sampai Approval. |
| `approver_l2` | Approval Level 2, dengan batas lihat yang sama |
| `admin` | Semua di atas, ditambah master data, pengguna, arsip, tempat sampah, dan "Login sebagai" |

Aturannya ada di `IpcBatchPolicy` dan Gate di `AppServiceProvider`. Akun nonaktif tidak bisa login, dan login dibatasi lima percobaan.

Halaman tanpa login: verifikasi QR laporan (`verify/...`), status line (`line/{token}`), dan papan Monitor Line (`monitor/{token}`).
Token papan bisa diganti Admin.

## 6. Hubungan dengan Trial Validation

| Data | Cara | Jadwal |
|---|---|---|
| Line (`master_lines`) | Baca `mc_lines`, `lines:sync-machine-master --apply` | Tiap jam |
| FG dan Bulk (`master_products`) | Baca `md_*`, `products:sync-central-master --apply` | Tiap 10 menit |
| Perubahan FG dan Bulk dari IPC | API internal Trial Validation, lalu dibaca ulang | Saat disimpan |
| Instruksi Mutu | Baca revisi Effective, salin ke batch | Saat Startup disimpan |
| Status trial | API internal | Saat halaman dibuka |

Aturan sinkronisasi:

- IPC tidak pernah menghapus produk atau line karena sinkronisasi; hanya menonaktifkan.
- Bila pusat tidak terbaca, tidak ada yang berubah. Bila pusat menolak perubahan dari IPC, perubahan itu tidak disimpan.
- `shelf_life_months` dan `coding_formula` milik IPC dan tidak ditimpa.

## 7. AI

AI membantu operator tetapi tidak pernah memutuskan. Hasil yang meragukan ditampilkan sebagai "perlu dicek manual".

```mermaid
sequenceDiagram
    actor Op as Operator
    participant IPC
    participant Q as Antrean vision
    participant V as Vision Service
    Op->>IPC: Ambil foto Startup
    IPC->>Q: Jadwalkan pembacaan
    Op->>IPC: Lanjut mengisi form
    Q->>V: Kirim foto
    V-->>Q: Nilai terbaca
    Q->>IPC: Simpan ke ipc_logs
    IPC-->>Op: Kartu Rekomendasi AI, dibandingkan dengan isian
```

| Fitur | Sakelar `.env` |
|---|---|
| Baca foto Startup (Label Bulk, IM, coding) | `VISION_STARTUP_AI_ENABLED` |
| Ringkasan untuk approver | `VISION_BATCH_SUMMARY_ENABLED` (mengikuti sakelar di atas bila kosong) |
| Analisis log kendala | `VISION_ISSUE_AI_ENABLED` |

EXP dihitung sistem dari Mixing Date ditambah shelf life, bukan dari AI. Cek sambungan dengan `php artisan vision:ping` dan
akurasi dengan `php artisan vision:accuracy`.

## 8. File dan laporan

- Foto disimpan di disk `public`, folder `ipc-attachments`, dan butuh `php artisan storage:link`. Artinya foto bisa dibuka lewat URL-nya tanpa
  login; jangan simpan dokumen rahasia di sini.
- Foto pemeriksaan hanya bisa diambil dari kamera, tidak dari galeri. Kamera butuh HTTPS.
- Laporan mengikuti formulir FR.QAC: Startup, Filling (192.02), Packing (182.03), dan Fillpack / Finished Good (193.00). Tiap laporan memuat
  kode QR verifikasi.

## 9. Proses yang harus hidup di server

| Proses | Untuk |
|---|---|
| Cron `schedule:run` | Sinkronisasi line dan produk |
| `ipc-app-queue` | Impor Excel (antrean `default`) |
| `ipc-app-vision-queue` | Baca foto (antrean `vision`, `vision-slow`), satu proses saja karena model AI melayani satu per satu |

Cara memasangnya ada di `deploy/README.md` bagian 11 dan 12.

## 10. Menjalankan dan menguji

```powershell
php artisan serve --port=9002
npm run dev
npm run build

# Tes: selalu ke database khusus tes
$env:DB_CONNECTION='mysql'; $env:DB_DATABASE='ipc_system_testing'; php artisan test
```

**Jangan jalankan tes ke `ipc_system`.** Banyak tes mengosongkan database yang dipakainya.

Tablet lama (Chrome 106) masih didukung. Aturannya: jangan memakai `color-mix()` di CSS buatan sendiri, dan selalu sertakan cadangan `vh` untuk
`dvh`. Penyesuaian lain dikerjakan otomatis oleh `build-plugins/color-mix-fallback.js`.

## 11. Batasan yang diketahui

- Tes IPC tidak dijalankan di pipeline GitLab.
- Tidak ada log aktivitas umum. Yang tercatat adalah keputusan approval, koreksi ronde, cetak, hasil AI, dan kendala di browser.
- Saat Admin memakai "Login sebagai", tindakan tercatat atas nama akun yang dipakai; awal dan akhirnya hanya ada di `laravel.log`.
- Impor nomor FG batch baru tersedia lewat perintah `fg-batches:import`, belum ada halamannya.

# Arsitektur Trial Validation

Diperbarui: 30 Desember 2026. Hubungan dengan aplikasi lain, server, dan alur rilis ada di
[arsitektur sistem](../../docs/ARCHITECTURE.md). Cara memakai aplikasi ada di [USER_GUIDE.md](../../USER_GUIDE.md).

## 1. Ringkasan

Trial Validation mengelola seluruh rantai validasi satu produk, dari permintaan sampai produk berjalan di produksi. Satu produk yang
divalidasi memiliki satu **Product Journey** (Case), dan dokumen lain menempel ke sana.

| Lapisan | Teknologi |
|---|---|
| Backend | PHP 8.3 ke atas, Laravel 13, Fortify (login) |
| Frontend | React 19 lewat Inertia 3, Tailwind 4, Vite 8, Wayfinder (rute bertipe untuk TypeScript) |
| Database | MySQL |
| PDF | Browsershot (Chromium headless) dari template Blade; lampiran PDF ditempel di belakang formulir oleh `AttachmentPrinter` (Node, `@cantoo/pdf-lib`) |
| Excel | PhpSpreadsheet |
| Bahasa | Indonesia (bawaan), Inggris, Korea |

Tidak ada REST API untuk halaman web. Controller mengirim data langsung ke komponen React lewat Inertia. Satu-satunya API adalah
API internal untuk IPC.

## 2. Alur permintaan

```mermaid
flowchart LR
    browser["Browser<br/>pages/*.tsx"] --> route["routes/*.php"]
    route --> mw["Middleware<br/>auth, bahasa, Inertia"]
    mw --> req["Form Request<br/>validasi + izin"]
    req --> ctl["Controller"]
    ctl --> act["Action<br/>menulis data"]
    ctl --> svc["Service<br/>membaca, menghitung"]
    act --> model["Model"]
    svc --> model
    model --> db[("MySQL")]
    ctl --> browser
```

| Folder | Isi |
|---|---|
| `app/Http/Controllers` | Satu controller per fitur. Tipis: memeriksa izin, memanggil Action atau Service, mengirim halaman. |
| `app/Http/Requests` | Validasi input dan pemeriksaan hak |
| `app/Actions` | Satu kelas per proses yang mengubah data, misalnya `SubmitTrialForReview`, `SaveApprovalDecision` |
| `app/Services` | Aturan dan perhitungan: `Validation`, `Projects`, `MasterData`, `Machines`, `Work`, `Ai`, `Pdf`, `Localization` |
| `app/Policies` | Hak per dokumen, misalnya siapa yang boleh mengedit sebuah Trial |
| `app/Support` | Aturan kecil yang dipakai bersama, misalnya `SelfApprovalGuard`, `BomText` |
| `app/Console/Commands` | Impor data, backfill, dan pekerjaan terjadwal |
| `resources/js/pages` | Halaman React, satu file per rute |
| `resources/js/routes`, `resources/js/actions` | Dibuat otomatis oleh Wayfinder. Jangan diedit. |
| `resources/views/pdf` | Template PDF |
| `lang/{id,en,ko}` | Teks antarmuka |

Rute dipisah per modul: `trials`, `reviews`, `approvals`, `reports`, `mixing`, `validation`, `projects`, `master-data`, `admin`,
`bot`, `settings`, dan `api` (internal).

## 3. Modul

| Modul | Fungsi | Tabel utama |
|---|---|---|
| Product Journey | Wadah bernomor, linimasa, komentar, Mode Meeting | `vd_cases`, `vd_case_links`, `vd_journey_comments` |
| Assessment dan Risk Assessment | Permintaan validasi, penilaian risiko empat departemen | `vd_assessments`, `vd_risk_assessments`, `vd_risk_assessment_depts` |
| Validation Plan | Rencana mingguan PIE yang dikonfirmasi PPIC | `vd_validation_plans` |
| Trial | Wizard, review departemen, approval | `trials_header`, `trials_results`, `trials_weighing`, `trials_review`, `trial_attachment_files` |
| Mixing | Validasi proses mixing dan aktivitas batch pertama | `vd_mixings`, `vd_mixing_results`, `vd_mixing_reviews` |
| QCO dan IM | Penomoran, form QCO, master Instruksi Mutu berrevisi | `vd_qco_*`, `vd_im_*` |
| Line Configuration | Laporan konfigurasi line dengan persetujuan berjenjang | `trial_line_configuration_reports`, `line_configuration_lanes` |
| Project | Portofolio PIE, Gantt, Improvement, Check Tooling, Quotation dan PO | `pm_*` |
| Master data | FG, Bulk, PM, Customer, Brand, item iERP | `md_*` |
| Master Line | Line, mesin, plant | `mc_*` |
| Feedback loop dan Kesiapan Produk | Tindak lanjut hasil IPC, matriks kesiapan per FG | `vd_feedback_loops`, dan data IPC (baca saja) |
| Chatbot dan AI | Tanya jawab, panduan, draf teks | `ai_*` |
| Administrasi | Pengguna, hak akses, notifikasi, log, tempat sampah, arsip | `users`, `org_units`, `master_options`, `notifications`, `activity_logs`, `audit_logs` |

Awalan tabel menunjukkan asalnya: tanpa awalan berasal dari aplikasi lama, `vd_` validasi, `md_` master data, `mc_` mesin,
`pm_` project, `ai_` AI.

## 4. Data inti

```mermaid
erDiagram
    vd_cases ||--o| vd_assessments : "dibuat dari"
    vd_cases ||--o| vd_risk_assessments : "punya"
    vd_risk_assessments ||--|{ vd_risk_assessment_depts : "kartu per departemen"
    vd_cases ||--o{ vd_validation_plans : "dijadwalkan"
    vd_cases ||--o{ vd_case_links : "menghubungkan"
    vd_cases ||--o{ vd_journey_comments : "dibahas"
    vd_case_links }o--o| trials_header : "kind trial"
    vd_case_links }o--o| vd_mixings : "kind mixing"
    vd_case_links }o--o| pm_toolings : "kind tooling"
    vd_case_links }o--o| pm_projects : "kind project"
    trials_header ||--o{ trials_results : "parameter"
    trials_header ||--o{ trials_weighing : "timbangan"
    trials_header ||--o{ trials_review : "review per ronde"
    trials_header ||--o{ trial_attachment_files : "foto"
    trials_header ||--o| vd_trial_meta : "data tambahan"
    vd_im_masters ||--|{ vd_im_revisions : "revisi"
    vd_im_revisions ||--o{ vd_im_signoffs : "tanda tangan"
    md_finished_goods ||--o{ md_fg_bulks : "memakai bulk"
    mc_lines ||--o{ mc_equipment : "berisi mesin"
    pm_projects ||--o{ pm_stages : "tahapan"
```

Hal yang perlu diketahui sebelum mengubah data:

- `vd_case_links` adalah penghubung umum. Kolom `kind` menentukan jenis dokumen (`trial`, `tooling`, `project`, `line_config`, `mixing`,
  `ipc_batch`, `im`, `qco`). Hubungan ini dijaga aplikasi, bukan foreign key.
- Data tambahan untuk Trial disimpan di `vd_trial_meta` dan tabel `vd_` lain, bukan menambah kolom di `trials_header`, karena tabel itu
  berasal dari aplikasi lama.
- `trials_results` tidak punya kolom `id`; kuncinya gabungan `trial_id` dan `parameter_id`. Penulisan lewat Action, bukan `save()`.
- FG yang dipilih di form dicerminkan ke tabel lama `products` oleh `FgProductMirror`, supaya `product_id` lama tetap berlaku.
- Nomor Journey berbentuk `PJ-{NPD|IMP|MIX}-{YYMM}-{urut}`. Nomor lama `VAL-...` tetap bisa dicari.

## 5. Alur dokumen

### Product Journey

Lima tahap: **QCO, Trial, IM, IPC, Quality Surveillance**. Status tahap dihitung dari dokumen yang terhubung, tidak diisi manual.

### Trial

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> InReview : kirim review
    InReview --> ReadyForApproval : semua departemen selesai
    ReadyForApproval --> Approved : disetujui
    ReadyForApproval --> NeedRevision : minta revisi
    ReadyForApproval --> Rejected : ditolak
    NeedRevision --> InReview : kirim ulang, ronde baru
    Approved --> [*]
    Rejected --> [*]
```

- Wizard enam langkah: data trial, validasi parameter, timbang packaging, timbang filling, lampiran, review. Mixing empat langkah, tanpa
  penimbangan.
- Approval memakai password akun sebagai tanda tangan elektronik.
- Pembuat tidak bisa menyetujui dokumennya sendiri (`SelfApprovalGuard`).
- Keputusan approver terpisah dari hasil trial (Pass, Pass with Client Approval, Waiting Client, Fail).

### Instruksi Mutu (IM)

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> InReview : kirim
    InReview --> ReadyForApproval : review QA selesai
    ReadyForApproval --> Scheduled : disetujui, tanggal berlaku nanti
    ReadyForApproval --> Effective : disetujui, berlaku sekarang
    ReadyForApproval --> NeedRevision
    ReadyForApproval --> Rejected
    NeedRevision --> InReview
    Scheduled --> Effective : tanggal berlaku tiba
    Effective --> Superseded : revisi baru berlaku
```

Rantai ini sepenuhnya di QA. Satu produk hanya punya satu revisi Effective, dan revisi itulah yang dibaca IPC.

### Check Tooling

PRNI mengajukan, RNI mengisi formula, PIE memeriksa sampel dan tooling, Production menandatangani.

## 6. Pengguna dan hak akses

Semuanya diatur di satu halaman, `/admin/users` (tab Pengguna, Struktur Organisasi, Tim Reviewer, Izin Edit Draft).
`/admin/access-rights` hanya mengarahkan ke sana. Hak ditentukan dua hal: **peran** dan **tim kerja**.

- **Peran** (`users.role`, satu-satunya sumber): Super Admin, Admin, Manager, Reviewer, Staff, Viewer. `app_role` hanya salinan otomatis.
- **Struktur organisasi** (`org_units`): Division > Team > Part, dan `users.org_unit_id` menunjuk tempat seseorang. `users.department`
  berisi nama team-nya, untuk tampilan.
- **Tim kerja** (`org_units.work_team`: PRNI, RNI, PIE, PROD, QAC, PPIC) diwarisi ke bawah. Hak RNI dipasang di division RNI, jadi
  Skin Care, Make Up, dan semua part di bawahnya ikut. `NONE` menghentikan pewarisan. `OrgStructure::workTeam()` adalah satu-satunya
  tempat yang menjawabnya; `ValidationRoles` dan `ToolingWorkflow` memakainya. Jangan membandingkan `users.department` dengan nama tim.
- **Tim review** (`review_unit`) menentukan siapa yang mereview trial, dan juga memberi hak tim tersebut.
- `org_units.source_system` + `source_code` berisi ID unit yang sama di VendorHub (`it_areas`, `it_departments`). Part belum punya ID.

| Gate | Yang boleh |
|---|---|
| `manage-settings`, `manage-projects` | Admin |
| `manage-access-rights` | Super Admin |
| `manage-master`, `manage-machines`, `manage-parameters`, `manage-templates` | Editor PIE dan PROD, Admin |
| `manage-master-data` | Editor QA, Admin |
| `add-customers` | Editor QA, PRNI |
| `access-finance` | PIE, Admin |
| `view-approval-queue` | Yang berhak menyetujui trial |

Hak per dokumen ada di `app/Policies`. Daftar trial yang boleh dilihat seseorang disaring oleh `Trial::scopeVisibleTo()`; pakai scope ini
di setiap daftar trial baru.

Keamanan akun: login dibatasi lima percobaan per menit, akun nonaktif ditolak, dan akun yang 30 hari tidak dipakai dinonaktifkan otomatis.
Akses ke aplikasi lama sudah ditutup; `SsoController` hanya menerima perpindahan dari aplikasi lama ke sini.

## 7. File

| Disk | Isi | Akses |
|---|---|---|
| `legacy_uploads` (`../public/uploads`) | Foto trial, dipakai bersama aplikasi lama | Lewat controller yang memeriksa hak lihat trial |
| `local` | Lampiran tambahan, IM, Mixing, dokumen Journey, ekspor AI | Privat, lewat controller |
| `project_files` | Dokumen Project, Improvement, Check Tooling | Privat, lewat controller. File quotation hanya untuk `access-finance`. |

Aplikasi tidak membuat tautan publik ke file. Foto di `legacy_uploads` tetap berada di folder publik aplikasi lama selama aplikasi itu
belum dihapus.

## 8. Pekerjaan terjadwal

Semua butuh cron `schedule:run` (lihat `deploy/README.md` bagian 12).

| Waktu | Perintah | Fungsi |
|---|---|---|
| 01:30 | `ai:quality-scan --apply` | Menandai data yang tidak layak dipelajari |
| 02:00 | `ai:learn` | Mempelajari pola timbangan, temuan NOT OK, dan durasi |
| 02:30 | `ai:bot-learn` | Chatbot belajar dari pertanyaan sebelumnya |
| 03:00 | `ai:bot-prune` | Membersihkan riwayat chatbot lama |
| 03:30 | `trials:auto-archive` | Mengarsipkan trial yang sudah diputuskan lebih dari satu tahun |
| 03:45 | `users:deactivate-inactive` | Menonaktifkan akun yang tidak dipakai |
| Tiap jam | `validation:im-release` | Mengaktifkan IM yang tanggal berlakunya tiba |
| Tiap jam | `projects:sync-trial-stages` | Menyamakan tahap project dengan status trial |
| Senin 06:00 | `validation:plans-carry-over` | Membawa rencana yang belum selesai ke minggu ini |

## 9. AI dan chatbot

```mermaid
flowchart LR
    q["Pertanyaan"] --> rule{"Aturan<br/>mengenali?"}
    rule -- ya --> tools["Baca data<br/>sesuai hak pengguna"]
    rule -- tidak --> mem{"Pernah<br/>dipelajari?"}
    mem -- ya --> tools
    mem -- tidak --> llm["Vision Service<br/>memahami maksud"]
    llm --> tools
    tools --> ans["Jawaban"]
    ans --> log[("ai_bot_interactions")]
```

- Tiap malam chatbot belajar dari catatan di `ai_bot_interactions`, sehingga pertanyaan serupa berikutnya langsung dikenali.
- Chatbot hanya membaca data yang memang boleh dilihat penanya. Pengisian form lewat chat tetap melewati validasi yang sama.
- Fakta untuk ringkasan disusun tanpa nama orang, dan nama disamarkan saat isi tabel dikirim ke Vision Service. Pertanyaan pengguna
  dikirim seperti yang diketik.
- Sakelar utamanya `VISION_INSIGHTS_ENABLED`; bagian lain ada di `config/ai.php`. Bila Vision Service mati, chatbot tetap menjawab dengan
  aturan bawaan.
- Panduan langkah demi langkah untuk chatbot ada di `resources/ai/guides`. Perbarui bila alur menu berubah.

Rincian persiapan data AI ada di [AI_READINESS.md](../AI_READINESS.md).

## 10. Menjalankan dan menguji

```bash
composer run dev              # server, antrean, dan Vite sekaligus
php artisan test              # seluruh tes, SQLite di memori
composer run ci:check         # lint, format, tipe, dan tes
npm run build
```

- Tes berjalan di SQLite sehingga tidak menyentuh database nyata. Jalankan berurutan, bukan `--parallel`.
- Untuk mempercepat, bagi dengan `TEST_TOKEN=sh1 php artisan test --shard=1/5`, satu token per bagian.
- Bila menjalankan `wayfinder:generate` manual, sertakan `--with-form`.

## 11. Batasan yang diketahui

- Tabel `products` dan kolom `app_role` masih dipelihara. Keduanya baru bisa dibersihkan setelah aplikasi lama dihapus.
- Foto trial (`trial_attachment_files`) dihapus permanen, sedangkan file modul lain hanya ditandai terhapus.
- Ekspor PDF membutuhkan Chromium di server; teks Korea di PDF membutuhkan font `fonts-noto-cjk`.

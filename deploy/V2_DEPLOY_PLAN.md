# Rencana migrasi dan rekonsiliasi Trial Validation v2.0 (dev lalu prod)

Status: **RENCANA.** Diperbarui 2026-12-10: daftar migrasi kini sampai `2026_12_22` (31 migrasi), ditambah perintah data untuk master FG / kategori / mesin dan bukti rehearsal lokal 2026-12-10 (bagian 4b). **Status server dev/prod belum diverifikasi:** dokumen ini tidak membuktikan langkah mana yang sudah atau belum jalan di server. Push ke `development` memicu pipeline yang menjalankan `migrate --force` (G7), jadi dev bisa saja sudah memuat sebagian atau seluruh migrasi terbaru. Sebelum menjalankan apa pun, cek `php artisan migrate:status` dan `schedule:list` di server yang dituju dan sesuaikan daftar di bawah. Semua verifikasi yang tercatat di sini
hanya di salinan DB lokal (`new_trial_validation_system`, `ipc_system`; sebelum 2026-12-03 bernama `trial_validation_system_v2t9` dan `ipc_system_v2t7`). Dokumen pendamping:
`new_trial_validation_app/docs/qa/BA_UAT_Trial_Validation_v2.docx` (BA-UAT-TV-001) dan `TRIAL_VALIDATION_V2_PLAN.md`.

**Aturan keras:** setiap langkah yang menulis ke server atau DB bersama hanya dijalankan atas perintah eksplisit pemilik.
Kerjakan di **dev dulu** dengan urutan yang sama, UAT, baru prod. Jangan `migrate:fresh/refresh`, `db:wipe`, atau `--env=`
tanpa file `.env.<nama>`. Perubahan skema hanya additive (tabel baru dengan `Schema::hasTable` guard, tanpa FK).

## 0. Gerbang sebelum mulai

| # | Gerbang | Status |
|---|---------|--------|
| G1 | GO tertulis pemilik proses untuk deploy (brief: GO terpisah development / UAT / deployment) | Pending |
| G2 | Rilis Master Mesin (`README.md` §15) sudah jalan di target (migrasi `2026_12_02`-`04`, `mc_*`) | Cek per environment |
| G3 | Backup DB Trial dan IPC (mysqldump) tercatat, dengan nama file dan ukuran | Dilakukan saat hari-H |
| G4 | 4 migrasi data `2026_11_19_*` (Ingyu Ko): di dev sudah Ran (dicek 2026-12-07); di prod cek `migrate:status` dan putuskan dengan pemilik apakah ikut berjalan sebelum v2.0 | Dev beres; prod perlu dicek |
| G5 | K6: akun Viewer `@local.test` yang dapat menandatangani dibersihkan / dibatasi (khusus prod) | Open |
| G6 | `ZipArchive` terpasang di PHP server (impor Excel/CSV, ExportLocaleTest) | Cek |
| G7 | Push ke `development` memicu pipeline yang menjalankan `migrate --force` (termasuk 4 migrasi data Ingyu Ko bila masih Pending, lihat G4) | Pastikan G3 dan G4 beres sebelum push |

## 1. Prasyarat server (tanpa downtime, sebelum deploy kode)

1. **PHP** >= 8.3 (Laravel 13) dan ekstensi `zip` (`php -m | grep -i zip`).
2. **Font PDF Korea:** `sudo apt install fonts-noto-cjk` lalu `fc-cache -f` (PDF Journey/Excel bahasa `ko`). Chromium/Browsershot
   sudah ada sejak pass PDF 2026-08-28.
3. **.env `new_trial_validation_app`:**
   - `IPC_DB_HOST/PORT/DATABASE=ipc_system/USERNAME/PASSWORD` (akun **SELECT-only** ke `ipc_system`; dipakai Kesiapan Produk,
     Product Journey, seed master). Bila kosong/gagal, kolom IPC tampil "tidak tersedia", halaman lain tetap jalan.
   - `INTERNAL_API_TOKEN` (acak, panjang) dan `INTERNAL_API_ALLOWED_IPS` berisi IP server IPC (endpoint master pusat dari IPC).
4. **.env `ipc_app`:** `TRIAL_API_URL` (vhost loopback/host server Trial, `README.md` §13), `TRIAL_API_TOKEN` = `INTERNAL_API_TOKEN` di atas,
   `MACHINE_MASTER_DB_*` (`README.md` §15c; kini juga dipakai membaca IM master dari DB Trial).
5. **GRANT** untuk akun `MACHINE_MASTER_DB_*` (SELECT-only) pada database Trial: tabel `mc_*` (sudah), plus `vd_*` dan `md_*`
   setelah migrasi (butuh tabel ada dulu, jadi dijalankan di langkah 3c). Akun `IPC_DB_*` cukup SELECT pada `ipc_system`.
6. **Cron:** `* * * * * cd <app> && php artisan schedule:run` ada di **kedua** server app (cek duplikat baris: `crontab -l`).
   Jadwal yang masuk: Trial `validation:im-release` (per jam), `projects:sync-trial-stages` (per jam), `validation:plans-carry-over` (Senin 06:00, menggeser Validation Plan yang belum terlaksana ke minggu berikutnya), `ai:*`;
   IPC `lines:sync-machine-master --apply` (per jam), `products:sync-central-master --apply` (tiap 10 menit; sejak 2026-12-11 hanya membuat FG yang lolos aturan di 3f).
7. Queue worker IPC (import Excel, `README.md` §11) tetap berjalan; v2.0 tidak menambah worker baru.

**Pelajaran dev 2026-12-03 (cek sebelum prod):**
- Sebelum commit f61699c, rsync di `.gitlab-ci.yml` tidak pernah mengirim `new_trial_validation_app/config/database.php` (exclude tanpa jangkar ikut mencocokkannya). Pipeline tetap hijau karena Laravel memakai config bawaan framework. Gejala: kolom IPC "Tidak tersedia" dan log `Database connection [ipc_system] not configured`. Sudah diperbaiki; setelah pipeline prod, cek `ls config/database.php` di server.
- Kolom IPC juga butuh `IPC_DB_*` di `.env` server (akun SELECT-only). Setelah mengubah `.env`/config: `sudo php artisan config:clear` dan restart php-fpm.
- Commit yang hanya mengubah `.gitlab-ci.yml` hanya menjalankan job rsync (job `build_apps` dilewati oleh aturan `changes:`).

## 2. Urutan deploy (pipeline, bukan manual)

Pipeline menjalankan `migrate --force`; semua migrasi di bawah additive dan idempoten (`hasTable` guard).

### 2a. `new_trial_validation_app` (31 migrasi v2.0 sampai 2026-12-22)

| Migrasi | Isi |
|---------|-----|
| `2026_11_24_000001` | `pm_purchase_order_*` |
| `2026_11_25_000001` (2 file) | `pm_toolings.assignees`; Line Config: PROD acknowledge lalu PIE Leader approve |
| `2026_11_26_000001` | `vd_case_*` (Case, tautan, jenis) |
| `2026_11_27_000001` | `vd_assessment_*`, rencana mingguan |
| `2026_11_28_000001` | register QCO / IM / nomor Improvement |
| `2026_11_29_000001` | `vd_mixings` + turunannya |
| `2026_11_30_000001` | klasifikasi Case, `vd_fg_mappings` |
| `2026_12_01_000001` | `vd_im_masters` + revisi + penanda tangan |
| `2026_12_02_000001` | `mc_plants/lines/equipment` (Master Mesin, bila belum) |
| `2026_12_03_000001` | `mc_option_maps` |
| `2026_12_04_000001` | `mc_lines.ipc_category` |
| `2026_12_05_000001` | `md_*` (master pusat FG / Bulk / PM + log) |
| `2026_12_06_000001` | tabel Fase 3 (keputusan klien, evaluasi improvement, dll) |
| `2026_12_07_000001` | `vd_trial_delete_requests` |
| `2026_12_08_000001` | `vd_feedback_loops` + steps |
| `2026_12_09_000001` | `vd_mixings.type` + `risk` (nullable; baris lama tetap NULL) |
| `2026_12_10_000001` | `md_customers` + `md_brands`, kolom `brand` di tabel IM/Assessment/QCO; menyalin `vd_im_brand_codes` ke `md_customers` |
| `2026_12_10_000002` | `pm_toolings.client_name/brand`, `trial_line_configuration_reports.client_brand` |
| `2026_12_11_000001` | `ai_bot_interactions.routed_intent` (routing LLM lapis kedua untuk pertanyaan bot yang tidak dikenali) |
| `2026_12_12_000001` | `pm_improvements.source` (default `other_department` untuk baris lama) + `source_trial_id`; mengisi master `improvement_type` (4 baris, hanya bila belum ada) |
| `2026_12_13_000001` | Piloting fase B: `vd_assessment_extras.qty_po_text`, `vd_trial_meta.bulk_ready_na` |
| `2026_12_14_000001` | Monitoring 1st batch Mixing: hasil, perubahan batch record, status aksi (`vd_mixings`) |
| `2026_12_15_000001` | Pengecekan RNI Mixing: `planned_departments`, komentar dan pemeriksa (`vd_mixings`) |
| `2026_12_16_000001` | `vd_trial_validation_dates` (tanggal validasi bertingkat per trial) |
| `2026_12_17_000001` | `vd_validation_plans.carried_from_id` + `carry_reason` (geser otomatis plan mingguan) |
| `2026_12_18_000001` | `vd_mixings.br_revision_date` |
| `2026_12_19_000001` | `vd_mixings.product_category` |
| `2026_12_20_000001` | `vd_trial_meta.recommendation_line` |
| `2026_12_21_000001` | `vd_assessments.sales_date` |
| `2026_12_22_000001` | `md_finished_goods.ierp_item_type` |
| `2026_12_31_000001` | `md_ierp_items` (salinan item iERP tipe 1/2/3/6/7) + kolom `ierp_supply_type`/`ierp_status`/`ierp_item_type`/`ierp_synced_at` di master FG/Bulk/PM |
| `2026_12_31_000002` | **drop** `vd_im_brand_codes` (tabel mati; baris yang belum ada di `md_customers` disalin dulu) |
| `2026_12_31_000003` | index `md_ierp_items(supply_type,item_code)` + `ierp_supply_type` di master FG/Bulk/PM |

Semua kolom baru nullable (atau default aman) dan tidak ada FK; baris lama tidak diubah. Lokal: `migrate:status` 0 Pending (2026-12-10).

### 2b. `ipc_app` (setelah 2a, karena IPC membaca DB Trial)

`2026_12_02_100000` (`master_lines.machine_line_code`), `2026_12_02_200000` (tabel FG batch + Run ID),
`2026_12_02_300000` (snapshot IM + outcome). Semua nullable/additive; batch lama tidak diubah.

Verifikasi daftar sebelum eksekusi: `php artisan migrate:status` di kedua app dan bandingkan dengan tabel ini
(migrasi lama yang belum jalan harus dipahami dulu, bukan ikut dijalankan buta).

## 3. Perintah setelah migrasi (urut, masing-masing dry-run dulu)

Semua perintah menulis ke DB bersama; jalankan **atas perintah eksplisit**. `--dry-run` aman (rollback).

**3a. Master pusat (Trial):**
1. `php artisan master:seed-from-ipc` (dry-run: ringkasan + konflik nama) lalu `--apply`
   (`--report=/tmp/master-conflicts.csv` untuk CSV selisih nama; nama selisih hanya dilaporkan, IPC tidak disentuh).
   Rujukan lokal: 8.655 FG, 1.616 bulk.
2. `php artisan master:import-pm <file> --dry-run` lalu tanpa flag (bila file PM tersedia).
3. `php artisan validation:import-fg <csv-iERP> --dry-run` lalu tanpa flag (mengisi/memverifikasi master FG).

**3a-2. Customer dan Brand (baru 2026-12-03):**
1. Siapkan file khusus: salin **hanya sheet `Client`** dari `Beautysycn_issue_tracke.xlsx` ke file baru. Jangan unggah file aslinya: sheet `User` berisi kata sandi bawaan dan file itu sengaja tidak di-commit.
2. `php artisan master:import-customers <file> --dry-run` lalu tanpa flag. Acuan lokal: 444 customer unik (447 baris), 205 brand; idempoten, tidak menghapus. File siap pakai dibuat 2026-12-07 (hanya sheet `Client`, 448 baris termasuk kepala, sudah dicek tanpa sheet lain, kata sandi atau email); dry-run lokal: 0 baru / 447 diperbarui / 0 brand baru. Dev: 2026-12-07 perintah pertama gagal karena path contoh; status sesudahnya belum diverifikasi. Prod: belum diverifikasi. G4 dev: keempat migrasi `2026_11_19_*` sudah Ran (dicek 2026-12-07).
3. Jalankan **sebelum** UAT form IM / Assessment / QCO / Line Configuration / Check Tooling, karena dropdown Customer dibaca dari `md_customers` (kosong = dropdown kosong).

**3a-3. Master FG, kategori, dan mesin (baru 2026-12-10; urut, masing-masing dry-run dulu):**
1. `php artisan master:backfill-fg-from-products` (dry-run) lalu `--apply`. **Jalankan sebelum UAT picker FG:** picker produk di form Trial/Mixing/Project/IM/QCO kini mencari ke `md_finished_goods`, jadi setiap produk lama yang berkode FG asli harus sudah ada di master (hanya menambah baris, tidak mengubah/menghapus produk). Memilih FG yang belum punya baris `products` membuat baris cermin itu otomatis (`POST validation/fg-resolve`); tabel `products` dan `product_id` tetap dipakai aplikasi legacy.
2. `php artisan master:import-ierp-items <csv-iERP> --dry-run` lalu tanpa flag. **Sejak 2026-12-11 sinkron penuh per supply type:** semua item tipe 1/2/3/6/7 masuk `md_ierp_items`, FG/Bulk/PM baru dibuat di master masing-masing (sumber `ierp`), baris lama hanya ditandai tipe/status iERP (nama, BOM, aktif/nonaktif tidak diubah, tidak menghapus). `--deactivate-mismatched` menonaktifkan baris yang di iERP bertipe lain (default tidak). Lokal (file `item_202612091537.csv`): FG +12.171 (jadi 20.954), Bulk +7.557, PM +24.833, WIP 662, RM 43.045; 31 FG + 6 Bulk beda tipe. **Dampak IPC:** jalankan hanya setelah kode `ipc_app` dengan aturan sinkron 2026-12-11 sudah ter-deploy di server yang sama (lihat 3f). Dengan kode lama, cron IPC 10 menitan akan membuat ±12 ribu produk (mayoritas WIP/nonaktif) di Master Produk IPC.
3. `php artisan master:import-product-categories <file> --dry-run` lalu tanpa flag (master `product_category`, 2 nilai: Make up / Skin Care). Seperti Customer: buat file khusus yang hanya berisi sheet `Product`; jangan unggah `Beautysycn_issue_tracke.xlsx` asli (sheet `User` berisi kata sandi bawaan).
4. Master Mesin dari workbook final: `php artisan machines:import-excel "docs/Cosmax Line Specification Database 2026.xlsx" --dry-run`. Acuan lokal: 66 line aktif / 100 equipment aktif, tanpa peringatan duplikat (SC-13 sudah dibersihkan di workbook 2026-12-09). Idempoten per Line ID / Equipment ID. Status di dev/prod: belum diverifikasi.
5. Nama mesin di data trial: `php artisan machines:standardize-trial-machines` (dry-run) lalu `--apply`, kemudian `php artisan machines:normalize-trial-machines` (dry-run) lalu `--apply`. Dry-run lokal 2026-12-10: 0 trial yang akan ditulis ulang dan 33 nama mesin berbeda masih butuh keputusan pemetaan di Master Mesin > Pemetaan Opsi Trial (setelah itu perintah diulang). Nama lama tetap valid selama tidak diubah, jadi langkah ini tidak menghalangi rilis; jalankan hanya bila pemilik meminta data lama ikut dirapikan.
6. Opsional: `php artisan master:prune-unlinked-products` (dry-run) untuk produk tanpa kode FG asli dan tanpa keterkaitan apa pun. Dry-run lokal 2026-12-10: 0 produk yang bisa dipangkas; 24 produk tanpa kode FG asli masih terhubung ke trial/Case sehingga dipertahankan dan hanya dilaporkan (PIE perlu mengisi kode FG-nya).

**3b. Case dan nomor:**
1. `php artisan validation:backfill-cases --dry-run` (laporkan jumlah Case; tidak menulis dan tidak menyentuh `trials_header`) lalu tanpa flag.
   Idempoten; `--refresh-defaults` hanya bila tanggal siap bawaan H-1 perlu dihitung ulang.
2. `php artisan validation:number-improvements --dry-run` lalu tanpa flag (nomor `IMP-YYYY-NNN` untuk Improvement lama).

**3b-2. Impor sheet `IN` (opsional, hanya dev, perlu keputusan aturan impor):** `php artisan validation:import-in-sheet <file> --dry-run`, tinjau, lalu `--apply --user=<email>`; `--rollback` membatalkan. Default baris "tidak perlu trial" dilewati. Perintah ini tidak ada di pipeline.

**3c. IPC dan akses:**
1. Jalankan GRANT SELECT pada `vd_*` dan `md_*` untuk akun `MACHINE_MASTER_DB_*` (prasyarat 1.5).
2. `php artisan lines:map-machine-master` (dry-run) -> tinjau -> `--apply`; `lines:sync-machine-master --apply` sekali manual.
3. `php artisan products:sync-central-master` (dry-run) lalu `--apply` (salinan produk IPC dari master pusat; jadwal 10 menit menyusul).
4. `php artisan fg-batches:import <csv-iERP>` (dry-run) lalu `--apply` bila nomor batch FG ingin diisi sekarang.

**3f. Master iERP + sinkron produk IPC (baru 2026-12-11; IPC sedang dipakai, jadi urutannya wajib):**

Aturan sinkron baru di `ipc_app` (`SyncCentralMasterProducts`): sinkron penuh (cron 10 menit / tombol "Sinkron") hanya **membuat** FG baru di IPC bila aktif, status iERP bukan `Z`, bukan WIP (nama "(WIP" atau kode 12 digit berakhiran 101/201), tipe iERP FG (1) bila diketahui, **dan** dipakai di Trial Validation (trial, Assessment, IM, QCO, mapping FG, feedback loop) atau dibuat manual / dari IPC / seed IPC. Sisanya dilaporkan sebagai `skip`. Sinkron penuh juga tidak menghapus bulk IPC bila FG itu belum punya bulk di pusat, tidak menimpa nama IPC dengan nama dari daftar `products` lama, dan mencocokkan kode tanpa karakter tak terlihat (U+2060). Sinkron satu FG sesudah edit dari IPC tetap memakai aturan penuh. Ikut diperbaiki: sinkron satu FG untuk kode numerik sebelumnya tidak pernah jalan (perubahan baru masuk lewat cron), dan `master:seed-from-ipc` tidak lagi membuat baris `products` (sebelumnya crash pada nama kembar). Tidak ada migrasi baru di `ipc_app`.

Checklist dev setelah pipeline (ulang sama persis di prod):
1. **Kode sudah sampai di kedua server:** `git log -1 --oneline` (atau isi rsync) memuat commit sinkron ini di `ipc_app` **dan** `new_trial_validation_app`. Bila `ipc_app` belum ter-deploy, **jangan lanjut ke langkah 5**.
2. **Migrasi Trial:** `php artisan migrate:status` di `new_trial_validation_app`, 0 Pending. Yang terbaru: `2026_12_31_000001` (`md_ierp_items` + kolom iERP), `2026_12_31_000002` (drop `vd_im_brand_codes`, tabel mati; isinya sudah disalin ke `md_customers` oleh `2026_12_10_000001`), `2026_12_31_000003` (indeks). `ipc_app`: `migrate:status` 0 Pending (terakhir `2026_12_02_300000`).
3. **GRANT** akun `MACHINE_MASTER_DB_*` (SELECT-only): tambahkan `trials_header` di DB Trial (selain `mc_*`, `vd_*`, `md_*`). Tanpa GRANT ini sinkron tetap jalan, tetapi FG yang hanya dipakai di trial tidak dibuat di IPC.
4. **Baseline sinkron (sebelum impor iERP):** di `ipc_app`, `php artisan products:sync-central-master` (dry-run). Harapan: `update` 0 atau hanya baris yang dipahami, `orphan` = FG yang baru ditambah di IPC sejak seed terakhir + `FG-0001`/`FG-0002`. Bila ada `orphan` asli: `master:seed-from-ipc` (dry-run, cek konflik) lalu `--apply` di `new_trial_validation_app`, kemudian ulangi dry-run sinkron.
5. **Impor iERP:** `php artisan master:import-ierp-items <csv> --dry-run`, lalu tanpa flag. Aman dijalankan kapan saja setelah langkah 1-4; cron IPC tidak perlu dimatikan. Tetap pilih jam sepi (impor ±100 ribu item memakan waktu dan menulis ke DB bersama).
6. **Dry-run sinkron sesudah impor:** `create` harus puluhan, bukan ribuan, dengan baris `Not created in IPC (centre only): ...` sebagai ringkasan. Acuan lokal 2026-12-11 (pusat lokal + salinan IPC prod 11 Des): `ok 8.752, create 58, skip 12.179, orphan 2` (skip: WIP 6.886, hanya di iERP 4.174, nonaktif/Z 1.113, tipe iERP bukan FG 5). Bila `create` > 500 atau ada `-bulk` massal, **berhenti** dan matikan baris cron sinkron sementara.
7. **Biarkan cron jalan**, lalu setelah 10-20 menit cek di server IPC `storage/logs/laravel.log` (tidak ada galat baru) dan Master Produk IPC (jumlah produk naik sebesar `create` di langkah 6; produk dengan batch tidak berubah nama/bulk).
8. **Belum dijalankan di server mana pun:** pembersihan kode U+2060 di IPC tidak wajib lagi untuk sinkron (kode dicocokkan tanpa karakter itu), tetapi tetap disarankan dengan izin terpisah. IPC prod per 11 Des punya 6 kode berawalan U+2060: `665501001`-`665501004`, `667501002`, `667502002`.
9. **Review QA:** daftar 31 FG + 6 Bulk yang tipe iERP-nya beda ada di `new_trial_validation_app/docs/qa/Master_iERP_Type_Mismatch_2026-12-11.xlsx`. Jangan memakai `--deactivate-mismatched` sebelum QA mengisi keputusannya.

**3e. Format file input (template kosong di `deploy/templates/`, isi dari sumber nyata; jangan mengarang data produksi):**

| Perintah | Template | Kolom | Catatan |
|---|---|---|---|
| `master:import-pm <file>` | `pm-import-template.csv` | `pm_code`, `name` (wajib); `pm_type` (`primary`/`secondary`/`tertiary`), `supplier`, `uom`, `description`, `fg_code` (opsional, menautkan PM ke FG yang sudah ada di master) | CSV/XLSX. Alias header: `code`/`material_code`, `pm_name`, `type`, `unit`, `spec`, `vendor`. Idempoten per `pm_code`, tidak menghapus. `fg_code` yang tidak ada di master dihitung `links_unknown_fg`. Jalankan `master:seed-from-ipc` dulu agar FG ada. |
| `validation:import-fg <file>` | `ierp-fg-list-template.csv` | `fg_code`, `item_name` (wajib); `effective_date` (`YYYY-MM-DD` atau tanggal Excel) | CSV/XLSX hasil ekspor iERP. Idempoten per `fg_code`; nama berubah disimpan di `item_name_previous`; kode dummy (`FG-0001`) tidak masuk master. Mengisi/memverifikasi master FG. |
| `fg-batches:import <file> [--apply]` (di `ipc_app/`) | `fg-batch-import-template.csv` | `fg_code`, `fg_batch_no` (wajib); `qty`, `batch_date` (`Y-m-d`, `d/m/Y`, `d-m-Y`, `d.m.Y`) | Hanya CSV (pemisah `,` atau `;`, BOM aman). Default dry run. Idempoten per (`fg_code`, `fg_batch_no`). Menautkan batch IPC baru ber-Run ID dengan FG + nomor batch yang sama. Header dikenali lewat banyak alias (mis. `batch number`, `kode fg`). |

Template hanya berisi baris kepala. Validasi parsing: file kosong terbaca 0 baris dan satu baris contoh (dari luar repo) terbaca 1 baris pada dry-run, tanpa menulis ke DB. Antarmuka unggah di UI untuk PIE/Admin belum dibuat (kandidat v2.1); sementara impor lewat CLI atas perintah eksplisit.

**3d. Bersih-bersih:** `php artisan config:clear` di kedua app; reload php-fpm; cek `storage/` writable.

## 4. Rekonsiliasi (bukti, dicatat di Test Report)

Catat angka **sebelum** dan **sesudah**; selisih harus bisa dijelaskan.

| Cek | Sebelum | Sesudah / aturan |
|-----|---------|------------------|
| `trials_header` aktif | N | **Sama persis** (backfill tidak mengubah Trial) |
| Case hasil backfill | 0 | = jumlah kelompok (jenis, produk) dari dry-run |
| Trial tanpa Case | N | 0 setelah backfill |
| `md_finished_goods` | 0 | = FG IPC non-dummy (+ iERP); dry-run seed jadi acuan |
| `md_bulks` | 0 | = bulk unik IPC |
| Selisih nama FG | - | Laporan CSV, tidak ada nama IPC yang berubah |
| `pm_improvements` bernomor (nomor di tabel `vd_*`) | 0 | = jumlah Improvement yang sudah submit |
| IPC `ipc_batches` | M | **Sama persis**; Run ID hanya untuk batch baru |
| `master_lines` terpetakan | X | >= X (tidak pernah menimpa tautan yang ada) |
| Halaman `/validation/readiness` | - | Memuat < 1 detik; kolom IPC "tersedia" |
| `md_finished_goods.ierp_item_type` terisi | 0 | = jumlah FG yang cocok dengan CSV iERP (lokal 7.473 dari 8.773) |
| `master_options` `product_category` | 0 | 2 (Make up, Skin Care) |
| `mc_lines` / `mc_equipment` aktif | per environment | 66 / 100 setelah `machines:import-excel` (acuan workbook 2026-12-09) |
| `products` aktif | N | N atau lebih (hanya bertambah, lewat backfill FG dan pemilihan FG di form); tidak pernah berkurang kecuali `master:prune-unlinked-products` dijalankan |
| `vd_validation_plans` | per environment | Tidak berubah oleh migrasi; carry-over baru membuat baris pada Senin pertama setelah deploy |

Query cepat: `SELECT COUNT(*) FROM trials_header WHERE deleted_at IS NULL;`, `SELECT COUNT(*) FROM vd_cases;`,
`SELECT COUNT(*) FROM md_finished_goods;` (nama tabel dikonfirmasi dari migrasi sebelum dijalankan).

## 4b. Catatan verifikasi lokal 2026-12-10 (bukti, bukan eksekusi server)

| Cek | Hasil |
|-----|-------|
| `php artisan migrate:status` (DB lokal) | 0 Pending sampai `2026_12_22_000001` |
| Suite Pest | 1.120 tes lulus, 0 gagal (`MachineMasterTest` disesuaikan dengan workbook final) |
| Build frontend, `tsc`, ESLint, Pint | Bersih (Larastan: 19 galat lama di file yang tidak tersentuh) |
| Cek browser (Chromium headless, DB lokal, login Admin) | 8 halaman dimuat tanpa galat JavaScript: Validation Plan, form Trial, Report Summary, Master FG, form Mixing, Nomor IM, Nomor QCO, Dashboard; 404 hanya pada foto lampiran trial lokal yang file fisiknya memang tidak ada |
| Alur picker FG | Memilih FG di form Trial menghasilkan `product_id`, kode FG terisi, dan peringatan "FG belum lengkap" bila master belum lengkap |
| Validation Plan | Tabel W50 (Minggu, Case, SKU, Bulan Sales, Client, Qty, PM, Bulk, Status, Aksi) muat tanpa geser horizontal di layar 1440 px; ekspor Excel dan PDF mengikuti filter |

Temuan dan perbaikan dari cek ini: tabel Validation Plan sempat 13 kolom sehingga tombol Aksi terpotong; diringkas menjadi 10 kolom (catatan di bawah nama SKU, pengaju/pengonfirmasi di bawah status, tombol aksi menumpuk). Data uji (satu baris Plan dan satu baris `products` hasil uji picker) dihapus setelah pengecekan. Belum dicek di browser: tampilan PDF Plan/Report, dialog drill-down Dashboard, dan alur lengkap di server dev.

## 4a. Catatan rehearsal lokal 2026-12-03 (bukti, bukan eksekusi server)

Dijalankan di dua DB regresi lokal yang dibangun ulang dari salinan prod (409 trial, 1.283 batch IPC); server dev/prod tidak disentuh.

| Cek | Hasil lokal |
|-----|-------------|
| Trial aktif / tanpa Case | 409 trial (357 aktif); 325 Case, 0 Trial tanpa Case |
| Batch IPC | 1.283, sama sebelum dan sesudah |
| `md_finished_goods` | 8.706 (8.704 dari IPC + 2 FG berkode kotor yang sudah dibersihkan) |
| Line IPC terhubung ke Master Mesin | 47 dari 47 (45 otomatis + `MC-MANUAL`/`MC-AUTO` manual) |
| Proyek Tracker | 54 proyek, 318 stage, 31 toolings, 7 improvement; impor ulang idempoten |
| `/validation/readiness` | 200, dingin 526 ms, hangat sekitar 213 ms |
| Selisih nama FG | 161, hanya laporan CSV |

Langkah tambahan yang harus diulang di server karena data prod mengandungnya:
1. Hapus karakter U+2060 di depan `fg_code` IPC (`667502002`, `667501002`) sebelum `master:seed-from-ipc --apply`.
2. Daftarkan `MC-MANUAL` / `MC-AUTO` di Master Mesin, tautkan `master_lines` IPC `MC (manual)` / `MC (auto)` ke keduanya, lalu `lines:sync-machine-master --apply`.
3. `FG-0001`/`FG-0002` (produk contoh IPC, 15 batch) sengaja tidak ada di master pusat; `products:sync-central-master` melaporkannya sebagai orphan.

## 5. Verifikasi fungsional minimum (pasca-deploy, dengan akun nyata)

1. Login tiap peran: PIE, QA, PRNI/RNI, PPIC, Admin, Viewer. Sidebar sesuai peran.
2. `/validation/readiness` dan `/journey`: satu FG yang punya IM efektif dan batch IPC; cari lewat nomor IM dan Run ID.
3. PDF Journey `?locale=ko`: huruf Korea terbaca.
4. Master Produk IPC: ubah satu bulk -> muncul di `/master-data` dengan sumber "IPC" -> tersinkron balik dalam 10 menit.
5. Trial lama: buka satu Trial Approved; Report Summary dan tombol aksi benar (regresi); blok Timeline dan Rekomendasi Line tampil.
5a. Form Trial baru: cari dan pilih FG yang belum pernah dipakai (mis. hasil seed IPC); kode FG dan Packaging Type terisi, simpan berhasil. Master FG: dialog Tambah/Ubah FG tidak punya kolom Brand.
5b. `/validation/plans`: buat satu permintaan, cek kolom PM/Bulk dari tanggal diterima Assessment, tombol Konfirmasi/Batalkan terlihat tanpa geser, unduh Excel dan PDF.
6. `php artisan ai:status` dan `php artisan schedule:list` normal; log `storage/logs/laravel.log` bersih.

## 6. Rollback

Perubahan additive, jadi **jangan restore backup penuh** (menghapus data yang masuk sesudahnya).

1. **Matikan fitur lewat kode**, bukan skema: rollback deploy ke commit sebelumnya (pipeline). Tabel baru dibiarkan.
2. Data hasil perintah bisa dibatalkan terarah: `TRUNCATE` hanya pada tabel baru (`vd_*`, `md_*`) bila benar-benar perlu;
   backfill/seed idempoten sehingga dapat diulang. Urutan `DROP` (hanya bila terpaksa) dibalik dari tabel anak ke induk.
3. IPC: `UPDATE master_lines SET machine_line_code = NULL;` bila perlu; salinan produk dapat disinkron ulang.
4. Backup G3 hanya untuk bencana (tabel lama rusak), dan restore dilakukan per tabel, bukan seluruh DB.

## 7. Keputusan terbuka yang menahan eksekusi

- GO tertulis (G1) dan otorisasi FSD/development dari brief.
- G5 (K6, akun Viewer) dan, khusus prod, G4 (migrasi Ingyu Ko; di dev sudah Ran).
- Perlu tidaknya Primary dan Secondary PM dipisah di Validation Plan: data hanya punya satu tanggal PM diterima per Assessment dan `md_packaging_materials.pm_type` masih kosong, jadi tabel memakai satu kolom PM; pemisahan butuh tanggal per jenis PM (perubahan skema, belum diminta).
- Interpretasi Low Risk (dikonfirmasi saat UAT; tidak menghalangi migrasi).
- Tanggal go-live, penunjuk User PIC, dan jendela deploy.

## 8. Kandidat yang ditunda ke v2.1 (disetujui 2026-12-02)

| Kandidat | Ukuran | Ketergantungan | Usulan |
|----------|--------|----------------|--------|
| Hasil IM (PASS/FAIL/REVIEW) di halaman Approval dan PDF IPC | Sedang | Outcome IM sudah tersimpan (ipc_app `2026_12_02_300000`) | **Dibangun 2026-12-07** (lokal, belum di-commit): kartu di Approval (overview, Startup, Filling, Fillpack) + kotak PDF Startup / Filling / Fillpack; tanpa migrasi |
| Bulk lot no + qty terpakai per batch | Sedang | Keputusan field di Startup/Filling dengan QC | v2.1, setelah feedback UAT |
| Halaman unggah nomor batch FG iERP | Kecil | `fg-batches:import` sudah ada (CLI) | v2.1; bungkus UI + dry-run + laporan |
| Umur simpan resmi di IM | Kecil-sedang | Aturan QA tentang sumber kebenaran (IM vs master produk IPC) | Butuh keputusan QA dulu |
| Run ID untuk batch lama | Kecil | Keputusan apakah batch lama perlu Run ID retroaktif | Opsional; backfill command bila diminta |

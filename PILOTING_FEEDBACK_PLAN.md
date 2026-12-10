# Plan: Feedback Piloting Trial Validation v2.0 (putaran 1)

> **Pembaruan 2026-12-09:** spreadsheet kini 20 item. Selesai tambahan: #10 (Validation Date bertingkat), #12 (carry-over Validation Plan, tampilan tabel W50 + export belum dicek), #17.2, #17.3, #19, #20, Recommendation Line (#6), auto-fill form Trial dari Master FG, Customer/Brand opsional + peringatan FG lengkap. Masih terbuka: #7/#11 (list Product Type baru), #8 sisa (Sales Date kalender, urutan field), #15 (blok tanggal Report Summary, Q7), #18 (report mana? butuh screenshot), status kolom di spreadsheet. Detail: `new_trial_validation_app/CLAUDE.md` -> "sesi 2026-12-09".

Sumber: `docs/Feedback_Piloting_Trial_Validation_v2.xlsx` (17 baris + 15 screenshot tertempel).
`docs/Feedback_Piloting_Trial_Validation_v2_rev2.xlsx` masih template kosong (tidak ada isi).
Dibuat 2026-12-07. Status per 2026-12-07: Fase A selesai dan sudah di-commit + push; Fase B bagian 1 selesai
(commit `6bfc9b1`); #2 drill-down dashboard dan #4 Summarize BOM selesai, belum di-commit. Dari pertanyaan bagian 3
baru Q1 (#4) yang dijawab; sisanya belum.

Aturan yang tetap berlaku: migrasi hanya additive (kolom/tabel baru, `Schema::hasTable`/`hasColumn` guard),
tidak ada kolom lama yang dihapus atau diubah tipe; field yang "dihapus" cukup disembunyikan dari form.
Verifikasi di `new_trial_validation_system` lokal, tes di sqlite. id/en/ko untuk setiap string baru.

## 1. Ringkasan per item

| No | Area | Isi masukan (ditafsirkan) | Ukuran | Fase |
|---|---|---|---|---|
| 1 | Dashboard | "Breakdown by Product Type": buang kategori Mixing (trial lama ber-`product_type='Mixing'`) | S | A |
| 2 | Dashboard | Chart bisa diklik → daftar semua SKU kategori itu (mis. klik Cushion → semua SKU cushion), berlaku semua kategori | M | C ✔ |
| 3 | Assessment | Teks "FG not there yet? Add it in FG Master" jadi tombol yang terlihat | S | A |
| 4 | Assessment / FG master | Bulk & Packaging Material digabung jadi satu "Summarize BOM" (screenshot = dialog Add Finished Good) | M | B ✔ |
| 5 | Assessment | PO Quantity jadi teks bebas angka+huruf (contoh "5,000/sku") | S | B1 ✔ |
| 6 | Assessment | Hapus Recommended machine/line, Bulk Code, PM Code dari Assessment; Recommendation Line pindah ke form report trial | M | B1 ✔ (hapus) / C (Recommendation Line) |
| 7, 11 | Trial form | Label "Product Type" diganti "Packaging Type"; buat list baru "Product Type" (Face wash, dst.) | M | B1 ✔ (label) / B2 (list baru, Q2) |
| 8 | Assessment | Susunan field baru (lihat 3.B) termasuk tanggal PM/Bulk trial diterima (Bulk boleh N/A) | L | B1 ✔ (tanggal PM/Bulk) / B2 (Sales Date, Product Type, urutan, Q2-Q3) |
| 9 | My Work | Tambah Product Type; hubungkan ke form Check Tooling | S | A |
| 10 | Trial form | Validation Date per trial/scope: Trial 1 Filling (tgl trial + PM), Trial 2 Sealing (tgl + PM) | M | C |
| 12 | Validation Plan | Rencana per minggu; jika belum terlaksana otomatis geser ke minggu berikutnya + catatan alasan; tampilan seperti tabel "Validation Filpack Plan (W50)" | L | D |
| 13 | Line Config Report | Sembunyikan Customer & Brand di form | S | A |
| 14 | Line Configuration | Tambah tab/menu "Waiting On" | S | A |
| 15 | Report Summary | Tambah tanggal seperti tabel: Sales Date, Trial Request Date, Actual Date PM / Bulk / Trial, Trial Category, Result, Plan/Remarks | M | C |
| 16 | Mixing | Daftar "1st Batch Mixing Activity" + grafik mingguan (Pass/Re-mix/Fail, BR Done change/No need change/On progress) + monitoring update Batch Record oleh RNI | L | E |
| 17 | Master Mixing | Mixing Machine dari iERP atau master mesin; Product Category dari iERP | M | E |

## 2. Fase pengerjaan (urutan yang disarankan)

### Fase A: quick win tanpa skema (1 sesi) — SELESAI 2026-12-07 (sudah di-commit + push)
Hasil: #1 `Trial::productTypeBreakdown()` mengecualikan `product_type='Mixing'`; #3 tombol outline "+ FG belum ada?"; #9 kartu trial
My Work (draft/revisi/berjalan/perlu review/perlu approval) menampilkan badge Product Type dan link ke form Check Tooling lewat Case
(`CaseToolingCodes::linksForTrials()`); #13 Customer/Brand keluar dari form Line Configuration Report (nilai lama disimpan lewat hidden
input, tampil di view/PDF hanya bila terisi, `client_name` tidak wajib lagi, prop `customers` dibuang dari Report Summary); #14 kolom
"Menunggu" (Pembuat laporan / label lane PROD / PIE Leader) + tab "Menunggu Saya" (`?status=waiting_on_me`), kolom produk kini wrap.
Tes: `tests/Feature/PilotingFeedbackPhaseATest.php` (6) + 1 asersi `TrialLineConfigurationReportTest` disesuaikan; suite 1041 lulus.

Tambahan dari user di sesi yang sama (2026-12-07):
- **#3 versi 2: tambah FG tanpa pindah tab.** Tombol "+ FG belum ada?" membuka dialog Tambah Finished Good di atas dialog
  Assessment (komponen bersama `components/master-data/fg-form-dialog.tsx`, dipakai juga oleh halaman Master Data). Simpan lewat
  `master-data.fg.store` yang sudah ada (preserveState, error bag sendiri `assessmentNewFg`), lalu FG langsung terpilih di Assessment
  dan Nama SKU ikut terisi. Daftar PM dimuat hanya saat dialog dibuka (`fgPmOptions`, `Inertia::optional`). Tombol hanya untuk
  `can.manageMasterData` (Gate `manage-master-data` = PIE/Admin); yang lain melihat teks "Minta PIE / Admin menambahkannya".
- **"Buka report" langsung ke Line Configuration.** Tombol di daftar Line Configuration membuka `/trials/{id}/report#line-configuration`;
  section-nya punya `id` itu (`LINE_CONFIGURATION_ANCHOR`) dan menggulir ke dirinya bila hash cocok. Buka report dari tempat lain tetap
  mulai dari atas.

Rencana awal:
- **#1** `Trial::` / `DashboardController` breakdown product type: exclude `product_type='Mixing'` (Mixing v2 sudah punya tab sendiri). Kartu total trial tetap.
- **#3** `central_master.add_from_assessment` jadi `Button` (variant outline, ikon +) yang membuka `/master-data` tab FG di tab baru, atau langsung dialog Add FG bila PIE berhak.
- **#9** My Work: kolom/teks Product Type di kartu trial; kartu Check Tooling diberi link ke detail form Check Tooling (`toolings.show`) dan, bila trial punya Case dengan tooling, badge kode tooling di kartu trial.
- **#13** `TrialLineConfigurationReport` form: sembunyikan Customer + Brand (kolom `client_name`/`client_brand` tetap di DB, tidak divalidasi wajib lagi saat Kirim Approval).
- **#14** Line Configuration list: tab "Waiting On" = dokumen yang menunggu aksi user yang login (PROD acknowledge / PIE Leader approve), plus kolom "Waiting on" (siapa/tim) di semua tab.
- Tes Pest untuk #1, #13 (submit tanpa customer lolos), #14 (scope tab).

### Fase B: restrukturisasi Assessment + Product/Packaging Type (2-3 sesi)

**B1 — SELESAI 2026-12-07 (belum di-commit), dikerjakan tanpa menunggu jawaban bagian 3.** Rancangan disetujui user sebelum migrasi.
- Migrasi `2026_12_13_000001_add_piloting_phase_b_columns` (additive, guard `hasColumn`): `vd_assessment_extras.qty_po_text`
  (string 60) dan `vd_trial_meta.bulk_ready_na` (bool). Tanggal PM/Bulk Assessment memakai kolom `vd_assessments` yang sudah ada
  sejak Tahap 2 tapi tidak dipakai sejak fase 3 (`pm_received_date`, `bulk_received_date`, `bulk_na`). Sudah dijalankan di DB
  lokal `new_trial_validation_system`; status di dev/prod belum diverifikasi.
- **#5** Qty PO teks bebas (`qty_po_text`); `qty_po` angka tetap diisi dari angka di awal teks ("5,000/sku" / "5.000 pcs" -> 5000),
  selain itu NULL. Kolom daftar "Qty PO" menampilkan teksnya (data lama: angkanya).
- **#6** Recommended machine/line, Bulk Code, PM Code keluar dari form Assessment. Nilai lama tetap tersimpan (hidden input; kode
  Bulk/PM ikut terhapus hanya bila FG diganti, seperti sebelumnya). Prefill trial dari Case tetap memakai data lama + relasi FG.
  Kolom daftar PM/Bulk kini menampilkan tanggal diterima (atau N/A), bukan kode. Recommendation Line di report trial = Fase C.
- **#8 (sebagian)** Tanggal Packaging/Bulk Trial diterima di Assessment (opsional di sana) dan di form trial, keduanya dengan
  centang "Bulk N/A". Sinkron dua arah (`App\Services\Validation\CaseTrialDateSync`), yang terakhir disimpan menang, hanya nilai
  yang terisi yang menyeberang; Assessment -> hanya trial Case yang masih Draft / Need Revision. Submit for Review diblok bila
  tanggal PM kosong, atau tanggal Bulk kosong dan bukan N/A (`CheckTrialCompleteness`). Impor ulang IN sheet tidak menimpa tanggal.
- **#7 (label saja)** "Product Type" -> "Packaging Type" (id/en/ko) di form/daftar trial, Report Summary + PDF/Excel, dashboard,
  parameter validasi, master option, filter laporan, pesan kelengkapan. `trials_header.product_type` dan kunci
  `validation_parameters` tidak berubah. Label FG master (`central_master`), Check Tooling dan Mixing tidak disentuh.
- Tes: `tests/Feature/PilotingFeedbackPhaseBTest.php` (6); `TrialReviewTest` kini mengisi tanggal PM/Bulk di helper trial-nya.

**#4 Summarize BOM — SELESAI 2026-12-07 (belum di-commit), tanpa skema.** Jawaban Q1 dari user: "dijadikan kolom BOM aja bulk dan
PM code". Dialog Tambah/Ubah Finished Good (dipakai Master Data dan dialog "FG belum ada?" di Assessment) kini punya satu blok
"Summarize BOM": daftar baris Jenis (Bulk / PM) + Kode, bisa ditambah/dihapus. Kode Bulk diketik (yang belum ada dibuat otomatis,
Bulk pertama = utama), kode PM dipilih dari master PM. Blok ini tetap mengirim `bulk_codes` + `pm_codes[]`, jadi endpoint dan relasi
`md_fg_bulks` / `md_fg_packaging_materials` tidak berubah. Tabel FG: kolom Bulk dan PM digabung jadi satu kolom "BOM". Belum ada:
tampilan BOM read-only di Assessment/trial (tidak diminta). Catatan: master PM lokal masih kosong.

**#4 lanjutan: BOM hasil tempel iERP — SELESAI 2026-12-07 (belum di-commit), tanpa skema.** User mengonfirmasi BOM di form trial
adalah copy-paste iERP, komponen = PM. Aturan kode (dicek di IM BHUMI dan semua BOM di salinan prod lokal): Bulk = 10 digit dengan
digit ke-10 = 3; PM = 10 digit dengan digit ke-10 = 7 + 2 karakter; teks setelah `#` = komponen PM. `App\Support\BomText` /
`lib/bom.ts` membacanya (juga tempelan satu baris yang kodenya menempel ke nama). Form trial: tabel "Hasil baca BOM" + Kode Bulk
terisi otomatis dari BOM selama kosong/N/A. Report Summary, PDF, Excel (sheet BOM): BOM tampil sebagai tabel. Dialog FG: pilihan
"Tempel dari iERP" (satu textarea) atau "Input per baris"; tempelan membuat Bulk/PM yang belum ada di master beserta namanya.
Teks BOM yang tersimpan tidak diubah. Tes `PilotingBomTest.php` (6).

**B2 — sebagian besar sudah dikerjakan 2026-12-09:** Sales Date (`e02bf05`), QCO manual (`e7d9e04`), Product Type dari iERP (`ierp_item_type`, `9e9b043`), Product Category Mixing (2 nilai: Make up / Skin Care). **Belum terverifikasi:** urutan field final di form Assessment dan penyesuaian impor IN sheet untuk kolom baru.

Rencana awal (acuan B1 + B2):
Field Assessment baru (urutan sesuai #8, "(F)" = field):
1. SKU Name
2. Receive Date
3. Client (Customer picker yang sudah ada; Brand tetap opsional di bawahnya, belum disebut user)
4. **Sales Date** (kalender tanggal penuh, manual) – kolom baru `sales_date`; `sales_month` lama diisi otomatis dari tanggal ini agar filter/KPI lama tetap jalan
5. **Qty PO** teks bebas – kolom baru `qty_po_text` (string 60); `qty_po` angka lama diisi bila teks bisa diparse, kalau tidak NULL
6. **Packaging Type** – dari iERP (FG master)
7. **Product Type** – dari iERP (FG master), list baru
8. Trial Scope (= `validation_scope` yang ada, manual)
9. QCO Number – tampil "Coming soon / TBD" (keputusan sama dengan MKT/QA)
10. QCO Link – manual (kolom `qco_link` sudah ada)
11. **Date Packaging Trial Received** – wajib, bisa diisi di Assessment atau di form trial
12. **Date Bulk Trial Received** – wajib dengan opsi N/A, bisa diisi di Assessment atau di form trial
13. Risk

Dihapus dari form Assessment (#6): Recommended machine/line, Bulk Code, PM Code (data lama tetap di `vd_assessment_items`, tetap tampil read-only di detail lama bila ada). **Recommendation Line** dipindah ke form report trial (field baru di trial, lihat Fase C).

Pekerjaan:
- Migrasi additive pada `vd_assessments`: `sales_date`, `qty_po_text`, `product_type`, `pm_received_date`, `bulk_received_date`, `bulk_received_na`.
- Sinkron tanggal PM/Bulk dua arah antara Assessment dan trial: trial memakai `pm_ready_date`/`bulk_ready_date` yang sudah ada (Tahap 8a); aturan: nilai yang terakhir disimpan menang, keduanya mencatat sumber; trial tidak bisa disubmit for review bila PM kosong atau Bulk kosong-dan-bukan-N/A. Perlu kolom `bulk_ready_na` (tabel samping `vd_trial_extras` agar `trials_header` tidak disentuh, atau kolom nullable; diputuskan saat build).
- **#7/#11 Product Type vs Packaging Type:** nilai yang sekarang ada di `trials_header.product_type` (Tube, Cushion, ...) sebenarnya *packaging type* dan menggerakkan `validation_parameters`. Jangan ganti kolomnya: cukup ganti label UI jadi "Packaging Type" di form trial, report, dashboard, export. "Product Type" baru (Face wash, Sunscreen, ...) = list master baru (`master_options` type `product_category`, atau diambil dari FG master iERP), disimpan di tabel samping trial / Case.
- **#4 Summarize BOM:** di dialog Add/Edit Finished Good, satu blok "Summarize BOM" berisi daftar baris (jenis Bulk/PM + kode + nama), menggantikan textarea Bulk codes + select PM yang terpisah. Relasi tetap `md_fg_bulks` + `md_fg_packaging_materials`. Tampilan Assessment/trial menampilkan BOM ringkas read-only dari FG.
- Import IN sheet (`validation:import-in-sheet`) disesuaikan dengan kolom baru.
- Tes: simpan Assessment dengan Qty "5,000/sku", Bulk N/A, sinkron tanggal ke trial, submit trial diblok saat tanggal PM kosong.

### Fase C: Trial form, Report Summary, drill-down dashboard (2 sesi) — SELESAI 2026-12-09 (di-commit; belum dicek visual di browser)
Terbukti dari commit/migrasi: #10 `vd_trial_validation_dates` (`01a95d4`, migrasi `2026_12_16`), Recommendation Line (`56cda1a`, migrasi `2026_12_20`), #15 blok Timeline di Report Summary dan dashboard (`fb3a67d`), #2 drill-down dashboard.
- **#10 Validation Date bertingkat:** tabel baru `vd_trial_validation_dates` (trial_id, urutan, scope mis. Filling/Sealing, trial_date, pm_date, catatan). Form trial: daftar "Trial 1 / Trial 2 ..." yang bisa ditambah. `trials_header.validation_date` tetap diisi tanggal trial pertama (kompatibel legacy + KPI).
- **Recommendation Line** (dari #6) masuk form trial/report (side table, picker mesin/line dari Machine Master).
- **#15 Report Summary:** blok "Timeline" di halaman Report Summary dan PDF: Sales Date, Trial Request Date (receive date / tanggal request plan), Actual Date PM / Bulk / Trial, Trial Category, Result, Plan/Remarks. Juga tersedia sebagai tabel daftar (export Excel) mengikuti format screenshot.
- **#2 Drill-down dashboard — SELESAI 2026-12-07 (belum di-commit), tanpa skema.** Keputusan user: dialog, satu baris per SKU.
  Klik bar/irisan/kotak status → dialog berisi FG Code, Nama SKU, Packaging Type, Jumlah, data terakhir (link) + status + tanggal,
  dengan kotak cari; subjudul "N data · M SKU · periode". Endpoint JSON `GET /dashboard/drilldown` (`DashboardDrilldown`) memakai
  query yang sama dengan chart (akses user + periode aktif), jadi angka daftar = angka chart. Berlaku untuk: Breakdown & Proporsi
  Packaging Type (termasuk "Lainnya"), Status, Pending review per departemen, Packaging Type NPD, kartu status NPD / Improvement /
  Mixing, kartu Risk (daftar Assessment, hanya bagi yang boleh membuka register), Mesin / Risk / Tipe Mixing. Tidak ikut: chart
  tren (deret waktu), tab Project (sudah punya pop-up), kartu Line Configuration (sudah link ke daftar). FG code isian "N/A"/"-"
  dihitung sebagai belum ada FG (dikelompokkan per nama). Tes `DashboardDrilldownTest.php` (10).

### Fase D: Validation Plan mingguan (1-2 sesi) — SELESAI 2026-12-10 (di-commit)
Carry-over otomatis (`71dae1b`, migrasi `2026_12_17`, terjadwal Senin 06:00) dan tabel mingguan + ekspor (2026-12-10): `/validation/plans` kini bertabel (W50, Sales Month, Client, SKU, Qty, PM, Bulk, status, catatan), `plans/export` (xlsx) dan `plans/pdf` (landscape) membawa filter aktif; baris dari `ValidationPlanTable`. **Keputusan user: PM/Bulk diturunkan dari tanggal diterima di Assessment** (N/A, ready, expected, pending). **Satu kolom PM, bukan Primary + Secondary**: data hanya punya satu tanggal PM per Assessment dan `md_packaging_materials.pm_type` masih kosong; pemisahan butuh tanggal terpisah per jenis PM (perubahan skema, belum diminta).
- Tampilan mengikuti "Validation Filpack Plan of NPD (W50)": No, Sales Month, Client, Product Name, Qty, Primary PM, Secondary PM, Bulk (Ready / n/a / belum), Remark; filter per minggu (W50 dst.), export Excel/PDF.
- **Carry-over otomatis:** perintah terjadwal `validation:plans-carry-over` (Senin pagi): plan minggu lalu yang Confirmed/Requested tapi belum ada trial terlaksana untuk Case-nya dibuat ulang di minggu berikutnya (riwayat minggu asal disimpan, `carried_from_id`), dengan alasan. Alasan otomatis bila bisa diturunkan (PM belum diterima / Bulk belum diterima), selain itu "Belum diisi" dan PIE wajib melengkapi.
- Status Primary/Secondary PM per plan perlu sumber data: diturunkan dari tanggal terima PM (Fase B) atau diisi manual per plan.

### Fase E: Mixing monitoring + master (2 sesi) — SELESAI 2026-12-08 (committed `0e1a8a3` + `4d150bc`, migrasi `2026_12_14_000001` dijalankan di tes dan DB lokal 2026-12-08; dicek live dengan Playwright)
Dibangun dengan asumsi: RNI (dan Admin) yang mengisi, "Re-mix" hanya status (tidak membuat Mixing baru), form bisa diisi sejak Mixing tidak lagi Draft. Halaman `/mixings/monitoring` (tabel 1st batch per tahun, 2 grafik mingguan, tabel monitoring BR per tahun). #17: Mesin Mixing kini picker dari Machine Master (`mc_lines` kategori Mixing, nilai disimpan = nama line; teks lama tetap valid selama tidak diubah). Tes `MixingMonitoringTest.php`.
- **#16** Field baru di `vd_mixings`: hasil 1st batch (Pass / Fail / Re-mix), Batch Record (No change / Change), aksi ubah BR (Not yet / On progress / Done) + tanggal selesai; diisi/diupdate RNI setelah mixing selesai (bisa setelah approval, seperti disposisi).
- Halaman/tab "1st Batch Mixing Activity": tabel seperti screenshot + 2 grafik mingguan (Executed/Pass/Fail/Re-mix per minggu, dan status update BR: Done change / No need change / On progress + % done). Plus tabel "Monitoring update Batch Record by RNI" per tahun.
- **#17** Mixing Machine: picker dari Machine Master (`mc_equipment`, kategori mixer) bila ada; kalau iERP tidak punya, tambah equipment mixer di Machine Master (nilai teks lama tetap tampil). Product Category: list dari iERP/FG master atau master_options baru.

## 3. Pertanyaan untuk user mapping sebelum build

Status 2026-12-10: pertanyaan di bagian ini sudah tidak memblokir; Fase C, D dan sebagian besar B2 sudah dibangun (lihat status tiap fase di atas). Sisa yang belum terverifikasi: urutan field Assessment, impor IN sheet, dan pengecekan visual di browser. Riwayat 2026-12-07 di bawah dibiarkan apa adanya.

Status 2026-12-07: Q1 dijawab (BOM = satu kolom/daftar kode Bulk + PM di dialog FG, sudah dibuat). Q6 tidak perlu dijawab (Fase A membuat keduanya). Yang masih memblokir: Q2-Q3 (B2), Q4 (#10), Q5 (#12), Q7 (#15), Q8 (#16), Q9 (#17). Semua item yang tidak bergantung jawaban sudah dikerjakan.


1. ~~**#4**: "Summarize BOM" itu di dialog FG Master, di Assessment, atau keduanya? Isinya cukup kode Bulk + PM?~~ Dijawab 2026-12-07: di dialog FG, cukup kode Bulk + PM.
2. **#7/#8**: daftar nilai Product Type baru (Face wash, ...) dan Packaging Type: ada di iERP (kolom apa di file export iERP?) atau perlu dibuat master manual dulu? Teks "PM Type" di baris #7 terpotong: apakah ada list ketiga "PM Type"?
3. **#8**: Brand tidak disebut di daftar field, tetap dipertahankan? "Sales Date" sekarang tanggal penuh, bukan bulan, benar?
4. **#10**: jumlah trial per SKU bebas (Trial 1, 2, 3, ...) dan scope-nya bebas (Filling, Sealing, ...)? "PM" di situ = tanggal PM diterima untuk trial itu?
5. **#12**: definisi "trial terlaksana" = trial dibuat, disubmit, atau tanggal Validation Date sudah lewat? Alasan geser diisi siapa (PIE / PPIC)?
6. **#14**: "Waiting On" = dokumen yang menunggu saya, atau kolom yang menunjukkan menunggu siapa? (plan ini mengerjakan keduanya)
7. **#15**: "Trial Request Date" diambil dari Receive Date Assessment atau dari tanggal request Validation Plan?
8. **#16**: siapa yang mengisi status update Batch Record (RNI?) dan apakah "Re-mix" membuat Mixing baru atau hanya status?
9. **#17**: apakah sudah ada data mesin mixing (iERP / Excel) yang bisa diimpor?

## 4. Estimasi & dampak deploy
- Total ± 9-11 sesi kerja. Fase A bisa langsung dikerjakan; B-E menunggu jawaban pertanyaan terkait.
- Semua migrasi additive; perlu dijalankan di dev (pipeline `migrate --force`) sebelum piloting putaran 2.
- Setelah tiap fase: update kolom Status/Catatan Developer di file feedback (oleh developer) dan `TRIAL_VALIDATION_V2_PLAN.md`.

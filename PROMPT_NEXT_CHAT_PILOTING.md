Lanjutan pengerjaan "Feedback Piloting Trial Validation v2.0" di repo new_trial_validation_app (Laravel + Inertia, folder new_trial_validation_app/). Baca dulu CLAUDE.md root, new_trial_validation_app/CLAUDE.md (bagian "Piloting feedback v2.0", terutama "sesi 2026-12-09" dan "Fase E + Master Mesin"), PILOTING_FEEDBACK_PLAN.md (catatan pembaruan di atas), docs/Feedback_Piloting_Trial_Validation_v2.xlsx (20 item) dan git log terakhir. Balas dalam Bahasa Indonesia.

## Status per 2026-12-09 (akhir sesi)
Sudah di-commit + push user: semua pekerjaan sampai paket Mixing, FG-lengkap, auto-fill form Trial, Product Category (#17.2), Recommendation Line (#6) beserta dokumentasinya.

Selesai di sesi terakhir tetapi BELUM di-commit (cek `git status`):
1. Perbaikan tab Master: `project_category` dan `project_vendor` ditambahkan ke `MasterOptionController::BASE_TYPES` (sebelumnya tab muncul tetapi filter diabaikan).
2. Perbaikan overflow dialog Assessment: kolom grid `minmax(0,1fr)` di `components/fg-picker.tsx` dan `pages/validation/assessments/index.tsx` supaya nama FG panjang tidak melewati tepi dialog.
3. #15 blok Timeline di Report Summary + PDF + Excel: `app/Services/Validation/TrialTimeline.php` (hanya baca, tanpa migrasi), prop `timeline` dari `TrialReportController::reportCore()`, blok di `resources/js/pages/trials/report.tsx`, `resources/views/pdf/trial-report.blade.php`, sheet Excel "Timeline" (setelah Info Trial), string `report.timeline.*` dan `exports.excel.sheets.timeline` di id/en/ko, tes `TrialTimelineTest` (3 tes), `ExportLocaleTest` disesuaikan. Sumber data: Sales Date = `vd_assessments.sales_month`; Trial Request Date = `vd_assessments.receive_date` (jawaban Q7); Actual PM/Bulk = `vd_trial_meta`; Actual Trial = `vd_trial_validation_dates`; Result = `TrialOutcome`; Plan/Remarks = minggu `vd_validation_plans` + catatan run.
Migrasi `2026_12_17_000001` dan `2026_12_20_000001` sudah dijalankan di DB lokal (atas izin user). Cek visual (Playwright) sudah dilakukan untuk form Trial (auto-fill, Recommendation Line), form Mixing, dialog Assessment, dan blok Timeline. Suite penuh: 1092 lulus; 1 gagal lama (MachineMasterTest importer workbook, tidak terkait). Belum dicek: isi PDF/Excel Timeline secara visual, lead time di detail Mixing, auto-fill BOM dari PM (DB lokal tidak punya FG dengan Packaging Material).

## Tugas sesi ini (dua item, urutan bebas; saran: A dulu karena murni kode)
A. **Antrean Need Review / Need Approval belum menampilkan Mixing** (temuan lama). Mixing punya alur review per departemen + persetujuan e-signature sendiri (tabel `vd_mixings*`, bukan `trials_header`). Periksa dulu `ReviewController`, `ApprovalController`, `MyWork` (`DashboardController::myWorkData()`) dan controller Mixing; lalu tampilkan item Mixing yang menunggu review/approval user di antrean yang sama (atau kartu terpisah yang jelas), dengan tautan ke halaman detail Mixing dan scoping yang sama dengan aturan Mixing (policy yang ada, jangan buat aturan baru). Tambahkan tes. Konfirmasi dulu ke user bila desain ambigu (satu tabel campur vs tab terpisah).
B. **#8 sisa**: Sales Date kalender penuh. Kolom baru `sales_date` (date) di `vd_assessments` lewat migrasi ADDITIVE baru (tanggal berikutnya, mis. `2026_12_21_000001`); `sales_month` lama diisi otomatis dari tanggal itu supaya filter/KPI lama tetap jalan; backfill baris lama bila aman (hari = 1 dari `sales_month`, tandai bila perlu). Ubah input "Bulan sales" di dialog Assessment menjadi kalender penuh, isi baris Sales Date di Timeline (#15) dengan tanggal penuh, dan periksa penyesuaian impor IN sheet (`validation:import-in-sheet`). Sisa #8 lain yang masih menunggu: Product Type di Assessment dan urutan field final (tanyakan ke user sebelum mengerjakan). Jalankan migrasi di DB lokal hanya dengan `--path` dan setelah user setuju.

## Masih terbuka (menunggu input user, jangan dikerjakan dulu)
- #7/#11: list Product Type baru (Face wash, dst.) akan diisi MANUAL lewat halaman Master oleh PIE (keputusan user 2026-12-09); arti "PM Type" yang terpotong masih tanya.
- #18 "Report view belum sesuai dengan inputan": belum jelas report mana; minta screenshot/contoh field.
- #12: cek tampilan tabel "Validation Filpack Plan (W50)" + export Excel/PDF.
- Daftar Jadwal Trial (#10) sebagai tabel terpisah di Report/PDF/Excel mengikuti format screenshot: informasinya sudah ada di blok Timeline; hanya dibuat bila user memintanya.
- Migrasi baru yang belum dijalankan di server dev/prod: 2026_12_13 sampai 2026_12_20 (semua additive; user yang menjalankan lewat pipeline). Pekerjaan PIE non-kode: pindah 34 equipment LEG-01, isi kode FG 24 produk, `master:prune-unlinked-products` di server.
- Rapikan kolom Status/Catatan Developer di spreadsheet feedback (#10, #12, #15, #17, #19, #20 dst. Selesai; #8, #18 Dianalisis) bila user minta.

## Aturan repo
- Prod sedang dipakai: hanya perubahan aditif; tidak ada migrate manual ke DB bersama oleh Claude (DB lokal new_trial_validation_system boleh, hanya dengan --path file migrasi baru dan atas permintaan user); tes tidak boleh menyentuh trial_validation_system_prod.
- Jangan commit/push tanpa diminta; izin commit berlaku per permintaan.
- Regenerasi Wayfinder: php artisan wayfinder:generate --with-form.
- Di Windows tulis file lewat Python dengan encoding utf-8 eksplisit (newline='' agar line ending terjaga); hati-hati newline literal di string JS lewat heredoc Python (pakai Edit tool bila perlu). Pint di mesin ini mengubah line ending banyak file; periksa `git diff --stat`.
- Cek visual: `npm run build` lalu `php artisan serve --port=9001`, Playwright dari `node_modules/playwright` (login admin@local.test / admin123, trial milik admin untuk uji tulis: 241, kembalikan data uji setelahnya). Trial milik user lain tidak bisa di-edit admin (TrialPolicy::update).
- Menyimpan trial otomatis membuat Case + link `vd_case_links` (kind trial); tes yang butuh Case sebaiknya memakai yang sudah ada, bukan membuat link kedua (unique kind+ref_key). Helper tes `seedTrialMasterOptions()` ada di TrialFormTest.php; jalankan bersama file itu bila tes dijalankan sendiri.
- Gate sebelum selesai: Pint, tsc, ESLint, Prettier, Pest penuh, npm run build.

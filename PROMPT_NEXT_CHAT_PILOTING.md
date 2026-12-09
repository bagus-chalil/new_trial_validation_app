Lanjutan pengerjaan "Feedback Piloting Trial Validation v2.0" di repo new_trial_validation_app (Laravel + Inertia, folder new_trial_validation_app/). Baca dulu CLAUDE.md root, new_trial_validation_app/CLAUDE.md (bagian "Piloting feedback v2.0", terutama "sesi 2026-12-09" dan "Fase E + Master Mesin"), PILOTING_FEEDBACK_PLAN.md (catatan pembaruan di atas), docs/Feedback_Piloting_Trial_Validation_v2.xlsx (20 item) dan git log terakhir. Balas dalam Bahasa Indonesia.

## Status per 2026-12-09
Sudah di-commit + push user: Fase A, B1, #2, #4, Fase E, take-down Master Produk, RNI Check Mixing, #10 Jadwal Trial, #12 carry-over plan, paket Mixing (#17.3/#19/#20), FG-lengkap + Customer/Brand opsional di Assessment.

Selesai di sesi 2026-12-09 tapi BELUM di-commit (cek `git status`):
1. Auto-fill form Trial dari Master FG (Packaging Type, Kode Bulk, BOM; tidak menimpa isian user).
2. #17.2 Product Category Mixing: master_options `product_category` (Make up, Skin Care dari sheet Product Beautysycn), perintah `master:import-product-categories`, kolom `vd_mixings.product_category`, field lama "Kategori Produk" dilabeli "Jenis Parameter Validasi". Migrasi 2026_12_19 + impor sudah dijalankan di DB lokal.
3. Recommendation Line (#6) di form Trial + Report Summary/PDF/Excel: `vd_trial_meta.recommendation_line`, migrasi `2026_12_20_000001` BELUM dijalankan di DB lokal.
Suite penuh: 1090 lulus, 1 gagal lama (MachineMasterTest importer workbook, tidak terkait). Belum ada cek visual di browser untuk semua perubahan sesi ini.

## Langkah awal yang disarankan
- Tanyakan user: jalankan migrasi `2026_12_20_000001` dan `2026_12_17_000001` (carry-over, masih Pending) di DB lokal dengan `--path`? Lalu cek visual (Playwright, login admin@local.test / admin123, `npm run build` + `php artisan serve --port=9001`): form Mixing (Change/No change, tanggal revisi, Product Category, lampiran BR Sebelum/Sesudah, lead time di detail), dialog Assessment (kotak FG belum lengkap + tombol lengkapi, Customer/Brand opsional), form Trial (auto-fill, Recommendation Line, Jadwal Trial).
- Rapikan kolom Status/Catatan Developer di spreadsheet feedback (#10, #12, #17, #19, #20 dst. Selesai; #8, #15 Dianalisis) bila user minta.

## Masih terbuka
- #7/#11: list Product Type baru (Face wash, dst.) + arti "PM Type" yang terpotong; menunggu sumber (iERP atau master manual). Sheet Product Beautysycn hanya punya Make up / Skin Care.
- #8 sisa: Sales Date kalender penuh (kolom `sales_date`, `sales_month` lama diisi otomatis), Product Type di Assessment, urutan field final, penyesuaian impor IN sheet.
- #15: blok tanggal Report Summary (Sales Date, Trial Request Date, Actual Date PM/Bulk/Trial, Trial Category, Result, Plan/Remarks) + daftar Jadwal Trial #10 di Report/PDF/Excel; menunggu Q7 (Trial Request Date dari Receive Date Assessment atau tanggal request Validation Plan).
- #18 "Report view belum sesuai dengan inputan": belum jelas report mana; minta screenshot/contoh field.
- #12: cek tampilan tabel "Validation Filpack Plan (W50)" + export Excel/PDF.
- Antrean Need Review / Need Approval belum menampilkan Mixing (temuan lama).
- Migrasi baru yang belum dijalankan di server dev/prod: 2026_12_13 sampai 2026_12_20 (semua additive; user yang menjalankan lewat pipeline). Pekerjaan PIE non-kode: lihat prompt sebelumnya (pindah 34 equipment LEG-01, isi kode FG 24 produk, `master:prune-unlinked-products` di server).

## Aturan repo
- Prod sedang dipakai: hanya perubahan aditif; tidak ada migrate manual ke DB bersama oleh Claude (DB lokal new_trial_validation_system boleh, hanya dengan --path file migrasi baru dan atas permintaan user); tes tidak boleh menyentuh trial_validation_system_prod.
- Jangan commit/push tanpa diminta; izin commit berlaku per permintaan.
- Regenerasi Wayfinder: php artisan wayfinder:generate --with-form.
- Di Windows tulis file lewat Python dengan encoding utf-8 eksplisit; hati-hati newline literal di string JS lewat heredoc Python (pakai Edit tool bila perlu). Pint di mesin ini mengubah line ending banyak file; periksa `git diff --stat`.
- Gate sebelum selesai: Pint, tsc, ESLint, Prettier, Pest penuh, npm run build.

Lanjutan pengerjaan "Feedback Piloting Trial Validation v2.0" di repo new_trial_validation_app (Laravel + Inertia, folder new_trial_validation_app/). Baca dulu CLAUDE.md root, new_trial_validation_app/CLAUDE.md (bagian "Piloting feedback v2.0", terutama "Fase E + Master Mesin + take-down Master Produk"), PILOTING_FEEDBACK_PLAN.md dan git log terakhir. Balas dalam Bahasa Indonesia.

## Status per 2026-12-08 (malam)
Selesai dan sudah di-commit + push oleh user:
- Fase A, B1, #2 drill-down, #4 Summarize BOM, Fase E (Mixing 1st batch monitoring + picker mesin), picker mesin Trial dari Machine Master, take-down Master Produk, perintah machines:standardize-trial-machines.

Selesai di sesi 2026-12-08 sore (BELUM tentu di-commit, cek `git status`):
1. Perbaikan 500 `/mixings/monitoring` untuk kasus nol baris (koleksi Eloquent kosong + unique() -> getKey on int). Tes regresi sudah gagal tanpa perbaikan.
2. Perintah `master:prune-unlinked-products` (dry-run default, `--apply` soft delete). Di DB lokal: #51 dan #169 dihapus (soft), 24 produk tanpa FG tapi punya relasi dibiarkan (termasuk #49 "Produk test" yang ternyata punya 3 trial). Belum dijalankan di server.
3. Alur Mixing "RNI Check" (keputusan user): PIE submit -> status `RNI Check` (pending RNI) -> RNI pilih OK (lanjut ke review department + approval seperti biasa, memakai departemen/approver yang dipilih PIE, disimpan di kolom baru `planned_departments`) atau "Perlu perbaikan" (status `Need Revision RNI`, komentar wajib + upload gambar/PDF kategori "Koreksi RNI", kembali ke PIE). Monitoring 1st batch kini bisa diisi PIE dan RNI. Migrasi `2026_12_15_000001` (4 kolom di vd_mixings) sudah dijalankan di DB lokal saja. Policy `rniCheck`, rute `mixings.rni-check`, lang id/en/ko, tes di MixingTest + MixingMonitoringTest.
4. Fase C #10 (Validation Date bertingkat) — backend + form: tabel baru `vd_trial_validation_dates` (migrasi `2026_12_16_000001`, sudah dijalankan di DB lokal saja), model `ValidationTrialDate`, action `SaveTrialValidationDates`, rules `validation_dates.*` (scope, trial_date, pm_date, note, maks 10), `validation_date` header otomatis = tanggal trial pertama (`TrialRequestRules::withHeaderDate` lewat prepareForValidation di Store/UpdateTrialRequest), edit page mengirim `trial.validation_dates`, blok "Jadwal Trial" di `resources/js/pages/trials/form.tsx` menggantikan input Tanggal Validasi tunggal (Trial 1, Trial 2, ... dengan scope datalist dari master validation_scope). Tes: tests/Feature/TrialValidationDatesTest.php (3). Asumsi kerja: jumlah trial & scope bebas, "PM" = tanggal PM untuk trial itu.

## Yang masih terbuka
- Cek visual (Playwright, login admin@local.test / admin123, `php artisan serve --port=9001` setelah `npm run build`): blok "Jadwal Trial" di /trials/create dan /trials/{id}/edit, form RNI Check di /mixings/{id} (status RNI Check, sebagai user RNI), picker mesin Mixing/Trial, pencarian nama di /admin/masters.
- #10 sisa: tampilkan daftar Jadwal Trial di Report Summary / PDF / Excel (terkait #15 blok Timeline, menunggu Q7), dan pertimbangkan KPI lead time memakai run pertama (sudah otomatis lewat validation_date).
- Fase C lain: Recommendation Line, #15 blok Timeline Report Summary (Q7).
- Fase D (#12 Validation Plan mingguan + carry-over): asumsi kerja "trial terlaksana" = sudah disubmit, alasan geser diisi PIE. Tanyakan user apakah mulai.
- Fase B2 (list Product Type baru, Sales Date penuh + Brand, urutan field Assessment final, impor IN sheet): masih menunggu jawaban Q2-Q3.
- Antrean Need Review / Need Approval belum menampilkan Mixing (temuan lama).
- Pekerjaan PIE (bukan kode): pindahkan 34 equipment di line LEG-01 ke line yang benar di Master Mesin; isi kode FG untuk 24 produk; jalankan `master:prune-unlinked-products` di server (dry-run dulu); "Shrink STEAM no.1-5" kini satu equipment, tanya user bila perlu dipisah.
- Migrasi baru yang belum dijalankan di server: `2026_12_15_000001` dan `2026_12_16_000001` (user yang menjalankan).

## Aturan repo
- Prod sedang dipakai: hanya perubahan aditif, tidak ada migrate manual ke DB bersama oleh Claude (DB lokal new_trial_validation_system boleh, hanya dengan --path file migrasi baru), tes tidak boleh menyentuh trial_validation_system_prod.
- Jangan commit/push tanpa diminta; izin commit berlaku per permintaan.
- Regenerasi Wayfinder: php artisan wayfinder:generate --with-form.
- Tulis file lewat Python di Windows dengan encoding utf-8 eksplisit. Di Bash tool, backslash di string PHP termakan; tulis file PHP lewat Python/heredoc lalu jalankan dengan: php artisan tinker --execute="require 'path';" (jangan tinker <file>, itu menggantung). Pint di mesin ini mengubah line ending banyak file; periksa `git diff --stat` dan kembalikan file yang tidak relevan.
- Gate sebelum selesai: Pint, tsc, ESLint, Prettier, Pest penuh, npm run build. Larastan punya 1 error lama di ProjectDashboard::build().

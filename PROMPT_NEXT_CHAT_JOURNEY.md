# Prompt untuk chat baru: Product Journey Fase 2 (Risk Assessment / QCO Light)

Salin blok di bawah ini sebagai pesan pertama di chat baru.

---

Kita lanjutkan **Product Journey** di `new_trial_validation_app/` (Laravel + Inertia React). Jawab dalam Bahasa Indonesia. Branch `development`.

**Baca dulu, berurutan:**
1. `PRODUCT_JOURNEY_PLAN.md` (root repo): sumber kebenaran. Isinya alur 6 tahap, status Fase 1, spesifikasi Risk Assessment (QCO Light), aturan dari Lomo, dan keputusan yang masih terbuka.
2. `new_trial_validation_app/CLAUDE.md` -> bagian "Product Journey phase 1" (paling bawah), lalu root `CLAUDE.md` -> "Product Journey single entry point".
3. Kode yang relevan: `app/Services/Validation/JourneyStages.php`, `CaseNumbering.php`, `CaseJourney.php`, `app/Http/Controllers/ValidationJourneyController.php`, `ValidationAssessmentController.php`, `resources/js/pages/journey/{index,show}.tsx`, `resources/js/components/validation/journey-stages.tsx`.

**Sudah selesai (Fase 1, sudah di-commit dan di-push):** nomor formal `PJ-{NPD|IMP|MIX}-{YYMM}-{urut}` di `vd_cases.journey_no` (tanpa kode customer; `case_no` lama jadi alias), pita 6 tahap di halaman Journey, tombol "Mulai Journey Baru", Assessment hanya NPD/IMP, sidebar disederhanakan (Check Tooling, Improvement, Project tetap terpisah).

**Tugas sekarang: Fase 2, Risk Assessment (QCO Light)** per Journey, sesuai spesifikasi di `PRODUCT_JOURNEY_PLAN.md`:
- Satu Risk Assessment per Journey; 4 kartu departemen (PRNI, RNI-Formulator, RNI-CT, PIE) yang boleh diisi paralel; tiap departemen menutup dengan Low/Medium/High; ada kesimpulan akhir (kategori risiko + trial scope bila Medium/High).
- Aturan: CT belum selesai = tidak masuk agenda meeting; cek tooling paralel dan tidak memblokir; rekomendasi trial wajib tapi boleh di-adjust saat meeting, dan menjadi draft scope di Validation Plan; Meeting by Exception (konfirmasi langsung di aplikasi bila tidak ada beda pendapat).
- Tampilkan sebagai panel di tahap 1 pada pita Journey, integrasikan ke `JourneyStages` (tahap 1 selesai bila risk assessment final) dan notifikasi departemen yang ditunggu.
- Ikuti pola proyek: tabel baru additive (`Schema::hasTable` guard, tanpa FK ke tabel shared), Action classes, FormRequest, lang id/en/ko dengan paritas kunci, Pest test, Pint/Larastan/tsc/ESLint.

**Aturan keras repo ini (jangan dilanggar):**
- Aplikasi sudah live: hanya tabel baru/kolom additive, tidak ada `migrate:fresh`/`db:wipe`, jangan tulis ke `trial_validation_system_prod`. Verifikasi di DB lokal `new_trial_validation_system` saja; jangan sentuh dev/prod. Tes berjalan di sqlite.
- Jangan pakai factory di tinker (tinker menyentuh DB nyata).
- Jangan `--apply` `validation:backfill-journey-numbers` tanpa persetujuan eksplisit saya.
- Jangan commit/push tanpa saya minta. Commit message berbahasa Inggris, akhiri dengan baris Co-Authored-By dari konteks sesi.
- Sebelum mulai, ajukan **satu** pertanyaan ringkas bila ada keputusan terbuka di plan yang memblokir (misalnya apakah perubahan formula/PM/tooling setelah QCO selesai cukup memperbarui bagian yang terdampak), selebihnya ambil default yang masuk akal dan laporkan.

**Pertanyaan yang masih menunggu jawaban saya (tanyakan lagi di awal):** (1) boleh `--apply` backfill `journey_no` untuk 611 Case di DB lokal; (2) grup sidebar Mixing dan Penomoran disederhanakan atau dibiarkan; (3) cek server dev/prod: apakah migrasi `2026_12_23_000001` sudah ikut jalan (push ke `development` memicu `migrate --force`).

Setelah Fase 2 selesai, verifikasi di browser nyata (Chromium headless seperti sesi sebelumnya), lalu update `PRODUCT_JOURNEY_PLAN.md`, kedua `CLAUDE.md`, dan checkpoint memory sebelum menawarkan commit.

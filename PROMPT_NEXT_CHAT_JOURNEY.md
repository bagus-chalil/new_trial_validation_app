# Prompt untuk chat baru: Product Journey Fase 3 (Meeting Mode)

Salin blok di bawah ini sebagai pesan pertama di chat baru.

---

Kita lanjutkan **Product Journey** di `new_trial_validation_app/` (Laravel + Inertia React). Jawab dalam Bahasa Indonesia. Branch `development`.

**Baca dulu, berurutan:**
1. `PRODUCT_JOURNEY_PLAN.md` (root repo): sumber kebenaran. Alur 6 tahap, Fase 1 dan Fase 2 (sudah selesai), spesifikasi Fase 3, aturan dari Lomo, keputusan terbuka.
2. `new_trial_validation_app/CLAUDE.md` -> bagian "Product Journey phase 1" dan "Phase 2" (paling bawah), lalu root `CLAUDE.md` -> "Product Journey single entry point".
3. Kode Fase 2: `app/Actions/Validation/RiskAssessmentWorkflow.php`, `app/Services/Validation/RiskAssessmentRules.php` (status agenda `incomplete | waiting_ct | meeting | direct | final`), `ValidationRiskAssessmentController.php`, `ValidationJourneyController::riskPayload()`, `resources/js/components/validation/risk-assessment-panel.tsx`, `resources/js/pages/journey/show.tsx`, `lang/{id,en,ko}/risk.php`, `tests/Feature/RiskAssessmentTest.php` (jalankan bersama `ValidationAssessmentTest.php` karena helper `va*` ada di sana).

**Sudah selesai:** Fase 1 (nomor `PJ-...`, pita 6 tahap, Mulai Journey Baru) dan Fase 2 (Risk Assessment / QCO Light: 4 kartu departemen paralel, tutup dengan Low/Medium/High, konfirmasi PIE, trial scope menjadi catatan Validation Plan, tata letak Journey 2 kolom). Commit `0e88977` + polesan UI. Migrasi `2026_12_24_000001` sudah jalan di DB lokal `new_trial_validation_system` saja.

**Tugas sekarang: Fase 3, Mode Meeting** (lihat plan, bagian Fase 3):
- Layar "Mode Meeting": antrean Journey yang butuh dibahas (agenda `meeting`), terpisah dari yang `direct` (konfirmasi langsung) dan `waiting_ct` (tidak masuk agenda, muncul lagi di meeting berikutnya). Meeting by Exception: hanya yang High risk, CT tidak compatible, atau beda penilaian.
- Dari layar itu PIE bisa menyesuaikan rekomendasi trial per departemen, lalu konfirmasi kesimpulan (`via_meeting`) tanpa pindah halaman.
- Badge "Menunggu saya" per tahap/kartu untuk departemen yang masih harus mengisi (Pekerjaan Saya dan pita tahap).
- Rekomendasi trial otomatis menjadi draft scope Validation Plan (sudah sebagian: catatan Plan kosong terisi scope; lengkapi bila perlu).
- LLM tidak perlu; bila ingin ringkasan "kenapa Medium", tanyakan dulu (Ollama bisa saya aktifkan).
- Tata letak halaman Journey sudah 2 kolom dan simetris (termasuk ringkasan trial | Linimasa di bawah); pertahankan: tidak ada ruang kosong, kartu sejajar, gaya modern dengan animasi halus (CSS/Tailwind, Ollama bisa saya aktifkan bila perlu).

**Aturan keras repo ini (jangan dilanggar):**
- Aplikasi live: hanya tabel baru/kolom additive, tidak ada `migrate:fresh`/`db:wipe`, jangan tulis ke `trial_validation_system_prod`. Verifikasi di DB lokal `new_trial_validation_system`; jangan sentuh dev/prod. Tes berjalan di sqlite.
- Jangan pakai factory di tinker. Jangan `--apply` `validation:backfill-journey-numbers` tanpa persetujuan saya.
- Login lokal untuk cek browser: minta kredensial akun lokal ke saya di awal (jangan ditulis ke file yang di-commit; jangan membuat akun sendiri). Playwright ada di `node_modules`; matikan `public/hot` sementara bila Vite dev tidak jalan, lalu kembalikan.
- Jangan commit/push tanpa saya minta. Commit message berbahasa Inggris, akhiri dengan baris Co-Authored-By dari konteks sesi.
- Sebelum mulai, ajukan **satu** pertanyaan ringkas hanya bila ada keputusan terbuka yang memblokir; selebihnya ambil default masuk akal dan laporkan.

**Pertanyaan yang masih menunggu jawaban saya:** (1) boleh `--apply` backfill `journey_no` untuk 611 Case di DB lokal; (2) grup sidebar Mixing dan Penomoran disederhanakan atau dibiarkan; (3) cek server dev/prod: apakah migrasi `2026_12_23_000001` dan `2026_12_24_000001` sudah ikut jalan (push ke `development` memicu `migrate --force` di pipeline). Tanyakan lagi di awal.

Setelah selesai: verifikasi di Chromium nyata, jalankan gate (Pint, Larastan untuk file baru, tsc, ESLint, Prettier, build, tes), update plan + kedua `CLAUDE.md` + checkpoint memory, baru tawarkan commit.

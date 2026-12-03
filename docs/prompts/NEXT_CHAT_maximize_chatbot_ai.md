# Prompt chat berikutnya: maksimalkan chatbot "Asisten Trial" dengan AI

Salin blok di bawah ini ke chat baru (Claude Code, folder `c:\laragon\www\new_trial_validation_app`).

---

Lanjutan Trial Validation v2.0 / QAC SuperApp. Baca dulu: `CLAUDE.md` root, `new_trial_validation_app/CLAUDE.md`
(bagian "AI-readiness", "Bot expansion plan", "Vision Service as the single text-AI provider"),
`new_trial_validation_app/AI_READINESS.md`, `docs/QAC SuperApp_Integrated_Quality_Visual_Brief_20261126.pdf`,
dan `vision-service/CLAUDE.md` + `vision-service/insights.py`.

## Kondisi sekarang (jangan dibangun ulang)

- Bot "Asisten Trial" (`resources/js/components/bot-widget.tsx`, `POST /bot/ask`, `BotController`) berbasis aturan:
  `IntentRecognizer` (15 intent, keyword + fuzzy + alias yang diajarkan admin), `TrialBotTools` (read-only, semua lewat
  `Trial::scopeVisibleTo`), `BotAnswerComposer` + `lang/{id,en,ko}/ai.php`, log `ai_bot_interactions`, admin
  `/admin/bot-questions`. Tidak ada LLM di jalur bot.
- Halaman **Quality Overview** (`/validation/overview`, sudah jadi di branch lokal, belum di-commit): angka dihitung
  `Services/Validation/QualityOverview`, AI hanya menulis ulang fakta lewat `Services/Ai/QualityOverviewAnalyzer`
  -> `InsightClient` -> Vision Service `POST /api/insights/summarize` (kind `quality_overview`). Pola ini yang dipakai
  ulang: **aplikasi menghitung fakta, Vision Service (Ollama) hanya merangkai kalimat, tidak pernah memutuskan.**
- Vision Service (`c:\laragon\www\vision-service`, FastAPI, Ollama `qwen3.8:27b`): tiap jenis AI = satu entri `KINDS`
  di `insights.py` (prompt, `guard_decisions`, pagar anti approve/reject/hold). Server Ollama serial (satu permintaan
  sekali jalan), jadi pakai `Cache::lock` + cache jawaban seperti `QualityOverviewController::summary`.
- Pelajaran dari uji nyata: model pernah membalik makna ("IPC tanpa IM efektif" jadi "IM dan IPC berjalan") dan salah
  membaca angka sebagai kode. Prompt sudah ditambah aturan "pertahankan makna, jangan gabungkan fakta". Semua fitur
  baru wajib diuji dengan Ollama nyata di id, en, ko, bukan hanya mock.
- Cara menjalankan lokal: `.env` Trial `VISION_INSIGHTS_ENABLED=true`, `VISION_SERVICE_URL=http://127.0.0.1:8000`;
  Vision Service: `LOAD_PADDLEOCR=0 venv\Scripts\python.exe -m uvicorn main:app --port 8000` (butuh tunnel Ollama
  `ssh -L 11434:127.0.0.1:11434 ...`). Verifikasi UI dengan Chromium Puppeteer (`~/.cache/puppeteer/chrome/...`),
  bukan `npx playwright install`. Jangan `taskkill php.exe` (mematikan Laragon); hentikan server uji lewat PID port.

## Tujuan sesi ini

Buat bot lebih pintar dan interaktif **tanpa melepas pagar keselamatan**: tetap rule-based sebagai jalur utama,
LLM hanya sebagai lapis kedua yang membaca fakta yang sudah dihitung.

1. **Jawaban bahasa alami untuk pertanyaan yang tidak cocok intent.** Saat `IntentRecognizer` mengembalikan `unknown`,
   jangan langsung "did you mean": coba rute LLM terbatas. Langkah: (a) LLM (kind baru `bot_route`) hanya memilih
   SATU intent dari daftar tertutup + parameter (kode trial, status, N) dalam JSON, tanpa jawaban bebas;
   (b) kode kita memvalidasi hasilnya, lalu menjalankan tool read-only seperti biasa; (c) bila tidak yakin, tetap
   "did you mean". Log hasilnya agar admin bisa mengajarkan alias dari pertanyaan yang tadinya unknown.
2. **Jawaban dirangkai AI dari hasil tool** (opsional per jawaban, tombol/preferensi "Jelaskan lebih natural"):
   fakta dari `TrialBotTools` -> kind `bot_answer` -> kalimat id/en/ko. Fakta anonim (tanpa nama orang), cache,
   fallback ke template yang ada kalau Vision Service mati.
3. **Intent baru berbasis Quality Overview / Readiness**: "FG mana yang IPC-nya jalan tanpa IM efektif?",
   "bagaimana kesiapan FG 605705010?", "ringkas kondisi siklus mutu". Pakai `QualityOverview` / `FgReadiness`
   (sudah memakai visibility pengguna), bukan query baru.
4. **Interaktif**: saran tindak lanjut sebagai chip yang bisa diklik di bawah tiap jawaban, deep-link ke halaman
   sumber (Report Summary, Product Journey, Kesiapan Produk), dan konteks percakapan ringan (kata "itu/trial tadi"
   merujuk ke kode terakhir; simpan di sisi klien, bukan di DB).
5. **Pemantau proaktif (shadow mode dulu)**: pakai `ai_lessons` (`step_duration`, `weighing_*`, `not_ok_pattern`)
   untuk catatan "trial X menunggu lebih lama dari biasanya (P90 = ... jam)" di Quality Overview, hanya sebagai
   advisory, tidak mengirim notifikasi otomatis.

## Pagar yang tidak boleh dilanggar

- Bot dan AI tidak pernah menulis data, tidak memutuskan, tidak menyarankan approve/reject/hold (ada
  `violates_advisory` di Vision Service; perluas bila kind baru berpotensi melanggar).
- Semua data lewat policy/`visibleTo`; perluas `BotLeakTest` untuk setiap intent/kind baru (Draft orang lain,
  soft-deleted, trial yang belum ditugaskan tidak boleh muncul, termasuk lewat rute LLM dan ringkasan AI).
- Tidak ada PII ke Vision Service: nama/email orang dianonimkan (`Anonymizer`), hanya kode/angka.
- Prod sudah dipakai: tabel baru hanya additive (`Schema::hasTable` guard), jangan `migrate` ke DB bersama dari
  lokal, tes pakai sqlite. Branch terpisah, jangan push tanpa konfirmasi saya.
- Server Ollama serial: timeout, lock, throttle, dan fallback wajib ada; fitur mati bersih bila
  `VISION_INSIGHTS_ENABLED=false`.

## Cara kerja yang saya minta

- Jawab dalam Bahasa Indonesia; kode, identifier, dan commit message tetap Inggris.
- Mulai dengan rencana singkat bertahap (tiap tahap berakhir dengan tes hijau supaya bisa dijeda), tunjukkan,
  lalu kerjakan. Uji tiap tahap dengan Ollama nyata (id/en/ko) dan screenshot Chromium (terang + gelap).
- Gerbang akhir: Pest penuh, `composer lint:check`, `composer types:check` (abaikan 5 error lama yang bukan dari
  perubahan ini), ESLint, Prettier, `tsc --noEmit`, `npm run build`, tes `vision-service/tests/test_insights.py`.
- Desain UI harus modern dan konsisten dengan halaman Quality Overview (kartu, gradien halus, dark mode, mobile).
- Jangan menjalankan apa pun yang menulis ke server dev/prod. Perintah server saya jalankan sendiri dan tempel hasilnya.

---

Catatan untuk saya (bukan bagian prompt): sebelum chat ini, kedua perubahan lokal (Quality Overview di Trial, kind
`quality_overview` di `vision-service` branch `feat/quality-overview-insight`) belum di-commit.

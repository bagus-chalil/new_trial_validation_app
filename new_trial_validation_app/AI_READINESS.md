# AI-readiness (persiapan data untuk chatbot / AI)

Tujuan: data trial sudah berbentuk tetap, bersih, dan teranonimkan, jadi saat chatbot/AI masuk
tidak perlu mengolah data dari nol. Pola mengikuti `digipark-solution/agent-training-pack`
(kontrak berskema + set evaluasi + LLM hanya memberi draf).

## Aman untuk produksi
- Semua command **hanya membaca** tabel aplikasi. Satu-satunya tulisan: tabel baru `ai_data_flags`
  (tabel samping; tidak ada `ALTER` pada `trials_*`/`users`, legacy tidak terpengaruh).
- Migrasi `2026_10_14_000001_create_ai_data_flags_table` additive + guard `hasTable`. Tanpa migrasi pun
  `ai:export` dan `ai:quality-scan` (dry run) tetap jalan; hanya pemblokiran teks sampah yang belum aktif.
- Belum ada kode yang memanggil AI/LLM dan tidak ada route/UI baru.

## Command
| Command | Fungsi |
|---|---|
| `php artisan ai:quality-scan` | Laporan teks sampah/uji (dry run, tidak menulis apa pun) |
| `php artisan ai:quality-scan --apply` | Simpan temuan ke `ai_data_flags` (idempotent) |
| `php artisan ai:export [--only-final] [--include-suspected]` | JSONL + manifest (sha256) di `storage/app/private/ai-export/` |

## Kontrak
`resources/ai/trial_document.schema.json` (versi di `config/ai.php`). Satu dokumen per trial:
header, hasil parameter, statistik timbangan (n/mean/min/max/std + nilai), review, ringkasan lampiran,
Line Configuration, `quality`, dan `retrieval_text` (potongan teks untuk embedding/RAG).
Ubah bentuk dokumen = naikkan `schema_version` + perbarui skema + tes `AiReadinessTest`.

## Anonimisasi
- Orang (email/nama) -> `u_xxxxxxxxxxxx` (HMAC-SHA256 dengan `APP_KEY`, stabil antar export).
- Produk/batch tetap ada secara default (internal). Sebelum kirim ke penyedia model eksternal:
  `AI_ANONYMIZE_PRODUCT=true` dan/atau `AI_INCLUDE_BOM=false` di `.env`.
- Teks bebas (komentar, remark) TIDAK di-scrub; nama di dalam komentar masih terbawa.

## Langkah berikutnya (belum dikerjakan)
1. Terapkan migrasi di server (otomatis lewat CI `migrate --force`), lalu `ai:quality-scan --apply`.
2. `reason_code` terstandar untuk NOT OK / Need Revision (butuh perubahan form + master option).
3. Golden set evaluasi (pertanyaan + jawaban benar hasil kurasi manusia) untuk menguji chatbot.
4. Chatbot: tool read-only yang dibungkus `TrialPolicy` / `Trial::scopeVisibleTo()`.

## Self-learning, Fase 1 (shadow mode)
Bot belajar sendiri dari data tanpa review manusia; hasil belum ditampilkan atau dipakai siapa pun.
- `php artisan ai:learn` -> tabel `ai_lessons` (+ `ai_learning_runs`). Hanya membaca tabel aplikasi.
- Pelajar: `weighing_baseline` (rentang berat normal per produk + section) dan `weighing_consistency`
  (sebaran normal antar sampel dalam satu trial, per product_type + section, memakai koefisien variasi).
- Pengaman otomatis: trial uji coba/terhapus tidak dipelajari, minimal 5 trial, median/MAD tahan outlier,
  keyakinan dihitung otomatis, pelajaran yang tidak lagi didukung data otomatis dicabut.
- Dijadwalkan harian (01:30 scan, 02:00 learn) lewat `routes/console.php`; server butuh cron `schedule:run`.
- Pelajar `not_ok_pattern`: seberapa sering tiap parameter validasi NOT OK per product_type (N/A tidak dihitung,
  teks remark tidak disimpan); `hotspot` bila >= 3 trial NOT OK dan >= 20%.
- Pelajar `step_duration`: durasi normal (jam) persiapan, review per departemen, dan approval; `slow_hours` = persentil 90
  (bukan sigma, karena data durasi sangat condong).
- `php artisan ai:status` memeriksa kesehatan job (gagal bila run terakhir > 36 jam = cron belum terpasang).
- CI/CD: stage `test` memblok deploy bila tes gagal; setelah `migrate`, pipeline menjalankan `ai:quality-scan --apply`,
  `ai:learn`, `ai:status` (hanya peringatan). Cron `schedule:run` dipasang manual sekali, lihat `deploy/README.md` bagian 12.
- Sisi tanya-jawab bot (mulai 2026-10-14): tabel log `ai_bot_interactions` (sumber training: pertanyaan tak cocok = antrean intent baru,
  👎 = bahan koreksi, 👍 hasil kurasi = golden set), `BotInteractionLogger` (user dipseudonim, tanpa duplikat dalam 10 detik) dan
  `TrialBotTools` (6 tool read-only: myQueue, trialsByStatus, trialStatus, stuckTrials, notOkHotspots, weighingNorm). Sudah ada: pengenal pertanyaan (`IntentRecognizer`) dan template jawaban id/en/ko (`lang/*/ai.php` + `BotAnswerComposer`). Belum ada:endpoint `/bot/ask`, widget chat, prune retensi 90 hari. Catatan: teks pertanyaan
  tidak di-scrub, jadi tabel ini hanya untuk Admin dan dihapus berkala.
- Belum ada: tampilan hasil (Fase 2). Tipe produk tanpa timbangan (mis. Mixing) memang tidak punya pelajaran timbangan.

## Bot belajar mandiri (2026-12-24)

`ai:bot-learn` (02:30) membaca log pertanyaan 30 hari terakhir dan menyimpan **arti** sebuah pertanyaan di `ai_bot_memories`, bukan jawabannya. Data dan hak akses selalu dihitung ulang untuk orang yang bertanya. Email disamarkan sebelum disimpan atau dikirim. Detail: `CLAUDE.md` -> "Chatbot reads data + learns nightly".

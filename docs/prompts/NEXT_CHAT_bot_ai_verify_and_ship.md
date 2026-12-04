# Prompt chat berikutnya: verifikasi visual + rapikan + ship bot AI (Asisten Trial)

Salin blok di bawah ini ke chat baru (Claude Code, folder `c:\laragon\www\new_trial_validation_app`).

---

Lanjutan bot "Asisten Trial" / Quality Overview (Trial Validation v2.0). Baca dulu: `CLAUDE.md` root,
`new_trial_validation_app/CLAUDE.md` (bagian "AI-readiness", "Vision Service as the single text-AI provider"),
`docs/prompts/NEXT_CHAT_maximize_chatbot_ai.md` (prompt sesi sebelumnya, lima poin) dan `vision-service/CLAUDE.md`.

## Kondisi sekarang (jangan dibangun ulang)

Branch `feat/bot-ai-assist`, tiga commit terakhir (belum di-push, belum di-deploy):
`ec73b75` intent Quality Overview / IPC tanpa IM / kesiapan FG, `34bc80e` fitur di bawah, `ae3d036` (revert format schema JSON).
Kelima poin prompt sebelumnya sudah ada:

1. Rute LLM tertutup untuk pertanyaan `unknown`: `BotLlmRouter` -> Vision Service `/api/insights/route`.
2. "Jelaskan lebih natural": `BotNaturalizer` + `POST /bot/{interaction}/explain` -> kind `bot_answer`. Jawaban template tampil
   dulu dan jadi cadangan. Jawaban asli disimpan di cache server (`bot-answer:{id}`, 30 menit), bukan dipercaya dari klien.
   Nama orang dan email disamarkan (`[orang]`), hasil di-cache, ada lock + throttle, mati bersih bila `VISION_INSIGHTS_ENABLED=false`.
3. Intent baru: `quality_overview`, `ipc_without_im`, `fg_readiness`.
4. Chip tindak lanjut + deep link (`BotFollowUps`, link relatif) dan konteks percakapan ringan (`BotConversation`; widget menyimpan
   trial/FG terakhir, server memvalidasi ulang kodenya, visibilitas tetap milik pengguna).
5. Pemantau proaktif `Services/Validation/ProcessWatch` (advisory): trial yang menunggu lebih lama dari P90 `step_duration` per tahap;
   kartu "Pemantau proses" di Quality Overview + satu fakta tanpa nama untuk panel AI. Tidak mengirim notifikasi.

Pesan Vision Service: repo `c:\laragon\www\vision-service`, branch `feat/bot-route-insight` (sudah berisi kind `bot_answer` dan
route; belum di-push). Server uji lokal: `LOAD_PADDLEOCR=0 venv\Scripts\python.exe -m uvicorn main:app --port 8000`
(butuh tunnel Ollama `11434`, model `qwen3.8:27b`). Pastikan service sudah di-restart supaya memuat kind `bot_answer`
(cek `GET /api/insights/kinds`).

Pelajaran: jangan `taskkill`/`Stop-Process` proses yang bukan milik sesi (auto-mode menolaknya); pakai port lain untuk instance uji.
Di shell Bash tool, heredoc berisi banyak tanda kutip sering gagal parse: tulis skrip dengan Write lalu jalankan.

## Tujuan sesi ini

1. **Verifikasi visual** (belum pernah dilihat langsung): widget bot (tombol "Jelaskan lebih natural", teks hasil AI + catatan,
   chip tindak lanjut, link, mobile) dan kartu "Pemantau proses" di `/validation/overview`, terang + gelap, id/en/ko, dengan Chromium
   Puppeteer (`~/.cache/puppeteer/chrome/...`, bukan `npx playwright install`). Butuh akun uji lokal: minta saya password atau
   buat user uji sementara di DB lokal `new_trial_validation_system` lalu hapus lagi. Perbaiki bug tata letak yang muncul.
2. **Uji nyata end-to-end lewat HTTP** (bukan hanya controller langsung): login, tanya status trial, klik "Jelaskan", ajukan
   pertanyaan lanjutan "itu", pastikan konteks dan chip bekerja; cek juga saat Vision Service dimatikan (soft error, jawaban template utuh).
3. **Kualitas pemantau proses di data nyata**: salinan lokal memberi 142 trial "terlambat" (data prod lama, ada yang menunggu 3.000+ jam).
   Putuskan bersama saya apakah perlu batas atas/pengelompokan (mis. pisahkan "macet lama" vs "baru melewati P90"), lalu terapkan.
4. **Rapikan sisa**: error Larastan baru `BotLlmRouter.php:89` (`list<string>`), `ProcessWatch::build()` agak kompleks
   (pecah jadi metode kecil bila bisa tanpa mengubah perilaku), tambahkan intent bot "trial menunggu lebih lama dari biasanya" yang
   memakai `ProcessWatch` (rule-based, tanpa LLM) beserta `BotLeakTest`.
5. **Dokumentasi + ship**: catat bagian baru di `new_trial_validation_app/CLAUDE.md` ("AI-readiness") dan `vision-service/CLAUDE.md`
   (kind `bot_answer`), lalu siapkan daftar perintah deploy untuk saya jalankan sendiri (Vision Service dulu, baru Trial; env baru:
   `BOT_NATURAL_ENABLED`, `BOT_NATURAL_*`, `BOT_LLM_ROUTE_*`; migrasi `routed_intent` additive). Jangan push atau deploy tanpa konfirmasi saya.

## Pagar yang tidak boleh dilanggar

- Bot dan AI tidak pernah menulis data, tidak memutuskan, tidak menyarankan approve/reject/hold.
- Semua data lewat policy / `Trial::visibleTo`; perluas `BotLeakTest` untuk tiap intent atau kind baru.
- Tidak ada PII ke Vision Service (nama/email disamarkan, hanya kode/angka).
- Prod sudah dipakai: tabel baru hanya additive, jangan `migrate` ke DB bersama dari lokal, tes pakai sqlite.
- Server Ollama serial: timeout, lock, throttle, fallback wajib; fitur mati bersih bila flag off.

## Cara kerja yang saya minta

- Jawab dalam Bahasa Indonesia; kode, identifier, commit message Inggris.
- Rencana singkat bertahap, tiap tahap berakhir dengan tes hijau.
- Gerbang akhir: Pest penuh, `composer lint:check`, `composer types:check` (abaikan error lama di luar perubahan ini), ESLint,
  Prettier (jangan ikut memformat `resources/ai/trial_document.schema.json`), `tsc --noEmit`, `npm run build`,
  `vision-service/tests/test_insights.py`.
- Perintah yang menulis ke server dev/prod saya jalankan sendiri dan tempel hasilnya.

# Product Journey: satu pintu masuk (rencana, mulai 2026-12-10)

Tujuan: pengguna awam masuk lewat **Product Journey** dan tidak bingung. Assessment, QCO Light (risk assessment), Plan, Trial, IM, IPC dan Surveillance terlihat sebagai satu jalur per produk; departemen lain memberi feedback di satu halaman. Prinsip dari diagram user: **Digital First, Meeting by Exception**; conditional dependencies; single source of truth; no redundant data entry.

Node pertama diagram lama ("QCO Light, Assess the risk digitally") diganti namanya menjadi **Product Journey**.

## Jalur 6 tahap (urutan tetap)

| # | Tahap | Fungsi | Sumber sekarang |
|---|---|---|---|
| 1 | Product Journey | Assess the risk digitally | Assessment + (Fase 2) Risk Assessment |
| 2 | PIE Project Management | Prepare the process | Validation Plan, Project, Check Tooling |
| 3 | Trial Validation | Validate the process | Trial, Line Config |
| 4 | Instruksi Mutu | Standardize the process | IM Master |
| 5 | IPC | Control the process | `ipc_app`, baca-saja |
| 6 | Quality Surveillance | Improve the process | Feedback loop, Improvement |

Papan tulis (foto user, 2026-12-10) menegaskan alurnya: NPD -> QCO + check tools (PIE) -> "Need invest?" (ya -> Project) -> "Need Trial?" (ya -> Validation Plan oleh PPIC -> Validation Report oleh PIE -> "Need Rev?" ya -> Project; tidak -> IM oleh QA). Form check: PRNI = submitter, RNI = kontributor, PIE = reviewer, Prod = konfirmasi. Hanya **NPD (Real NPD, CR-NPD) dan Improvement**; tidak ada Mixing di alur Assessment.

## Fase 1 (SELESAI 2026-12-10, belum dijalankan di dev/prod)

- Nomor formal `PJ-{NPD|IMP|MIX}-{YYMM}-{urut 3 digit}`, kolom `vd_cases.journey_no` (migrasi `2026_12_23_000001`, nullable + unique). Sengaja **tanpa kode customer** (customer opsional; kolom `client` Assessment lama berisi kode, bukan nama, dan 76 kode tidak ada di master). `case_no` lama (`VAL-...`) tetap sebagai alias, tampil kecil di bawah nomor baru; pencarian menerima keduanya. Urutan memakai counter terkunci `vd_case_counters` yang sama.
- `CaseNumbering::formatJourney()`, `ValidationCase::displayNo()`, perintah `validation:backfill-journey-numbers` (dry-run default, `--apply` hanya mengisi `journey_no`, idempotent). **`--apply` belum dijalankan** di DB lokal mana pun (dry-run lokal: 611 Case).
- Pita 6 tahap di halaman Journey (`JourneyStages` service + `components/validation/journey-stages.tsx`), status done/active/action/todo, dihitung baca-saja dari data Case.
- Tombol "Mulai Journey Baru" di daftar Journey membuka dialog Assessment (`?new=1`). Daftar jenis Case di Assessment hanya NPD dan IMP (`ValidationCaseType::ASSESSMENT`); jenis MIX tetap ada untuk modul Mixing.
- Sidebar disederhanakan: Quality Overview, Kesiapan Produk, Validation Assessment pindah jadi tombol di atas daftar Journey; Disetujui dan Ditolak keluar dari sidebar (ada di Laporan). Grup Project (Improvement, Check Tooling, Project) sengaja dibiarkan terpisah. Grup Mixing dan Penomoran belum diubah.

## Fase 2: Risk Assessment (QCO Light), DIBANGUN 2026-12-10 (commit `0e88977` + polesan UI; migrasi `2026_12_24_000001` sudah dijalankan di DB lokal `new_trial_validation_system`, belum di dev/prod)

Hasil: tabel additive `vd_risk_assessments` + `vd_risk_assessment_depts` (migrasi `2026_12_24_000001`, tanpa FK), `RiskAssessmentWorkflow` (start / simpan draft / tutup kartu / konfirmasi / buka kembali + notifikasi), `RiskAssessmentRules` (siapa mengisi kartu mana, status agenda `incomplete | waiting_ct | meeting | direct | final`), `ValidationRiskAssessmentController` (`journey.risk.*`), panel modern animasi di halaman Journey (`risk-assessment-panel.tsx`), lang `risk` id/en/ko. Assessment baru lewat UI otomatis memulai Risk Assessment (importer tidak); Case lama tanpa Risk Assessment tetap tahap 1 'done' dan PIE bisa menekan 'Mulai'. Tahap 1 selesai bila Risk Assessment final. Catatan Validation Plan kosong otomatis diisi trial scope (scope final, atau gabungan rekomendasi departemen). Peran: PRNI = kartu PRNI, RNI = kartu Formulator dan CT, PIE = kartu PIE dan konfirmasi akhir. Lampiran PDF CT diganti kolom referensi/link (upload belum dibangun). Keputusan default: perubahan setelah final = PIE membuka kembali.

Polesan UI (2026-12-10, dicek di Chromium 1440px dengan login lokal): kartu Journey disusun 2 kolom (Cek Tooling | Improvement, Validation Plan | Nomor QCO & IM, Mixing | Batch IPC, Linimasa lintas modul | Feedback loop + Project terkait), kartu departemen punya baris bawah + tombol 'Isi' selalu tampak, risiko pakai segmented Low/Medium/High, dialog Assessment diperbaiki (field tanggal sejajar via `content-start`, Jenis Case selebar penuh, header berikon, footer menempel). Sisa yang sengaja belum dirapikan: kartu ringkasan trial dan Linimasa trial di bawah masih selebar penuh.

### Spesifikasi awal

Satu Risk Assessment per Journey (per QCO; 5 varian warna = 1 assessment; varian baru = QCO baru dari MKT). Empat kartu departemen, boleh diisi **paralel**:

- **PRNI (Packaging Material):** P/S/T sama dengan produk eksisting? (YES + nama SKU eksisting / NO + gambaran PM); sumber material P/S/T = Cosmax atau Client (tulis apa saja; kosong = NA); rekomendasi trial (hanya informasi tambahan di sisi PM).
- **RNI-Formulator:** formula mirip produk eksisting? (YES + SKU / NO + gambaran); spec formula (SG, viscosity; format range/satuan belum baku); perlakuan khusus bulk saat filling (pemanasan, pengadukan, sensitif udara/cahaya); rekomendasi trial.
- **RNI-CT:** kesimpulan CT = COMPATIBLE / COMPATIBLE WITH NOTE / NOT COMPATIBLE (+ ringkasan); lampiran PDF CT; rekomendasi trial. CT dilakukan dengan formula dan PM aktual.
- **PIE (Equipment):** hasil cek tooling = NEED INVEST / NO NEED INVEST (auto-search + lampir report cek tooling digital); rekomendasi trial.
- Tiap departemen menutup dengan **risiko Low/Medium/High**; ada **kesimpulan akhir** (risk category + trial scope bila Medium/High) yang disepakati di meeting validasi.

Aturan dari Lomo (2026-12):
1. CT belum selesai -> QCO NPD tidak masuk agenda meeting, muncul lagi di meeting berikutnya. Cek tooling boleh paralel (terkontrol saat trial), tidak memblokir.
2. Rekomendasi trial dari departemen **wajib dilakukan**, tapi bisa di-adjust saat validation meeting (diubah oleh departemen masing-masing). Rekomendasi menjadi dasar draft scope di Validation Plan (no redundant data entry).
3. Perubahan formula -> CT ulang. Perubahan formula/PM/tooling setelah QCO selesai: perbarui assessment dan rekomendasi trial yang terdampak (usulan; belum dikonfirmasi).
4. Meeting rutin biweekly tetap ada (1-1,5 jam, 20-40 produk) untuk conform; aplikasi mengurangi isinya: bila semua departemen sudah mengisi dan tidak ada beda pendapat, kesimpulan bisa dikonfirmasi langsung di aplikasi (**Meeting by Exception**: meeting hanya untuk yang berbeda pendapat, High risk, atau CT belum selesai).
5. Kriteria Low/Med/High per departemen: judgment departemen mengikuti form risk assessment yang dibagikan Lomo; belum ada kriteria angka.

## Fase 3, SELESAI 2026-12-10 (commit `0d99a84`): Mode Meeting `/validation/meeting`, badge "Menunggu saya" (kartu, pita tahap, Pekerjaan Saya), PIE adjust rekomendasi + konfirmasi via meeting tanpa pindah halaman, Penomoran dilipat ke grup Validasi; dicek di Chromium lokal

Layar "Mode Meeting" (antrean QCO siap dibahas, hanya yang butuh diskusi), pipeline per tahap dengan badge "Menunggu saya", rekomendasi trial otomatis menjadi draft Validation Plan, panel samping per tahap (form + komentar departemen + riwayat). LLM opsional (Vision Service, flag off) untuk ringkasan "kenapa Medium"; tidak perlu untuk Fase 1-2 karena aturannya deterministik.

## Fase 4, SELESAI 2026-12-10 (belum di-commit; migrasi `2026_12_25_000001` hanya di DB lokal; dicek di Chromium lokal): perubahan setelah QCO final

Tombol "Catat perubahan" pada Risk Assessment yang final (`journey.risk.change`): jenis Formula / PM / Tooling + catatan wajib. Efek: assessment dibuka kembali, kartu terdampak kembali ke belum selesai dengan badge "Perlu ditinjau" (formula -> Formulator + CT; PM -> PRNI + CT, dikonfirmasi user; tooling -> PIE), jawaban lama tetap, departemen terdampak dinotifikasi, agenda kembali `waiting_ct`. Hak mencatat: RNI untuk formula, PRNI untuk PM, PIE untuk tooling; PIE/Admin semuanya. Riwayat (siapa, kapan, risiko final sebelumnya) tampil di panel. Tabel additive `vd_risk_assessment_changes`. Catatan: draft scope Validation Plan yang sudah terisi tidak ditulis ulang otomatis. Kandidat Fase 5: panel samping per tahap (komentar + riwayat), draft Validation Plan utuh dari scope final.

## Fase 5, SELESAI 2026-12-10 (belum di-commit; migrasi `2026_12_26_000001` hanya di DB lokal; dicek di Chromium lokal): komentar lintas departemen dan riwayat

Satu utas diskusi per Journey di halaman Journey (`components/validation/journey-comments.tsx`, di bawah panel Risk Assessment). Komentar boleh ditautkan ke satu dari 6 tahap pita (filter per tahap), boleh menyebut departemen (PRNI, RNI, PIE, QA, PPIC) yang lalu menerima notifikasi, dan memuat departemen penulis. Catatan perubahan Fase 4 ikut tampil di utas yang sama (ditandai sebagai perubahan, tahap 1). Viewer hanya membaca. Tabel additive `vd_journey_comments` (tanpa FK), `JourneyCommentWorkflow`, `ValidationJourneyCommentController` (`journey.comments.store`), lang `journey.comments` id/en/ko. Pesan 'catatan kosong' pada Catat perubahan kini memakai teks `risk.errors.change_note_required` (sebelumnya pesan bawaan Laravel). Kandidat berikutnya: draft Validation Plan utuh dari scope final (butuh keputusan Lomo soal aturan menimpa), ringkasan tahap 4-6 pita.

## Fase 6, SELESAI 2026-12-10 (belum di-commit; tanpa migrasi; dicek di Chromium lokal): ringkasan tahap 4-6 pita

Tahap Instruksi Mutu, IPC dan Quality Surveillance di pita kini punya satu baris ringkasan (`JourneyStages::details()`, kunci `detail` per tahap, teks `journey.stages.detail.*` id/en/ko, `DetailLine` di `journey-stages.tsx`): IM (menunggu trial lolos / siap disusun / IM berjalan / IM berlaku, tautan ke IM Master dengan nomornya), IPC (menunggu IM berlaku / belum ada batch / N batch dengan batch terakhir dan outcome terburuk PASS/REVIEW/FAIL, tautan ke kartu batch), Surveillance (menunggu batch IPC / tidak ada loop terbuka / N loop terbuka + Improvement, tautan ke kartu feedback loop). Murni turunan baca-saja dari data yang sudah ada; kartu IPC dan feedback loop diberi anchor `#journey-ipc` / `#journey-loops`. Belum teramati di data lokal: IM berlaku, outcome IPC dan loop terbuka (tidak ada datanya di DB lokal; dicakup tes unit `JourneyStageDetailTest`).

## Fase 7, SELESAI 2026-12-10 (belum di-commit; migrasi `2026_12_27_000001` hanya di DB lokal; aturan konservatif disetujui user, belum dikonfirmasi Lomo): catatan Validation Plan mengikuti scope final

Kolom additive `vd_validation_plans.notes_scope` mengingat scope yang dipakai mengisi catatan Plan. `SyncPlanScope` (dipanggil di akhir `RiskAssessmentWorkflow::confirm`, termasuk konfirmasi ulang setelah Catat perubahan dan konfirmasi via Mode Meeting): Plan `Requested` yang catatannya masih sama dengan scope otomatis diperbarui (notifikasi PPIC, log `SCOPE_SYNC`); Plan `Requested` yang catatannya disunting PIE, serta Plan `Confirmed`, tidak disentuh tetapi PPIC dan PI diberi tahu sekali per perubahan (log `SCOPE_CHANGED`); Plan `Cancelled` diabaikan; tidak ada Plan baru dibuat otomatis (week keputusan PIE). Qty dan kesiapan PM/Bulk sudah diturunkan dari Assessment di tabel W50, jadi tidak disalin. `SaveValidationPlan` mengisi `notes_scope` hanya bila catatan dikosongkan, carry-over ikut menyalinnya. Sisa: konfirmasi Lomo atas aturan ini.

## Fase 8, SELESAI 2026-12-10 (belum di-commit; tanpa migrasi; permintaan user: Check Tooling satu pintu): hasil cek tooling tidak lagi ditanyakan

Kartu PIE di Risk Assessment tidak menanyakan 'Need invest / No need invest' bila Journey sudah punya Check Tooling tertaut: hasilnya dibaca langsung dari Check Tooling (`RiskAssessmentRules::toolingOutcome`: ada YES -> NEED INVEST; semua NO -> NO NEED INVEST; belum ada jawaban -> menunggu, kartu tetap boleh ditutup karena cek tooling paralel). Tanpa Check Tooling tertaut, kartu menawarkan 'Buat Check Tooling baru' (`/projects/toolings/create?case=ID`, otomatis ditautkan ke Journey saat disimpan dan kembali ke Journey), 'Tautkan yang sudah ada', dan isian manual yang disembunyikan untuk Case yang memang tanpa Check Tooling. Tes di `JourneyCommentTest.php`.

## Keputusan yang masih terbuka

- Backfill `journey_no` lokal: dijalankan 2026-12-10 (611 Case).
- Grup sidebar Mixing (Mixing, Aktivitas Batch Pertama) dan Penomoran (Nomor QCO, Nomor IM, IM Master): diputuskan: Penomoran dilipat ke grup Validation, Mixing dibiarkan.
- Perubahan setelah QCO selesai: dibangun di Fase 4 (PM ikut memicu CT ulang, dikonfirmasi user; belum dikonfirmasi Lomo).
- Kriteria Low/Med/High yang baku, format spesifikasi SG/viscosity.
- Dev/prod: migrasi `2026_12_23_000001` belum dijalankan; push ke `development` memicu `migrate --force` di pipeline, jadi cek `migrate:status` server dulu.

## Phase 9: QCO form (NPD) starts the Journey (2026-12-11, not committed)

Source: workbook `docs/DONE - QCO CMY DCI - ... .xlsm` (form FR.MKT.003.08). Decisions from the user: QA fills it, team approvals are recorded but **do not block** until the pilot is over, only NPD for now (the Change / "Need CR" form comes later).

- New additive table `vd_qco_forms` (migration `2026_12_28_000001`, run on the local DB only): header, client, product, and JSON blocks for PM BOM, certification, validation stage, manufacturing stage, category code, 10 team approvals, final status.
- `/validation/qco-forms/create` (QA only). Saving (`SaveQcoForm`) issues the next `QCO-YYYY-NNNN`, creates the Assessment + Case through `SaveValidationAssessment` (provisional Medium risk, empty trial scope: PIE confirms both in the Risk Assessment), links the number to the Case and starts the Risk Assessment. Editing the form later changes the form only.
- Like an IM number, nothing has to exist in a master first: Customer/Brand are typed with suggestions, FG is optional (typed Product Name is used when the FG is not in the central master).
- Journey list has "Mulai dari QCO" (QA); Journey detail has "Buka Form QCO" when the Journey came from a form.
- Not done yet: mapping QCO validation/manufacturing rows into the Risk Assessment cards, showing approvals as a gate, the Change / CR variant, inline "FG belum ada" dialog on this form.

# Buku Panduan Pengguna - Trial Validation v2.0

Versi: pembaruan 30 Desember 2026 (menggantikan draft 2 Desember; untuk UAT BA-UAT-TV-001). Nama menu mengikuti tampilan
bahasa Indonesia; bahasa dapat diganti dari header (Indonesia / English / Korean) dan berlaku juga untuk PDF dan e-mail.

> Panduan ini ditulis dari aturan yang ada di aplikasi. Bila tampilan di layar Anda berbeda dengan panduan ini
> saat UAT, catat sebagai temuan; jangan dianggap salah pengguna.

## Daftar Isi
1. Pendahuluan dan konsep v2.0
2. Peran dan menu yang terlihat
3. Alur kerja harian dan Pekerjaan Saya
4. Product Journey: pintu masuk seluruh rantai
5. Risk Assessment, Mode Meeting, dan komentar Journey
6. Validation Assessment dan Validation Plan (PIE)
7. Trial: membuat, mengisi, mengirim
8. Review dan Approval
9. Hasil Trial, Improve Next, dan Improvement
10. Mixing dan Aktivitas Batch Pertama
11. QCO, IM Master (QA), dan penomoran
12. Line Configuration dan Check Tooling
13. Master Data: iERP, Customer & Brand, Line & Mesin
14. Kesiapan Produk dan PDF Journey
15. Feedback loop
16. Project (portofolio, Gantt, dashboard)
17. Dashboard
18. Hapus Trial, Arsip, Tempat Sampah, dan akun nonaktif
19. FAQ dan bantuan

---

## 1. Pendahuluan dan konsep v2.0

Trial Validation v2.0 mengelola seluruh rangkaian validasi satu produk, bukan hanya satu dokumen Trial. Konsep utamanya:

- **Product Journey** (Case): wadah bernomor untuk satu rangkaian validasi sebuah produk. Nomor formal
  `PJ-{NPD|IMP|MIX}-{YYMM}-{urut}` (contoh `PJ-NPD-2612-001`). Nomor lama `VAL-...` tetap ada sebagai alias dan dapat dicari.
  Nomor tidak berubah setelah dibuat. Journey adalah rumah bagi seluruh rantai: **QCO, Trial Validation, Instruksi Mutu (IM),
  IPC, dan Quality Surveillance**.
- **Master data pusat**: satu daftar FG (Finished Good), Bulk, dan Packaging Material (PM) yang sama dipakai
  Trial Validation dan IPC. Tidak ada master "Produk" terpisah: setiap isian produk memilih **FG** dari master.
- **Hasil Trial dua sumbu**: (1) *status approver*: Approved / Need Revision / Rejected, dan (2) *hasil trial*:
  Pass, Pass with Client Approval, Waiting Client, atau Fail. Keduanya berbeda; Reject dari approver bukan hasil trial.
- **IM (Instruksi Manufaktur)** dikelola dan disahkan oleh QA sebagai master berrevisi.
- **Kesiapan Produk** menggabungkan riwayat satu FG: Case, Trial, Mixing, IM, dan hasil produksi di IPC.
- Prinsip kerja: **"Digital First, Meeting by Exception"**. Departemen mengisi secara paralel di aplikasi; rapat hanya
  untuk kasus yang memang perlu dibahas (lihat Mode Meeting).

Status Trial: Draft, In Review, Ready for Approval, Approved,
Need Revision, Rejected.

### Cara masuk

1. Buka **Portal QAC Super Apps**, lalu pilih kartu **Trial Validation**.
2. Masuk dengan e-mail dan password Anda. Akun lama tetap berlaku.
3. Bila lupa password, pakai tautan lupa password di halaman login atau hubungi Admin. Akun yang nonaktif karena lama tidak dipakai
   hanya bisa diaktifkan lagi oleh Admin.

Alamat aplikasi lama tidak menerima login lagi dan otomatis membuka Portal. Perbarui bookmark Anda ke alamat Portal.

## 2. Peran dan menu yang terlihat

Menu yang muncul bergantung pada peran dan tim Anda. Bila sebuah menu tidak muncul, kemungkinan Anda memang tidak
berhak mengaksesnya.

| Peran / tim | Yang umumnya dilakukan |
|-------------|------------------------|
| **PIE** | Membuat Validation Assessment, mengajukan Validation Plan mingguan, mengisi kartu PIE di Risk Assessment, mengelola Project, mengelola master setup (mesin, parameter, master pilihan form), membuka feedback loop |
| **Staff** | Membuat dan mengisi Trial / Mixing (pemilik hanya dapat mengedit Draft miliknya) |
| **Reviewer departemen** (PROD, RNI, QAC, PRNI, PI, dll) | Menilai Trial di *Pekerjaan Saya* (tab review) |
| **Approver** (Manager QAC, Team Leader, dll) | Memutuskan Trial dengan e-signature |
| **RNI** | Mengisi kartu RNI-Formulator / RNI-CT di Risk Assessment, mencatat keputusan klien (Approval Client) pada Trial, mengisi Aktivitas Batch Pertama |
| **PRNI** | Menerbitkan nomor QCO; kartu PRNI di Risk Assessment; unsur tim Check Tooling |
| **QA** | Mengisi Form QCO, menerbitkan nomor IM, mengelola IM Master, **mengelola master FG / Bulk / PM dan Customer & Brand**, ikut membuka feedback loop |
| **PPIC** | Mengonfirmasi Validation Plan mingguan |
| **PROD** | Acknowledge Line Configuration, menandatangani Check Tooling, ikut mengelola master setup |
| **Admin / Super Admin** | Pengguna, hak akses, Lane Approval, menyetujui permintaan hapus Trial, sistem |
| **Viewer** | Hanya membaca; tidak dapat membuat, mengedit, atau menandatangani |

Grup menu utama (sidebar):

- **Ringkasan**: Dashboard, Pekerjaan Saya, Product Journey (di dalamnya tab *Daftar*, *Validation Plan*, *Mode Meeting*).
  Tombol di atas daftar Journey membuka *Quality Overview*, *Kesiapan Produk*, dan *Validation Assessment*.
- **Validasi**: Trial & Mixing (tab Trial Fillpack, Mixing, Aktivitas Batch Pertama), **Perlu Saya** (review, approval, revisi dalam satu
  halaman), Konfigurasi Line, Improve Next Batch, Laporan (termasuk Disetujui / Ditolak), QCO & IM (nomor QCO, nomor IM, IM Master).
- **Project**: Portofolio (PIE / Admin), Improvement, Check Tooling, Keuangan (Quotation & PO, bagi yang berhak).
- **Master Data**: Master Data iERP, Customer & Brand, Master Line & Mesin, Parameter, Master Pilihan Form (tiga yang terakhir
  untuk PIE / PROD).
- **Manajemen Pengguna**: Pengguna (Admin), Hak Akses dan Lane Approval (Super Admin).
- **Sistem** (Admin): Notifikasi, Tempat Sampah, Arsip, Log Aktivitas, Pertanyaan Bot.

## 3. Alur kerja harian dan Pekerjaan Saya

1. Buka **Dashboard** (tab Validation / Mixing) untuk gambaran umum. Pilihan tab diingat.
2. Buka **Pekerjaan Saya**: satu daftar berisi semua yang **perlu tindakan Anda** dan yang **sedang Anda tunggu**, dari yang
   paling lama menunggu. Isinya mencakup Trial, Mixing, Risk Assessment (kartu yang harus diisi atau dikonfirmasi),
   Check Tooling, Improvement, Line Configuration, IM, Validation Plan, dan permintaan hapus. Filter per jenis dokumen tersedia.
   Tombol **Tindak** membuka dokumennya langsung. Ikon lonceng di header menampilkan ringkasan "perlu tindakan Anda" dengan
   tautan ke halaman ini.
3. **Perlu Saya** (menu Validasi) adalah jalan pintas ke antrean review, approval, dan revisi Anda; badge angka di sidebar
   menunjukkan jumlah yang menunggu.
4. Notifikasi dikirim ke peran yang terkait saat dokumen dikirim, direview, diputuskan, atau saat Anda disebut dalam komentar Journey.
5. Klik nomor Trial di daftar mana pun untuk membuka **Laporan Trial** (ringkasan). Dari halaman itu reviewer dan approver
   dapat langsung mengambil tindakan, sehingga tidak perlu keluar-masuk daftar.
6. Halaman penting punya *breadcrumb* di atas untuk kembali ke daftar asalnya.

## 4. Product Journey: pintu masuk seluruh rantai

Menu **Ringkasan > Product Journey**.

**Daftar**: cari lewat nomor Journey (baru atau lama), produk, kode FG, **nomor IM, nomor batch, atau Run ID**. Filter jenis
(NPD / Improvement / Mixing). Tab di atas: *Daftar*, *Validation Plan*, *Mode Meeting*.

**Memulai Journey baru** (dua cara):
- **Mulai dari QCO** (jalur NPD): QA mengisi **Form QCO** (FR.MKT.003: header & type of order, informasi klien dan produk, PM
  Bill of Material, sertifikasi, tahap validasi, konfirmasi Formula & NPD, tahap manufaktur, kategori produk, approval per tim,
  status akhir). Menyimpan form **menerbitkan nomor QCO, membuat Journey, dan membuka Risk Assessment**. Data yang belum ada di
  master boleh diketik langsung. Approval tim di form ini hanya dicatat dan belum memblokir proses selama piloting.
- **Mulai Journey Baru**: membuka dialog Validation Assessment (hanya jenis **NPD** atau **Improvement**; Journey Mixing
  dibuat otomatis oleh modul Mixing). Lihat bagian 6.

**Halaman Journey** menampilkan:
- Identitas FG, klasifikasi, percobaan ke-n, alasan Trial, Approval Client, Project terkait, dan linimasa lintas modul.
- **Strip 6 tahap**: Overview, **QCO** (QCO, Formula & NPD Confirmation, Risk Assessment), **Trial Validation**, **Instruksi Mutu**,
  **IPC**, **Quality Surveillance**. Tiap tahap berstatus Selesai / Berjalan / Langkah berikutnya / Belum mulai, dihitung otomatis
  dari data (tidak ada isian tambahan). Tahap 4-6 menampilkan ringkasan satu baris (misalnya "IM berlaku" disertai nomornya, jumlah batch IPC dan
  hasil terakhir, jumlah loop terbuka) atau alasan mengapa tahap itu masih menunggu.
- Tab **QCO**: *Dokumen awal* (unggah **Formula Confirmation** dan **NPD Confirmation** yang sudah ditandatangani, lengkap dengan
  tanggal dokumen, No. Lab, PIC, tanggal tanda tangan), *Form QCO*, dan *Risk Assessment*.
- Data dari IPC: **Run ID, nomor batch FG, IM yang dipin, dan hasil IM** (PASS / FAIL / REVIEW).
- Rata-rata **lead time** realisasi Trial (PM / Bulk ready sampai Trial).

## 5. Risk Assessment, Mode Meeting, dan komentar Journey

**Risk Assessment** (versi ringan dari QCO) ada di tab QCO pada Journey. Setiap Assessment baru otomatis memulainya.

1. Empat kartu departemen diisi **paralel**: **PRNI**, **RNI-Formulator**, **RNI-CT**, dan **PIE**. Tiap kartu ditutup dengan
   hasil **Low / Medium / High** plus rekomendasi scope trial dari departemennya. Laporan CT berupa kolom referensi / tautan (tanpa unggah).
2. **PIE mengonfirmasi** risk akhir dan scope trial. Setelah final, tahap 1 Journey dianggap selesai dan scope yang dikonfirmasi
   mengisi catatan pada Validation Plan.
3. Kartu PIE membaca **Check Tooling** yang tertaut: bila ada, jawaban *Need invest* diambil dari sana (tidak diisi manual).
   Bila belum ada, PIE dapat **membuat Check Tooling dan langsung menautkannya**, atau menautkan yang sudah ada lewat pencarian
   (pop-up ringkasan tampil dulu sebelum menautkan). Isian manual hanya sebagai cadangan.
4. **Catat perubahan setelah final**: bila formula, PM, atau tooling berubah, klik *Catat perubahan*, pilih jenis dan isi catatan
   (wajib). Assessment dibuka kembali, kartu yang terdampak (formula: RNI-Formulator + CT; PM: PRNI + CT; tooling: PIE) kembali
   ke status "perlu ditinjau", dan departemen terkait diberi notifikasi. Riwayat perubahan tampil di panel.
5. Bila Validation Plan masih terbuka, catatannya mengikuti scope final: catatan yang belum diubah tangan diperbarui otomatis;
   catatan yang sudah ditulis tangan atau plan yang sudah dikonfirmasi **tidak ditimpa**, hanya PPIC dan PI yang diberi tahu.

**Mode Meeting** (tab di Journey, *Meeting by Exception*): agenda hanya berisi kasus yang perlu dibahas, dikelompokkan dalam tab
*Perlu dibahas* (misalnya risk High, tidak kompatibel, atau rekomendasi antar departemen berbeda), *Langsung* (tanpa rapat),
*Menunggu CT*, dan *Menunggu departemen*. PIE dapat menyesuaikan rekomendasi tiap departemen dan mengonfirmasi hasil rapat tanpa
meninggalkan halaman. Lencana **"Menunggu saya"** muncul pada kartu, pita tahap, dan kartu *Pekerjaan Saya* bila giliran Anda.

**Komentar Journey**: satu utas komentar lintas departemen per Journey. Beri tag tahap (1-6) dan **sebut departemen** (PRNI, RNI,
PIE, QA, PPIC); departemen yang disebut menerima notifikasi. Perubahan yang dicatat pada Risk Assessment tampil di utas yang sama.
Akun Viewer tidak dapat berkomentar.

## 6. Validation Assessment dan Validation Plan (PIE)

Buka dari tombol **Validation Assessment** di atas daftar Journey (atau **Mulai Journey Baru**).

1. Klik **Tambah Assessment**. Pilih **FG** dari master (ketik kode atau nama; detail FG terisi otomatis). Bila FG belum
   ada, gunakan *FG belum ada? Tambahkan di Master FG*: form FG terbuka di atas dialog dan FG baru langsung terpilih.
   Bila FG masih **belum lengkap** (tanpa jenis produk, Bulk, atau PM), muncul kotak kuning dengan tombol *Lengkapi di Master FG*.
2. Isi jenis validasi (NPD / Improvement), risk, dan data pendukung. **Customer dan Brand opsional.** **Qty PO** adalah teks bebas.
   Kode PM, kode bulk, dan mesin rekomendasi tidak lagi diisi di sini. Isi **tanggal PM diterima** dan **tanggal Bulk diterima**
   (centang *Bulk N/A* bila tidak ada). Tanggal ini tersinkron dua arah dengan Trial pada Case yang sama (yang terakhir disimpan menang).
3. Simpan. **Journey terbentuk dengan nomornya.** Mengedit Assessment tidak mengubah nomor.
4. Aturan penting:
   - FG **wajib** untuk risk Medium dan High; untuk Low Risk boleh kosong.
   - **Risk terkunci** setelah Trial pertama pada Case itu dikirim.
   - Hanya PIE dan Admin yang dapat membuat/mengubah; semua pengguna yang login dapat membaca.
   - Assessment hanya dapat dihapus Admin selama belum ada Trial yang terhubung.
   - Satu Check Tooling atau Improvement hanya dapat menjadi sumber **satu** Case.
5. Dari halaman **Check Tooling** atau **Improvement**, PIE dapat menekan **Buat Assessment**: dialog terbuka terisi dari sumbernya
   dan menyimpan akan menautkan sumber itu ke Case baru.
6. Dari Case Anda dapat **membuat Trial**: data awal terisi dari Assessment dan Trial otomatis masuk ke Case tersebut.
7. Klasifikasi Case (beberapa sumbu) dapat disimpan staff tanpa mengubah nomor; pilihan "Lainnya" memerlukan catatan.

**Validation Plan** (tab di Journey, atau `Validasi`): tabel mingguan **"Validation Filpack Plan (W50)"** dengan kolom Minggu, Case,
SKU, Sales Month, Client, Qty, **PM**, **Bulk**, Status, dan Aksi. Kesiapan PM / Bulk diturunkan dari tanggal diterima pada Assessment
(*N/A*, *siap*, *diharapkan*, atau *menunggu*). PIE mengajukan rencana; **PPIC mengonfirmasi**; pemohon dapat membatalkan rencana yang
masih terbuka. Rencana yang belum selesai **dibawa ke minggu berikutnya** otomatis (Senin pagi) dengan alasan carry-over. Tombol
**Excel** dan **PDF** mengunduh sesuai filter yang aktif.

## 7. Trial: membuat, mengisi, mengirim

Trial memakai wizard enam langkah. Indikator langkah tampil di atas halaman; langkah Lampiran ditandai selesai begitu ada foto.

1. **Informasi Header**: pilih **FG** (satu picker, tidak ada master produk terpisah), scope validasi, **mesin**, batch, tim,
   alasan, dan tanggal siap PM / Bulk. Catatan:
   - Dari Case, form terisi dari Assessment. Ada pilihan **Assignment (Case)** untuk mengisi ulang form dari Case lain.
   - Bila FG terpilih, **Packaging Type** (dulu "Product Type"), **Kode Bulk**, dan **BOM** terisi dari Master FG hanya bila masih
     kosong; nilai yang sudah Anda ketik tidak pernah ditimpa. FG yang belum lengkap menampilkan peringatan.
   - **Mesin** dipilih dari **Master Line & Mesin** (format "Nama (KODE-LINE)"); teks lama tetap valid sampai diganti.
   - **BOM** dapat ditempel langsung dari iERP. Aplikasi membaca kode Bulk (10 digit berakhiran 3) dan PM (10 digit, digit ke-10 = 7)
     dan menampilkan tabel *Hasil baca BOM*; Kode Bulk mengikuti BOM selama kosong. Teks asli tidak diubah.
   - Tanggal siap PM / Bulk bila lama tidak diisi memakai bawaan H-1 dari tanggal Trial (dipakai untuk KPI lead time).
2. **Validasi**: tiap parameter wajib diisi keputusan **OK / NOT OK / N/A**. N/A mengisi hasil otomatis "N/A"; OK
   dengan hasil kosong mengisi "Conform". Baris **NOT OK** wajib punya Result dan Remark. Set parameter ditentukan oleh
   **Jenis Parameter Validasi** (nama lama "Kategori Produk").
3. **Weighing Packaging**: isi bobot per sampel (angka, tidak negatif). Anda dapat menambah sampel; hanya sampel
   tambahan Anda yang dapat dihapus. Centang *Skip* bila tidak dilakukan.
4. **Weighing Filling**: sama seperti Packaging.
5. **Lampiran**: pilih kategori (kotak pencarian) lalu unggah foto (jpeg / png / webp / gif, maksimal 10 MB per file). File yang tidak
   valid dilewati, yang valid tetap tersimpan.
6. **Review & Submit**: pilih departemen reviewer dan approver, lalu kirim. Pengiriman ditolak bila validasi belum lengkap,
   **atau tanggal PM diterima / Bulk diterima belum diisi** (kecuali Bulk N/A).

Catatan:
- Hanya pemilik (atau yang diberi izin edit) yang dapat mengubah Draft; Trial yang Need Revision dapat diedit staff.
- **Setelah Trial gagal**, alasan re-trial dan analisis **5W wajib** diisi sebelum percobaan berikutnya.
- Trial dapat dibuat dari Case, atau dari Project (stage Validation) dengan tombol *Buat Draft Trial*.
- Laporan Trial menampilkan blok **Timeline** (tanggal siap PM / Bulk, tanggal run validasi) dan dapat diekspor ke **PDF** dan **Excel**
  (Excel punya sheet BOM).

## 8. Review dan Approval

**Review** (menu *Perlu Saya*, hanya reviewer):
1. Buka nomor Trial, baca isi (header, validasi, weighing, foto).
2. Isi komentar untuk departemen Anda lalu simpan. Bila semua departemen selesai, Trial berstatus *Ready for Approval*.
3. Bila Anda sudah mereview tetapi departemen lain belum, halaman menampilkan catatan "Anda sudah menyelesaikan review...".

**Approval** (menu *Perlu Saya*, hanya approver):
1. Buka nomor Trial, baca isi.
2. Pilih **Approve**, **Need Revision**, atau **Reject**. Isi komentar dan **password akun Anda** sebagai e-signature.
3. Hanya approver yang ditunjuk (atau Admin / Manager QAC) yang dapat memutuskan. Orang lain yang bukan giliran
   melihat catatan "Menunggu approval oleh ..., bukan giliran Anda".
4. **Tidak ada yang dapat menyetujui dokumen yang ia siapkan sendiri**, termasuk Admin. Ini berlaku juga untuk Mixing dan
   Line Configuration.

Need Revision mengembalikan Trial ke pemilik (nomor revisi bertambah). Reject bersifat final.

## 9. Hasil Trial, Improve Next, dan Improvement

- **Hasil klien**: hanya **RNI** yang mencatat keputusan klien pada Trial; keputusan *OK* wajib dengan bukti.
- **Status Case** diturunkan dari Trial-Trial di dalamnya; Anda dapat menimpa secara manual dan mengosongkannya lagi.
- Menu **Validasi > Improve Next Batch** menampilkan hanya Trial *Pass with Client Approval*. Dari sana tombol
  **Buat Improvement** membuat Improvement dengan data awal dari Trial.
- **Improvement** (menu Project > Improvement): nomor otomatis `IMP-TAHUN-NOMOR`; semua non-Viewer dapat mengajukan (ada
  jalan pintas *Submit Improvement* di sidebar untuk departemen), PI / PIE atau Admin meninjau dan dapat **Tandai selesai** atau
  **Tolak usulan**. Evaluasi **sebelum / sesudah** (kualitas dan produktivitas) tampil pada halaman Improvement; form dapat
  diunduh sebagai **PDF** atau **Word** (FR.IMP.001.00). Tombol *To Project* membuat Project dari Improvement; Project mewarisi
  Case-nya. Tombol **Buat Assessment** (PIE) membuat Journey dari Improvement.

## 10. Mixing dan Aktivitas Batch Pertama

Menu **Validasi > Trial & Mixing > Mixing**, tombol **Mixing Baru**. Mixing adalah jenis validasi tersendiri di bawah Case jenis MIX.

1. Wizard empat langkah (tanpa Weighing): header, hasil validasi parameter, lampiran bukti, kirim untuk review. Setiap langkah berlabel.
2. Header mencatat **tipe** (1st batch / pilot / rework), **risk** (Low / Medium / High), **Product Category** (Make up / Skin Care),
   dan **mesin** (dipilih dari Master Line & Mesin, kategori Mixing). Isian "Tujuan Validasi" sudah dihapus.
3. **Batch record**: pilih **No change** (ringkasan otomatis "N/A") atau **Change** (ringkasan wajib dan tanggal revisi tidak boleh
   sebelum tanggal Mixing). Unggah bukti **BR Sebelum** / **BR Sesudah** (gambar atau PDF). Halaman detail menampilkan **lead time RNI**
   (hari dari tanggal Mixing ke revisi).
4. Review per departemen lalu approval dengan password e-signature, sama seperti Trial.
5. Draft hanya terlihat pemilik; Mixing yang sudah dikirim dapat dibaca. Draft dapat dihapus pemiliknya.
6. **Aktivitas Batch Pertama** (tab pada Trial & Mixing, `/mixings/monitoring`): RNI / Admin mencatat hasil batch pertama dan tindak
   lanjut batch record (status tindakan dan tanggal selesai). "Re-mix" hanya berupa status.

## 11. QCO, IM Master (QA), dan penomoran

Menu **Validasi > QCO & IM** (tiga tab: Nomor QCO, Nomor IM, IM Master).

- **Nomor QCO** (`QCO-TAHUN-NOMOR`) diterbitkan oleh **PRNI** (daftar nomor); butuh client dan SKU. Nomor void tetap tercatat dan tidak dipakai ulang.
  Untuk Journey NPD, **Form QCO** yang diisi QA juga menerbitkan nomor QCO (bagian 4).
- **Nomor IM** (`IM-{kode customer}-{produk}`, revisi `V2`, dst) diterbitkan oleh **QA**. Spasi, huruf besar-kecil, dan akhiran V
  dinormalisasi; nomor duplikat atau customer tak dikenal ditolak. Awalan nomor adalah **kode company Customer** (Master Customer & Brand).
- Nomor dapat ditautkan ke Case oleh peran yang berhak. Halaman *Nomor IM* menautkan tiap nomor ke lembar IM-nya atau
  ke dialog pembuatan IM dengan nomor terpilih.

**IM Master** (seluruh rantai di dalam QA):
1. QA memulai IM untuk satu FG (satu master per FG; revisi baru menjadi Draft).
2. Isi **worksheet** yang meniru IM kertas: parameter terstruktur, gambar / foto / dokumen sumber, dan bukti dari Trial
   yang sudah Approved. Submit diblokir selama worksheet belum lengkap.
3. Rantai pengesahan: tanda tangan penyusun, review, lalu approval (password akun). Tidak ada yang mengesahkan miliknya
   sendiri; approver tidak boleh juga menjadi reviewer. Baris *Knowledge by* ditandatangani tim yang bersangkutan
   (bersifat informatif, tidak menahan rilis).
4. Revisi disahkan menjadi **Effective** pada tanggal rilis (dijalankan otomatis per jam); revisi sebelumnya menjadi
   **Superseded**. Hanya satu Effective per master.
5. **PDF IM** (A4 landscape) mengikuti lembar kertas; revisi yang belum Effective ditandai.
6. Draft dan IM dalam review hanya terlihat QA; yang Effective terlihat semua.

## 12. Line Configuration dan Check Tooling

- **Line Configuration Report** (menu *Konfigurasi Line*): draft kosong terbentuk otomatis saat Trial NPD dikirim. Penyusun (PIE)
  mengisi, lalu **Simpan & Kirim Approval** (semua field wajib kecuali Customer/Brand yang sudah tidak diminta; draft boleh tidak
  lengkap). Urutan tanda tangan: **PROD acknowledge**, kemudian **PIE Leader approve**. Setelah dikirim, laporan terkunci;
  dikembalikan untuk revisi dengan alasan minimal 5 kata. Daftar punya kolom **Menunggu**, tab **Menunggu Saya**, filter status, dan
  menampilkan kode Check Tooling; *Buka report* langsung menuju bagian Line Configuration pada Laporan Trial.
- **Check Tooling** (menu Project > Check Tooling, FR.PRNI.002.00): alur PRNI (permintaan), RNI (formula), PIE (sampel dan cek tooling),
  tanda tangan Production, hingga Approved (atau Revisi / Hold / Ditolak). Customer dan Brand memakai picker bersama. Satu Check
  Tooling dapat ditautkan ke satu Case, dan dapat dibuat langsung dari kartu PIE di Risk Assessment.

## 13. Master Data: iERP, Customer & Brand, Line & Mesin

**Master Data iERP** (menu *Master Data*). Master dipisah menurut **jenis item iERP**: tab **FG** (jenis 1), **Bulk** (jenis 3),
**PM** (jenis 7), serta tab **WIP** (2) dan **Raw Material** (6) yang **hanya baca**. Jenis 4 dan kode tanpa jenis tidak diimpor.

- Semua pengguna dapat membaca; **hanya QA (dan Admin)** yang mengedit FG / Bulk / PM.
- Satu FG dapat memiliki beberapa Bulk dan PM (banyak-ke-banyak). Kode FG dikunci setelah dibuat; kode duplikat, kode dummy, dan PM
  yang tidak dikenal ditolak. Setiap perubahan tercatat di log perubahan.
- **BOM**: pada dialog FG pilih *Tempel dari iERP* (tempel teks BOM, kode Bulk dan PM dibaca otomatis; entri master yang belum ada
  dibuat dengan nama dari iERP) atau *Input per baris*. Di kolom Bulk ada kotak **pencarian kode / nama Bulk** dan tombol
  **Tambah Bulk baru** bila kodenya belum ada di Master Bulk.
- Kode FG yang ada di daftar resmi iERP berstatus *verified* otomatis. Beberapa FG / Bulk yang tercatat dengan jenis iERP berbeda
  ditandai untuk ditinjau QA (tidak dinonaktifkan otomatis).
- Nonaktifkan, bukan hapus, bila FG tidak dipakai lagi. Beberapa data yang dihapus pengguna (lampiran, stage, milestone, dan
  sejenisnya) kini disimpan sebagai *soft delete*, bukan dihapus permanen.
- Master Produk di aplikasi **IPC** menulis ke master pusat yang sama; perubahan di sana tampil di sini (sumber: IPC), dan IPC
  menyimpan salinan yang disinkron berkala. IPC hanya menerima FG yang memang dipakai (aktif, bukan WIP, jenis FG).

**Customer & Brand** (menu *Master Data*). **Customer** adalah perusahaan pemesan; **Brand** adalah merek yang dijualnya (satu
customer dapat memiliki banyak brand; kode company boleh sama antar customer, nama customer unik). Dibaca semua pengguna, diedit
**QA / Admin**. Picker Customer + Brand yang sama dipakai di Nomor IM, IM Master, Assessment, Form QCO, Line Configuration, dan
Check Tooling.

**Master Line & Mesin** (menu *Master Data*, PIE / PROD): tiga tab **Dashboard**, **Master Line**, dan **Line Search**. Master Line
memuat plant, line, dan peralatan (sesuai workbook Master Data Mesin Cosmax). Daftar mesin pada form Trial / Mixing diambil dari sini.
Pemetaan nama mesin lama ke master dikelola di bagian *Trial option mapping*.

**Parameter** dan **Master Pilihan Form** (PIE / PROD): parameter validasi per jenis, serta pilihan dropdown form (jenis produk,
kategori lampiran, Product Category, dan lainnya) dengan filter tipe dan pencarian nama.

## 14. Kesiapan Produk dan PDF Journey

**Kesiapan Produk** (tombol di atas daftar Journey): satu baris per FG dengan kolom **PIE / Trial / IM / IPC**.
- Kartu ringkasan mengikuti filter (status, risk, teks). Klik baris untuk melihat Case, Trial, revisi IM, dan batch IPC
  sumbernya.
- Bila data IPC tidak terbaca, kolom IPC menampilkan *tidak tersedia*; halaman tetap berfungsi.
- Pengguna non-QA hanya melihat IM berstatus Effective atau Superseded.
- Strip **Low Risk** menghitung FG Low Risk, yang belum punya Trial, dan yang validasinya "dikurangi" (belum ada Trial
  tetapi sudah dipakai produksi). *Tafsir ini akan dikonfirmasi saat UAT.*

**PDF stakeholder** (tombol PDF pada halaman Journey): pilih bahasa (id / en / ko). PDF tidak memuat nama personal maupun
catatan bebas. Hanya pengguna yang berhak melihat Case yang dapat mengunduh.

## 15. Feedback loop

Dibuka oleh **PIE atau QA**, dari hasil IPC **FAIL / REVIEW** pada sebuah batch, atau secara manual tanpa pemicu IPC.

1. Empat langkah: *QAC assessment, PIE improvement, revalidasi Trial, revisi IM*.
2. Tiap langkah ditautkan ke dokumen milik Case yang sama, atau **dilewati dengan alasan**.
3. Loop selesai hanya bila keempat langkah terisi. Tidak ada tindakan otomatis.
4. Loop yang masih terbuka tampil per FG di matriks Kesiapan Produk dan di tahap Quality Surveillance pada Journey.

## 16. Project (portofolio, Gantt, dashboard)

Modul ini menggantikan aplikasi Project Tracking PIE yang terpisah.

- **Portofolio** (PIE / Admin): daftar Project dengan stage, milestone, Quotation & PO, dan berkas (unduhan lewat izin akses).
  Tersedia **Gantt** dan tab **Dashboard** (filter periode, KPI, donut status, pengingat prioritas, perlu perhatian, papan progres).
- Project dapat ditautkan ke mesin dan produk. Stage *Validation* dapat **membuat Draft Trial** atau menautkan Trial yang ada; stage
  mengikuti status Trial (Draft 20%, Need Revision 40%, In Review 60%, Ready 80%, Approved = Completed 100%; Rejected tidak mengubah stage).
  Stage yang sudah Completed tidak dapat ditautkan. PIC Project diberi notifikasi.
- **Improvement** dan **Check Tooling** adalah bagian dari grup Project; departemen non-PIE hanya melihat usulan mereka sendiri.
- Kartu Project, Improvement, dan Check Tooling juga tampil di *Pekerjaan Saya* dan Dashboard.

## 17. Dashboard

- Tab **Validation** dan **Mixing**; grafik tipe packaging (tanpa Mixing), status, risk, dan departemen yang menunggu, serta kartu
  NPD / Improvement / Mixing. Filter periode tersedia.
- **Klik kategori di grafik** untuk membuka pop-up daftar **SKU** di balik angka itu (kode FG, nama SKU, jumlah catatan, catatan
  terbaru dengan status dan tanggal), dengan pencarian. Jumlahnya selalu sama dengan grafik dan mengikuti hak akses Anda.
- KPI lead time realisasi Trial dibatasi pada data kohort 16 Nov 2026 ke atas; KPI Sales Forecast masih *Coming soon*.
- Bagian **Pekerjaan Saya** menampilkan Trial milik Anda, review / approval yang menunggu, Risk Assessment, Project, dan Improvement.

## 18. Hapus Trial, Arsip, Tempat Sampah, dan akun nonaktif

- Menghapus **Draft** langsung dapat dilakukan pemiliknya.
- Menghapus Trial yang **bukan Draft** memerlukan **permintaan hapus** yang disetujui Admin. Selama menunggu, Trial
  berstatus *Pending delete*. Bila ditolak, Trial tidak berubah.
- Trial yang dihapus Admin masuk **Tempat Sampah** (dapat dipulihkan). Trial lama dapat dipindah ke **Arsip**.
- **Akun nonaktif otomatis**: akun yang tidak login dan tidak beraktivitas selama **30 hari** dinonaktifkan oleh sistem
  (Admin dan Super Admin tidak pernah terkena). Admin dapat mengaktifkannya kembali dari menu *Pengguna*. Bila Anda tidak dapat
  masuk setelah lama tidak memakai aplikasi, hubungi Admin.

## 19. FAQ dan bantuan

- **Menu yang saya cari tidak ada.** Menu mengikuti peran dan tim. Minta Admin memeriksa peran / tim Anda di *Hak Akses*.
  Master FG / Customer hanya diedit QA; Master Line, Parameter, dan Master Pilihan Form hanya PIE / PROD.
- **Menu Trial, Review, Approval, Mixing di mana?** *Trial & Mixing* menampung daftar Trial dan Mixing; review, approval, dan
  revisi Anda ada di satu halaman **Perlu Saya** (juga dari *Pekerjaan Saya*). Disetujui / Ditolak ada di *Laporan*.
  Validation Assessment, Validation Plan, dan Kesiapan Produk dibuka dari halaman Product Journey.
- **Tidak bisa Approve Trial yang saya siapkan.** Ini disengaja (aturan larangan approve milik sendiri).
- **Tidak bisa Submit for Review.** Periksa validasi parameter, serta tanggal PM diterima dan Bulk diterima (atau centang Bulk N/A).
- **Risk tidak bisa diubah.** Risk terkunci setelah Trial pertama pada Case dikirim. Perubahan formula / PM / tooling setelah Risk
  Assessment final dicatat lewat *Catat perubahan*.
- **FG tidak ditemukan di Assessment.** Tambahkan lewat tautan *FG belum ada?* (hak QA / Admin) atau minta QA menambahkannya.
- **Kode Bulk dari BOM tidak dikenal.** Tambahkan lewat *Tambah Bulk baru* di Master Bulk, lalu ulangi.
- **Kolom IPC "tidak tersedia".** Sambungan ke data IPC sedang tidak terbaca; laporkan ke IT. Data lain tidak terpengaruh.
- **PDF berbahasa Korea tampil kotak-kotak.** Font Korea belum terpasang di server; laporkan ke IT.
- **Lupa password.** Hubungi Admin.
- **Kendala / error.** Catat pesan dan waktu kejadian, lalu hubungi IT Support.
- Gunakan menu **Notifikasi** untuk riwayat pemberitahuan.
- **Aplikasi lama tidak bisa dibuka lagi.** Login-nya ditutup sejak 30 Desember 2026. Alamat lama otomatis membuka Portal; pilih
  **Trial Validation** di sana dan masuk dengan akun yang sama. Data lama tetap tersedia di aplikasi ini.

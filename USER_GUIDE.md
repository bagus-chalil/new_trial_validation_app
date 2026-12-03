# Buku Panduan Pengguna - Trial Validation v2.0

Versi: draft 2 Desember 2026 (untuk UAT BA-UAT-TV-001). Nama menu mengikuti tampilan bahasa Indonesia; bahasa dapat
diganti dari header (Indonesia / English / Korean) dan berlaku juga untuk PDF dan e-mail.

> Panduan ini ditulis dari aturan yang ada di aplikasi. Bila tampilan di layar Anda berbeda dengan panduan ini
> saat UAT, catat sebagai temuan; jangan dianggap salah pengguna.

## Daftar Isi
1. Pendahuluan dan konsep v2.0
2. Peran dan menu yang terlihat
3. Alur kerja harian
4. Case dan Validation Assessment (PIE)
5. Trial: membuat, mengisi, mengirim
6. Review dan Approval
7. Hasil Trial, Improve Next, dan Improvement
8. Mixing
9. IM Master (QA) dan Penomoran QCO / IM
10. Line Configuration dan Check Tooling
11. Master FG, Bulk, dan Packaging Material
12. Kesiapan Produk dan Product Journey (termasuk PDF)
13. Feedback loop
14. Hapus Trial, Arsip, dan Tempat Sampah
15. FAQ dan bantuan

---

## 1. Pendahuluan dan konsep v2.0

Trial Validation v2.0 mengelola seluruh rangkaian validasi satu produk, bukan hanya satu dokumen Trial. Konsep utamanya:

- **Case**: wadah bernomor untuk satu rangkaian validasi sebuah produk (jenis misalnya NPD, Improvement, Mixing).
  Setiap Trial, Mixing, dan dokumen terkait berada di bawah sebuah Case. Nomor Case tidak berubah setelah dibuat.
- **Master data pusat**: satu daftar FG (Finished Good), Bulk, dan Packaging Material (PM) yang sama dipakai
  Trial Validation dan IPC. FG dan komponen dipilih dari master, tidak diketik bebas.
- **Hasil Trial dua sumbu**: (1) *status approver*: Approved / Need Revision / Rejected, dan (2) *hasil trial*:
  Pass, Pass with Client Approval, Waiting Client, atau Fail. Keduanya berbeda; Reject dari approver bukan hasil trial.
- **IM (Instruksi Manufaktur)** dikelola dan disahkan oleh QA sebagai master berrevisi.
- **Product Journey** dan **Kesiapan Produk** menggabungkan seluruh riwayat satu FG: Case, Trial, Mixing, IM, dan hasil
  produksi di IPC.

Status Trial yang dipakai bersama aplikasi lama tidak berubah: Draft, In Review, Ready for Approval, Approved,
Need Revision, Rejected.

## 2. Peran dan menu yang terlihat

Menu yang muncul bergantung pada peran dan tim Anda. Bila sebuah menu tidak muncul, kemungkinan Anda memang tidak
berhak mengaksesnya.

| Peran / tim | Yang umumnya dilakukan |
|-------------|------------------------|
| **PIE** | Membuat Validation Assessment (Case), mengajukan Validation Plan mingguan, mengelola master FG / Bulk / PM, membuka feedback loop |
| **Staff** | Membuat dan mengisi Trial / Mixing (pemilik hanya dapat mengedit Draft miliknya) |
| **Reviewer departemen** (PRD, RNI, QAC, PRNI, PI, dll) | Menilai Trial di menu *Perlu Ditinjau* |
| **Approver** (Manager QAC, Team Leader, dll) | Memutuskan Trial di menu *Perlu Disetujui* dengan e-signature |
| **RNI** | Mencatat keputusan klien (Approval Client) pada Trial |
| **PRNI** | Menerbitkan nomor QCO; unsur tim Check Tooling |
| **QA** | Menerbitkan nomor IM, mengelola IM Master dan rantai pengesahannya, ikut membuka feedback loop |
| **PPIC** | Mengonfirmasi Validation Plan mingguan |
| **PROD** | Acknowledge Line Configuration, menandatangani Check Tooling |
| **Admin / Super Admin** | Pengguna, hak akses, master, menyetujui permintaan hapus Trial, sistem |
| **Viewer** | Hanya membaca; tidak dapat membuat, mengedit, atau menandatangani |

Grup menu utama (sidebar): **Ringkasan** (Dashboard, Pekerjaan Saya, Product Journey, Kesiapan Produk),
**Validasi** (Validation Assessment, Validation Plan, Improve Next Batch, Disetujui, Ditolak, Laporan),
**Fillpack** (Trial, Perlu Ditinjau, Perlu Disetujui, Perlu Revisi), **Mixing**, **Penomoran** (Nomor QCO, Nomor IM,
IM Master), **Project**, **Master Data**, **Manajemen Pengguna**, **Sistem**.

## 3. Alur kerja harian

1. Buka **Dashboard** (tab Validation / Mixing) untuk gambaran umum. Pilihan tab diingat.
2. Buka **Pekerjaan Saya**: daftar yang menunggu tindakan Anda (Draft, Perlu Revisi, perlu ditinjau, perlu disetujui,
   Project, Improvement).
3. Notifikasi dikirim ke peran yang terkait saat Trial dikirim, direview, atau diputuskan.
4. Klik nomor Trial di daftar mana pun untuk membuka **Laporan Trial** (ringkasan). Dari halaman itu reviewer dan approver
   dapat langsung mengambil tindakan, sehingga tidak perlu keluar-masuk daftar.

## 4. Case dan Validation Assessment (PIE)

Menu **Validasi > Validation Assessment**.

1. Klik **Tambah Assessment**. Pilih FG dari master (ketik kode atau nama; detail FG terisi otomatis). Bila FG belum
   ada, gunakan tautan *FG belum ada? Tambahkan di Master FG*.
2. Isi jenis validasi, risk, client, dan data pendukung (nama SKU, kode PM, kode bulk yang terhubung ke FG).
3. Simpan. **Case terbentuk dengan nomornya.** Mengedit Assessment tidak mengubah nomor.
4. Aturan penting:
   - FG **wajib** untuk risk Medium dan High; untuk Low Risk boleh kosong.
   - **Risk terkunci** setelah Trial pertama pada Case itu dikirim.
   - Hanya PIE dan Admin yang dapat membuat/mengubah; semua pengguna yang login dapat membaca.
   - Assessment hanya dapat dihapus Admin selama belum ada Trial yang terhubung.
5. Dari Case Anda dapat **membuat Trial**: data awal terisi dari Assessment dan Trial otomatis masuk ke Case tersebut.
6. **Validation Plan** (menu terpisah): PIE mengajukan rencana mingguan; PPIC mengonfirmasi. Pemohon dapat membatalkan
   rencana yang masih terbuka.
7. Klasifikasi Case (beberapa sumbu klasifikasi) dapat disimpan oleh staff tanpa mengubah nomor Case; pilihan "Lainnya"
   memerlukan catatan.

## 5. Trial: membuat, mengisi, mengirim

Trial memakai wizard enam langkah. Indikator langkah tampil di atas halaman.

1. **Informasi Header**: pilih produk, scope validasi, mesin, batch, tim, alasan, dan tanggal siap PM / Bulk. Bila lama
   tidak diisi, tanggal siap memakai bawaan H-1 dari tanggal Trial (dipakai untuk KPI lead time).
2. **Validasi**: tiap parameter wajib diisi keputusan **OK / NOT OK / N/A**. N/A mengisi hasil otomatis "N/A"; OK
   dengan hasil kosong mengisi "Conform". Baris **NOT OK** wajib punya Result dan Remark.
3. **Weighing Packaging**: isi bobot per sampel (angka, tidak negatif). Anda dapat menambah sampel; hanya sampel
   tambahan Anda yang dapat dihapus. Centang *Skip* bila tidak dilakukan.
4. **Weighing Filling**: sama seperti Packaging.
5. **Lampiran**: pilih kategori lalu unggah foto (jpeg / png / webp / gif, maksimal 10 MB per file). File yang tidak
   valid dilewati, yang valid tetap tersimpan.
6. **Review & Submit**: pilih departemen reviewer dan approver, lalu kirim. Pengiriman ditolak bila validasi belum lengkap.

Catatan:
- Hanya pemilik (atau yang diberi izin edit) yang dapat mengubah Draft; Trial yang Need Revision dapat diedit staff.
- **Setelah Trial gagal**, alasan re-trial dan analisis **5W wajib** diisi sebelum percobaan berikutnya.
- Trial dapat dibuat dari Case (lihat bagian 4) atau dari Project (stage Validation) dengan tombol *Buat Draft Trial*.

## 6. Review dan Approval

**Review** (menu *Fillpack > Perlu Ditinjau*, hanya reviewer):
1. Buka nomor Trial, baca isi (header, validasi, weighing, foto).
2. Isi komentar untuk departemen Anda lalu simpan. Bila semua departemen selesai, Trial berstatus *Ready for Approval*.
3. Bila Anda sudah mereview tetapi departemen lain belum, halaman menampilkan catatan "Anda sudah menyelesaikan review...".

**Approval** (menu *Fillpack > Perlu Disetujui*, hanya approver):
1. Buka nomor Trial, baca isi.
2. Pilih **Approve**, **Need Revision**, atau **Reject**. Isi komentar dan **password akun Anda** sebagai e-signature.
3. Hanya approver yang ditunjuk (atau Admin / Manager QAC) yang dapat memutuskan. Orang lain yang bukan giliran
   melihat catatan "Menunggu approval oleh ..., bukan giliran Anda".
4. **Tidak ada yang dapat menyetujui dokumen yang ia siapkan sendiri**, termasuk Admin. Ini berlaku juga untuk Mixing dan
   Line Configuration.

Need Revision mengembalikan Trial ke pemilik (nomor revisi bertambah). Reject bersifat final.

## 7. Hasil Trial, Improve Next, dan Improvement

- **Hasil klien**: hanya **RNI** yang mencatat keputusan klien pada Trial; keputusan *OK* wajib dengan bukti.
- **Status Case** diturunkan dari Trial-Trial di dalamnya; Anda dapat menimpa secara manual dan mengosongkannya lagi.
- Menu **Validasi > Improve Next Batch** menampilkan hanya Trial *Pass with Client Approval*. Dari sana tombol
  **Buat Improvement** membuat Improvement dengan data awal dari Trial.
- **Improvement** (menu Project > Improvement): nomor otomatis `IMP-TAHUN-NOMOR`; semua non-Viewer dapat mengajukan, PI / PIE
  atau Admin meninjau. Evaluasi **sebelum / sesudah** (kualitas dan produktivitas) tampil pada halaman Improvement.
  Tombol *To Project* membuat Project dari Improvement; Project mewarisi Case-nya.

## 8. Mixing

Menu **Mixing > Validasi Mixing**, tombol **Mixing Baru**. Mixing adalah jenis validasi tersendiri di bawah Case jenis MIX.

1. Wizard empat langkah (tanpa Weighing): header, hasil validasi parameter, lampiran bukti, kirim untuk review.
2. Bukti revisi **batch record** diunggah sebagai gambar atau PDF.
3. Review per departemen lalu approval dengan password e-signature, sama seperti Trial.
4. Draft hanya terlihat pemilik; Mixing yang sudah dikirim dapat dibaca. Draft dapat dihapus pemiliknya.

## 9. IM Master (QA) dan Penomoran QCO / IM

**Nomor** (menu *Penomoran*):
- **Nomor QCO** (`QCO-TAHUN-NOMOR`) diterbitkan oleh **PRNI**; butuh client dan SKU. Nomor void tetap tercatat dan tidak dipakai ulang.
- **Nomor IM** (`IM-{kode brand}-{produk}`, revisi `V2`, dst) diterbitkan oleh **QA**. Spasi, huruf besar-kecil, dan akhiran V
  dinormalisasi; nomor duplikat atau brand tak dikenal ditolak. Brand baru ditambahkan QA.
- Nomor dapat ditautkan ke Case oleh peran yang berhak. Halaman *Nomor IM* menautkan tiap nomor ke lembar IM-nya atau
  ke dialog pembuatan IM dengan nomor terpilih.

**IM Master** (menu *Penomoran > IM Master*, seluruh rantai di dalam QA):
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

## 10. Line Configuration dan Check Tooling

- **Line Configuration Report**: draft kosong terbentuk otomatis saat Trial NPD dikirim. Penyusun (PIE) mengisi, lalu
  **Simpan & Kirim Approval** (semua field wajib; draft boleh tidak lengkap). Urutan tanda tangan: **PROD acknowledge**,
  kemudian **PIE Leader approve**. Setelah dikirim, laporan terkunci; dikembalikan untuk revisi dengan alasan minimal
  5 kata. Daftar dapat difilter menurut status dan menampilkan kode Check Tooling.
- **Check Tooling** (menu Project > Check Tooling): alur PRNI, RNI, PIE (sampel dan cek tooling), tanda tangan Production,
  hingga Approved (atau Revisi / Hold / Ditolak). Satu Check Tooling dapat ditautkan ke Case.

## 11. Master FG, Bulk, dan Packaging Material

Menu **Master Data > Master FG, Bulk, PM**.

- Semua pengguna dapat membaca; **hanya PIE dan Admin** yang mengedit.
- Tab FG, Bulk, dan PM. Satu FG dapat memiliki beberapa Bulk dan PM (relasi banyak-ke-banyak). Kode FG dikunci setelah dibuat;
  kode duplikat, kode dummy, dan PM yang tidak dikenal ditolak. Setiap perubahan tercatat di log perubahan.
- Kode FG yang ada di daftar resmi iERP berstatus *verified* otomatis.
- Nonaktifkan, bukan hapus, bila FG tidak dipakai lagi.
- Master Produk di aplikasi **IPC** menulis ke master pusat yang sama; perubahan di sana tampil di sini (sumber: IPC),
  dan IPC menyimpan salinan yang disinkron berkala (sekitar 10 menit).

## 12. Kesiapan Produk dan Product Journey

**Kesiapan Produk** (menu *Ringkasan > Kesiapan Produk*): satu baris per FG dengan kolom **PIE / Trial / IM / IPC**.
- Kartu ringkasan mengikuti filter (status, risk, teks). Klik baris untuk melihat Case, Trial, revisi IM, dan batch IPC
  sumbernya.
- Bila data IPC tidak terbaca, kolom IPC menampilkan *tidak tersedia*; halaman tetap berfungsi.
- Pengguna non-QA hanya melihat IM berstatus Effective atau Superseded.
- Strip **Low Risk** menghitung FG Low Risk, yang belum punya Trial, dan yang validasinya "dikurangi" (belum ada Trial
  tetapi sudah dipakai produksi). *Tafsir ini akan dikonfirmasi saat UAT.*

**Product Journey** (menu *Ringkasan > Product Journey*):
- Daftar Case dapat dicari lewat **nomor IM, nomor batch, atau Run ID**.
- Halaman Case menampilkan identitas FG, klasifikasi, percobaan ke-n, alasan Trial, Approval Client, Project terkait,
  **linimasa lintas modul**, serta data dari IPC: **Run ID, nomor batch FG, IM yang dipin, dan hasil IM** (PASS / FAIL / REVIEW).
- **PDF stakeholder**: tombol PDF pada halaman Case; pilih bahasa (id / en / ko). PDF tidak memuat nama personal maupun
  catatan bebas. Hanya pengguna yang berhak melihat Case yang dapat mengunduh.

## 13. Feedback loop

Dibuka oleh **PIE atau QA**, dari hasil IPC **FAIL / REVIEW** pada sebuah batch, atau secara manual tanpa pemicu IPC.

1. Empat langkah: *QAC assessment, PIE improvement, revalidasi Trial, revisi IM*.
2. Tiap langkah ditautkan ke dokumen milik Case yang sama, atau **dilewati dengan alasan**.
3. Loop selesai hanya bila keempat langkah terisi. Tidak ada tindakan otomatis.
4. Loop yang masih terbuka tampil per FG di matriks Kesiapan Produk.

## 14. Hapus Trial, Arsip, dan Tempat Sampah

- Menghapus **Draft** langsung dapat dilakukan pemiliknya.
- Menghapus Trial yang **bukan Draft** memerlukan **permintaan hapus** yang disetujui Admin. Selama menunggu, Trial
  berstatus *Pending delete*. Bila ditolak, Trial tidak berubah.
- Trial yang dihapus Admin masuk **Tempat Sampah** (dapat dipulihkan). Trial lama dapat dipindah ke **Arsip**.

## 15. FAQ dan bantuan

- **Menu yang saya cari tidak ada.** Menu mengikuti peran dan tim. Minta Admin memeriksa peran / tim Anda di *Hak Akses*.
- **Tidak bisa Approve Trial yang saya siapkan.** Ini disengaja (aturan larangan approve milik sendiri).
- **Risk tidak bisa diubah.** Risk terkunci setelah Trial pertama pada Case dikirim.
- **FG tidak ditemukan di Assessment.** Tambahkan di Master FG (PIE / Admin) atau minta PIE menambahkannya.
- **Kolom IPC "tidak tersedia".** Sambungan ke data IPC sedang tidak terbaca; laporkan ke IT. Data lain tidak terpengaruh.
- **PDF berbahasa Korea tampil kotak-kotak.** Font Korea belum terpasang di server; laporkan ke IT.
- **Lupa password.** Hubungi Admin.
- **Kendala / error.** Catat pesan dan waktu kejadian, lalu hubungi IT Support.
- Gunakan menu **Notifikasi** untuk riwayat pemberitahuan, dan tombol *Aplikasi Lama* di bagian bawah sidebar bila perlu
  membuka aplikasi versi sebelumnya selama masa transisi.

# QAC Super Apps

Repo ini berisi aplikasi QAC yang dibuka dari satu Portal: **Trial Validation** (validasi produk) dan **IPC** (pemeriksaan mutu selama produksi).

| Folder | Isi |
|---|---|
| [`portal/`](portal/) | Halaman pintu masuk |
| [`new_trial_validation_app/`](new_trial_validation_app/) | Trial Validation (Laravel + React) |
| [`ipc_app/`](ipc_app/) | IPC (Laravel + React) |
| `app/`, `public/`, `config/`, `database/` | Aplikasi Trial Validation lama. Login ditutup sejak 30 Desember 2026 dan dialihkan ke Portal. |
| [`deploy/`](deploy/) | Panduan dan contoh konfigurasi server |
| [`warehouse/`](warehouse/) | Skrip SQL data warehouse |

## Dokumentasi

| Kebutuhan | Dokumen |
|---|---|
| Memahami keseluruhan sistem | [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) |
| Arsitektur dalam satu PDF (dengan ringkasan non-teknis) | [Arsitektur_QAC_Super_Apps.pdf](docs/Arsitektur_QAC_Super_Apps.pdf) (keadaan 30 Desember 2026) |
| Arsitektur Trial Validation | [new_trial_validation_app/docs/ARCHITECTURE.md](new_trial_validation_app/docs/ARCHITECTURE.md) |
| Arsitektur IPC | [ipc_app/docs/ARCHITECTURE.md](ipc_app/docs/ARCHITECTURE.md) |
| Memakai Trial Validation | [USER_GUIDE.md](USER_GUIDE.md) |
| Memakai IPC | [Manual Book IPC](ipc_app/docs/qa/Manual_Book_ipc_app.pdf) (keadaan Oktober 2026, belum memuat approval dua level) |
| Deploy dan mengurus server | [deploy/README.md](deploy/README.md) |
| UAT dan laporan uji | `new_trial_validation_app/docs/qa/`, `ipc_app/docs/qa/` |

## Menjalankan di komputer lokal

Kebutuhan: PHP 8.3 ke atas, Composer, Node.js, dan MySQL (Laragon sudah cukup).

```powershell
# Sekali di awal, untuk masing-masing aplikasi (new_trial_validation_app dan ipc_app)
composer install
copy .env.example .env      # lalu isi koneksi database
php artisan key:generate
npm install
npm run build
php artisan migrate         # hanya ke database lokal
```

```powershell
# Terminal 1, dari folder repo
php -S localhost:9003 -t portal

# Terminal 2
cd new_trial_validation_app; php artisan serve --port=9001

# Terminal 3
cd ipc_app; php artisan serve --port=9002
```

Buka `http://localhost:9003`. Alamat tujuan kedua kartu Portal diatur di `portal/config.js`.

Akun dibuat oleh Admin di masing-masing aplikasi. Jangan menulis password di repo ini.

## Sebelum mengubah sesuatu

- Database production dipakai setiap hari. Jangan menjalankan `migrate:fresh`, `migrate:refresh`, atau `db:wipe` tanpa memeriksa `.env`.
- Tes IPC hanya boleh memakai database `ipc_system_testing`.
- Push ke `development` atau `production` langsung merilis ke server, termasuk migrasi database.

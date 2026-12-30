# CI/CD legacy app: GitHub → GitLab → Runner → server on-premise

Development tetap di GitHub (`bagus-chalil/new_trial_validation_app`, bukan
`Damorkiansah/trial_validation_app`). Alurnya:

```
push ke branch APA SAJA (GitHub)
  -> GitHub Action mirror-push SEMUA branch/tag ke GitLab.com (full journey)
     -> GitLab CI cuma benar-benar men-deploy kalau branch-nya
        `production` atau `development`
        -> jalan di GitLab Runner on-premise (tag onprem-legacy)
           -> rsync hasil checkout ke DEPLOY_PATH_* di server,
              Nginx+PHP-FPM serve dari sana
```

Dua environment di server yang sama:
- **`production`** branch → `DEPLOY_PATH_PRODUCTION`, di-serve production sungguhan.
- **`development`** branch → `DEPLOY_PATH_DEVELOPMENT`, buat testing, folder & vhost terpisah.

Branch lain (mis. `main`, `migrate-framework`, `feat/*`) tetap ikut ter-mirror
ke GitLab (jadi histori lengkap ada di sana), tapi **tidak** memicu job deploy
apa pun — `.gitlab-ci.yml` cuma punya `rules` untuk dua branch di atas.

Scope: rsync (stage `deploy`) selalu menyalin **seluruh repo** — legacy,
`new_trial_validation_app/`, `ipc_app/`, `portal/` — ke `DEPLOY_PATH_*`, di
setiap push ke `production`/`development` (lihat bagian 9 di bawah, itu
sudah lama begini walau nama job-nya `deploy_legacy_*`). **Sejak
2026-09-11**, ada stage kedua, `build_apps`, yang otomatis menjalankan
`composer install`/`npm run build`/`artisan migrate`/`artisan storage:link`
untuk `new_trial_validation_app/`atau `ipc_app/` — tapi **hanya kalau ada
file berubah di folder app itu** (`rules: changes:`), supaya push yang cuma
menyentuh legacy tetap cepat dan tidak ikut nge-build 2 app lain. Sebelum ini,
langkah build Laravel-nya (`composer install`, `npm run build`,
`php artisan migrate`) untuk kedua app itu manual — lihat catatan di bagian 9
untuk detail keputusan dan risiko yang belum tentu ketahuan tanpa akses SSH
langsung ke server (kepemilikan file `vendor/`/`node_modules/`/dll yang
sebelumnya dibuat manual, mungkin bukan milik user `gitlab-runner`).

File terkait:
- `.github/workflows/mirror-to-gitlab.yml` — full mirror-push (semua branch/tag) ke GitLab, trigger: push ke branch apa pun.
- `.gitlab-ci.yml` — stage `deploy` (`deploy_legacy_production`/`deploy_legacy_development`, selalu jalan) lalu stage `build_apps` (`build_new_trial_validation_app_*`/`build_ipc_app_*`, jalan kondisional per app), semuanya di runner dengan tag `onprem-legacy`, masing-masing hanya untuk branch-nya sendiri.
- `deploy/nginx-legacy.conf.example` — vhost Nginx production.
- `deploy/nginx-development.conf.example` — vhost Nginx development/test (port/domain terpisah).

> **Keputusan yang perlu kamu ambil:** environment `development` ini pakai
> database sendiri (staging DB, terpisah dari production) atau ikut ke
> database production yang sama? **Rekomendasi: pakai DB terpisah.** Repo ini
> sendiri pernah kena insiden nyata data production ke-wipe gara-gara
> operasi yang dikira aman (lihat catatan "Shared DB wiped 2026-08-24" di
> memory) — kalau `development` numpang ke DB production, testing di sana
> bisa ikut menulis/merusak data asli. Runbook di bawah asumsikan DB
> terpisah untuk `development`; kalau kamu tetap mau share DB yang sama,
> lewati saja bagian import-DB-terpisah di langkah 5.

## 1. Buat project di GitLab.com

1. Login ke gitlab.com, klik **New project → Create blank project**.
2. Nama bebas, misal `trial-validation-legacy`. **Jangan** centang "Initialize
   repository with a README" (biar histori tidak konflik saat di-push dari GitHub).
3. Visibility: **Private**.
4. Setelah dibuat, catat path project-nya, contoh: `gitlab.com/<namespace>/trial-validation-legacy`.

## 2. Buat token untuk push-mirror (dipakai GitHub Action)

1. Di project GitLab tadi → **Settings → Access Tokens**.
2. Buat token baru: role **Developer**, scope **write_repository**, expiry sesuai kebijakan kamu (misal 1 tahun, lalu diperbarui manual — GitLab tidak punya token yang benar-benar permanen).
3. Copy token-nya (hanya muncul sekali).

## 3. Set secret di GitHub

Di repo GitHub `bagus-chalil/new_trial_validation_app` → **Settings → Secrets and variables → Actions → New repository secret**, tambahkan:

| Name | Value |
|---|---|
| `GITLAB_PROJECT_URL` | `gitlab.com/<namespace>/trial-validation-legacy.git` (tanpa `https://`) |
| `GITLAB_TOKEN` | token dari langkah 2 |

Setelah ini ada, setiap push ke branch apa pun otomatis mem-mirror ke GitLab
(termasuk `production`/`development`, yang lalu memicu deploy).

## 4. Siapkan server on-premise (Ubuntu, sudah punya sudo access)

Jalankan sebagai user dengan sudo (bukan root langsung):

```bash
sudo apt update
sudo apt install -y nginx php8.5-fpm php8.3-mysql php8.3-mbstring \
  php8.3-xml php8.3-curl php8.3-gd php8.3-zip git rsync

sudo mkdir -p /var/www/trial_validation_app /var/www/trial_validation_app-development
sudo chown -R $USER:www-data /var/www/trial_validation_app /var/www/trial_validation_app-development
```

- `/var/www/trial_validation_app` → `DEPLOY_PATH_PRODUCTION` (langkah 7).
- `/var/www/trial_validation_app-development` → `DEPLOY_PATH_DEVELOPMENT` (langkah 7).

### Vhost Nginx (dua vhost, dua environment)

```bash
sudo cp deploy/nginx-legacy.conf.example /etc/nginx/sites-available/trial-validation-legacy.conf
sudo cp deploy/nginx-development.conf.example /etc/nginx/sites-available/trial-validation-development.conf
sudo nano /etc/nginx/sites-available/trial-validation-legacy.conf       # sesuaikan server_name & versi php-fpm
sudo nano /etc/nginx/sites-available/trial-validation-development.conf # sesuaikan server_name/port & versi php-fpm
sudo ln -s /etc/nginx/sites-available/trial-validation-legacy.conf /etc/nginx/sites-enabled/
sudo ln -s /etc/nginx/sites-available/trial-validation-development.conf /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

`nginx-development.conf.example` defaultnya listen di port `9002` supaya
tidak bentrok dengan production di port `9000` pada server yang sama — ganti
kalau kamu lebih suka subdomain terpisah. (Legacy sengaja tidak di port
default `80`/`443` — itu port Portal, lihat bagian 9 di bawah.)

**Satu IP untuk production + development, bisa?** Bisa, dan ini memang
setup default kedua file contoh di atas: satu server (satu IP,
`100.100.160.23` di catatan `ip a` kamu) menjalankan **dua vhost Nginx**
sekaligus, dibedakan lewat **port** (`listen 9000` untuk production,
`listen 9002` untuk development) — bukan lewat `server_name`, yang sengaja
dibiarkan `_` (wildcard, cocok untuk request apa pun) karena kamu akses lewat
IP, bukan domain. Nginx sendiri bisa host banyak vhost di satu IP tanpa
masalah selama kombinasi `listen`-nya tidak identik. **Legacy sengaja TIDAK
di port default (`80`/`443`)** — port itu dipakai Portal (lihat bagian 9 di
bawah), supaya IP polos (`https://100.100.160.23`, tanpa ketik port sama
sekali) langsung buka Portal dulu, baru user pilih mau ke legacy/app baru/IPC
dari sana. Yang perlu dipastikan:
- Kalau ada firewall (`ufw`, atau security group kalau ini VM cloud), port
  `9000`-`9003` (legacy prod+dev) dan `80`/`443`/`8080`/`8443` (portal
  prod+dev) semuanya harus dibuka.
- `fastcgi_pass` di kedua file arahkan ke socket PHP-FPM yang sama
  (`php8.5-fpm.sock` di contoh) — sesuaikan ke versi PHP yang benar-benar
  terpasang (`ls /run/php/` untuk lihat nama socket aktual).

## 5. Seed folder yang tidak boleh ketimpa deploy otomatis

`.gitlab-ci.yml` sengaja **meng-exclude** file-file ini dari rsync setiap
deploy, supaya kredensial dan data runtime tidak pernah tertimpa oleh isi
git — berlaku untuk kedua environment:

- `config/database.php` — kredensial DB (beda dari default di git yang `127.0.0.1/root/no-password`)
- `config/sso.php` — URL new_trial_validation_app yang sebenarnya (bukan `localhost:9001`)
- `storage/sessions/` — session file runtime
- `public/uploads/` — file attachment trial
- `portal/config.js` — URL production new_trial_validation_app & ipc_app yang sebenarnya (bukan `localhost:9001`/`localhost:9002`) — lihat bagian "Routing semua aplikasi" di bawah untuk isi lengkapnya

**⚠️ Insiden 2026-09-10 + fix:** rsync di atas awalnya cuma exclude path-path
di atas (semuanya di root repo, punya legacy), padahal command-nya sendiri
menyalin **seluruh isi repo** tanpa filter path (`"$CI_PROJECT_DIR/"
"$DEPLOY_PATH/"`) — jadi walau komentar di `.gitlab-ci.yml` bilang "scope
legacy saja", tiap deploy legacy tetap ikut menyentuh `new_trial_validation_app/`
dan `ipc_app/` di server, karena kedua app itu punya placeholder `.gitignore`
yang ter-*commit* di git (`storage/logs/.gitignore`, `bootstrap/cache/.gitignore`,
dst. — pola standar Laravel). Akibatnya: `--no-owner --no-group` bikin
direktori yang disentuh ulang oleh rsync balik jadi milik user CI
(`gitlab-runner`), bukan `www-data` (PHP-FPM jadi *permission denied* nulis
log/cache); dan `--delete-after` **menghapus** apa pun yang tidak ada di git
checkout sama sekali — termasuk `.env`, `vendor/`, `node_modules/`,
`public/build/` kedua app, karena semuanya di-gitignore. Ditemukan lewat
`new_trial_validation_app` di server development yang `.env`-nya hilang dan
`storage/logs/laravel.log` kena *permission denied* setelah deploy legacy,
padahal tidak ada perubahan apa pun ke `new_trial_validation_app/` itu
sendiri. **Fix:** exclude eksplisit ditambahkan di `.gitlab-ci.yml` untuk
`new_trial_validation_app/` dan `ipc_app/` — `.env`, `storage/`,
`bootstrap/cache/`, `vendor/`, `node_modules/`, `public/build/`, `public/hot`
per app, pola yang sama seperti proteksi punya legacy di atas. Source code
kedua app **tetap** ikut auto-sync seperti sebelumnya (tidak di-exclude
seluruh foldernya) — cuma runtime state-nya sekarang dilindungi.

**⚠️ Insiden lanjutan 2026-09-11:** fix di atas ternyata belum lengkap —
pipeline masih gagal (`exit status 23`) karena `--delete-after` mencoba
menghapus `new_trial_validation_app/resources/js/{actions,routes,wayfinder}/`
(file TypeScript hasil generate `php artisan wayfinder:generate`, di-gitignore
sama seperti `vendor/`/`node_modules/` sehingga tidak pernah ada di git
checkout CI) tapi gagal `Permission denied (13)` karena file-file itu di
server sudah dimiliki user lain (proses build/`www-data`, bukan
`gitlab-runner`). Persis kelas risiko yang sama seperti insiden 2026-09-10 di
atas — folder gitignored yang muncul lagi di server tapi belum masuk exclude
list. **Fix:** ditambahkan 3 exclude lagi untuk `new_trial_validation_app/`
(`resources/js/actions/`, `resources/js/routes/`, `resources/js/wayfinder/`)
plus versi yang sama untuk `ipc_app/` sekaligus (scaffold yang sama,
`laravel/react-starter-kit`, jadi berisiko sama begitu wayfinder mulai
generate file di sana juga) — meskipun `ipc_app/.gitignore` belum
menge-gitignore ketiga folder itu sama sekali (beda dari
`new_trial_validation_app/.gitignore`), jadi itu sendiri celah terpisah yang
masih perlu dibereskan di `ipc_app/` kalau/ketika wayfinder mulai jalan di
sana.

**Audit menyeluruh, sama hari (2026-09-11):** daripada nunggu insiden ketiga,
tiap baris `.gitignore` root/`new_trial_validation_app/`/`ipc_app/` dicek satu
per satu terhadap exclude list rsync. Temuan paling penting: **`public/storage`**
(symlink hasil `php artisan storage:link`, gitignored di kedua app) belum
ter-exclude sama sekali — dan `ipc_app` **memang benar-benar pakai**
`Storage::disk('public')` di semua controller foto (Startup/Filling/Packing/
Finished Check), jadi symlink ini nyata dipakai di production, bukan cuma
teori. Beda dari kasus wayfinder (bikin pipeline gagal dengan error jelas),
kalau rsync justru **berhasil** menghapus symlink ini (tergantung siapa yang
memilikinya di server), akibatnya foto-foto IPC berhenti tampil di production
**tanpa pipeline gagal sama sekali** — silent breakage yang lebih berbahaya.
Ditambahkan juga `bootstrap/ssr/` (gitignored di kedua app, belum dipakai tapi
defensif) dan beberapa file tunggal yang gitignored dan realistis bisa muncul
di server (`.phpunit.cache`, `.phpunit.result.cache`, `.env.backup`,
`.env.production`, `npm-debug.log` — semuanya bisa muncul kalau ada yang
pernah menjalankan test atau `npm install` gagal langsung di server). Yang
**sengaja tidak** ditambahkan karena mustahil muncul di server Linux headless
ini: `.DS_Store` (butuh macOS Finder), `.phpactor.json`/`Homestead.json`/
`.fleet`/`.idea`/`.nova`/`.vscode`/`.zed` (config IDE/Vagrant lokal), dan
`auth.json` (tidak ada private Composer repo di `composer.json` kedua app).

**Batasan audit ini:** dilakukan lewat analisis statis (`.gitignore` +
`composer.json`/`package.json` scripts), **bukan** dengan SSH langsung ke
server production/development — tidak ada akses SSH ke situ dari sesi
Claude Code ini. Kalau ada folder/file yang sebelumnya dibuat manual di server
dengan cara di luar langkah standar di dokumen ini, folder itu tetap berisiko
sampai ditambahkan ke exclude list secara eksplisit. Pertimbangkan
`--filter=':- .gitignore'` (per-directory merge, rsync otomatis baca
`.gitignore` tiap folder) sebagai jaring pengaman permanen di masa depan —
belum diterapkan sekarang karena mengubah mekanisme sync yang tidak bisa
diuji tanpa menjalankan pipeline sungguhan, dan repo ini punya riwayat
insiden dari perubahan yang tidak diuji dulu (lihat catatan insiden
"shared DB wiped 2026-08-24" di memory).

File-file ini **harus dibuat manual sekali per environment**, idealnya sebelum
deploy pertama — tapi kalau pipeline-nya sudah sempat jalan duluan (folder
`config/`/`storage/`/`public/` sudah ada, dimiliki user `gitlab-runner` dari
rsync), pakai `sudo mkdir -p` biasa (bukan `sudo -u www-data mkdir`) supaya
tidak kena *Permission denied* — root selalu boleh menulis ke folder siapa
pun, siapa pun pemiliknya sekarang. Lalu `chown` folder/file runtime-nya ke
`www-data` (user PHP-FPM) supaya app tetap bisa baca `config/*.php` dan
menulis ke `storage/sessions/` & `public/uploads/`:

```bash
# Production
sudo mkdir -p /var/www/trial_validation_app/config
sudo mkdir -p /var/www/trial_validation_app/storage/sessions
sudo mkdir -p /var/www/trial_validation_app/public/uploads
sudo chown -R www-data:www-data \
  /var/www/trial_validation_app/storage/sessions \
  /var/www/trial_validation_app/public/uploads
sudo nano /var/www/trial_validation_app/config/database.php   # kredensial DB production
sudo nano /var/www/trial_validation_app/config/sso.php        # URL new_trial_validation_app production
sudo chown www-data:www-data \
  /var/www/trial_validation_app/config/database.php \
  /var/www/trial_validation_app/config/sso.php

# Development/test
sudo mkdir -p /var/www/trial_validation_app-development/config
sudo mkdir -p /var/www/trial_validation_app-development/storage/sessions
sudo mkdir -p /var/www/trial_validation_app-development/public/uploads
sudo chown -R www-data:www-data \
  /var/www/trial_validation_app-development/storage/sessions \
  /var/www/trial_validation_app-development/public/uploads
sudo nano /var/www/trial_validation_app-development/config/database.php   # kredensial DB staging (lihat catatan di atas)
sudo nano /var/www/trial_validation_app-development/config/sso.php        # URL new_trial_validation_app staging/dev
sudo chown www-data:www-data \
  /var/www/trial_validation_app-development/config/database.php \
  /var/www/trial_validation_app-development/config/sso.php
```

Format sama seperti versi di repo (lihat `config/database.php` /
`config/sso.php`), tinggal ganti isinya.

Setelah folder-folder ini ada, deploy otomatis (`rsync --exclude`) tidak akan
pernah menimpa atau menghapus isinya — **urutan tidak masalah**: kalau
pipeline sudah jalan duluan sebelum langkah ini, data yang sudah ter-rsync
(source code) tetap aman, kamu cuma menambahkan folder yang di-exclude, bukan
mengganti apa pun yang sudah ada.

Import database: ikuti langkah di `README.md` root repo ("Database setup" —
import `trial_validation_system.sql` lalu setiap file di `database/` sesuai
urutan nama file). Kalau `development` pakai DB terpisah (rekomendasi),
lakukan import ini dua kali dengan nama database berbeda, misal
`trial_validation_system` (production) dan `trial_validation_system_dev`
(development).

## 6. Install & register GitLab Runner

```bash
curl -L "https://packages.gitlab.com/install/repositories/runner/gitlab-runner/script.deb.sh" | sudo bash
sudo apt install -y gitlab-runner
```

Di GitLab project → **Settings → CI/CD → Runners → New project runner**:
- Tags: `onprem-legacy` (harus persis sama dengan tag di `.gitlab-ci.yml` — satu runner ini yang menjalankan kedua job, production maupun development, karena keduanya di server on-premise yang sama)
- Uncheck "Run untagged jobs" (biar runner ini cuma jalanin job yang memang ditag)
- Klik **Create runner**, copy authentication token yang muncul (`glrt-...`)

Register runner di server:

```bash
sudo gitlab-runner register \
  --non-interactive \
  --url "https://gitlab.com" \
  --token "glrt-XXXXXXXXXXXXXXXXXXXX" \
  --executor "shell" \
  --tag-list "onprem-legacy" \
  --description "onprem-legacy-runner"
```

Shell executor dipakai karena job deploy cuma perlu jalan sebagai user biasa
di server yang sama (bukan container terisolasi) — sesuai dengan cara kerja
`rsync` di `.gitlab-ci.yml`.

Runner jalan sebagai user `gitlab-runner` secara default. Pastikan user itu
bisa nulis ke kedua `DEPLOY_PATH_*`:

```bash
sudo usermod -aG www-data gitlab-runner
sudo chmod -R g+rw /var/www/trial_validation_app /var/www/trial_validation_app-development
```

## 7. Set CI/CD variable di GitLab

Di GitLab project → **Settings → CI/CD → Variables → Add variable**, tambahkan
dua variable (bukan satu — job production dan development masing-masing baca
variable-nya sendiri, lihat `.gitlab-ci.yml`):

| Key | Value | Protect | Mask |
|---|---|---|---|
| `DEPLOY_PATH_PRODUCTION` | `/var/www/trial_validation_app` | disarankan centang, kalau branch `production` sudah di-set Protected | tidak perlu (bukan rahasia) |
| `DEPLOY_PATH_DEVELOPMENT` | `/var/www/trial_validation_app-development` | tidak perlu | tidak perlu (bukan rahasia) |

Kalau branch `production` mau di-set sebagai **Protected branch** di GitLab
(Settings → Repository → Protected branches), centang juga "Protect" pada
`DEPLOY_PATH_PRODUCTION` supaya value production tidak ikut ke-expose ke job
branch lain.

## 8. Test end-to-end

**Development dulu (risiko lebih rendah):**
1. Push commit apa pun ke branch `development` di GitHub.
2. Cek tab **Actions** di GitHub → workflow "Mirror all branches to GitLab" harus hijau.
3. Cek **CI/CD → Pipelines** di project GitLab → pipeline harus jalan dan job `deploy_legacy_development` sukses (job `deploy_legacy_production` tidak muncul sama sekali untuk push ini, karena `rules`-nya membatasi per branch).
4. Cek server: `ls -la /var/www/trial_validation_app-development` harus ter-update.
5. Buka URL/port development legacy di browser, pastikan langsung dialihkan ke Portal development (login legacy sudah ditutup, lihat §9).

**Baru kalau sudah yakin, production:**
1. Push/merge ke branch `production` di GitHub.
2. Sama seperti di atas, tapi job yang jalan `deploy_legacy_production`, path yang ter-update `/var/www/trial_validation_app`.
3. Buka URL production, pastikan bisa connect ke DB production yang sebenarnya.

Branch lain (`main`, `feat/*`, dst.) akan tetap muncul di GitLab (repo/branch
list) tapi **tidak** memicu pipeline apa pun — cek tab CI/CD → Pipelines,
seharusnya kosong untuk push ke branch selain `production`/`development`.

## Opsional: reload PHP-FPM tiap deploy

Kalau `opcache.validate_timestamps` di-nonaktifkan di server (biasanya untuk
performa production), file PHP yang di-rsync tidak akan langsung kepakai
sampai PHP-FPM di-reload. Kalau perlu, tambahkan sudoers rule khusus (bukan
full sudo) untuk user `gitlab-runner`.

Dulu cek dulu nama service PHP-FPM yang benar-benar terpasang di server ini
(jangan asumsikan `php8.5-fpm` — versi bisa beda):

```bash
systemctl list-units --type=service | grep php
# atau
php -v
```

**Jangan paste isi file di bawah langsung ke prompt bash** — itu akan
dieksekusi sebagai command dan gagal dengan `syntax error near unexpected
token '('`. Pakai `visudo -f` (mengecek syntax otomatis sebelum menyimpan):

```bash
sudo visudo -f /etc/sudoers.d/gitlab-runner-php-fpm
```

lalu ketik/paste baris ini **di dalam editor yang terbuka** (ganti
`php8.5-fpm` sesuai hasil cek di atas), simpan, keluar:

```
gitlab-runner ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.5-fpm
```

Alternatif non-interaktif (kalau tidak mau pakai editor):

```bash
echo 'gitlab-runner ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.5-fpm' \
  | sudo tee /etc/sudoers.d/gitlab-runner-php-fpm
sudo chmod 0440 /etc/sudoers.d/gitlab-runner-php-fpm
sudo visudo -c   # verifikasi semua file sudoers.d masih valid
```

Lalu tambahkan baris ini di `script:` job `deploy_legacy` pada `.gitlab-ci.yml`:

```yaml
- sudo systemctl reload php8.5-fpm
```

Default `opcache.validate_timestamps=1` di kebanyakan instalasi PHP-FPM
sebenarnya sudah otomatis mendeteksi file berubah, jadi langkah ini hanya
perlu kalau server production sengaja mematikan itu untuk performa.

## 9. Portal, new_trial_validation_app, dan ipc_app di server yang sama

Repo ini monorepo — rsync di `.gitlab-ci.yml` menyalin **seluruh isi repo**
(`"$CI_PROJECT_DIR/" "$DEPLOY_PATH/"`, tanpa filter path), jadi folder
`portal/`, `new_trial_validation_app/`, dan `ipc_app/` **otomatis ikut ada**
di kedua `DEPLOY_PATH_PRODUCTION`/`DEPLOY_PATH_DEVELOPMENT` setiap kali
push ke `production`/`development`, apa pun yang berubah.

**Sejak 2026-09-11**, setup Laravel-nya (`composer install`,
`php artisan optimize:clear`, `npm ci`, `npm run build`,
`npx puppeteer browsers install ...` untuk Browsershot,
`php artisan storage:link`, `php artisan migrate --force`) untuk
`new_trial_validation_app`/`ipc_app` **sudah otomatis** lewat stage
`build_apps` di `.gitlab-ci.yml` — jalan kondisional per app (`rules:
changes:`), cuma kalau ada file berubah di folder app itu. **`.env` tetap
harus dibuat manual sekali di awal** (job `build_apps` sengaja `exit 1` kalau
`.env` app itu belum ada, bukan bikin otomatis — kredensial/APP_KEY tidak
boleh ke-generate ulang tanpa sengaja tiap deploy) — step-nya ada di komentar
masing-masing file `.conf.example` di bawah, sama seperti sebelumnya.

**⚠️ Insiden lanjutan 2026-09-11 (build_apps run pertama):** setelah job
`build_apps` pertama sukses untuk `new_trial_validation_app` di
`development`, `/login` tetap 500 — bukan masalah baru, tapi cache Laravel
basi (`bootstrap/cache/services.php`/`packages.php`/`config.php`) yang
kemungkinan ditulis oleh `php artisan optimize`/`config:cache` manual jauh
sebelum stage otomatis ini ada, dari kondisi `vendor/`/`composer.lock` yang
sudah lama tidak sinkron dengan yang sekarang. Setelah `composer install`
meng-update `vendor/` ke lock file terbaru, cache lama itu jadi merujuk ke
daftar package/service-provider yang tidak lagi cocok, dan Laravel membaca
cache itu dulu daripada state kode yang sebenarnya sekarang → fatal error di
setiap request. Hilang setelah `php artisan optimize:clear` dijalankan
manual satu kali. **Fix permanen:** `php artisan optimize:clear` ditambahkan
ke `.build_app` di `.gitlab-ci.yml`, dijalankan tiap kali setelah
`composer install` dan sebelum `npm ci`/`migrate` — jadi setiap deploy mulai
dari cache bersih, tidak tergantung riwayat manual apa pun yang pernah
terjadi di server sebelum otomasi ini ada.

**⚠️ Risiko ini terkonfirmasi nyata, 2026-09-11:** awalnya ditulis lewat audit
statis (`.gitignore` + `composer.json`/`package.json`), **tanpa** akses SSH
ke server production/development untuk mengecek langsung — dan memang benar
terjadi persis seperti diprediksi. Job `build_new_trial_validation_app_development`
gagal di `npm ci` dengan `EACCES: permission denied` saat mencoba menghapus
`new_trial_validation_app/node_modules/.cache/laravel-vite-plugin` — folder itu
di server dimiliki user lain (bukan `gitlab-runner`), kemungkinan bekas
`npm install`/`npm run build` manual lewat SSH sebelum stage `build_apps`
otomatis ini ada. Kalau `vendor/`/`node_modules/`/`public/build/`/`bootstrap/cache/`/
`resources/js/{actions,routes,wayfinder}` di server dimiliki user lain,
job `build_apps` pertama kali jalan kemungkinan gagal `Permission denied` juga —
sama kelas masalah dengan insiden rsync yang diperbaiki hari yang sama (lihat
bagian 5). **Kalau itu terjadi**, jalankan sekali per app/environment via SSH:
```bash
sudo chown -R gitlab-runner:gitlab-runner \
  $DEPLOY_PATH/new_trial_validation_app/{vendor,node_modules,bootstrap/cache,bootstrap/ssr,storage,public/build,resources/js/actions,resources/js/routes,resources/js/wayfinder} \
  2>/dev/null
# ganti path & nama app untuk ipc_app juga
```
(pakai `2>/dev/null` karena tidak semua folder itu mesti sudah ada). Setelah
kepemilikan disamakan ke `gitlab-runner` sekali, deploy berikutnya seharusnya
tidak kena masalah ini lagi — rekomendasi: coba dulu di `development`,
pantau job `build_new_trial_validation_app_development`/
`build_ipc_app_development` di GitLab, baru percaya untuk `production`.

Semua 4 hal (legacy, portal, new_trial_validation_app, ipc_app) jalan di
**satu server, satu IP**, dibedakan lewat **port** (bukan domain, karena
belum ada domain publik — lihat pembahasan IP-vs-domain di histori chat).
Setiap aplikasi juga punya versi production dan development terpisah,
mengikuti pola `DEPLOY_PATH_PRODUCTION`/`DEPLOY_PATH_DEVELOPMENT` legacy.

**Portal sengaja dipasang di port DEFAULT** (`80`/`443` prod, `8080`/`8443`
dev) supaya IP polos (`https://100.100.160.23`, tanpa ketik port) langsung
buka Portal — pintu masuk pertama, sama kayak yang biasa kamu lihat di
localhost. Legacy (yang tadinya di port default) pindah ke `9000`-`9003`:

| Aplikasi | Prod HTTP→HTTPS | Prod HTTPS | Dev HTTP→HTTPS | Dev HTTPS |
|---|---|---|---|---|
| Portal (pintu masuk, pilih Trial Validation / IPC) | 80 | **443** | 8080 | **8443** |
| Legacy | 9000 | **9001** | 9002 | **9003** |
| new_trial_validation_app | 9010 | **9011** | 9012 | **9013** |
| ipc_app | 9020 | **9021** | 9022 | **9023** |

Alur pemakaian: user buka IP polos / portal (`:443` prod / `:8443` dev,
efektifnya cuma `https://100.100.160.23`) → pilih salah satu tombol → masuk
ke new_trial_validation_app (`:9011`/`:9013`) atau ipc_app
(`:9021`/`:9023`). Keduanya punya login sendiri-sendiri.

### Login legacy ditutup (sejak 30 Desember 2026)

Legacy (`:9001`/`:9003`) tidak menerima login lagi. `/login`, `/sso/consume`,
`/logout`, dan semua halaman yang dibuka tanpa sesi dialihkan ke Portal.
Tombol "Aplikasi Lama" di new_trial_validation_app sudah dihapus. Vhost dan
folder legacy **jangan dihapus dulu**: `public/uploads/` masih dipakai
new_trial_validation_app.

- **Alamat Portal** diambil dari `portal_url` di `config/sso.php` server. Bila
  tidak ada: production ke host yang sama di port default, development (port
  9002/9003) ke `:8443`. Jadi biasanya tidak ada yang perlu diatur.
- **Sesi yang masih terbuka** tetap jalan sampai logout atau browser ditutup,
  supaya orang tidak kehilangan isian. Untuk mengakhiri semuanya sekaligus,
  hapus file sesi legacy (isian yang belum disimpan akan hilang):
  `sudo find /var/www/trial_validation_app/storage/sessions -name 'sess_*' -delete`
- **Cek setelah deploy** (harus `302` dengan `Location` ke Portal):
  `curl -skI https://100.100.160.23:9001/login`
- **Rollback**: `git revert` commit penutupan login, lalu push. Tidak ada
  perubahan database.

**Portal sendiri tidak punya halaman `/login`** — dia cuma static chooser
(`index.html` + dua tombol). Kalau ada yang buka
`https://100.100.160.23/login` (di port Portal) bakal 404 by design; login
yang beneran ada di masing-masing app setelah klik tombolnya
(`:9011`/`:9013` new app, `:9021`/`:9023` ipc).

File vhost contoh (pola sama seperti legacy: HTTP redirect + HTTPS
self-signed, lihat komentar di `nginx-legacy.conf.example` untuk penjelasan
kenapa self-signed bukan Let's Encrypt):

- `deploy/nginx-portal.conf.example` / `nginx-portal-development.conf.example`
- `deploy/nginx-new-app.conf.example` / `nginx-new-app-development.conf.example`
- `deploy/nginx-ipc-app.conf.example` / `nginx-ipc-app-development.conf.example`

Cara pakai tiap file: generate self-signed cert-nya sendiri-sendiri (nama
file cert beda per file, sudah dicontohkan di komentar masing-masing),
copy ke `sites-available`, `ln -s` ke `sites-enabled`, `nginx -t && systemctl
reload nginx` — persis pola langkah 4 di atas.

### Isi file yang di-exclude dari rsync (langkah 5), versi lengkap dengan port

**`portal/config.js`** — buat manual di kedua path:

```bash
# Production: /var/www/trial_validation_app/portal/config.js
sudo -u www-data tee /var/www/trial_validation_app/portal/config.js > /dev/null <<'EOF'
window.PORTAL_CONFIG = {
  trialValidationUrl: "https://100.100.160.23:9011",
  ipcUrl: "https://100.100.160.23:9021",
};
EOF

# Development: /var/www/trial_validation_app-development/portal/config.js
sudo -u www-data tee /var/www/trial_validation_app-development/portal/config.js > /dev/null <<'EOF'
window.PORTAL_CONFIG = {
  trialValidationUrl: "https://100.100.160.23:9013",
  ipcUrl: "https://100.100.160.23:9023",
};
EOF
```

**`config/sso.php`** (legacy) — isi `new_app_url` sesuai environment (dipakai
tombol "Buka Aplikasi Baru" bagi sesi legacy yang masih terbuka):

```php
<?php
// Production: /var/www/trial_validation_app/config/sso.php
return [
  'new_app_url' => 'https://100.100.160.23:9011'
];
```

```php
<?php
// Development: /var/www/trial_validation_app-development/config/sso.php
return [
  'new_app_url' => 'https://100.100.160.23:9013',
  'portal_url' => 'https://100.100.160.23:8443'
];
```

**`new_trial_validation_app/.env`** (dibuat manual saat setup Laravel-nya,
lihat komentar di `nginx-new-app.conf.example`). `OLD_APP_URL` tidak dipakai
lagi dan boleh dihapus dari `.env` server.

| Environment | `APP_URL` |
|---|---|
| Production | `https://100.100.160.23:9011` |
| Development | `https://100.100.160.23:9013` |

**Link "Kembali ke Portal" di halaman login (new app dan ipc) dan pengalihan
login legacy.** Kalau tidak di-set,
link-nya otomatis ke host yang sama di port default (`https://100.100.160.23`),
yang **sudah benar untuk production**. Untuk **development** (portal di `:8443`)
harus di-set eksplisit (untuk legacy opsional, sudah ada fallback `:8443`):

| Environment | `new_trial_validation_app/.env` & `ipc_app/.env` | legacy `config/sso.php` |
|---|---|---|
| Production | `PORTAL_URL=` (kosong / tidak perlu) | tidak perlu `portal_url` |
| Development | `PORTAL_URL=https://100.100.160.23:8443` | `'portal_url' => 'https://100.100.160.23:8443'` |

Setelah edit `.env`, jalankan `php artisan config:clear` (atau
`optimize:clear`) di app itu.

## 10. HTTPS terpercaya (CA internal) — syarat Portal bisa diinstal sebagai PWA

Portal sudah punya `manifest.webmanifest` + `sw.js`, tapi browser **hanya
mau menginstal PWA di HTTPS yang dipercaya**. Cert yang sekarang
**self-signed** (di Certificate Viewer, "Diterbitkan Untuk" dan "Diterbitkan
Oleh" sama-sama `100.100.160.23`), jadi browser tetap menandai "Tidak aman"
walau koneksinya terenkripsi. Tidak ada pihak yang dipercaya perangkat yang
menjamin cert itu, dan cert-nya juga tidak punya `subjectAltName`. Akibatnya
service worker ditolak dan tombol "Install" tidak muncul. Portal tetap jalan
normal sebagai halaman biasa.

Let's Encrypt tidak bisa dipakai (akses lewat IP, bukan domain publik), jadi
solusinya **CA internal**: satu root CA milik kita sendiri, dipasang sekali
di perangkat user, lalu semua cert server ditandatangani CA itu.

### a. Otomatis lewat CI/CD: `deploy/qac-ensure-cert.sh`

Setiap deploy ke `production`/`development`, job `deploy_legacy_*` memanggil
`sudo -n /usr/local/sbin/qac-ensure-cert`. Script ini idempotent:

1. **Root CA** (`/etc/nginx/ssl/qac/ca/qac-root-ca.{key,crt}`): dibuat
   **sekali** kalau belum ada, dan **tidak pernah ditimpa**. Kalau ditimpa,
   CA yang sudah terpasang di semua perangkat user jadi tidak berlaku.
2. **Cert server** (`/etc/nginx/ssl/qac/qac-server.{key,crt}`, SAN
   `IP:100.100.160.23`): diterbitkan ulang hanya kalau belum ada, bukan dari
   CA ini, ada IP yang belum masuk SAN, atau sisa masa berlakunya < 30 hari.
   Perpanjangan cert jadi otomatis selama masih ada deploy rutin.
3. **Vhost**: `ssl_certificate`/`ssl_certificate_key` di semua
   `/etc/nginx/sites-available/trial-validation*.conf` diarahkan ke cert di
   atas. Setiap file di-backup dulu, dan kalau `nginx -t` gagal semuanya
   dikembalikan dan job gagal.
4. `systemctl reload nginx`, hanya kalau ada yang berubah.

Setelah itu CI menyalin `qac-root-ca.crt` (bagian publik saja, bukan key) ke
`portal/qac-root-ca.crt`, supaya user bisa mengunduhnya dari halaman
`https://100.100.160.23/sertifikat.html`.

Di halaman itu (dan di banner portal kalau sertifikat belum dipercaya), user
Windows cukup klik **Setup Otomatis**: browser membuat
`setup-sertifikat-qac.cmd` berisi CA tersebut, yang menjalankan
`certutil -user -addstore Root` (tanpa admin, satu klik "Yes"). Android dan
iPad punya panduan langkah demi langkah sendiri di halaman yang sama (dipilih
otomatis sesuai perangkat). Setelah CA dipercaya, portal menampilkan tombol
**Install Aplikasi** (iPad: petunjuk Share → Add to Home Screen).

Selama setup satu kali di bawah belum dikerjakan, CI hanya mencetak
`WARNING: qac-ensure-cert not installed...` dan deploy tetap jalan normal.

### b. Setup satu kali di server (butuh sudo, dikerjakan manual)

Script-nya **sengaja dijalankan dari salinan milik root di
`/usr/local/sbin`, bukan dari folder repo**. Folder repo bisa ditulis
`gitlab-runner`, jadi kalau sudoers menunjuk ke sana, siapa pun yang bisa
push ke `production` otomatis bisa menjalankan apa saja sebagai root.

```bash
# 1. Pasang script (dari hasil deploy terakhir)
sudo install -o root -g root -m 0755 \
  /var/www/trial_validation_app/deploy/qac-ensure-cert.sh /usr/local/sbin/qac-ensure-cert

# 2. (Opsional) Konfigurasi, kalau IP-nya lebih dari satu / beda
echo 'SERVER_IPS="100.100.160.23"' | sudo tee /etc/default/qac-cert
sudo chmod 0644 /etc/default/qac-cert

# 3. Izinkan gitlab-runner menjalankan PERSIS script itu saja
echo 'gitlab-runner ALL=(root) NOPASSWD: /usr/local/sbin/qac-ensure-cert' \
  | sudo tee /etc/sudoers.d/gitlab-runner-qac-cert
sudo chmod 0440 /etc/sudoers.d/gitlab-runner-qac-cert
sudo visudo -c

# 4. Jalankan sekali manual untuk memastikan
sudo /usr/local/sbin/qac-ensure-cert

# 5. Cek harian, supaya perpanjangan cert server tidak bergantung pada deploy
echo '17 3 * * * root /usr/local/sbin/qac-ensure-cert >> /var/log/qac-ensure-cert.log 2>&1'   | sudo tee /etc/cron.d/qac-ensure-cert
sudo chmod 0644 /etc/cron.d/qac-ensure-cert
```

Langkah 5 penting: tanpa cron, cert server hanya diperpanjang saat ada deploy.
Kalau selama 30 hari terakhir sebelum kedaluwarsa tidak ada deploy sama
sekali, cert-nya habis dan semua user melihat peringatan lagi. Script-nya
idempotent, jadi menjalankannya tiap hari aman: kalau tidak ada yang perlu
diperbarui, tidak ada file yang diubah dan nginx tidak di-reload.

Kalau nanti `deploy/qac-ensure-cert.sh` di repo diubah, CI akan mencetak
`WARNING: ... differs from deploy/qac-ensure-cert.sh`. Ulangi langkah 1 untuk
memperbarui salinan root-nya. CI sengaja tidak memperbaruinya sendiri,
dengan alasan yang sama seperti di atas.

**Backup folder `/etc/nginx/ssl/qac/ca/`** (`qac-root-ca.key`,
`qac-root-ca.crt`, `qac-root-ca.srl`) ke tempat aman dan offline, misalnya
flashdisk terenkripsi yang disimpan IT. Kalau key-nya hilang, semua perangkat
harus memasang ulang sertifikat (lihat bagian f). Key itu juga **jangan
pernah** dibagikan: siapa pun yang memegangnya bisa membuat cert yang
dipercaya semua perangkat kantor.

```bash
sudo tar -C /etc/nginx/ssl/qac -czf /root/qac-ca-backup-$(date +%F).tar.gz ca
# lalu salin file .tar.gz itu ke media offline dan hapus dari server
```

### c. Cek manual cert yang sedang dipakai

```bash
openssl x509 -noout -issuer -ext subjectAltName -enddate -in /etc/nginx/ssl/qac/qac-server.crt
grep -H ssl_certificate /etc/nginx/sites-available/trial-validation*.conf
openssl x509 -noout -subject -serial -enddate -in /etc/nginx/ssl/qac/ca/qac-root-ca.crt  # root CA
```

### d. Pasang root CA di perangkat user (dikerjakan IT)

Yang dibagikan cuma **`qac-root-ca.crt`** (bukan `.key`). User bisa
mengunduhnya sendiri dari `https://100.100.160.23/sertifikat.html`, yang juga
berisi panduan per OS. Link-nya ada di footer portal.

- **Windows:** klik **Setup Otomatis** di portal atau di `sertifikat.html`.
  Tombol ini mengunduh `setup-sertifikat-qac.cmd` yang menjalankan
  `certutil -user -addstore Root` (tanpa admin, user klik "Yes" sekali).
  Sudah dicoba berhasil di laptop kantor (2026-09-29). Cara manual: klik dua
  kali file `.crt` → Install Certificate → Current User → **"Place all
  certificates in the following store" → Trusted Root Certification
  Authorities**. Jangan pilih "Automatically select the certificate store",
  karena sertifikatnya akan masuk ke Intermediate Certification Authorities
  dan Chrome tetap menampilkan "Tidak aman". Kalau suatu saat IT punya akses
  GPO, distribusi lewat Computer Configuration → Windows Settings → Security
  Settings → Public Key Policies → Trusted Root Certification Authorities
  jauh lebih praktis.
- **Android:** Settings → Security → Encryption & credentials → Install a
  certificate → **CA certificate**.
- **iOS/iPadOS:** kirim file `.crt` (AirDrop/email/Safari), buka Settings →
  Profile Downloaded → Install, **lalu wajib** buka Settings → General → About
  → Certificate Trust Settings → aktifkan "QAC Internal Root CA".
- **Firefox:** pakai store sendiri. Aktifkan `security.enterprise_roots.enabled`
  (Windows) atau import manual di Settings → Certificates.

### e. Cek hasilnya

Buka `https://100.100.160.23` → peringatan "Tidak aman" hilang. Chrome/Edge
desktop: ikon Install muncul di address bar. Android Chrome: menu ⋮ →
"Install app". iOS Safari: Share → "Add to Home Screen".

Catatan: Trial Validation dan IPC ada di port lain (`:9011`, `:9021`), jadi
origin-nya berbeda. Dari PWA Portal, klik "Buka aplikasi" akan membuka app itu
di luar scope PWA (Chrome menampilkan bar URL kecil di atas atau membuka tab
browser). Kalau nanti mau semuanya terasa seperti satu aplikasi, opsinya
menyatukan semua app di satu port dengan path berbeda (`/tv`, `/ipc`) lewat
reverse proxy. Ini belum dikerjakan.

### f. Kalau cert kedaluwarsa, key hilang, atau key bocor

Ada dua sertifikat yang berbeda. Yang ada di perangkat user hanya root CA,
jadi hanya masalah pada root CA yang membuat user harus memasang ulang.

| | Cert server (`qac-server.crt`) | Root CA (`qac-root-ca.crt`) |
|---|---|---|
| Masa berlaku | 825 hari (batas maksimum yang diterima iOS) | 10 tahun |
| Ada di | server saja | server **dan** semua perangkat user |

**1. Cert server hampir atau sudah kedaluwarsa.** Tidak perlu tindakan dan
user tidak terdampak. Script menerbitkan ulang otomatis kalau sisa masa
berlakunya < 30 hari, lewat cron harian (bagian b langkah 5) atau deploy
berikutnya. Kalau sudah terlanjur habis, jalankan
`sudo /usr/local/sbin/qac-ensure-cert` sekali.

**2. Key cert server hilang atau rusak.** User tidak terdampak.

```bash
sudo rm /etc/nginx/ssl/qac/qac-server.key /etc/nginx/ssl/qac/qac-server.crt
sudo /usr/local/sbin/qac-ensure-cert
```

**3. Key root CA hilang, tapi ada backup.** User tidak terdampak. Kembalikan
isi backup ke `/etc/nginx/ssl/qac/ca/` (key `0600`, crt `0644`, milik root),
lalu jalankan `sudo /usr/local/sbin/qac-ensure-cert`.

**4. Key root CA hilang dan tidak ada backup.** Perbaikan di server cepat,
tapi **semua perangkat harus memasang ulang sertifikat**. Kalau hanya `.key`
yang hilang, script sengaja berhenti dengan error "only one of ... exists;
refusing to guess" (dan job deploy gagal), supaya CA tidak pernah diganti
tanpa sengaja. Pindahkan CA lama dulu, baru buat yang baru:

```bash
sudo mkdir -p /root/qac-ca-old
sudo mv /etc/nginx/ssl/qac/ca/qac-root-ca.* /root/qac-ca-old/
sudo /usr/local/sbin/qac-ensure-cert   # buat CA baru + terbitkan ulang cert server + reload nginx
# publikasikan CA baru ke portal sekarang juga (deploy berikutnya juga akan menyalinnya):
sudo cp /etc/nginx/ssl/qac/ca/qac-root-ca.crt /var/www/trial_validation_app/portal/
sudo cp /etc/nginx/ssl/qac/ca/qac-root-ca.crt /var/www/trial_validation_app-development/portal/
```

Setelah itu semua perangkat melihat "Tidak aman" lagi, dan banner di portal
otomatis muncul. User mengulang langkah di bagian d (Windows: Setup Otomatis
lagi). CA lama yang masih terpasang di perangkat tidak mengganggu. Langsung
backup CA yang baru.

**5. Key root CA bocor ke orang lain.** Ini kasus paling serius, karena
pemegang key bisa membuat sertifikat palsu untuk situs apa pun yang
dipercaya perangkat kantor. Lakukan langkah kasus 4, lalu **hapus CA lama
dari setiap perangkat**. CA lama dan baru bernama sama, jadi hapus
berdasarkan serial number (lihat
`openssl x509 -noout -serial -in /root/qac-ca-old/qac-root-ca.crt`):

- **Windows:** `certutil -user -delstore Root <serial-lama>`
  (tambahan `-user` sesuai cara Setup Otomatis memasangnya).
- **Android:** Settings → Encryption & credentials → Trusted credentials →
  tab **User** → pilih QAC Internal Root CA yang lama → Remove.
- **iPad/iPhone:** Settings → General → VPN & Device Management → profil QAC
  lama → Remove Profile.

**6. Root CA mendekati kedaluwarsa (10 tahun dari pembuatannya, cek
dengan perintah di bagian c).** Mulai sekitar setahun sebelumnya: buat CA
baru dengan nama berbeda (misalnya tambahkan tahun ke CN), bagikan ke
perangkat bersama CA lama, dan baru pindahkan server ke CA baru setelah
sebagian besar perangkat memasangnya. Script belum mendukung dua CA
sekaligus, jadi rotasi ini dikerjakan manual pada waktunya.

## 11. Queue worker ipc_app (wajib untuk fitur Import Excel)

Sejak 2026-09-30, **Import Excel** di Master Produk / Master Line (`ipc_app`)
diproses sebagai *queued job* (validasi dulu, lalu simpan dalam satu
transaksi), supaya file ribuan baris tidak kena timeout browser/PHP-FPM dan
user bisa melihat progress per baris. Artinya **harus ada proses
`queue:work` yang selalu jalan** di server untuk tiap environment. Tanpa
itu, import akan berhenti di "Menunggu giliran di antrian...". Dialog import
akan menampilkan peringatan ke user setelah 15 detik, dan import otomatis
lanjut begitu worker hidup lagi tanpa perlu upload ulang.

Setup sekali per environment (butuh sudo):

```bash
# Production
sudo cp /var/www/trial_validation_app/deploy/ipc-app-queue.service.example \
  /etc/systemd/system/ipc-app-queue.service

# Development: file sama, ganti Description + WorkingDirectory ke
# /var/www/trial_validation_app-development/ipc_app
sudo cp /var/www/trial_validation_app-development/deploy/ipc-app-queue.service.example \
  /etc/systemd/system/ipc-app-queue-development.service
sudo nano /etc/systemd/system/ipc-app-queue-development.service

sudo systemctl daemon-reload
sudo systemctl enable --now ipc-app-queue ipc-app-queue-development
systemctl status ipc-app-queue ipc-app-queue-development
```

Cek `ExecStart` di file unit: path `php` (`which php`) harus sama dengan
versi PHP yang dipakai PHP-FPM.

Hal-hal yang perlu diketahui:

- **Setelah deploy**, `.gitlab-ci.yml` menjalankan `php artisan queue:restart`
  untuk `ipc_app`. Worker lalu keluar setelah job yang sedang jalan selesai,
  dan systemd (`Restart=always`) langsung menyalakannya lagi dengan kode baru.
  Tidak perlu sudo di CI.
- **Timeout:** job import punya `$timeout = 300` detik. `DB_QUEUE_RETRY_AFTER`
  (default di `config/queue.php` sekarang 360) **harus lebih besar** dari itu.
  Kalau tidak, job yang masih jalan bisa diambil worker kedua dan ditandai
  gagal. Jangan set `DB_QUEUE_RETRY_AFTER` lebih kecil di `.env`. Sebagai
  gambaran, file 8.788 baris selesai divalidasi sekitar 1 detik dan disimpan
  sekitar 4 detik di laptop dev.
- **Batas upload:** dialog membatasi 10 MB. `client_max_body_size 20m` di
  nginx sudah cukup, tapi **PHP default `upload_max_filesize=2M` /
  `post_max_size=8M`**, jadi naikkan di `php.ini` FPM (mis.
  `/etc/php/8.5/fpm/php.ini`) ke `upload_max_filesize = 12M` dan
  `post_max_size = 12M`, lalu `sudo systemctl reload php8.5-fpm`.
- **new_trial_validation_app beda:** file project boleh sampai 100 MB, jadi
  batas PHP-nya ikut repo di `new_trial_validation_app/public/.user.ini`
  (100M / 105M, terbaca PHP-FPM paling lama 5 menit setelah deploy, tanpa
  reload). `client_max_body_size` di vhost-nya (9011/9013) harus dinaikkan
  manual ke `105m`, lalu `sudo nginx -t && sudo systemctl reload nginx`.
- File upload sementara disimpan di `ipc_app/storage/app/private/imports/`
  (sudah di-exclude dari rsync lewat `ipc_app/storage/`), lalu dihapus otomatis
  setelah import selesai/dibatalkan, atau 24 jam kemudian untuk yang ditinggal.
- Progress penyimpanan dan tombol batal memakai **file cache**
  (`storage/framework/cache`), bukan DB. Jadi worker dan PHP-FPM harus
  berjalan sebagai user yang sama (`www-data`) di server yang sama.

## 11b. Queue worker AI "Rekomendasi AI" ipc_app (wajib kalau `VISION_STARTUP_AI_ENABLED=true`)

Sejak 2026-11-13, foto Startup Check (Label Bulk, IM, Primary Coding) dibaca AI **di latar belakang**
begitu foto tersimpan, lewat queue `vision` (baca cepat) dan `vision-slow` (baca LLM tube, bisa 25-80 dtk).
Hasilnya tampil di kartu "Rekomendasi AI"; tombol "Baca AI" sudah tidak ada. Tanpa worker ini kartu
tertahan di "Menunggu antrean AI...".

Worker ini **terpisah** dari `ipc-app-queue` di section 11 (yang hanya melayani queue `default` = Import
Excel). **Satu proses saja, jangan di-scale**: server AI (Ollama) memproses serial, jadi satu worker
menjamin hanya satu permintaan ke server AI pada satu waktu, berapa pun stasiun yang memotret.

```bash
# Production
sudo cp /var/www/trial_validation_app/deploy/ipc-app-vision-queue.service.example \
  /etc/systemd/system/ipc-app-vision-queue.service

# Development: ganti Description + WorkingDirectory ke /var/www/trial_validation_app-development/ipc_app
sudo cp /var/www/trial_validation_app-development/deploy/ipc-app-vision-queue.service.example \
  /etc/systemd/system/ipc-app-vision-queue-development.service
sudo nano /etc/systemd/system/ipc-app-vision-queue-development.service

sudo systemctl daemon-reload
sudo systemctl enable --now ipc-app-vision-queue ipc-app-vision-queue-development
systemctl status ipc-app-vision-queue ipc-app-vision-queue-development
```

- Status "menunggu/membaca" disimpan di **file cache** (`storage/framework/cache`), jadi worker dan
  PHP-FPM harus jalan sebagai user yang sama (`www-data`) di server yang sama (sama seperti section 11).
- `--timeout=200` harus di atas `VISION_LLM_TIMEOUT` (150) dan di bawah `DB_QUEUE_RETRY_AFTER` (360).
- Job yang gagal/mati tidak mengganggu operator: kartu menampilkan "Belum terbaca" + tombol "Coba lagi".
- Setelah deploy, `php artisan queue:restart` dari CI (section 11) juga me-restart worker ini; tidak perlu langkah tambahan.

## 11c. Checklist server: AI Startup Check (ipc_app, dev dan prod)

Rangkuman urut untuk mengaktifkan "Rekomendasi AI". Fitur ini **advisory**: tidak pernah memblokir Simpan, tidak
mengisi keputusan. Dijalankan per environment di server (`cd <DEPLOY_PATH>/ipc_app`). Penanda: **[kode]** = sudah
dicek dari kode repo, **[server]** = hanya bisa dikonfirmasi di server.

**Env (`ipc_app/.env`, di-exclude dari rsync, edit manual).** Semua dibaca dari `config/vision.php`:

| Variabel | Default | Catatan |
|---|---|---|
| `VISION_SERVICE_URL` | `http://100.100.160.31:8000` | Harus terjangkau dari server ini (langkah 4) |
| `VISION_SERVICE_TIMEOUT` | 90 | OCR tube biasa (HTTP, detik) |
| `VISION_LLM_TIMEOUT` | 150 | Semua field_type LLM; harus < `--timeout=200` worker |
| `VISION_SERVICE_CONNECT_TIMEOUT` | 5 | |
| `VISION_STARTUP_AI_ENABLED` | `false` | `true` untuk menyalakan; `false` = route 404, kartu tersembunyi |
| `VISION_TUBE_LLM_FIELD_TYPE` | `tube_exp_llm` | Kosong = baca LLM tube mati |
| `DB_QUEUE_RETRY_AFTER` | 360 | Jangan diturunkan (harus > 200 dan > 300) |
| `QUEUE_CONNECTION` | `database` | Wajib `database`, bukan `sync` |

1. **Env terisi, cache config bersih.**
   ```bash
   grep -E '^(VISION_|QUEUE_CONNECTION|DB_QUEUE_RETRY_AFTER)' .env
   sudo -u www-data php artisan config:clear
   sudo -u www-data php artisan tinker --execute="dump(config('vision.base_url'), config('vision.startup_ai.enabled'), config('vision.llm_timeout'), config('vision.startup_ai.tube_llm_field_type'));"
   ```
2. **Migrasi** (`ipc_logs.comparison` dari `2026_11_12_100000`, tabel `ipc_ai_field_feedback` dari `2026_11_17_100000`)
   dijalankan otomatis oleh pipeline (`php artisan migrate --force`); **tidak ada tindakan manual**. Verifikasi:
   ```bash
   sudo -u www-data php artisan migrate:status | grep -E 'add_comparison_to_ipc_logs|create_ipc_ai_field_feedback'
   ```
   Keduanya harus `Ran`. Jangan jalankan `migrate` manual di DB bersama kalau pipeline belum selesai.
3. **Vision Service terjangkau + field type lengkap** (`vision:ping` memeriksa `/api/health` dan semua field_type di
   `field_types` + `llm_field_types`, termasuk `tube_exp_llm`; exit 0 = semua ada):
   ```bash
   sudo -u www-data php artisan vision:ping; echo "exit=$?"
   curl -sS -m 10 "$VISION_SERVICE_URL/api/health"
   ```
   Baris `[TIDAK ADA di Vision Service] tube_exp_llm` berarti Vision Service lama / belum direstart setelah update
   `llm_extract.py`.
4. **Worker vision aktif** (section 11b, satu proses, queue `vision,vision-slow`):
   ```bash
   systemctl is-active ipc-app-vision-queue            # production
   systemctl is-active ipc-app-vision-queue-development # development
   journalctl -u ipc-app-vision-queue -n 30 --no-pager
   ps aux | grep '[q]ueue:work' | grep -c vision        # harus 1
   ```
   Queue `default` (Import Excel, `ipc-app-queue`) adalah service lain; keduanya harus aktif.
5. **Timeout web (nginx / php-fpm).** Alur normal (`ai-queue` lalu `ai-status` polling) hanya mengantre job dan
   membalas cepat, jadi **tidak butuh timeout panjang**; bacaan AI jalan di worker (CLI, tanpa batas PHP-FPM).
   `fastcgi_read_timeout` di contoh nginx ipc_app **tidak diset** (default 60 dtk). Timeout panjang hanya perlu bila
   memakai halaman "OCR Test Product" (`VisionTestController`, hingga 90+30 dtk) atau route lama sinkron `ai-read`
   (tanpa UI, hingga ~400 dtk). Kalau ingin aman untuk keduanya, di blok `location ~ \.php$` vhost ipc_app:
   `fastcgi_read_timeout 400s;` lalu `sudo nginx -t && sudo systemctl reload nginx`, dan pastikan
   `request_terminate_timeout` pool php-fpm tidak lebih rendah (`grep -rn request_terminate_timeout /etc/php/*/fpm/pool.d/`;
   `0` = tanpa batas, aman).
6. **Nyalakan fitur** (setelah langkah 1-4 hijau): `VISION_STARTUP_AI_ENABLED=true`, `php artisan config:clear`.
   Uji dengan satu batch di Startup Check: simpan foto Label Bulk, kartu Rekomendasi AI harus berpindah dari
   "Menunggu antrean AI..." ke hasil dalam beberapa detik. Cek jejaknya:
   ```bash
   sudo -u www-data php artisan tinker --execute="dump(App\Models\IpcLog::latest('id')->take(3)->get(['id','field_type','decision','created_at'])->toArray());"
   ```
7. **Ukuran piksel foto baru** (commit `99a0db3` + dialog kamera 2026-11-12; resolusi di tablet asli belum pernah
   dicek). Setelah satu foto diambil dari tablet:
   ```bash
   cd storage/app/public && find . -type f -mmin -30 -name '*.jpg' -exec identify -format '%w x %h  %b  %i\n' {} \;
   ```
   (atau `file <path>`). Sisi panjang harus mendekati 1600 px (2048 px bila "Tinggi"); kalau masih 640x480,
   OCR Vision Service tidak akan akurat. Perlu dicek **[server + tablet]**.

**Hal yang belum ada / perlu keputusan:**
- **Vision Service tanpa auth dan HTTP polos** (`HttpVisionClient` tidak mengirim header auth/token; URL `http://`).
  Foto produksi dikirim tanpa enkripsi dan siapa pun yang bisa menjangkau port 8000 bisa memanggilnya. Saat ini
  hanya dibatasi allowlist firewall (`10.10.162.0/24`, `100.100.160.0/24`). Keputusan: tetap di allowlist,
  atau tambah token + HTTPS (butuh perubahan di Vision Service dan di klien).
- **Ollama GPU (`100.100.160.26`) hanya listen di `127.0.0.1`**: tidak bisa dijangkau dari server ipc_app. Bukan
  masalah ipc_app langsung (ipc_app bicara ke Vision Service, bukan Ollama), tetapi Vision Service harus berjalan
  di host yang bisa mencapai Ollama (tunnel SSH atau reverse proxy di sisi Vision Service). **[server]**
- Ukuran foto ~200-350 KB per foto (perkiraan, belum diukur di produksi); pantau disk `storage/app/public`.

## 12. Scheduler Laravel (wajib untuk self-learning AI)

`new_trial_validation_app` punya job terjadwal (`routes/console.php`: `ai:quality-scan --apply` 01:30, `ai:learn` 02:00, `ai:bot-learn` 02:30).
Laravel hanya menjalankannya kalau `schedule:run` dipanggil tiap menit oleh cron. CI **tidak** bisa memasang cron ini;
pasang sekali per server (development dan production) sebagai user `www-data`:

```bash
LINE='* * * * * cd /var/www/trial_validation_app/new_trial_validation_app && php artisan schedule:run >> /dev/null 2>&1'
(sudo crontab -u www-data -l 2>/dev/null; echo "$LINE") | sudo crontab -u www-data -
```

Sesuaikan path dengan `DEPLOY_PATH` server tersebut. Verifikasi: `sudo -u www-data HOME=/tmp php artisan ai:status`
(exit 0 = run terakhir kurang dari 36 jam). Setiap deploy, job `build_new_trial_validation_app_*` juga menjalankan
`ai:quality-scan --apply`, `ai:learn`, `ai:bot-learn`, `ai:status` setelah `migrate`; kalau `ai:status` gagal, log job menulis WARNING
(deploy tetap sukses) yang berarti cron belum terpasang.

Pipeline juga punya stage `test` (`test_new_trial_validation_app`): Pest di sqlite in-memory (tidak menyentuh DB asli),
berjalan di runner yang sama dan memblok deploy bila gagal.

## 13. Status Trial Produk (ipc_app membaca new_trial_validation_app lewat API internal)

Halaman **Status Trial Produk** di ipc_app (`/masters/trial-status`) mengambil status trial dari
`GET /api/internal/trial-status` milik new_trial_validation_app (server yang sama, hanya baca, tanpa tabel/migration baru).
CI **tidak** menyentuh `.env` maupun nginx, jadi setup sekali per server (production dan development):

1. **Token** (rahasia bersama, buat baru per environment, jangan pakai token lokal):
   ```bash
   php -r 'echo bin2hex(random_bytes(24)), PHP_EOL;'
   ```
2. **`.env` kedua app** (di-exclude dari rsync, edit manual):
   - `new_trial_validation_app/.env`: `INTERNAL_API_TOKEN=<token>` (`INTERNAL_API_ALLOWED_IPS` default sudah loopback saja).
   - `ipc_app/.env`: `TRIAL_API_TOKEN=<token yang sama>` dan `TRIAL_API_URL=http://127.0.0.1:9019`
     (production) / `http://127.0.0.1:9018` (development). Opsional: `TRIAL_STALE_DAYS` (default 90).
3. **Vhost loopback nginx**: salin blok `127.0.0.1:9019` (production) / `127.0.0.1:9018` (development) dari
   `nginx-new-app.conf.example` / `nginx-new-app-development.conf.example`, lalu `sudo nginx -t && sudo systemctl reload nginx`.
   Jangan arahkan `TRIAL_API_URL` ke port 9010/9012: itu cuma redirect ke HTTPS dan sertifikatnya bukan untuk `127.0.0.1`.

Cek setelah deploy (200 = benar; tanpa/salah token = 401):

```bash
curl -s -o /dev/null -w "%{http_code}
" -H "X-Internal-Token: <token>" http://127.0.0.1:9019/api/internal/trial-status
```

Lalu buka `/masters/trial-status` di ipc_app sebagai admin: indikator harus hijau "Live". Link user tetap
`https://<IP>:9011` (trial) dan `https://<IP>:9021` (ipc_app); 9019/9018 hanya jalur internal server-ke-server.
Tanpa token di `.env`, halaman tetap terbuka tapi menampilkan peringatan "belum bisa diperbarui".

## 14. Cutover Project Tracking PIE ke modul Projects (sekali jalan)

Memindahkan data app lama Project Tracking PIE (PHP polos, DB `project_tracker`) ke modul **Projects** di
`new_trial_validation_app` (tabel `pm_*` di `trial_validation_system`). Latar belakang dan keputusan: `PROJECT_MODULE_PLAN.md`.
Gladi bersih di MySQL lokal sudah sukses (2026-11-23), diulang dengan data prod (dump 23 Nov) setelah Fase 4b Check Tooling,
lalu **diulang lagi 2026-11-27 dengan dump terbaru `project_tracker.sql` (49 project) dan seluruh 5 migration `pm_*`**, ke DB
salinan lokal `trial_validation_system_fase7` yang dibuat dengan membuang semua jejak `pm_*` (meniru prod sebelum cutover).
Angka di bawah memakai gladi 27 Nov. **Setiap langkah yang menulis ke DB prod hanya dijalankan atas perintah eksplisit
pemilik; kerjakan di development dulu dengan urutan yang sama.**

Sifat perubahan: hanya menambah 15 tabel `pm_*` (kosong saat dibuat; 5 migration: `2026_11_17_000001`,
`2026_11_17_000002`, `2026_11_23_000001` Check Tooling, `2026_11_24_000001` Purchase Order, `2026_11_25_000001`
penanggung jawab Check Tooling), menambah baris `activity_logs` (`module=PROJECT`)
dan `master_options` (`project_category`, `project_vendor`). Tidak ada tabel Trial yang diubah. Impor membaca
`project_tracker` saja dan idempoten (kunci `legacy_id`): menjalankannya ulang memperbarui, tidak menggandakan.

### a. Persiapan (tanpa downtime, sebelum hari H)

1. Pastikan lokasi app lama di server: path, vhost/port nginx, nama DB, dan user MySQL-nya. Catat di sini:
   `PT_APP_PATH=<isi>`, `PT_NGINX_SITE=<isi>`, DB `project_tracker` di host `<isi>`.
2. Pastikan folder upload asli app lama (`storage/files`, 225 baris file per dump 2026-11-27: 216 file project/stage/tooling/
   quotation + 9 file improvement) dapat dibaca dari server ini; catat `PT_FILES_PATH=<isi>`. Hitung:
   `find "$PT_FILES_PATH" -type f | wc -l` (harus 225 atau lebih). **Ambil dump dan folder file sesaat sebelum hari H**: app lama
   masih dipakai, jumlah project/improvement/tooling terus bertambah (23 Nov 45 project, 27 Nov 49).
3. Cek padanan PIC di DB prod (harus 1 baris masing-masing, aktif):
   ```sql
   SELECT id,name,email,role,department,is_active FROM users
   WHERE email IN ('zahra.syahda@cosmax.com','fahrul.rozy@cosmax.com') AND deleted_at IS NULL;
   ```
   Buat `user-map.json` di luar repo (mis. `/root/cutover/user-map.json`):
   `{"Zahra": "zahra.syahda@cosmax.com", "Rozy": "fahrul.rozy@cosmax.com"}`.
   Akun departemen bersama (QA, PROD, PRNI, QC, BM, RNI, Validasi) **tidak dibuatkan akun** (K1); namanya tetap
   tersimpan sebagai teks di riwayat.
4. `APP_TIMEZONE` di `.env` prod harus `Asia/Jakarta` (sama dengan timezone MySQL; lihat insiden SSO di `CLAUDE.md`).
   Tanggal umpan balik Improvement hasil impor dikonversi memakai nilai ini. `.env` lokal sekarang sudah `Asia/Jakarta`.
6. **Target yang sudah pernah diimpor (mis. server development)**: impor tidak pernah menghapus baris yang sudah hilang di
   sumber. Gladi 27 Nov menemukan PO lama `003/PO/PI/XI/2026` yang sudah dihapus/diganti nomornya di tracker live; impor ulang
   gagal (dan di-rollback utuh) karena `po_no` unik bentrok dengan baris lama. Untuk target seperti itu kosongkan dulu 15 tabel
   `pm_*` + `DELETE FROM activity_logs WHERE module IN ('PROJECT','IMPROVEMENT','TOOLING')` (lihat §d.2), lalu impor dari
   kosong. Prod belum punya data `pm_*`, jadi tidak terkena.
5. Cron `schedule:run` (§12) harus sudah terpasang: `projects:sync-trial-stages` dijadwalkan tiap jam selama app
   Trial lama masih aktif.

### b. Hari H — urutan

| # | Langkah | Perintah / cek | Hasil yang diharapkan |
|---|---|---|---|
| 1 | Umumkan jendela cutover; bekukan app lama | nginx site app lama diganti halaman maintenance (atau `return 503`), `sudo nginx -t && sudo systemctl reload nginx` | App lama tidak menerima tulis. Jangan hanya mencabut hak tulis MySQL: app lama menulis sesi/login saat login dan akan error. |
| 2 | Backup DB prod (sebelum push, karena pipeline menjalankan `migrate --force`) | `mysqldump --single-transaction --routines --triggers --events --hex-blob trial_validation_system > /root/cutover/tvs_before_pm_$(date +%F_%H%M).sql` dan `mysqldump ... project_tracker > /root/cutover/project_tracker_final.sql` | Dua file, ukuran > 0, baris terakhir `-- Dump completed`. |
| 3 | Catat jumlah baris semua tabel `trial_validation_system` | query `UNION ALL COUNT(*)` (lihat contoh di `PROJECT_MODULE_PLAN.md` §7 Fase 5) ke `counts_before.txt` | Baseline. |
| 4 | Deploy: merge `feat/integration-project-tracking` → `development` → `production` | Pipeline `production`: test → deploy → `build_new_trial_validation_app_production` | Job hijau; log memuat lima baris `... DONE`: `2026_11_17_000001`, `2026_11_17_000002`, `2026_11_23_000001`, `2026_11_24_000001`, `2026_11_25_000001`. Tidak ada migration lain yang Pending sebelumnya (cek `migrate:status` di development dulu; kalau ada migration modul lain yang ikut Pending, catat dan pastikan memang disengaja). |
| 5 | Bandingkan jumlah baris | ulangi #3 ke `counts_after_migrate.txt`, `diff` | Hanya `migrations` +5 dan 15 tabel `pm_*` = 0. |
| 6 | Dry-run impor | `cd $DEPLOY_PATH/new_trial_validation_app && sudo -u www-data php artisan projects:import-legacy --dry-run --user-map=/root/cutover/user-map.json --files-path="$PT_FILES_PATH"` (tambahkan `PT_DB_*` ke `.env` dulu bila `project_tracker` tidak di host/kredensial yang sama) | Angka sama dengan sumber (gladi 27 Nov: 49 project / 290 stage / 31 quotation / 1 milestone / 216+9 file / 1379 log / 7 improvement / 26 check tooling, 127 baris tool, 55 tanda tangan / 4 PO (4 item) / 11 kontak vendor / 1 template PO / 4 template stage; `Tooling files linked: 45`, improvement file before/after 6/3; status tooling 8 Approved / 15 Menunggu RNI & Sampel / 2 Review Production / 1 Cek Tooling PI). Angka ini naik tiap hari selama app lama dipakai, jadi yang dicocokkan adalah kolom "Source" vs "To import", bukan angka mutlak. `Physical files vs source dir: {"ok":225}` (tidak ada `missing` / `size-differs`; kalau ada, berhenti dan cek folder dulu). "Names kept as plain text": hanya akun departemen. |
| 7 | Impor sungguhan | perintah #6 tanpa `--dry-run` | Tabel Result: semua `created` (gladi 27 Nov: toolings 26, tooling_approvals 71 termasuk kotak yang belum ditandatangani, purchase_orders 4, vendor_contacts 7 karena 11 kontak sumber digabung per vendor), `files_copy {"copied":225}` (ukuran diverifikasi per file; selisih ukuran = command gagal dan transaksi DB-nya batal; perbaiki lalu ulangi). Tanpa folder file hasilnya `{"missing":225}` dan baris file tetap masuk dengan penanda `is_missing`: itu hanya boleh terjadi di gladi, bukan di hari H. |
| 8 | Verifikasi baris | ulangi #3 → `diff` dengan #5 | `pm_*` sesuai #6; `activity_logs` +1380 (1379 log lama + 1 log `IMPORT`; setiap impor ulang menambah 1 log `IMPORT` lagi, wajar); `master_options` +24 (4 kategori + 20 vendor); tabel lain sama (gladi 27 Nov: `diff` hanya menunjukkan `activity_logs`, `master_options` dan 15 tabel `pm_*`). `SELECT pic_name,pic_user_id,COUNT(*) FROM pm_projects GROUP BY 1,2` → Zahra/Rozy punya `pic_user_id`. |
| 9 | Idempotensi | dry-run #6 sekali lagi | Kolom "Already in target" = jumlah sumber. |
| 10 | Sync stage | `php artisan projects:sync-trial-stages --dry-run` lalu tanpa `--dry-run` | `Linked trials: 0` dan `Stages updated: 0` (belum ada tautan pada impor pertama). |
| 11 | Verifikasi live | login sebagai Admin dan sebagai Zahra/Rozy: Portofolio (49 project) dan tab Dashboard (kartu Improvement 7 / Check Tooling 26 / Quotation 31 / PO 4 membuka pop-up daftar; "Buka semua stage" di Progress Board), Check Tooling (26 request; tanda tangan lama tampil sebagai gambar; satu akun PRNI/RNI/PROD/PIE melihat tugasnya di Pekerjaan Saya), detail project (stage, quotation, file bisa diunduh, Riwayat Aktivitas berisi teks app lama), Gantt, Improvement (riwayat umpan balik bertanggal), Pekerjaan Saya | Tanpa 500; file terbuka (bukan "File tidak ditemukan"). |
| 12 | Alihkan app lama | nginx site app lama: `return 302 https://<IP>:9011/projects;` (biarkan halaman maintenance bila ingin pengumuman dulu) | Bookmark lama mendarat di modul baru. |
| 13 | Bersihkan | hapus `PT_DB_*`/`PT_FILES_PATH` dari `.env` (bila ditambahkan), `php artisan config:clear` | `.env` tidak lagi menunjuk ke DB lama. |

### c. Sesudahnya

- **Portal:** tidak perlu entri baru di `portal/config.js`; modul Projects ada di dalam app Trial (`trialValidationUrl` + `/projects`).
- **Arsip `project_tracker`:** simpan `project_tracker_final.sql` + salinan folder file asli ke media offline. Cabut hak
  tulis user MySQL app lama (`REVOKE INSERT, UPDATE, DELETE ON project_tracker.* FROM '<user>'@'<host>'`). DB dan
  folder file **jangan dihapus** sebelum minimal satu bulan tanpa keluhan dan atas persetujuan pemilik.
- `projects:sync-trial-stages` (tiap jam) dihapus dari `routes/console.php` saat app Trial lama dimatikan (Fase 4 migrasi).

### d. Rollback

Perubahan additive, jadi rollback **tidak** dengan me-restore backup penuh (itu menghapus data Trial yang masuk
setelah backup). Urutannya:
1. Buka lagi app lama (kembalikan site nginx-nya). Data `project_tracker` tidak pernah diubah.
2. Bila data impor perlu dibuang: `TRUNCATE` ke-15 tabel `pm_*` (matikan `FOREIGN_KEY_CHECKS` sementara bila perlu), lalu
   `DELETE FROM activity_logs WHERE module='PROJECT' AND (action IN ('LEGACY_LOG','IMPORT'))`
   (dan `module IN ('TOOLING','IMPROVEMENT')` bila aktivitas baru setelah cutover juga ingin dibuang). Tabel tetap ada (aman,
   modul tampil kosong). File yang tersalin ada di `new_trial_validation_app/storage/app/project-files` dan boleh dihapus.
3. Impor bisa diulang kapan saja (idempoten).

## 15. Rilis Master Mesin (Machine Master) + tautan IPC + pemetaan opsi Trial

Menambah master plant → line → mesin (`mc_*`) di `new_trial_validation_app`, kolom tautan `master_lines.machine_line_code`
di `ipc_app`, dan tabel pemetaan opsi "Machine Used" Trial ke master (`mc_option_maps`). Sumber data:
`docs/Cosmax Line Specification Database 2026.xlsx` (66 line, 97 mesin). Semua perubahan **additive** (tabel/kolom baru,
tanpa FK, tanpa mengubah tabel Trial atau `master_options`). **Setiap langkah yang menulis ke server atau DB bersama hanya
dijalankan atas perintah eksplisit pemilik; kerjakan di development dulu dengan urutan yang sama, baru production.**

### a. Persiapan (tanpa downtime)
1. Backup DB `trial_validation_system` (Trial) dan `ipc_system` (IPC) di host DB (`mysqldump`).
2. Pastikan PHP server punya ekstensi `zip` (`php -m | grep -i zip`); impor Excel butuh `ZipArchive`.
3. Salin workbook ke server (mis. `/tmp/cosmax-line-spec.xlsx`). Itu satu-satunya file yang dibutuhkan.
4. Siapkan CSV plant (opsional, bagian e) bila datanya sudah ada.

### b. Urutan di `new_trial_validation_app`
1. Deploy kode. Pipeline menjalankan `migrate --force`; migration baru hanya membuat tabel bila belum ada
   (`Schema::hasTable` guard): `2026_12_02_000001` (`mc_plants`, `mc_lines`, `mc_equipment`) dan
   `2026_12_03_000001` (`mc_option_maps`). Bila tidak lewat pipeline, jalankan hanya keduanya:
   `php artisan migrate --force --path=database/migrations/2026_12_02_000001_create_mc_machine_tables.php` lalu
   `--path=database/migrations/2026_12_03_000001_create_mc_option_maps_table.php`. Jangan `migrate:fresh`/`db:wipe`.
2. Dry-run impor: `php artisan machines:import-excel /tmp/cosmax-line-spec.xlsx --dry-run`. Harus melapor
   `Read 66 line(s), 100 equipment row(s)` tanpa peringatan (Excel final 9 Des 2026; duplikat SC-13 / SC-13-E01 sudah dibuang,
   bila muncul peringatan duplikat berarti file lama yang dipakai).
3. Impor sungguhan: `php artisan machines:import-excel /tmp/cosmax-line-spec.xlsx` (idempoten: kunci Line ID / Equipment ID;
   dijalankan ulang = memperbarui, tidak menggandakan). Hasil di DB kosong: `Lines: 66 created`, `Equipment: 100 created`.
   **Impor tidak pernah menghapus.** Baris lama yang tidak ada di Excel (di lokal: 16 line + 52 equipment, antara lain PK-01, MU-01..12,
   MC-MANUAL, MC-AUTO, LEG-01) harus di-soft-delete terpisah (`deleted_at`) dengan persetujuan pemilik. Beberapa di antaranya tertaut
   ke IPC (`ipc_category`); sebelum `lines:sync-machine-master` dijalankan di ipc_app, cek batch IPC lama yang memakai line itu.
4. Plant (bagian e).
5. Pemetaan opsi Trial: `php artisan machines:map-trial-options` (dry-run, tabel saran) → tinjau →
   `php artisan machines:map-trial-options --apply`. Menulis hanya `mc_option_maps` (status `auto` skor ≥ 0.95, sisanya
   `suggested`); baris yang sudah ditetapkan admin (`manual`/`not_applicable`) tidak pernah ditimpa. Lalu admin menyelesaikan
   sisanya di UI **Master Mesin → Pemetaan Opsi Trial** (`/admin/machines/options`).

### c. Urutan di `ipc_app` (setelah bagian b selesai, karena IPC membaca `mc_lines`)
1. `.env` server IPC: `MACHINE_MASTER_DB_DATABASE=trial_validation_system` (prod) / `trial_validation_system_dev` (dev) pada
   host yang sama dengan DB Trial (`MACHINE_MASTER_DB_HOST` bila beda host). `MACHINE_MASTER_DB_USERNAME/PASSWORD` kosong =
   memakai `DB_*`; idealnya akun **SELECT-only** ke database Trial. Lalu `php artisan config:clear`.
2. Deploy kode; pipeline menjalankan `migrate --force` → migration `2026_12_02_100000` menambah kolom nullable
   `master_lines.machine_line_code` (tanpa mengubah data).
3. `php artisan lines:map-machine-master` (dry-run). Data lokal: 33 dari 47 line cocok otomatis; yang manual: 2 line mascara
   dan 12 line Packing `MU 01–12`. Tinjau, lalu `php artisan lines:map-machine-master --apply` (tidak pernah menimpa tautan
   yang sudah ada). Sisanya diisi lewat picker "Line di Master Mesin" di form Master Line.
4. Bila master Trial tidak terjangkau, IPC tetap jalan (opsi picker kosong); tidak ada fitur IPC lain yang bergantung padanya.

### d. Verifikasi
- Trial: `/admin/machines` menampilkan 66 line; satu line menampilkan mesinnya; `/admin/machines/options` memuat semua opsi.
- IPC: Master Line → picker berisi line master; baris yang sudah dipetakan menampilkan kodenya.
- `SELECT COUNT(*) FROM mc_lines` = 66, `mc_equipment` = 97.

### e. Plant / gedung / lantai
Excel tidak punya kolom plant, jadi plant diisi terpisah. Buat template berisi semua line:
`php artisan machines:import-plants /tmp/plants.csv --template`, isi kolom `Plant Code`, `Plant Name`, `Building`, `Floor`
(dan `Area` bila ingin menimpa), lalu `php artisan machines:import-plants /tmp/plants.csv --dry-run` dan tanpa `--dry-run`.
Sel kosong tidak pernah menghapus nilai yang sudah ada; satu kesalahan = tidak ada yang tertulis. Bisa juga lewat UI
**Kelola Plant** dan form line.

### f. Rollback
Perubahan additive, jadi **jangan** restore backup penuh (menghapus data Trial/IPC yang masuk sesudahnya).
1. IPC: `UPDATE master_lines SET machine_line_code = NULL;` (opsional; kolom boleh dibiarkan, tidak dipakai bila kosong).
2. Trial: `TRUNCATE mc_option_maps; TRUNCATE mc_equipment; TRUNCATE mc_lines; TRUNCATE mc_plants;` lalu bila perlu
   `DELETE FROM activity_logs WHERE module='MACHINE';`. Tabel dibiarkan ada (aman, layar tampil kosong); `DROP TABLE` hanya bila
   benar-benar perlu, urutan: `mc_option_maps`, `mc_equipment`, `mc_lines`, `mc_plants`.
3. Impor dan pemetaan bisa diulang kapan saja (idempoten). Trial lama tidak pernah diubah oleh langkah mana pun.

## Catatan keamanan

`config/database.php` dan `config/sso.php` **sudah ter-commit di git** dengan
nilai default lokal (`127.0.0.1/root/no-password`, `localhost:9001`). Ini
bukan hal baru dari setup CI/CD ini — sudah begitu dari awal — tapi sekarang
kedua file ini juga akan ada di histori GitLab. Untuk jangka panjang,
idealnya kredensial ini dipindah keluar dari git (mis. jadi
`config/database.php.example` + file asli di-gitignore, dibaca dari env var).
Belum dikerjakan di pass ini karena scope-nya cuma setup pipeline — tanyakan
kalau mau sekalian dibenahi.

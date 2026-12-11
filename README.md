# Trustindo Management System

Panduan onboarding untuk backend Laravel dan frontend React dalam satu repository: <https://github.com/rackavrinho/trustindo-management-system.git>.

Enam departemen: Sales & Marketing, Purchasing, Operasional, HR & GA, Accounting, dan QMS. AI Manager/integrasi eksternal belum aktif.

## 1. Persyaratan

| Software      | Versi / catatan                                        |
| ------------- | ------------------------------------------------------ |
| Git           | Mendukung `git switch`                                 |
| PHP           | 8.3+ dengan ekstensi `pdo_pgsql`                       |
| Composer      | 2.x                                                    |
| Node.js + npm | Node 22+                                               |
| PostgreSQL    | Lokal, TCP `127.0.0.1:5432` (CI memakai PostgreSQL 18) |

Cek di PowerShell (Windows) atau Terminal (Linux):

Cek: `git --version`, `php -v`, `php -m`, `composer --version`, `node -v`, `npm -v`, dan `psql --version`. Pastikan `pdo_pgsql` tercantum pada `php -m` untuk PHP CLI yang digunakan.

## 2. Clone dan pilih branch

Clone baru menghasilkan folder `trustindo-management-system`:

```sh
git clone https://github.com/rackavrinho/trustindo-management-system.git
cd trustindo-management-system
git switch --track origin/raska
```

Repository private; akun GitHub harus memiliki akses. Baseline yang memuat implementasi terbaru pada checkout panduan ini adalah `raska`; jangan menganggap `main` sudah memuat perubahan tersebut.

Jika clone lama bernama `trustindo-ai`, gunakan folder itu dan ubah remote tanpa clone ulang:

```sh
cd trustindo-ai
git status
git remote set-url origin https://github.com/rackavrinho/trustindo-management-system.git
git fetch origin
git switch raska
git pull --ff-only origin raska
```

Jika branch lokal belum ada, jalankan `git switch --track origin/raska`. Periksa dan simpan perubahan lokal sebelum berpindah branch.

## 3. Dependency dan environment

Dari root repository:

```sh
composer install
npm ci
```

Buat `.env` hanya jika belum ada.

Buat `.env` hanya jika belum ada (Linux: `test -f .env || cp .env.example .env`; PowerShell: `if (-not (Test-Path .env)) { Copy-Item .env.example .env }`).

Untuk instalasi baru saja, jalankan `php artisan key:generate`. Jangan menimpa `.env` atau mengganti `APP_KEY` yang sudah ada.

### PostgreSQL lokal

Gunakan role dan database lokal milik sendiri, terhubung via TCP/password. Masuk sebagai administrator PostgreSQL (Windows: SQL Shell/PowerShell; Linux: `sudo -u postgres psql`):

Jalankan `psql -h 127.0.0.1 -U postgres -d postgres`. Di prompt `psql`, ganti password contoh dengan password lokal yang kuat:

```sql
CREATE ROLE trustindo_local LOGIN PASSWORD 'PASSWORD_LOKAL_KUAT';
CREATE DATABASE trustindo_local OWNER trustindo_local;
```

Jika sudah ada, jangan buat ulang. Keluar dengan `\q`. Atur `.env` berikut dan ganti password sesuai nilai saat membuat role:

```dotenv
APP_NAME="Trustindo Management System"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=trustindo_local
DB_USERNAME=trustindo_local
DB_PASSWORD="PASSWORD_LOKAL_KUAT"
DB_URL=
DB_SSLMODE=prefer

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local
MAIL_MAILER=log
EMAIL_VERIFICATION_ENABLED=false
PASSWORD_RECOVERY_MODE=admin_assisted
BUSINESS_DATA_LIFECYCLE_ENABLED=true
QUOTATION_DEPARTMENT_OWNERSHIP_ENABLED=true
```

Email hanya identitas/login; verifikasi email tidak digunakan. Registrasi publik nonaktif. Password recovery lokal dibantu Super Admin; tidak perlu SMTP atau layanan email. Initial password tetap wajib diganti saat login pertama. 2FA, session management, rate limiting, dan authorization tetap berlaku.

Ownership/soft-delete toggle ditujukan untuk database baru setelah migration dan tidak memberi permission. Jangan aktifkan ownership pada database lama sebelum migration terkait tersedia. `DB_URL` harus kosong agar aplikasi memakai PostgreSQL lokal. Setelah mengubah `.env`, jalankan `php artisan config:clear`.

## 4. Inisialisasi database dan Super Admin

Gunakan database lokal baru/kosong. Jalankan berurutan: `php artisan migrate`, `php artisan db:seed --class=WorkspaceSeeder`, `php artisan trustindo:bootstrap-superadmin`, lalu `php artisan storage:link`.

`WorkspaceSeeder` menjalankan `RbacSeeder` dan menginisialisasi enam Department. Role, permission, dan grant awal termasuk permission dashboard departemen disiapkan oleh `RbacSeeder`. Jabatan dibuat saat anggota tim membuat pengguna; seeder tidak membuat jabatan PIC/Staf bawaan. `DatabaseSeeder` tidak membuat akun demo atau fixture; akun awal dibuat hanya melalui `trustindo:bootstrap-superadmin`.

Bootstrap hanya berhasil setelah seeder dan sebelum akun pertama dibuat. Masukkan nama, email login, dan password unik minimal 12 karakter dengan huruf besar/kecil, angka, dan simbol; ikuti konfirmasi command. Tidak ada password default. Verifikasi email tidak diperlukan dan jangan mengubah `email_verified_at` secara manual. `storage:link` menyajikan file publik/logo dari storage lokal.

Route `/` membuka alur login. Login menggunakan email dan password.

## 5. Akun dan akses departemen

Super Admin pertama membuat akun melalui **Settings → Manajemen Pengguna**. Buat akun Admin/User dengan email login, password awal, Department, Position, dan Module Access yang sesuai. Pengguna mengganti password pada login pertama. User yang lupa password meminta reset kepada Super Admin melalui detail pengguna.

| Departemen        | Department                | Module Access yang relevan   |
| ----------------- | ------------------------- | ---------------------------- |
| Sales & Marketing | Sales (`SALES`)           | Dashboard, Sales & Marketing |
| Purchasing        | Purchasing (`PURCHASING`) | Dashboard, Purchasing        |
| Operasional       | Operasional (`OPS`)       | Dashboard, Operasional       |
| HR & GA           | HR & GA (`HRGA`)          | Dashboard, HR & GA           |
| Accounting        | Accounting (`ACC`)        | Dashboard, Accounting        |
| QMS               | QMS (`QMS`)               | Dashboard, QMS               |

Pilih posisi PIC/Staf yang sesuai. **Admin** wajib mendapat Module Access dan satu atau lebih Department Scope; scope membatasi department yang dapat dikelola. **User** wajib mendapat Department, Position, dan Module Access; Department Scope khusus Admin. Pilih hanya modul dan scope yang dibutuhkan.

Role tidak otomatis mendapat seluruh permission. Di **Settings → Manajemen Role**, berikan permission sesuai tugas dan uji role: mulai dari permission view/create yang diperlukan, lalu grant workflow khusus seperti review/approve hanya untuk akun penguji yang sesuai. Module Access tidak menggantikan permission; akses juga dibatasi Department, Department Scope, dan ownership record. Karena itu, buat kombinasi akun per role/departemen untuk menguji enam modul, bukan satu Admin/User unrestricted. Pastikan Admin dan User masing-masing memiliki akun uji untuk tiap departemen.

Permission Medical tidak diberikan otomatis dan dikecualikan dari pemberian massal. Jangan mencoba melewati pembatasan tersebut. Delete/Restore memerlukan toggle aktif, migration, dan permission khusus.

## 6. Jalankan aplikasi

Dari root, buka dua terminal: jalankan `php artisan serve --host=127.0.0.1 --port=8000` di terminal pertama dan `npm run dev` di terminal kedua.

Buka <http://127.0.0.1:8000>, login sebagai Super Admin, lalu buat dan uji akun Admin/User. Hentikan server dengan `Ctrl+C`. Build frontend produksi lokal dengan `npm run build`.

## 7. Kolaborasi Git

Buat branch sendiri dari baseline `raska`, atau gunakan branch GitHub yang sudah ada seperti `raska` dan `magor`:

Jalankan `git fetch origin`, lalu pilih `git switch --track origin/raska` atau `git switch --track origin/magor`. Untuk branch baru dari baseline: `git switch -c nama-branch` lalu `git push -u origin nama-branch`.

Commit pekerjaan terkait dan push ke branch sendiri (`git status`; `git add <file>`; `git commit -m "pesan"`; `git push origin nama-branch`). Jangan stage `.env` atau credential.

Ajukan Pull Request ke target integrasi yang disepakati tim (gunakan `raska` untuk perubahan berbasis baseline ini). Minta code review dan pastikan GitHub Actions lulus. Workflow berjalan pada PR dan push ke `main`.

Setelah pekerjaan lokal di-commit/disimpan, sinkronkan dengan `git fetch origin` lalu `git merge origin/raska`.

Saat conflict, perbaiki marker di file terdampak, lalu `git add` dan commit hasilnya. Jangan gunakan force push, `git reset --hard`, atau `git clean` sebagai solusi umum.

## 8. Pengujian

Test default memakai SQLite `:memory:` dari `phpunit.xml`, terisolasi dari development: jalankan `php artisan test`. Jangan arahkan test yang mereset tabel ke database development atau gunakan `migrate:fresh` pada database berisi data. Quality gates CI: `npm run check`, `npm run types:check`, dan `./vendor/bin/pest --configuration=phpunit.pgsql.xml`.

GitHub Actions menjalankan migration PostgreSQL, build frontend, pemeriksaan npm, dan Pest pada PostgreSQL CI.

## 9. Troubleshooting umum

| Masalah                              | Periksa                                                                                                                                             |
| ------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| PHP/Composer tidak cocok             | PHP CLI 8.3+, Composer 2; jalankan `php -v` dan `composer --version`.                                                                               |
| `could not find driver`              | Aktifkan `pdo_pgsql` untuk PHP CLI dan cek `php -m`.                                                                                                |
| PostgreSQL gagal autentikasi/koneksi | Pastikan service aktif, host `127.0.0.1`, port 5432, role/password benar, dan `DB_URL` kosong.                                                      |
| Database tidak ditemukan             | Cek `DB_DATABASE` dan pembuatan database/owner lokal.                                                                                               |
| `APP_KEY` kosong                     | Jalankan `php artisan key:generate` hanya untuk instalasi baru.                                                                                     |
| Migration/seeder gagal               | Jalankan `php artisan config:clear`, cek koneksi, lalu `php artisan migrate:status`; jangan reset database berisi data.                             |
| Super Admin belum ada                | Jalankan `WorkspaceSeeder`, lalu bootstrap sebelum membuat akun lain.                                                                               |
| Login sukses tetapi modul 403/hilang | Periksa role, Department/Position, Module Access, permission, dan Department Scope Admin.                                                           |
| Login/email/reset bermasalah         | Pastikan `EMAIL_VERIFICATION_ENABLED=false`, `PASSWORD_RECOVERY_MODE=admin_assisted`, lalu `php artisan config:clear`. Reset dilakukan Super Admin. |
| Logo tidak tampil                    | Jalankan `php artisan storage:link`.                                                                                                                |
| Vite gagal                           | Pastikan Node 22+, `npm ci` berhasil, dan `npm run dev` berjalan.                                                                                   |
| Git/CI gagal                         | Periksa `git status`, selesaikan conflict tanpa membuang perubahan; baca log job GitHub Actions.                                                    |

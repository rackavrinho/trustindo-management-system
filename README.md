# Trustindo Management System

Panduan onboarding untuk backend Laravel dan frontend React dalam satu repository: <https://github.com/rackavrinho/trustindo-management-system.git>.

Enam departemen: Sales & Marketing, Purchasing, Operasional, HR & GA, Accounting, dan QMS. AI Manager/integrasi eksternal belum aktif.

Dokumentasi teknis: [Arsitektur](docs/ARCHITECTURE.md), [Route dan API](docs/API.md), [Database](docs/DATABASE.md), [Matriks akses](docs/RBAC-ACCESS-CONTROL-MATRIX.md), dan [PRD](docs/PRD-TRUSTINDO-MANAGEMENT-SYSTEM.md).

## 1. Persyaratan

| Software      | Versi / catatan                                        |
| ------------- | ------------------------------------------------------ |
| Git           | Mendukung `git switch`                                 |
| PHP           | 8.4.1+ dengan ekstensi `pdo_pgsql` dan `gd`            |
| Composer      | 2.x                                                    |
| Node.js + npm | Node 22+                                               |
| PostgreSQL    | Lokal, TCP `127.0.0.1:5432` (CI memakai PostgreSQL 18) |

Cek di PowerShell (Windows) atau Terminal (Linux): `git --version`, `php -v`, `php -m`, `composer --version`, `node -v`, `npm -v`, dan `psql --version`. Pastikan `pdo_pgsql` dan `gd` tercantum pada `php -m` untuk PHP CLI yang digunakan. Walaupun `composer.json` mencantumkan PHP `^8.3`, beberapa versi paket terkunci di `composer.lock` memerlukan PHP 8.4.1 atau lebih baru.

## 2. Clone dan pilih branch

Clone baru menghasilkan folder `trustindo-management-system` dan berada pada branch default repository. Untuk melanjutkan pengembangan di branch integrasi `raska`:

```sh
git clone https://github.com/rackavrinho/trustindo-management-system.git
cd trustindo-management-system
git switch --track origin/raska
```

Repository private; akun GitHub harus memiliki akses. `main` memuat perubahan yang sudah digabungkan, sedangkan pekerjaan yang belum digabung dapat berada di `raska`.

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

Buat `.env` hanya jika belum ada (Linux: `test -f .env || cp .env.example .env`; PowerShell: `if (-not (Test-Path .env)) { Copy-Item .env.example .env }`). Jangan menimpa `.env` yang sudah berisi konfigurasi lokal.

Untuk instalasi baru saja, jalankan `php artisan key:generate`. Jangan menimpa `.env` atau mengganti `APP_KEY` yang sudah ada.

### PostgreSQL lokal

Gunakan role dan database PostgreSQL lokal milik sendiri, terhubung via TCP/password. Masuk sebagai administrator PostgreSQL (Windows: SQL Shell/PowerShell; Linux: `sudo -u postgres psql`):

Jalankan `psql -h 127.0.0.1 -U postgres -d postgres`. Di prompt `psql`, ganti password contoh dengan password lokal yang kuat:

```sql
CREATE ROLE trustindo_local LOGIN PASSWORD 'PASSWORD_LOKAL_KUAT';
CREATE DATABASE trustindo_local OWNER trustindo_local;
```

Jika sudah ada, jangan buat ulang. Keluar dengan `\q`. Atur `.env` memakai nama database dan role lokal tersebut; isi `DB_PASSWORD` hanya di `.env` lokal dan jangan menambahkan file itu ke Git:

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
DB_PASSWORD=ISI_PASSWORD_ROLE_LOKAL
DB_URL=
DB_SSLMODE=prefer

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local
MAIL_MAILER=log
EMAIL_VERIFICATION_ENABLED=false
BUSINESS_DATA_LIFECYCLE_ENABLED=false
QUOTATION_DEPARTMENT_OWNERSHIP_ENABLED=false
```

Email hanya identitas/login; verifikasi email tidak digunakan. Registrasi publik nonaktif. Password recovery lokal dibantu Super Admin; tidak perlu SMTP atau layanan email. Initial password tetap wajib diganti saat login pertama. 2FA, session management, rate limiting, dan authorization tetap berlaku.

`DB_URL` harus kosong agar aplikasi memakai PostgreSQL lokal. Jalankan `php artisan config:clear` setelah mengubah `.env`. Delete dan Restore tidak tersedia melalui aplikasi; jangan mengaktifkan lifecycle toggle untuk mencoba memunculkan tindakan tersebut. Kepemilikan Department pada Quotation juga tetap nonaktif pada konfigurasi contoh.

## 4. Inisialisasi database dan Super Admin

Gunakan database lokal baru/kosong. Jalankan berurutan: `php artisan migrate`, `php artisan db:seed --class=WorkspaceSeeder`, `php artisan trustindo:bootstrap-superadmin`, lalu `php artisan storage:link`.

`WorkspaceSeeder` menjalankan `RbacSeeder` dan menginisialisasi enam Department. Role, permission, dan grant awal termasuk permission dashboard departemen disiapkan oleh `RbacSeeder`. Jabatan dibuat saat anggota tim membuat pengguna; seeder tidak membuat jabatan PIC/Staf bawaan. `DatabaseSeeder` tidak membuat akun demo atau fixture; akun awal dibuat hanya melalui `trustindo:bootstrap-superadmin`.

Bootstrap hanya berhasil setelah seeder dan sebelum akun pertama dibuat. Masukkan nama, email login, dan password unik minimal 12 karakter dengan huruf besar/kecil, angka, dan simbol; lalu konfirmasi pembuatan akun. Command menanyakan apakah kepemilikan email sudah diverifikasi secara terpisah. Jika jawabannya tidak, `email_verified_at` tetap kosong. Dengan `EMAIL_VERIFICATION_ENABLED=false`, verifikasi email tidak diwajibkan untuk login; peringatan command tentang status verifikasi tidak mengubah konfigurasi itu. Tidak ada password default. Jangan mengubah `email_verified_at` secara manual. `storage:link` menyajikan file publik/logo dari storage lokal.

Route `/` membuka alur login. Login menggunakan email dan password.

## 5. Akun dan akses departemen

Super Admin pertama membuat akun melalui **Pengaturan → Manajemen Pengguna**. Buat akun Admin/User dengan email login, password awal, Department, Position, dan Module Access yang sesuai. Pengguna mengganti password pada login pertama. User yang lupa password meminta reset kepada Super Admin melalui detail pengguna.

| Departemen        | Department                | Module Access yang relevan   |
| ----------------- | ------------------------- | ---------------------------- |
| Sales & Marketing | Sales (`SALES`)           | Dashboard, Sales & Marketing |
| Purchasing        | Purchasing (`PURCHASING`) | Dashboard, Purchasing        |
| Operasional       | Operasional (`OPS`)       | Dashboard, Operasional       |
| HR & GA           | HR & GA (`HRGA`)          | Dashboard, HR & GA           |
| Accounting        | Accounting (`ACC`)        | Dashboard, Accounting        |
| QMS               | QMS (`QMS`)               | Dashboard, QMS               |

Pilih posisi PIC/Staf yang sesuai. **Admin** wajib mendapat Module Access dan satu atau lebih Department Scope; scope membatasi department yang dapat dikelola. **User** wajib mendapat Department, Position, dan Module Access; Department Scope khusus Admin. Pilih hanya modul dan scope yang dibutuhkan.

Role bisnis `super_admin`, `admin`, dan `user` beserta grant awalnya ditetapkan di `config/rbac.php`; katalog permission berada di `config/permissions.php`. Halaman Manajemen Role tidak tersedia dan grant role tidak dapat diubah melalui UI. `RbacSeeder` menerapkan default grants saat role dibuat baru, lalu hanya menambahkan grant yang tercantum di `existing_role_additive_permissions` ke role lama; seeder tidak menghapus atau menyelaraskan semua grant. Metadata permission diperbarui dari katalog konfigurasi. Module Access tidak menggantikan permission; akses juga dibatasi Department, Department Scope, Position, policy, dan ownership record. Atur Role, Position, Department Scope, serta Module Access akun melalui Manajemen Pengguna dan uji setiap role pada departemen yang relevan.

Admin mendapat grant bawaan `medical_records.view` dan `medical_records.create`; akses tetap memerlukan izin `hr_ga.access`, Module Access HR & GA, Department Scope yang sesuai, dan pemeriksaan record. Super Admin harus diberi permission Medical secara eksplisit. User tidak dapat diberi permission Medical melalui konfigurasi role. Delete dan Restore tidak tersedia pada antarmuka atau endpoint aplikasi, walaupun kolom soft-delete dan slug permission lama masih ada.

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

Seluruh migration pengujian memakai fitur PostgreSQL seperti trigger PL/pgSQL; jalankan suite menggunakan PostgreSQL khusus test, bukan database development. `phpunit.pgsql.xml` secara default menunjuk socket lokal `/var/run/postgresql`, port `5432`, database `trustindo_ai_test`, dan role `trustindo_app` tanpa password. Jalankan:

```sh
./vendor/bin/pest --configuration=phpunit.pgsql.xml
```

Pastikan database target benar sebelum test pertama. Pest dapat menginisialisasi ulang tabel test melalui `RefreshDatabase`; jangan mengganti target ke database development atau production. Jika konfigurasi PostgreSQL lokal berbeda, atur variabel `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` di terminal. `DB_URL` dipaksa kosong oleh file PHPUnit. GitHub Actions memakai PostgreSQL 18, koneksi TCP, dan database khusus `trustindo_ci` melalui environment workflow.

Quality gates: `./vendor/bin/pint --test`, `./vendor/bin/phpstan analyse`, `npm run types:check`, `npm run check`, `npm run build`, `git diff --check`, serta Pest dengan konfigurasi PostgreSQL. `phpunit.xml` default memakai SQLite in-memory dan tidak cocok untuk migration PostgreSQL-only.

## 9. Troubleshooting umum

| Masalah                              | Periksa                                                                                                                                         |
| ------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| PHP/Composer tidak cocok             | PHP CLI 8.4.1+, Composer 2; jalankan `php -v` dan `composer --version`.                                                                         |
| `could not find driver`              | Aktifkan `pdo_pgsql` untuk PHP CLI dan cek `php -m`.                                                                                            |
| PostgreSQL gagal autentikasi/koneksi | Pastikan service aktif, host `127.0.0.1`, port 5432, role/password benar, dan `DB_URL` kosong.                                                  |
| Database tidak ditemukan             | Cek `DB_DATABASE` dan pembuatan database/owner lokal.                                                                                           |
| `APP_KEY` kosong                     | Jalankan `php artisan key:generate` hanya untuk instalasi baru.                                                                                 |
| Migration/seeder gagal               | Jalankan `php artisan config:clear`, cek koneksi, lalu `php artisan migrate:status`; jangan reset database berisi data.                         |
| Super Admin belum ada                | Jalankan `WorkspaceSeeder`, lalu bootstrap sebelum membuat akun lain.                                                                           |
| Login sukses tetapi modul 403/hilang | Periksa role, Department/Position, Module Access, permission, dan Department Scope Admin.                                                       |
| Login/email/reset bermasalah         | Hapus konfigurasi lama `PASSWORD_RECOVERY_MODE` bila masih ada, lalu jalankan `php artisan config:clear`. Reset password dilakukan Super Admin. |
| Logo tidak tampil                    | Jalankan `php artisan storage:link`.                                                                                                            |
| Vite gagal                           | Pastikan Node 22+, `npm ci` berhasil, dan `npm run dev` berjalan.                                                                               |
| Test PostgreSQL gagal tersambung     | Periksa socket/host, role, dan `trustindo_ai_test` pada `phpunit.pgsql.xml`; jangan menjalankan suite pada database development.                |
| Git/CI gagal                         | Periksa `git status`, selesaikan conflict tanpa membuang perubahan; baca log job GitHub Actions.                                                |

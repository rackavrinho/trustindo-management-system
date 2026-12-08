# TRUSTINDO AI — Cara Menjalankan Project

Migrasi tampilan dan fitur MVP dari Next.js ke backend Laravel tersedia. Lihat [panduan migrasi MVP](docs/MIGRATION-MVP.md) untuk migration, seeder, hak akses, pengujian, dan batas fitur.

Panduan ini untuk anggota tim yang baru mengambil project dari GitHub. Project memakai **Laravel 13, React + Inertia, dan PostgreSQL**. Backend dan frontend berada di **satu folder project**.

## 1. Siapkan aplikasi yang dibutuhkan

Instal **Git, PHP (minimal 8.3), Composer, Node.js + npm, dan PostgreSQL**. PHP harus memiliki ekstensi `pdo_pgsql`.

Cek instalasi melalui Terminal (Linux) atau PowerShell (Windows):

```bash
git --version
php -v
composer --version
node -v
npm -v
php -m
```

Pastikan `pdo_pgsql` muncul pada hasil `php -m`.

## 2. Ambil project dari GitHub

Buka Terminal atau PowerShell di folder tempat project akan disimpan:

```bash
git clone https://github.com/rackavrinho/trustindo-management-system.git
cd trustindo-ai
```

Repository bersifat **private**. Pastikan akun GitHub kamu sudah diundang dan telah menerima undangannya. Jika folder project sudah ada, **tidak perlu clone ulang**.

## 3. Instal dan atur `.env`

Di dalam folder `trustindo-ai`, jalankan:

```bash
composer install
npm ci
```

Salin konfigurasi contoh menjadi `.env`:

**Linux (Ubuntu):**

```bash
cp .env.example .env
```

**Windows (PowerShell):**

```powershell
Copy-Item .env.example .env
```

Lalu jalankan:

```bash
php artisan key:generate
```

Buka `.env`, lalu sesuaikan bagian `DB_` dengan PostgreSQL di komputer masing-masing.

**Linux — hanya untuk komputer backend yang sudah memakai peer authentication:**

```dotenv
DB_CONNECTION=pgsql
DB_HOST=/var/run/postgresql
DB_PORT=5432
DB_DATABASE=trustindo_ai
DB_USERNAME=trustindo_app
DB_PASSWORD=
```

**Windows — atau komputer lain yang menggunakan password PostgreSQL:**

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=trustindo_ai
DB_USERNAME=trustindo_app
DB_PASSWORD=password_lokal
```

`password_lokal` **hanya contoh**. Ganti dengan password user database di komputermu. Jangan menyalin `.env` milik anggota tim lain.

> **Belum punya database?** Di Windows, buka **SQL Shell (psql)** saat PostgreSQL sudah terpasang. Login sebagai user `postgres` (masukkan password saat instalasi). Jika menggunakan PowerShell dan `psql` tersedia, jalankan `psql -h 127.0.0.1 -U postgres -d postgres`. Setelah masuk, jalankan perintah berikut satu per satu:
>
> ```sql
> CREATE ROLE trustindo_app LOGIN;
> \password trustindo_app
> CREATE DATABASE trustindo_ai OWNER trustindo_app;
> ```
>
> Saat `\password` dijalankan, masukkan password baru untuk `trustindo_app`. Jika database atau user sudah ada, jangan buat ulang. Linux yang belum dikonfigurasi untuk peer dapat menggunakan metode `127.0.0.1` + password seperti Windows.

## 4. Buat tabel dan jalankan aplikasi

```bash
php artisan config:clear
php artisan migrate
```

Buka **dua terminal** di folder `trustindo-ai`:

**Terminal 1 — Laravel**

```bash
php artisan serve
```

**Terminal 2 — React/Vite**

```bash
npm run dev
```

Buka **http://127.0.0.1:8000** di browser. Untuk menghentikan server, tekan `Ctrl+C` pada masing-masing terminal.

---

## 5. Cara kerja Git untuk anggota tim

**Istilah singkat:** `main` = kode utama; `nama-branch-kamu` = branch milik masing-masing developer; **commit** = menyimpan perubahan ke riwayat Git; **push** = mengirim commit ke GitHub; **pull** = mengambil pembaruan; **Pull Request (PR)** = permintaan menggabungkan branch kerja ke `main`.

### A. Membuat branch sendiri (sekali saja)

Jika kamu belum punya branch, buat dari `main`:

```bash
git switch main
git pull --ff-only origin main
git switch -c nama-branch-kamu
git push -u origin nama-branch-kamu
```

Ganti `nama-branch-kamu` pada setiap perintah dengan nama branch milikmu. Misalnya jika nama branch yang kamu buat adalah `backend-fitur-login`, gunakan nama itu secara konsisten. **Jangan jalankan pembuatan branch lagi jika branch sudah ada.**

Jika branch milikmu sudah ada di GitHub tetapi belum ada di laptop:

```bash
git fetch origin
git switch --track origin/nama-branch-kamu
```

Jika sudah ada di laptop, cukup:

```bash
git switch nama-branch-kamu
```

### B. Ubah kode → commit → push

Contoh setelah mengubah file backend `User.php`:

```bash
git status
git add app/Models/User.php
git commit -m "feat: update user model"
git push origin nama-branch-kamu
```

Untuk README yang sudah diperbarui:

```bash
git add README.md
git commit -m "docs: update project instructions"
git push origin nama-branch-kamu
```

**Commit per pekerjaan yang selesai**, bukan harus per folder. Jika satu fitur membutuhkan model, migration, dan test, file-file tersebut sebaiknya di-commit bersama. Periksa `git status` sebelum commit dan **jangan memasukkan `.env`, password, atau API key**.

### C. Ambil perubahan terbaru

Untuk mengambil perubahan terbaru dari branch milikmu di GitHub:

```bash
git switch nama-branch-kamu
git pull --ff-only origin nama-branch-kamu
```

Jika `main` sudah berubah dan kamu ingin membawa perubahannya ke branch milikmu, simpan atau commit pekerjaan lokal terlebih dahulu, lalu:

```bash
git switch nama-branch-kamu
git fetch origin
git merge origin/main
```

Setelah memastikan project masih berjalan, kirim hasil merge bila ada commit baru:

```bash
git push origin nama-branch-kamu
```

### D. Gabungkan pekerjaan ke `main` lewat Pull Request

1. Push branch kerja milikmu ke GitHub.
2. Buka repository → **Pull requests** → **New pull request**.
3. Pilih **base: `main`** dan **compare: branch milikmu**.
4. Beri judul dan jelaskan file/fitur yang berubah.
5. Minta rekan memeriksa. Jika sudah benar dan tes berhasil, klik **Merge pull request**.
6. Setelah PR di-merge, perbarui `main` di laptop:

```bash
git switch main
git pull --ff-only origin main
```

**Jangan langsung push pekerjaan harian ke `main`.** Kerjakan di branch masing-masing, lalu ajukan PR.

### E. Jika muncul merge conflict

Conflict terjadi ketika dua branch mengubah bagian kode yang sama. Git akan menandai bagian tersebut, misalnya:

```text
kode dari main
```

Buka file yang disebut Git, tentukan kode akhir yang benar, lalu **hapus semua tanda conflict**. Jangan asal memilih salah satu sisi. Setelah itu:

```bash
git status
git add path/ke/file-yang-diperbaiki
git commit -m "merge: resolve conflict with main"
git push origin nama-branch-kamu
```

Ganti `path/ke/file-yang-diperbaiki` dengan nama file sebenarnya. Jika merge berhasil otomatis, commit tambahan biasanya tidak diperlukan. Untuk membatalkan merge yang masih berlangsung:

```bash
git merge --abort
```

## Jika terjadi error saat setup

| Error                            | Yang perlu diperiksa                                         |
| -------------------------------- | ------------------------------------------------------------ |
| `could not find driver`          | Ekstensi PHP `pdo_pgsql` belum aktif.                        |
| `Peer authentication failed`     | Konfigurasi user Linux dan mapping PostgreSQL belum cocok.   |
| `password authentication failed` | Username/password PostgreSQL di `.env` tidak cocok.          |
| `Connection refused`             | PostgreSQL belum berjalan atau host/port salah.              |
| Halaman tampil tanpa aset React  | Pastikan `npm ci` berhasil dan `npm run dev` masih berjalan. |

**Catatan:** Database dan file `.env` disimpan di komputer masing-masing, bukan di GitHub. Perubahan struktur database dibagikan lewat Laravel migration.

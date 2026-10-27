# Migrasi MVP TRUSTINDO AI ke Laravel

27 Oktober 2026. Basis: commit GitHub `8949f44` (Laravel 13, React 19, Inertia 3, PostgreSQL). Tampilan/logo dan cakupan MVP diadaptasi dari proyek Next.js lokal. Tidak ada dependensi Next.js, Prisma, Better Auth, maupun API key OpenAI yang dibawa ke frontend Laravel.

## Fitur yang dipindahkan

| Fitur             | Halaman                    | Implementasi                                                                   |
| ----------------- | -------------------------- | ------------------------------------------------------------------------------ |
| Layout/branding   | Seluruh workspace dan auth | Sidebar responsif, logo resmi, warna biru/hijau, light/dark                    |
| Dashboard         | `/dashboard`               | Agregasi sesuai izin, hari Jakarta, grafik, pencarian/filter/pagination server |
| Profil perusahaan | `/perusahaan/profil`       | Validasi server, optimistic version, audit dalam transaksi                     |
| Template dokumen  | `/dokumen/template`        | Lima jenis draft, riwayat versi, preview teks, proteksi konflik                |
| AI Manager        | `/ai`                      | Daftar departemen sesuai akses; status belum dikonfigurasi                     |
| Pengguna          | `/settings/users`          | UI untuk controller tim: buat, edit, aktif/nonaktif, pencarian/pagination      |
| Audit             | `/settings/audit-logs`     | Daftar/detail/filter, memakai proteksi audit backend tim                       |
| Pengaturan        | `/settings/system`         | UI key konfigurasi yang diizinkan backend                                      |

Autentikasi tetap memakai Fortify. Registrasi publik tetap nonaktif. Akun karyawan dibuat Super Admin lalu mengatur password melalui tautan email. MFA, verifikasi email, pencabutan sesi, dan kebijakan perlindungan akun Super Admin mengikuti backend tim. Akun/password/session Next.js tidak diimpor.

## Akses dan data

- Super Admin melihat seluruh pekerjaan. Pengguna dengan permission `dashboard.view_department` melihat pekerjaan dalam departemen jabatannya. Pengguna lainnya hanya pekerjaan yang ditugaskan kepadanya di departemen sendiri. Tanpa departemen: kosong.
- `WorkspaceSeeder` menyediakan role `pic` dengan permission tersebut, role `user`, enam departemen, dan contoh jabatan PIC/Staf. Seeder bersifat tambahan dan tidak menghapus role/permission/data lama. Jalankan setelah tim meninjau kecocokan kode departemen/jabatan; seeder tidak otomatis menempelkan role ke akun lama.
- Mengubah profil/template memerlukan akun aktif, role `super_admin`, dan permission `settings.update`.
- Migration hanya menambah `company_profiles`, `document_templates`, `document_template_versions`, dan `work_items`, beserta lima jenis template kosong. Tidak mengubah tabel autentikasi lama atau membuat akun default.
- Pekerjaan demo tidak dibuat oleh migration. Perintah lokal opsional: `php artisan trustindo:demo-work email-akun-lokal`. Akun harus aktif dan memiliki jabatan; pekerjaan diberi `is_demo=true`, tidak ditimpa saat perintah diulang.
- Logo resmi merupakan aset statis. Kolom URL logo hanya referensi; upload/preview URL eksternal belum tersedia.

## Cara menerapkan pada checkout tim

Simpan pekerjaan lokal terlebih dahulu. Gunakan branch fitur dan PR untuk penggabungan; `.env` tetap milik komputer masing-masing.

```sh
composer install
npm ci
php artisan migrate
php artisan db:seed --class=WorkspaceSeeder
npm run build
php artisan serve
```

Untuk instalasi baru, ikuti README untuk `.env`, APP_KEY dan database terlebih dahulu. Setelah seeder, bootstrap akun awal dengan `php artisan app:bootstrap-super-admin` (nama command yang terdaftar pada backend saat migrasi). Command hanya menerima database yang belum memiliki akun. Jangan jalankan `DatabaseSeeder` bawaan untuk membuat admin; itu menghasilkan Test User.

SMTP harus dikonfigurasi untuk mengirim email sungguhan. `MAIL_MAILER=log` hanya merekam email lokal; jangan menyebutnya pengiriman email produksi. Build memerlukan `php` tersedia untuk generator Wayfinder. Bila menjalankan typecheck sebelum build, jalankan `php artisan wayfinder:generate --with-form`.

## Validasi migrasi

Hasil 27 Oktober 2026: 173 tes Pest lulus, 2 dilewati oleh konfigurasi fitur backend, 865 assertion. Tujuh tes migrasi termasuk dalam suite tersebut. Pint, PHPStan, lint frontend, TypeScript, dan build lulus. Pemeriksaan browser tiga role lulus; smoke test pada checkout aktif juga lulus untuk login, dashboard, enam route terkait, lebar mobile, dan JavaScript.

- Frontend: lint/format, TypeScript, production build.
- Backend: Pint, PHPStan level 7, suite Pest pada database PostgreSQL pengujian terpisah.
- Tambahan `WorkspaceTest`: cakupan admin/PIC/staf, upaya memalsukan departemen, batas tanggal Jakarta, filter, validasi profil, konflik versi, otorisasi, rollback ketika audit gagal, dan keberadaan komponen Inertia administrasi.
- Pemeriksaan browser Edge: login tiga role, simpan profil/template, admin pages, penolakan akses admin bagi PIC/staf, logo, dark mode, navigasi mobile 390px, tanpa overflow atau JavaScript page error.
- Pengujian pada database test tidak boleh diarahkan ke database kerja. File `phpunit.pgsql.xml` bawaan berisi host Linux; sesuaikan dengan database test terpisah pada mesin Anda. Konfigurasi lokal yang berisi password jangan dimasukkan ke Git.

## Batas tahap ini

AI/chat/koordinasi agent, transaksi enam departemen, PDF, dan UAT perusahaan belum tersedia. Profil/pekerjaan lama dari PostgreSQL Prisma tidak ditransfer; yang dipindahkan adalah kode/tampilan dan perilaku MVP, dengan skema Laravel terpisah.

Audit dependency pada lockfile bawaan menemukan 7 advisory npm (3 critical, 4 moderate) pada rantai tooling `vite-plus`, `oxfmt`, `tinypool`, dan Vitest. Upgrade yang ditawarkan npm mengubah versi mayor `vite-plus`; tidak dilakukan diam-diam sebagai bagian migrasi UI. Tinjau pembaruan tooling sebelum deployment. Peringatan ini bukan hasil audit keamanan aplikasi menyeluruh.

Status Jira yang pernah disinkronkan sebelumnya menggambarkan MVP Next.js lokal; dokumen ini menjadi catatan cakupan migrasi Laravel, bukan bukti UAT atau deployment.

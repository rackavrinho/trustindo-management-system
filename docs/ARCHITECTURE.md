# Arsitektur TRUSTINDO

Dokumen ini menjelaskan susunan kode supaya anggota tim baru tahu harus mulai membaca dari mana. Endpoint ada di [API.md](API.md), tabel di [DATABASE.md](DATABASE.md), dan cara menjalankan aplikasi di [README](../README.md).

## 1. Gambaran umum

Satu aplikasi Laravel yang memuat backend dan frontend sekaligus (monolit). Browser membuka halaman React, dan Inertia menghubungkannya dengan controller Laravel tanpa REST API terpisah.

```mermaid
flowchart LR
    B[Browser<br/>React 19 + Inertia 3] -->|session + CSRF| M[Middleware<br/>login, password awal, session]
    M --> C[Controller]
    C --> R[Form Request<br/>validasi]
    C --> P[Policy + Authorization Service<br/>izin]
    C --> S[Service<br/>aturan bisnis]
    S --> D[(PostgreSQL)]
    S --> A[Audit log]
    C -->|Inertia render atau redirect| B
```

| Bagian     | Teknologi                                                                 |
| ---------- | ------------------------------------------------------------------------- |
| Backend    | PHP 8.4.1+, Laravel 13, Fortify untuk login dan 2FA                       |
| Frontend   | React 19, TypeScript, Inertia 3, Tailwind CSS 4, Vite (lewat `vite-plus`) |
| Penghubung | Wayfinder, membuat helper route TypeScript dari route Laravel             |
| Database   | PostgreSQL. SQLite dan MySQL tidak didukung                               |
| Test       | Pest, PHPStan, Pint                                                       |
| Demo       | Docker (FrankenPHP) di Vercel, lihat [VERCEL-DEMO.md](VERCEL-DEMO.md)     |

Alur aplikasi saat ini tidak memerlukan queue worker. Integrasi luar (AI, Accurate, WhatsApp, GPS) belum aktif; route `/ai` sengaja mengembalikan 404.

## 2. Isi folder

| Folder                     | Isi                                                                           |
| -------------------------- | ----------------------------------------------------------------------------- |
| `app/Http/Controllers`     | Menerima request, memanggil service, mengembalikan halaman atau redirect      |
| `app/Http/Requests`        | Validasi input, satu folder per modul                                         |
| `app/Http/Middleware`      | Password awal, versi session, header keamanan, pencatatan akses ditolak       |
| `app/Services`             | Aturan bisnis (`*Service`) dan aturan akses data (`*Authorization`)           |
| `app/Policies`             | Pintu izin Laravel, meneruskan ke `*Authorization`                            |
| `app/Models`               | Model Eloquent                                                                |
| `app/Console/Commands`     | `trustindo:bootstrap-superadmin`, `trustindo:demo-work`, `rbac:kan102-grants` |
| `config/permissions.php`   | Katalog permission                                                            |
| `config/rbac.php`          | Tiga role bisnis dan permission bawaannya                                     |
| `config/module_access.php` | Pemetaan permission ke modul                                                  |
| `database/migrations`      | Skema tabel, constraint, dan trigger                                          |
| `database/seeders`         | `WorkspaceSeeder` (departemen) dan `RbacSeeder` (role dan permission)         |
| `resources/js/pages`       | Halaman React, satu folder per modul                                          |
| `resources/js/components`  | Komponen bersama. `components/ui` adalah komponen dasar                       |
| `resources/js/layouts`     | Kerangka halaman aplikasi, login, dan settings                                |
| `routes/web.php`           | Seluruh route modul                                                           |
| `routes/settings.php`      | Profil pribadi, password, dan pengaturan sistem                               |
| `tests/Feature`            | Test alur per modul                                                           |

`resources/js/actions`, `resources/js/routes`, dan `resources/js/wayfinder` dibuat otomatis oleh `npm run dev` atau `npm run build`. Jangan diedit dan jangan di-commit.

## 3. Alur satu request

Contoh menyimpan Customer baru:

1. Halaman `resources/js/pages/sales/customers` mengirim form ke `POST /sales/customers`.
2. Middleware memastikan pengguna sudah login, session masih berlaku, dan password awal sudah diganti.
3. `StoreCustomerRequest` memeriksa izin membuat Customer, lalu memvalidasi input.
4. `CustomerController::store` memanggil `CustomerService::create`.
5. `CustomerService` memeriksa izin sekali lagi, lalu menyimpan Customer dan audit log dalam satu transaksi. Kalau salah satunya gagal, keduanya batal.
6. Controller mengalihkan ke halaman detail dengan pesan berhasil.

Modul lain mengikuti pola yang sama. Untuk melacak sebuah fitur, mulai dari `routes/web.php`, lalu controller, lalu service dengan nama yang sama.

## 4. Login dan session

- Akun dibuat Super Admin. Registrasi publik tidak aktif.
- Akun pertama dibuat dengan `php artisan trustindo:bootstrap-superadmin`, hanya bisa saat belum ada akun.
- Akun yang dibuat atau di-reset Super Admin wajib mengganti password saat login pertama (`must_change_password_at`).
- Lupa password ditangani Super Admin dari detail pengguna. Reset lewat email ditutup.
- `EMAIL_VERIFICATION_ENABLED=false` mematikan verifikasi email.
- Setiap akun punya `session_version`. Angka ini naik saat akses pengguna berubah, sehingga session lama langsung tidak berlaku.
- Login dibatasi 5 kali per menit untuk kombinasi email dan alamat IP yang sama.

## 5. Izin akses

Akses diperiksa di backend secara berlapis. Semua lapisan harus terpenuhi.

| Lapisan       | Pertanyaan                                 | Sumber                                      |
| ------------- | ------------------------------------------ | ------------------------------------------- |
| Akun aktif    | Apakah akun masih aktif?                   | `users.is_active`                           |
| Role          | Apakah role punya permission ini?          | `roles`, `permission_role`                  |
| Module Access | Apakah modul dibuka untuk akun ini?        | `user_module_access`                        |
| Department    | Apakah departemennya sesuai?               | Posisi (User) atau Department Scope (Admin) |
| Record        | Apakah data ini boleh dilihat atau diubah? | `app/Services/*Authorization.php`           |

- **Super Admin** mengikuti permission role. Module Access tidak wajib untuknya. Beberapa aksi tetap butuh posisi di departemen terkait.
- **Admin** dibatasi Module Access dan Department Scope yang dipilih saat akun dibuat.
- **User** dibatasi Module Access dan departemen dari posisinya. Di banyak modul, User hanya melihat data buatannya sendiri.
- **Medical** memiliki grant bawaan `medical_records.view` dan `medical_records.create` untuk Admin. Admin tetap memerlukan akses HR & GA dan Department Scope yang sesuai. Super Admin hanya mendapat akses Medical jika permission diberikan secara eksplisit; User tidak dapat menerima grant Medical.

`RbacSeeder` menerapkan default grants saat role pertama kali dibuat. Pada role lama, seeder hanya menambahkan pasangan role-permission yang tertulis pada `rbac.existing_role_additive_permissions`; grant lain tidak dihapus atau diselaraskan. Metadata katalog permission diperbarui dari konfigurasi.

Rincian per fitur ada di [RBAC-ACCESS-CONTROL-MATRIX.md](RBAC-ACCESS-CONTROL-MATRIX.md).

## 6. Alur dokumen antar departemen

```mermaid
flowchart LR
    K[Kalkulasi Trucking / Trading] --> Q[Quotation]
    Q --> PO[PO Customer]
    PO --> SJ[Surat Jalan / Service Completion]
    Q --> J[Schedule Operasional]
    J --> SJ
    SJ --> RO[Rekonsiliasi Operasional]
    PO --> INV[Invoice Customer]
    RO --> INV
    PR[Purchase Request] --> PAY[Payment Request]
    VQ[Quotation Vendor] --> VPO[PO Vendor]
    VPO --> GR[Penerimaan Barang]
    VPO --> VI[Invoice Vendor]
    GR --> VI
    VI --> PAY
    PO -.referensi.-> PR
    PO -.referensi.-> VPO
```

Dokumen menyimpan salinan data sumber (snapshot) saat dibuat, jadi isinya tidak berubah walaupun data Customer atau Supplier diubah kemudian.

## 7. Hal yang sering bikin bingung

- **Zona waktu.** Database menyimpan waktu dalam UTC. Tanggal bawaan form dan sebagian tampilan memakai `Asia/Jakarta`.
- **Fitur hapus dan pulihkan data.** Kolom dan slug permission lama masih ada, tetapi tombol dan endpoint Delete/Restore tidak tersedia. Jangan mengaktifkan lifecycle toggle untuk memunculkannya.
- **Ownership Quotation.** `QUOTATION_DEPARTMENT_OWNERSHIP_ENABLED` nonaktif pada konfigurasi contoh. Jangan mengubah nilainya untuk mengejar alur yang tidak tersedia pada instalasi saat ini.
- **Markup.** Trading 25 persen dan Trucking 50 persen adalah asumsi sementara di `config/trading.php` dan `config/trucking.php`. Bisa diganti lewat `TRADING_MARKUP_PERCENT` dan `TRUCKING_MARKUP_PERCENT`.
- **File `docs/phase-*.md`.** Itu catatan keputusan per tahap, bukan panduan terbaru. Kalau isinya berbeda dengan kode, ikuti kode.

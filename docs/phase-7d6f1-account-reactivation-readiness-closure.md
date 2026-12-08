# TRUSTINDO AI — Phase 7D.6F.1 Account Reactivation & Readiness Closure

**Tanggal verifikasi:** 7 Desember 2026
**Checkpoint acuan:** `fea427883dd9a1dcac9191e7b8e3e3359a8acae3`
**Branch:** `raska`
**Status Phase 7D.7A:** **NOT READY**

## Ringkasan

Ketidaksesuaian reaktivasi akun telah diperbaiki tanpa membangun ulang User Management, Authentication, atau RBAC. Policy, capability controller, feedback access review, dan tombol Reactivation kini menggunakan hasil pemeriksaan yang sama. Akses akun hasil restore tetap tertutup sampai konfigurasi valid dan aksi reaktivasi Super Admin berhasil.

Walkthrough browser pada database PostgreSQL test terisolasi telah mencakup Super Admin, Admin, User, dan kelima jenis dokumen soft delete/restore. Regression serta quality gates lulus. Database development hanya diperiksa dengan query read-only.

Phase 7D.7A berstatus **NOT READY** karena tindak lanjut token Vercel yang pernah terekspos masih memerlukan konfirmasi pemilik akun. Token lokal sudah kedaluwarsa, tetapi status pencabutan atau penanganan di sisi Vercel tidak dapat dipastikan tanpa akses remote, dan akses tersebut tidak digunakan.

## Perubahan implementasi

### Akar ketidaksesuaian reaktivasi

1. User Management memuat relasi `Position` hanya dengan `id`, `name`, dan `department_id`. `UserPolicy` memeriksa `Position.is_active`; atribut yang tidak ikut termuat membuat pemeriksaan konfigurasi akses menghasilkan nilai keliru pada request Inertia.
2. Pemeriksaan akses review mengandalkan relasi yang mungkin sudah termuat secara parsial. Pemeriksaan sekarang membaca kembali `Position` lengkap beserta `Department`, lalu mengembalikan daftar alasan yang dapat ditampilkan.
3. Controller mengirim capability `can_deactivate` dan `can_reactivate` secara terpisah. Halaman daftar dan detail menggunakan capability tersebut; aksi tetap divalidasi ulang oleh backend. Jika konfigurasi tidak valid, halaman menampilkan alasan dan feedback validasi serta tautan pemeriksaan konfigurasi jika actor berwenang. Pesan “capability belum tersedia” hanya ditampilkan ketika memang tidak tersedia.
4. Saat pemeriksaan lifecycle bisnis, ditemukan daftar Vendor Quotation dan Vendor PO yang tidak memilih semua kolom yang diperlukan policy untuk ownership, parent integrity, dan `trashed()` state. Pemeriksaan Department aktif juga sebelumnya bergantung pada relasi parsial. Kolom policy sekarang dimuat khusus untuk evaluasi, tidak dikirim ke UI, dan status Department diperiksa langsung melalui relasi database.
5. Tabel Quotation sebelumnya selalu menampilkan “Draft”. Label sekarang mengikuti status aktual; record `released` tampil sebagai “Released” dan tidak menawarkan Delete.

### Lifecycle akun akhir

- Restore mengembalikan akun yang sama dalam status nonaktif, dengan role, module allowlist, Department scope, dan riwayat tetap terjaga.
- `restoration_review_required` tetap aktif setelah restore. Konfigurasi akses yang tidak valid menolak reaktivasi dan memberikan validation feedback.
- Super Admin berwenang dapat mengaktifkan akun setelah pemeriksaan akses valid. Backend mengulang pemeriksaan, mengaktifkan akun, membersihkan flag review, dan mencatat audit event.
- Tidak ada permission atau module access yang diperluas otomatis.

## Rekonsiliasi development — read-only

Koneksi efektif: PostgreSQL lokal `trustindo_ai`, user `trustindo_app`, Unix socket `/var/run/postgresql`; `DB_URL` kosong. Query dijalankan dalam transaksi read-only. Tidak ada migration, seeder, atau perubahan akun/dokumen development pada fase ini.

| Pemeriksaan                                        |      Hasil aktual |
| -------------------------------------------------- | ----------------: |
| Development migration                              | 68 Ran, 0 Pending |
| Neon Operational manifest lokal                    |  66/66 hash cocok |
| Super Admin / Admin / User permissions             |     112 / 79 / 58 |
| Business Module Delete/Restore                     |             aktif |
| Email verification                                 |          nonaktif |
| Password recovery                                  |  `admin_assisted` |
| User non-soft-deleted                              |                10 |
| User soft-deleted                                  |                 0 |
| User memerlukan restoration review                 |                 1 |
| User module allowlist rows / Department scope rows |            14 / 3 |

Satu akun (ID 11) tetap nonaktif dan memerlukan access review; akun dibuat pada 6 Desember 2026 11:16:45, lalu audit mencatat soft delete pada 7 Desember 08:43:24 dan restore pada 08:43:33 oleh actor ID 1. Akun tidak diubah atau diaktifkan pada verifikasi ini.

Lima tabel lifecycle berisi 11 dokumen dibanding 8 pada laporan checkpoint: Quotation 1, Vendor Quotation 1, Vendor PO 2, Purchase Request 7, Schedule 0. Seluruh record aktif dan tidak ada `business_data.soft_deleted` atau `business_data.restored` development event. Audit memuat tiga event pembuatan tambahan pada 7 Desember: Quotation 08:45:41, Vendor PO 08:46:11, dan Purchase Request 08:46:44; masing-masing tercatat dengan actor ID 1. Actor tersebut saat ini ber-role Super Admin. Bukti ini konsisten dengan pembuatan melalui workflow aplikasi dan tidak menunjukkan anomali integritas. Audit tidak menyimpan snapshot role actor pada saat peristiwa, sehingga role historis tidak dapat dibuktikan secara independen.

## Hasil walkthrough browser

Seluruh walkthrough menggunakan fixture sintetis pada `trustindo_ai_test`, PostgreSQL melalui Unix socket, dan server browser lokal terisolasi. Tidak ada fixture yang ditulis ke `trustindo_ai`.

| Area                                                               | Hasil                                                                                                                                                                            |
| ------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Super Admin — Manajemen Pengguna dan administrative password reset | PASS; dialog reset dan kewajiban mengganti password diuji pada akun sintetis                                                                                                     |
| Soft delete akun dan restore                                       | PASS; restore mempertahankan akun yang sama dalam status nonaktif                                                                                                                |
| Access review dan reaktivasi                                       | PASS; alasan valid/invalid tersinkron dengan capability backend, valid account dapat direaktivasi                                                                                |
| Login setelah reaktivasi                                           | PASS; login mencapai halaman initial password change dan penggantian password berhasil                                                                                           |
| Admin multi-module                                                 | PASS; Sales & Marketing, Purchasing, Accounting, dan Operasional dapat dibuka dalam allowlist/scope fixture                                                                      |
| Admin di luar scope/modul dan Manajemen Pengguna                   | PASS; HR & GA dan `/settings/users` ditolak dengan 403                                                                                                                           |
| User                                                               | PASS; login dialihkan ke Sales tanpa Dashboard; halaman Sales yang terkait ownership terbuka tanpa tombol Delete; Purchasing, HR & GA, dan Manajemen Pengguna ditolak dengan 403 |
| User Delete dan Restore langsung                                   | PASS; kedua request ditolak dengan 403 dan tidak mengubah record                                                                                                                 |
| Quotation                                                          | PASS; Draft eligible dapat dihapus/dipulihkan; Released tidak memiliki Delete                                                                                                    |
| Vendor Quotation                                                   | PASS; Delete, konfirmasi, daftar Terhapus, Restore berhasil                                                                                                                      |
| Vendor PO                                                          | PASS; Delete, konfirmasi, daftar Terhapus, Restore berhasil                                                                                                                      |
| Purchase Request                                                   | PASS; Delete, konfirmasi, daftar Terhapus, Restore berhasil                                                                                                                      |
| Schedule                                                           | PASS; Delete, konfirmasi, daftar Terhapus, Restore berhasil                                                                                                                      |
| Audit trail dokumen test                                           | PASS; setiap aksi Delete/Restore tercatat; fixture hanya ada pada test DB                                                                                                        |
| HTTP 500 / JavaScript error pada walkthrough final                 | Tidak ditemukan                                                                                                                                                                  |

Browser visual terakhir juga memastikan label Quotation Released tampil “Released” dan tombol Delete tidak muncul; baris Draft eligible menampilkan Delete.

## Credential exposure follow-up

- Token JWT berbentuk Vercel OIDC masih ada di `.env.local`; nilai mentah tidak dicetak atau digunakan. `exp` lokalnya adalah **17 November 2026 04:47:29 UTC**, sehingga token lokal kedaluwarsa pada tanggal verifikasi.
- `.env` dan `.env.local` tetap di-ignore Git. Sanitized scan menemukan 0 nilai JWT pada tracked files, laporan, dan dokumentasi; 0 token pada riwayat commit yang diperiksa. Regex assignment variable cocok dengan satu baris di laporan Phase 7D.6F lama yang hanya menyebut nama variable dan placeholder redacted, tanpa nilai credential.
- `gitleaks` tidak tersedia di lingkungan ini; pemindaian dilakukan dengan pola JWT dan nama variable, dengan output hanya berupa jumlah hit.
- Tidak ada bukti status pencabutan/rotasi di sisi Vercel. Tidak ada Vercel, Neon, production, atau layanan cloud yang diakses.
- **Tindakan pemilik akun:** tinjau exposure sebelumnya dan pastikan token/sesi terkait sudah tidak berlaku di Vercel; rotasi credential jangka panjang terkait apabila ada. Jangan mengirim nilai token melalui chat.

## Regression dan quality gates

| Gate                                                                         | Hasil                                                       |
| ---------------------------------------------------------------------------- | ----------------------------------------------------------- |
| Focused PostgreSQL regression — soft delete, user restoration, module access | 38/38 passed, 424 assertions                                |
| Full isolated PostgreSQL regression                                          | 640 ditemukan; 638 passed, 2 skipped, 0 failed              |
| Pint                                                                         | PASS                                                        |
| PHPStan                                                                      | PASS, 0 errors                                              |
| TypeScript                                                                   | PASS                                                        |
| `npm run check`                                                              | PASS; 289 file formatted, 209 file tanpa lint warning/error |
| Frontend build                                                               | PASS                                                        |
| Migration checksum development                                               | 68/68 Ran, 0 pending                                        |
| Neon Operational manifest checksum lokal                                     | 66/66 PASS                                                  |
| `git diff --check`                                                           | PASS                                                        |
| Provisioner credential-isolation self-test                                   | PASS; mock values only, tanpa koneksi database              |
| Sanitized secret scan                                                        | 0 hit pada tracked files dan commit yang diperiksa          |

## Repository dan file

- Branch `raska`; HEAD tetap `fea427883dd9a1dcac9191e7b8e3e3359a8acae3`.
- Index tetap bersih. Tidak ada file di-stage, commit, push, atau deploy.
- Perubahan QMS lokal tetap tersedia. Tiga dokumen ERD/PRD tetap tersedia dan tidak diubah.
- Laporan Phase 7D.6F sebelumnya tetap tersedia; `npm run check -- --fix` merapikan format Markdown laporan tersebut tanpa perubahan isi yang disengaja.
- Tidak ada migration baru atau perubahan database development.

File implementasi Phase 7D.6F.1:

- `app/Models/User.php`
- `app/Http/Controllers/UserManagementController.php`
- `app/Http/Controllers/VendorQuotationController.php`
- `app/Http/Controllers/VendorPurchaseOrderController.php`
- `app/Services/BusinessDraftDataLifecycle.php`
- `resources/js/pages/settings/users/index.tsx`
- `resources/js/pages/settings/users/show.tsx`
- `resources/js/pages/sales/quotations/index.tsx`
- `tests/Feature/Users/UserAccountDeletionRestorationTest.php`
- `tests/Feature/BusinessDataSoftDeleteTest.php`
- `docs/phase-7d6f1-account-reactivation-readiness-closure.md`

## Blocker dan keputusan

Temuan teknis Phase 7D.6F telah ditutup: capability reaktivasi dan policy selaras, restore tetap nonaktif sampai valid, UI status Quotation akurat, dan walkthrough User/Admin serta lima lifecycle dokumen selesai. Selisih data development memiliki event audit pembuatan yang cocok dan tidak diubah.

**Phase 7D.7A: NOT READY.** Satu blocker yang masih terbuka adalah konfirmasi pemilik akun mengenai invalidasi/revokasi token Vercel yang pernah terekspos. Kedaluwarsa lokal sudah diverifikasi, tetapi tidak diperlakukan sebagai bukti pencabutan di sisi layanan. Phase 7D.7A belum dimulai.

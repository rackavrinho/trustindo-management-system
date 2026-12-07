# TRUSTINDO AI — Phase 7D.6F.2 Dashboard Access & Department Record Visibility

**Tanggal:** 7 Desember 2026
**Branch / HEAD:** `raska` / `fea427883dd9a1dcac9191e7b8e3e3359a8acae3`
**Status implementasi lokal:** **READY**
**Status credential remediation:** **OPEN — perlu tindak lanjut pemilik akun**
**Production readiness:** **NOT READY / tidak dinilai melalui akses remote**

## Ringkasan

Dashboard kini menjadi halaman utama untuk setiap akun aktif. Route, sidebar, dan login tidak lagi mensyaratkan entri Dashboard di module allowlist. Dashboard tidak memberikan permission bisnis: data di dalamnya tetap difilter oleh module access efektif, Department yang aktif dan sesuai, assignment pekerjaan, serta permission `dashboard.view_department`.

Quotation dapat dibaca bersama dalam Department SALES bila pemilik record memiliki Position dan Department SALES yang aktif dan dapat divalidasi. Izin baca bersama hanya berlaku bagi record; akses kalkulasi sumber, snapshot harga internal, release, referensi Customer PO, Delete, dan Restore tetap dibatasi oleh authorization tersendiri. Super Admin tetap dapat melihat semua Quotation.

**Batas untuk akun development `apasaja@example.test`:** akun aktif, ber-Department SALES, dan allowlist-nya hanya `sales`; entri `dashboard` memang tidak ada. Quotation Draft yang dimaksud dibuat oleh Super Admin tanpa Department, dan kalkulasi sumbernya juga tidak memiliki Department. Nama Customer yang sama dengan nama akun bukan bukti ownership. Record itu tidak dibagikan ke User atau Admin karena Department record tidak dapat divalidasi. Tidak ada data development yang diubah untuk mengakalinya. Quotation tersebut baru dapat masuk scope SALES setelah diberikan Department yang sah melalui alur yang diotorisasi.

## Akar masalah

### Dashboard

- `User::hasModuleAccess('dashboard')` sebelumnya membaca allowlist dan untuk role bisnis juga mengharuskan Department scope; akibatnya User dan Admin tanpa row/scope Dashboard kehilangan route dan menu UTAMA.
- `AuthorizedLandingPage` sudah memilih Dashboard sebagai tujuan awal bila method tersebut mengizinkan akses. Perubahan pada method itu membuat perilaku login default berlaku tanpa membuat redirect baru.
- `HandleInertiaRequests` menggunakan method yang sama untuk `canViewDashboard`, sehingga menu sidebar, pencarian global, dan route sekarang konsisten.
- Permission `dashboard.view_department` tetap diperiksa terpisah untuk data pekerjaan tingkat Department. Grant legacy Dashboard di allowlist tetap dipertahankan dan masih digunakan untuk permission tersebut; grant itu tidak lagi menjadi syarat membuka Dashboard.

### Quotation

- Quotation tidak mempunyai kolom Department. Query lama membatasi User hanya pada `created_by`, sementara Admin dengan Sales scope memperoleh seluruh record modul, termasuk record yang Department-nya tidak dapat divalidasi.
- Quotation akun development ID 1 dibuat oleh actor ID 1 tanpa Position/Department; sumber trucking-nya juga dibuat oleh actor tanpa Department. Tidak ada hubungan ownership yang dapat disimpulkan dari nama Customer “apasaja”.
- Sekarang record bisnis dibagikan melalui pencipta yang memiliki Position aktif pada Department SALES aktif. Record tanpa Department tersebut tetap terlihat hanya bagi Super Admin atau penciptanya sendiri. Admin juga mengikuti scope SALES dan tidak menerima record tak terklasifikasi.

## Implementasi

### Dashboard

- Dashboard dikembalikan oleh `hasModuleAccess('dashboard')` hanya untuk model akun yang aktif, tersimpan, dan tidak soft-deleted.
- Login default dan sidebar otomatis memakai capability baru yang sama. Initial password change, 2FA, active-account middleware, dan session checks tidak diubah.
- Data tugas, statistik, dan Department pada Dashboard menggunakan daftar Department yang cocok dengan module access efektif. Tanpa module/Department yang valid, query menghasilkan data kosong; untuk User, tugas pribadi tetap dibatasi pada tugas yang di-assign kepadanya. `dashboard.view_department` tetap diperlukan untuk data seluruh Department.
- Tambah/Edit Pengguna menampilkan Dashboard dalam keadaan terpilih dan nonaktif. Row legacy tidak dihapus, tidak ada allowlist existing yang dimigrasikan atau ditulis massal.

### Quotation dan batas capability

- `visibleQuery` dan detail mengikuti Department pencipta yang tervalidasi, active status, permission Quotation, dan scope SALES actor. Soft-deleted record tetap berada di luar query aktif.
- Pembaca bersama memperoleh metadata Quotation yang diperlukan: identitas/judul, Customer, jenis sumber, status, mata uang, dan nilai penawaran final. Detail bersama tidak mengirim source calculation UUID, nama pencipta, customer/source/price snapshots, margin, atau rincian kalkulasi internal.
- Pembaca bersama tidak dapat memakai pencarian UUID kalkulasi/nama transaksi internal, membuka kalkulasi sumber secara langsung, release, mengaitkan Quotation milik orang lain ke Customer PO, mengubah, Delete, atau Restore. Lifecycle Quotation mensyaratkan pencipta, Admin dalam scope, atau Super Admin secara eksplisit, terpisah dari shared read.
- Permission `quotations.view`, module access Sales, Department scope, ownership, lifecycle, dan backend policy tetap ditegakkan. Tidak ada role grant yang ditambahkan.

## Matriks visibility lintas modul

Matriks berikut merangkum pola authorization aktual yang diaudit pada model/service/policy. Ini mendeskripsikan perilaku saat ini; Phase ini hanya mengubah Dashboard dan shared read Quotation.

| Modul / submenu aktual                                          | Visibility record                                                                                                                                                              | Department / assignment / lintas Department                                                                                  | Data sensitif dan tindakan                                                                                                                     |
| --------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| **Sales — Customer**                                            | Permission `customers.view`; Customer master dibagi untuk aktor dalam scope SALES. PIC non-Sales menggunakan `responsible_user_id` dan hanya melihat Customer yang ditugaskan. | Department SALES/module access; PIC memakai assignment eksplisit.                                                            | Create/update mengikuti permission terpisah.                                                                                                   |
| **Sales — Trucking & Trading Calculation**                      | User umumnya creator-only; Admin dalam scope dan Super Admin mengikuti aturan role existing.                                                                                   | Module dan scope SALES; tidak ada shared read Calculation baru pada fase ini.                                                | Input, biaya, markup, dan kalkulasi tetap di endpoint detail yang memiliki authorization sendiri.                                              |
| **Sales — Quotation**                                           | Pemilik; kini shared read dengan pencipta ber-Department SALES aktif; Super Admin semua. Admin hanya record tervalidasi SALES atau miliknya sendiri.                           | Department pencipta dipakai karena model tidak menyimpan Department. Tidak ada fallback global bagi record tanpa Department. | Snapshot internal disembunyikan untuk shared reader. Release, Customer PO reference, Delete, Restore tetap owner/elevated + permission/policy. |
| **Sales — Customer PO**                                         | User melihat PO yang dicatatnya (`received_by`); Admin/Super Admin mengikuti role dan Sales scope.                                                                             | Department SALES untuk membuka modul; catatan PO User tetap requester/receiver scoped.                                       | Mengaitkan Quotation milik orang lain tidak diberikan oleh shared read.                                                                        |
| **Sales — Surat Jalan & Penyelesaian Jasa**                     | User dibatasi oleh pembuat atau referensi PO terkait; role Admin/Super Admin mengikuti scope Sales existing.                                                                   | Referensi dokumen dan Sales scope; tidak ada perubahan sharing.                                                              | Detail operasional mengikuti authorization dokumen sumber.                                                                                     |
| **Sales — Invoice Customer**                                    | Permission invoice dan relasi PO/accounting existing; query membedakan akses pemilik dan akses Accounting.                                                                     | Module/scope Sales atau grant `customer_invoices.accounting_view` pada ruang Accounting.                                     | Nilai invoice tidak disalurkan oleh Dashboard tanpa permission sumbernya.                                                                      |
| **Purchasing — Supplier/Vendor**                                | Shared reference berdasarkan permission dan scope Purchasing.                                                                                                                  | Department PURCHASE/PURCHASING aktif.                                                                                        | Update/create adalah capability terpisah.                                                                                                      |
| **Purchasing — Quotation Vendor, PO Vendor, Penerimaan Barang** | Record list umumnya creator-only untuk User/Admin; Super Admin lebih luas. Department assignment eksplisit dipakai pada aksi/validasi yang mensyaratkannya.                    | Parent reference dan assignment Department Purchasing divalidasi; tidak ada perubahan sharing.                               | Delete/Restore tetap lifecycle/policy existing; relasi parent dan status draft tetap diperiksa.                                                |
| **Purchasing — Invoice Vendor**                                 | Requester/record relationship dan permission; akses lintas creator dapat diberikan oleh jalur Purchasing/Accounting yang eksplisit.                                            | Purchasing scope atau ACC scope sesuai controller/service.                                                                   | Reference PO/receipt dan tindakan payment tidak diwariskan dari view.                                                                          |
| **Accounting — Purchase Request**                               | Requester melihat draft sendiri; reviewer/approver melihat request dalam Department scope dan workflow yang memenuhi status.                                                   | Department assignment dan scope ACC/PURCHASING digunakan sesuai tahap workflow.                                              | Self-approval dicegah; review/approve/reject merupakan permission terpisah. Delete/Restore tidak diperluas.                                    |
| **Accounting — Payment Request**                                | Requester/Department scope dengan relasi PR dan policy existing.                                                                                                               | Department scope eksplisit; query gagal tertutup bila tidak ada scope.                                                       | Payment transition dan referensi dokumen tetap otorisasi terpisah.                                                                             |
| **Accounting — Rekening & Rekonsiliasi**                        | Rekening shared pada ACC sesuai permission; Bank Movement Reference creator-scoped; reconciliation mengikuti peran Sales/Operations yang ditentukan.                           | Scope ACC/SALES/OPS sesuai layanan; bukan akses global.                                                                      | Data finansial tidak dicampur ke Dashboard tanpa capability yang relevan.                                                                      |
| **Operasional — Unit & Monitoring**                             | Permission dan Department OPS; fleet unit adalah shared reference dalam scope.                                                                                                 | OPS scope dan module access.                                                                                                 | Operasional Monitoring mengikuti authorization endpoint sendiri.                                                                               |
| **Operasional — Schedule**                                      | Pengguna dengan permission dan scope OPS melihat jadwal Department; record memakai lifecycle soft-delete tersendiri.                                                           | Department OPS menjadi scope utama. Referensi Quotation yang released tetap memakai capability khusus.                       | Delete/Restore harus memenuhi policy/lifecycle; User tidak memperoleh hak dari Dashboard.                                                      |
| **Operasional — Rekonsiliasi**                                  | Akses dipisah berdasarkan Sales/Operations role dan permission.                                                                                                                | Scope SALES atau OPS sesuai aksi.                                                                                            | Relasi/invoice reference tetap dibatasi.                                                                                                       |
| **HR & GA — Karyawan**                                          | Permission HRGA; Admin dibatasi ke Department yang diizinkan, role lain mengikuti permission/authorization existing.                                                           | Admin memakai Department scopes; tidak diubah pada fase ini.                                                                 | Employee data tidak ditampilkan pada Dashboard umum.                                                                                           |
| **HR & GA — Presensi, Cuti, Training**                          | Permission HRGA; query detail memakai employee/Department; Admin dibatasi dengan Department scope.                                                                             | Department employee menjadi batas Admin.                                                                                     | Informasi personal mengikuti permission tiap entity.                                                                                           |
| **HR & GA — Medical**                                           | Medical protection existing menolak grant `medical_records.*` pada Admin/User business role.                                                                                   | Tidak diperluas.                                                                                                             | Tetap terlindungi; tidak dikirim melalui Dashboard.                                                                                            |
| **HR & GA — Barang Perusahaan**                                 | Permission asset; Admin dibatasi Department asset.                                                                                                                             | Department assignment pada asset.                                                                                            | Reactivate/deactivate adalah capability terpisah.                                                                                              |
| **QMS — Internal Audit & Problem Record**                       | Department scope secara default. `cross_department` permission eksplisit diperlukan untuk pembacaan/pengelolaan lintas Department sesuai status dan relasi.                    | Department assignment dan scope QMS; cross-department bukan default.                                                         | Perubahan QMS lokal dipertahankan dan tidak diubah oleh implementasi ini.                                                                      |

## Development data reconciliation — read-only

Koneksi diperiksa sebagai PostgreSQL lokal `trustindo_ai`, user `trustindo_app`, Unix socket `/var/run/postgresql`, dengan `DB_URL` kosong. Query berjalan dalam transaksi `READ ONLY`; tidak ada migration, seeder, update, atau delete pada development. `WorkspaceSeeder` dan fixture browser hanya digunakan pada database testing `trustindo_ai_test`.

| Pemeriksaan                                                            |                                                                                     Hasil |
| ---------------------------------------------------------------------- | ----------------------------------------------------------------------------------------: |
| Migration development                                                  |                                                                         68 Ran, 0 Pending |
| Neon Operational manifest                                              |                                                                          66/66 hash cocok |
| Permission Super Admin / Admin / User                                  |                                                                             112 / 79 / 58 |
| Delete/Restore feature flag                                            |                                                                                     aktif |
| Email verification                                                     |                                                                                  nonaktif |
| Password recovery                                                      |                                                                          `admin_assisted` |
| Akun aktif / soft-deleted / restoration review                         |                                                 9 / 0 / 1 (10 akun tersimpan, 1 nonaktif) |
| Akun `apasaja@example.test`                                            | ID 12, aktif, bukan deleted, Position `staff`, Department SALES, module allowlist `sales` |
| Quotation / Vendor Quotation / Vendor PO / Purchase Request / Schedule |                                            1 / 1 / 2 / 7 / 0; tidak ada yang soft-deleted |

Selisih tiga dokumen dibanding inventory checkpoint sebelumnya dikaitkan dengan audit berikut: Quotation ID 1 dibuat pukul 08:45:41; Vendor PO ID 2 pukul 08:46:11; Purchase Request ID 7 pukul 08:46:44 pada 7 Desember 2026. Ketiganya mencatat actor ID 1. Actor saat ini adalah Super Admin; audit tidak menyimpan role snapshot historis, sehingga role saat kejadian tidak dapat dibuktikan independen. Riwayat ini konsisten dengan aksi aplikasi tetapi tidak membuktikan seluruh konteks pembuatan. Tidak ada dokumen atau akun yang diubah.

## Regression, quality gate, dan browser

### Regression

Koneksi efektif sebelum test diverifikasi eksplisit ke `trustindo_ai_test`, PostgreSQL socket, user `trustindo_app`, `DB_URL` kosong.

- Focused Dashboard/Quotation/lifecycle: **29/29 passed**, 370 assertions.
- Full PostgreSQL regression: **645 discovered, 643 passed, 2 skipped, 0 failed**, 6,304 assertions.
- Full isolated PostgreSQL regression dari salinan `/tmp` tanpa Git metadata, `.env`, atau runtime storage: **645 discovered, 643 passed, 2 skipped, 0 failed**, 6,304 assertions.
- Baseline checkpoint: 640 discovered, 638 passed, 2 skipped. Perubahan fase ini menambah lima test; dua skip tetap sama.

### Quality gates

| Gate                                       | Hasil                                                                           |
| ------------------------------------------ | ------------------------------------------------------------------------------- |
| Pint                                       | PASS                                                                            |
| PHPStan                                    | PASS, 0 errors                                                                  |
| TypeScript                                 | PASS                                                                            |
| `npm run check`                            | PASS, 290 file format; 209 file tanpa lint warning/error                        |
| Frontend build                             | PASS                                                                            |
| Development migration status               | PASS, 68 Ran / 0 Pending; tidak menjalankan migration                           |
| Neon Operational manifest                  | PASS, 66/66; manifest tidak berubah                                             |
| `git diff --check`                         | PASS                                                                            |
| Provisioner credential-isolation self-test | PASS, mock-only dan tanpa koneksi database                                      |
| Sanitized secret scan                      | 0 JWT-like worktree matches; 0 history matches; `.env` dan `.env.local` ignored |

### Browser walkthrough

Chrome lokal memakai server testing pada port 8017 dan fixture sintetis hanya di `trustindo_ai_test`. Tangkapan visual dibuat di `/tmp`; tidak ada fixture di development.

| Role / area                                | Hasil                                                                        |
| ------------------------------------------ | ---------------------------------------------------------------------------- |
| User — login dan Dashboard                 | PASS; login menuju `/dashboard`, menu UTAMA tampil                           |
| Admin — login dan Dashboard                | PASS; Dashboard tampil tanpa mengubah module/dept scope                      |
| Super Admin — login dan Dashboard          | PASS                                                                         |
| User/Admin — Quotation SALES               | PASS; Quotation pencipta SALES terlihat, record tanpa Department tersembunyi |
| Super Admin — Quotation                    | PASS; record tanpa Department tetap terlihat oleh Super Admin                |
| Tambah Pengguna — Dashboard                | PASS; checkbox terpilih dan nonaktif                                         |
| Delete/Restore control — User              | PASS; tidak ada tombol pada Quotation Draft shared atau record terhapus      |
| Delete/Restore control — Admin/Super Admin | PASS; tombol hanya muncul pada Draft/record terhapus yang policy izinkan     |
| Admin — Delete lalu Restore                | PASS; siklus UI end-to-end berhasil pada Quotation sintetis SALES            |
| JavaScript runtime exception               | 0                                                                            |
| HTTP 500 pada walkthrough                  | tidak ditemukan                                                              |

Screenshot diperiksa secara visual; fixture browser berupa akun/record `Synthetic Browser` dan tidak memuat data development.

## Credential exposure dan readiness

- Laporan Phase 7D.6F.1 mencatat token Vercel OIDC lokal kedaluwarsa pada **17 November 2026 04:47:29 UTC**. Status revoke/rotasi pada sisi Vercel tetap tidak dapat dibuktikan. Token tidak dibaca ulang, ditampilkan, atau digunakan pada fase ini; tidak ada layanan Vercel, Neon, cloud, atau production yang diakses.
- Regex scan tersanitasi tidak menemukan JWT pada tracked/worktree files maupun riwayat Git yang diperiksa. `gitleaks` tidak tersedia di lingkungan ini (sama seperti pemeriksaan 7D.6F.1). Environment files tetap di-ignore.
- **Tindak lanjut pemilik akun:** tinjau exposure terdahulu dan verifikasi invalidasi token/sesi pada Vercel; rotasi credential jangka panjang terkait jika relevan. Jangan kirim nilai token melalui chat.
- **Technical readiness lokal:** READY untuk Dashboard default dan shared Quotation baca sesuai Department yang tervalidasi.
- **Readiness data Quotation development:** Quotation yang dibuat Super Admin tanpa Department tetap tidak tersedia untuk akun User/Admin. Tidak ada Department assignment aman yang dapat disimpulkan; assignment eksplisit diperlukan.
- **Credential remediation:** OPEN. **Production readiness / Phase 7D.7A:** NOT READY sampai tindakan pemilik akun terverifikasi. Phase berikutnya tidak dimulai otomatis.

## File implementasi Phase 7D.6F.2

- `app/Models/User.php`
- `app/Services/WorkspaceService.php`
- `app/Services/QuotationAuthorization.php`
- `app/Services/BusinessDraftDataLifecycle.php`
- `app/Services/CustomerPurchaseOrderService.php`
- `app/Http/Controllers/QuotationController.php`
- `config/module_access.php`
- `resources/js/components/employee-form.tsx`
- `resources/js/pages/sales/quotations/index.tsx`
- `resources/js/pages/sales/quotations/show.tsx`
- `tests/Feature/DashboardTest.php`
- `tests/Feature/WorkspaceTest.php`
- `tests/Feature/Auth/AuthenticationTest.php`
- `tests/Feature/Auth/ModuleAccessRestrictionTest.php`
- `tests/Feature/InitialPasswordChangeTest.php`
- `tests/Feature/Quotations/QuotationTest.php`
- `tests/Feature/CustomerPurchaseOrders/CustomerPurchaseOrderTest.php`

Beberapa file yang sama juga berisi hunk lokal Phase 7D.6F.1/QMS; perubahan tersebut tetap dipertahankan. Tidak ada migration baru, role grant development yang diubah, atau perubahan pada tiga dokumen ERD/PRD.

## Kondisi repository

- Branch `raska`; HEAD tetap `fea427883dd9a1dcac9191e7b8e3e3359a8acae3`.
- Index bersih. Implementasi Phase 7D.6F.2 belum di-stage atau di-commit.
- Perubahan QMS lokal, laporan Phase 7D.6A/6F/6F.1, dan dokumen ERD/PRD tetap tersedia.
- Tidak ada push, deployment, akses Neon/Vercel, atau perubahan database development.

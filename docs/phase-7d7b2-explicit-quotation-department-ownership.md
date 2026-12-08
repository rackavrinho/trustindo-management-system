# TRUSTINDO AI — Phase 7D.7B.2: Explicit Quotation Department Ownership

**Status:** Implementasi lokal selesai untuk review; aktivasi database development belum dilakukan.

**Branch / baseline HEAD:** `raska` / `98fed5278434e58cbf6f7dd13178a3d71dbde369`

**Formal business owner acceptance:** tidak diklaim.

**Credential incident:** OPEN.

## Ringkasan implementasi

Quotation baru dapat memiliki `department_id` tersendiri yang tidak mengikuti `created_by`. Kolom tersebut nullable agar record lama tetap kompatibel. Tidak ada backfill. Saat flag ownership nonaktif, runtime mempertahankan perilaku lama dan tidak menggunakan kolom baru. Saat flag diaktifkan tanpa schema yang tersedia, authorization Quotation gagal tertutup.

Saat flag aktif, shared read menggunakan Department tersimpan. Record historis yang masih `department_id = null` hanya dapat dibaca Super Admin atau creator; null tidak menjadi akses lintas Department. Read tidak menambahkan Update, Delete, Restore, Release, referensi PO, atau Approval. Department pada Quotation yang sudah terisi dilindungi dari perubahan melalui update biasa; historical assignment hanya dapat mengisi nilai null melalui jalur khusus.

## Repository dan batas perubahan

- Branch `raska`, HEAD tetap `98fed5278434e58cbf6f7dd13178a3d71dbde369`.
- Pada awal fase: 68 migration development telah tercatat dan manifest Neon memiliki 66 hash.
- Grants read-only sebelum dan sesudah perubahan: Super Admin 112, Admin 79, User 58.
- `trustindo_ai_test` diverifikasi sebagai PostgreSQL lokal dengan user `trustindo_app`; seluruh automated regression diarahkan ke database itu.
- Working tree tetap memuat perubahan QMS lokal dan tiga dokumen ERD/PRD. Perubahan tersebut dipertahankan dan tidak menjadi bagian kandidat isolated.
- Tidak ada migration/seeder development, perubahan akun/grant/data development, staging, commit, push, deployment, atau akses cloud.

## Architecture yang diaudit

Sebelum fase ini tabel `quotations` tidak memiliki Department. `created_by` adalah identitas pembuat; Quotation shared read lama diturunkan dari Department creator saat ini. Karena itu perpindahan Department atau penonaktifan creator dapat mengubah hasil sharing, sementara record tanpa creator/Position aktif tidak punya ownership Department yang dapat dibuktikan.

Trucking dan Trading Calculation juga belum menyimpan Department eksplisit. Quotation menjadi satu-satunya record yang menyimpan Department pada fase ini. Pemilihan Quotation untuk Customer PO memakai `QuotationAuthorization::visibleQuery`; pencarian, daftar Deleted, detail, print/detail response, dan lifecycle menggunakan authorization Quotation yang sama. Dashboard tidak memiliki agregasi Quotation langsung. Referensi Quotation pada Schedule diperiksa terpisah di bawah.

## Schema dan assignment Quotation baru

Migration additive `2026_12_09_090000_add_quotation_department_ownership.php` menambahkan:

- Nullable `quotations.department_id` dengan foreign key ke `departments` dan `ON DELETE RESTRICT`.
- Index `(department_id, created_at)` untuk query scope.
- Satu entri katalog permission `quotations.assign_historical_department`.
- Tidak ada cascade, default Department, data backfill, atau perubahan migration lama.

Aturan backend ketika `QUOTATION_DEPARTMENT_OWNERSHIP_ENABLED=true`:

- Super Admin memilih Department aktif `SALES` yang valid.
- Admin memilih Department aktif `SALES` yang tercakup pada `departmentAccessScopes`; Department utama kosong tidak memberi akses assignment bebas.
- User tidak mengirim `department_id`; backend mengambil Department dari Position aktifnya pada Department `SALES` aktif. Request yang mencoba memanipulasi Department ditolak.
- Customer tetap harus sama dengan Customer pada kalkulasi sumber.
- Service mengunci kalkulasi sumber dan memvalidasi bahwa creator sumber masih aktif serta memiliki Position/Department Sales aktif yang sama dengan Department Quotation. Jika bukti itu tidak tersedia atau berbeda, create ditolak.
- `created_by`, input source snapshot, pricing, margin, dan snapshot kalkulasi tidak diubah.

Sumber kalkulasi belum mempunyai Department immutable. Karena itu pengecekan kompatibilitas di fase ini memakai Department creator sumber yang aktif pada saat pembuatan dan menolak jika tidak dapat divalidasi; kode tidak menambah kolom pada tabel kalkulasi. Ini belum membuktikan Department historis kalkulasi apabila creator sumber sudah berpindah sebelum Quotation dibuat. Department Quotation yang telah tersimpan tetap stabil setelah creator Quotation berpindah, nonaktif, atau soft-deleted.

## Historical assignment

Route assignment hanya tersedia bagi actor aktif dengan permission terpisah `quotations.assign_historical_department` dan akses lifecycle terhadap record. Permission dicatat di katalog tetapi tidak diberikan kepada role mana pun oleh migration atau seeder rutin; permission ini juga dibatasi untuk Super Admin melalui konfigurasi RBAC.

Backend hanya mengizinkan pengisian dari `null`, untuk Quotation Draft yang belum dirilis dan tidak memiliki Customer PO atau Schedule aktif maupun terhapus. Department harus aktif dan sesuai sumber kalkulasi yang dapat divalidasi. Form mewajibkan referensi bukti dan alasan. Audit `quotation.department_assigned` mencatat actor, Quotation, Department tujuan, referensi bukti, alasan, dan nilai Department awal.

Referensi bukti merupakan identifier dokumen bisnis yang telah ditinjau oleh actor berpermission; aplikasi belum memiliki repository bukti generik untuk membuka dan memverifikasi dokumen eksternal tersebut. Karena itu assignment historis tetap memerlukan pemeriksaan manual atas bukti sebelum permission khusus diberikan dan sebelum aksi dijalankan. Status ini bukan formal business owner acceptance.

## Visibility, policy, dan lintas modul

- Saat flag aktif, `visibleQuery` menggunakan `department_id` dan Department access ID actor. Creator tetap dapat membaca record miliknya; Super Admin tetap dapat membaca semua record.
- Record null tidak dibagikan otomatis. Department creator tidak dipakai sebagai fallback untuk shared read saat ownership aktif.
- Permission, module scope Sales, record policy, sensitive detail response, serta policy Release dan lifecycle tetap diperiksa terpisah.
- Customer PO hanya menerima Quotation dari query visibility existing dan aturan reference existing; shared read saja tidak memberi kewenangan referensi. Pembuatan PO mengunci row Quotation dalam urutan ID yang sama dengan historical assignment agar pemeriksaan dependency tidak berlomba.
- Pilihan Quotation pada Schedule kini dibatasi ke record dengan Department eksplisit dalam Department scope actor. Schedule detail menyembunyikan referensi Quotation yang Department-nya tidak dapat dibaca actor. Ini menutup jalur bocor lintas modul, tetapi User Operasional yang hanya memiliki scope OPS tidak akan melihat Quotation Sales. Akses referensi lintas Department memerlukan keputusan dan izin terpisah; grant tidak diperluas pada fase ini.
- Quotation Delete/Restore tetap melalui `BusinessDraftDataLifecycle`, permission entity, module/Department scope, record policy, Draft state, dan validasi dependency. User tidak diberi Delete atau Restore.
- Department Quotation ditampilkan pada daftar dan detail hanya setelah feature flag aktif. Record historis null diberi label “Belum ditetapkan”; action assignment hanya dikirim kepada actor yang lolos authorization.

## Feature flag dan activation safety

Konfigurasi terpusat: `business_data_lifecycle.quotation_department_ownership_enabled`, dari `QUOTATION_DEPARTMENT_OWNERSHIP_ENABLED`, default `false`.

- Flag off mempertahankan runtime/schema development saat ini dan tidak membaca kolom baru.
- Flag on tetapi `department_id` atau schema lifecycle belum ada menyebabkan Quotation authorization menolak akses/create secara tertutup; tidak menjalankan query ke kolom yang belum tersedia.
- Migration baru belum dijalankan pada database development. Setelah fase aktivasi terpisah, feature flag masih harus diaktifkan secara eksplisit.
- Development saat laporan dibuat: 68 migration tercatat, migration ownership baru pending. Tidak ada migration pending yang dijalankan.
- Pemeriksaan runtime development terakhir: database `trustindo_ai`, user `trustindo_app`, 68 migration tercatat, feature flag ownership `false`, grants tetap Super Admin 112 / Admin 79 / User 58.
- Development grants tetap 112/79/58. Migration hanya menambah katalog permission; role grant assignment memerlukan aktivasi yang ditinjau terpisah.
- Neon Operational manifest tidak berubah dan tetap 66/66; migration ini ditambahkan sebagai migration lokal yang dikecualikan, tidak masuk allowlist.

Rollback migration menolak dijalankan jika sudah ada Quotation dengan Department terisi, role grant pada permission assignment, atau audit assignment historis.

## Regression dan quality gates

Focused regression Quotation, RBAC, Dashboard, Trucking, Trading, Customer PO, Operational Schedule, dan Delete/Restore setelah perubahan final: **96/96 passed; 968 assertions**.

Full PostgreSQL regression working tree setelah perubahan final: **656 ditemukan; 654 passed, 2 skipped, 0 failed**. Full isolated regression berbasis HEAD setelah overlay perubahan Phase 7D.7B.2: **655 ditemukan; 653 passed, 2 skipped, 0 failed**. Selisih satu test berasal dari test QMS lokal yang dikecualikan dari kandidat.

| Gate                                                                         | Hasil                                                    |
| ---------------------------------------------------------------------------- | -------------------------------------------------------- |
| Full isolated PostgreSQL regression berbasis HEAD, tanpa perubahan QMS lokal | PASS, 655 ditemukan; 653 passed, 2 skipped, 0 failed     |
| Pint                                                                         | PASS                                                     |
| PHPStan                                                                      | PASS, 0 errors                                           |
| TypeScript                                                                   | PASS                                                     |
| `npm run check`                                                              | PASS, 293 file format; 209 file lint tanpa warning/error |
| Frontend build                                                               | PASS                                                     |
| Neon Operational manifest                                                    | PASS, 66/66                                              |
| `git diff --check`                                                           | PASS                                                     |
| Provisioner credential-isolation self-test                                   | PASS; mock values saja, tanpa database/cloud             |
| Secret scan tersanitasi pada file berubah                                    | 0 potential secret-bearing file                          |
| `.env` / `.env.local` ignore                                                 | PASS                                                     |

Kandidat isolated dibangun menggunakan PostgreSQL test lokal untuk generate Wayfinder dan Vite manifest; tidak memakai `.env` development. Full regression final dijalankan setelah asset kandidat tersedia. Tidak ada browser visual walkthrough pada fase ini.

## Kebutuhan aktivasi lokal dan blocker

1. Jalankan migration ownership hanya pada fase aktivasi lokal yang diotorisasi, setelah memastikan target adalah development database yang benar.
2. Verifikasi FK/index schema; baru kemudian set `QUOTATION_DEPARTMENT_OWNERSHIP_ENABLED=true`.
3. Tinjau dan berikan `quotations.assign_historical_department` secara eksplisit hanya kepada actor yang ditunjuk. Tidak ada grant otomatis.
4. Tetapkan standar bukti historical assignment dan reviewer yang memeriksa dokumen eksternal.
5. Putuskan apakah referensi Schedule lintas Department boleh diberikan kepada role Operational melalui permission khusus; saat ini default fail closed.
6. Pertimbangkan Department ownership immutable pada Trucking/Trading Calculation sebagai fase terpisah jika perlu membuktikan ownership sumber independen dari creator saat ini.

**Local technical readiness:** implementasi siap direview; aktivasi runtime development **belum siap** sampai migration dan flag diaktifkan terpisah serta kebutuhan bukti/akses referensi di atas ditangani. Tidak ada formal business owner acceptance yang diasumsikan.

**Credential incident tetap OPEN.** Tidak ada token digunakan atau ditampilkan dan tidak ada akses Vercel, Neon, cloud, atau production.

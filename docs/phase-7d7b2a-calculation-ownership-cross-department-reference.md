# Phase 7D.7B.2A — Calculation Ownership & Controlled Cross-Department References

## Hasil

Implementasi teknis selesai dan regresi lokal terisolasi lulus. Perubahan belum diaktifkan pada database development. Branch tetap `raska`, HEAD tetap `98fed5278434e58cbf6f7dd13178a3d71dbde369`. Tidak ada file yang di-stage, commit, push, atau deploy.

Perubahan QMS lokal tetap tersedia. Tiga dokumen ERD/PRD tetap tersedia dan tidak diubah. Laporan Phase 7D.7B.2 dipertahankan; formatter hanya merapikan alignment tabel Markdown agar quality check repository lulus.

## Ownership Kalkulasi

- Migration additive `2026_12_09_100000_add_calculation_department_ownership` menambah `department_id` nullable, foreign key `ON DELETE RESTRICT`, dan index pada Trucking dan Trading calculations. Tidak ada backfill.
- `created_by` tetap mencatat pembuat. `department_id` mencatat Department pemilik secara terpisah dan tidak mengikuti perubahan posisi creator.
- User memperoleh Department Sales dari Position aktif dan tidak dapat mengirim Department lewat request. Admin harus memilih Department Sales yang berada dalam effective Department scope. Super Admin memilih Department Sales aktif. Request manipulasi, Department tidak aktif, dan Department di luar scope ditolak.
- Kalkulasi ulang mempertahankan Department eksplisit sumber. Kalkulasi historis dengan `department_id = NULL` tidak dapat dipakai untuk kalkulasi ulang baru atau mendapatkan shared access secara otomatis.
- Snapshot harga, biaya, margin, dan nilai kalkulasi tidak diubah. Perlindungan immutable calculation yang sudah ada tetap berlaku.

## Validasi Quotation

- Saat flag ownership aktif, Department Quotation harus sama dengan Department eksplisit sumber Trucking/Trading. Kode tidak lagi menggunakan Position creator saat ini untuk membuktikan ownership sumber.
- Source calculation yang tidak terlihat oleh actor tetap ditolak oleh authorization normal. Source historis tanpa Department eksplisit gagal tertutup. Department Quotation tidak dapat dipakai untuk mengubah Department sumber.
- `created_by`, snapshot, Release, Delete/Restore, Customer PO references, dan perlindungan sensitive fields dipertahankan.

## Referensi Operasional Terbatas

- User dengan akses Schedule, permission `operational_schedules.quotation_reference`, Fleet Unit permission yang dibutuhkan, dan scope OPS dapat memilih Quotation Trucking yang Released, aktif, ber-Department Sales eksplisit, serta cocok dengan Department Trucking source.
- Query mengecualikan Draft, Trading, Quotation soft-deleted, Department non-Sales, dan source/Quotation dengan Department tidak cocok. Customer Schedule wajib sama dengan Customer Quotation. Customer PO tidak menjadi prerequisite.
- Reference projection berisi `id`, UUID, judul, dan `customer_id`. Proses validasi backend hanya memilih identifier, status, jenis source, dan Department yang diperlukan. Snapshot harga, total, modal, cost, dan margin tidak dikirim.
- Reference tidak memberi Quotation listing/detail penuh, release, edit, delete, restore, atau akses endpoint kalkulasi. Direct URL tetap memakai policy normal. Tidak ada cakupan lintas Department massal.

## Bukti Department Historis

- Assignment Quotation historis tetap terbatas pada permission khusus `quotations.assign_historical_department`, record Draft tanpa dependency downstream, serta scope Department actor.
- Bukti struktural harus berasal dari source calculation yang memiliki Department Sales eksplisit; untuk tipe `source_calculation`, referensi harus sama dengan UUID source tersebut. Source dan Department target diverifikasi ulang di backend.
- Bukti `external_document` memerlukan referensi dan `manual_review_confirmed` dari actor yang memiliki permission assignment. Source calculation tetap harus mempunyai Department eksplisit yang sesuai. Free-text `reason` hanya menjelaskan keputusan, bukan bukti ownership.
- Audit menyimpan tipe bukti, referensi, alasan, actor, dan Department assignment. Tidak ada assignment/backfill pada data development.
- Tidak dibuat jalur assignment Department untuk kalkulasi historis pada fase ini. Semua kalkulasi lama tetap NULL sampai ada bukti dan workflow assignment yang ditinjau tersendiri.

## Migration, Flag, dan Permission

- Flag terpusat tetap `QUOTATION_DEPARTMENT_OWNERSHIP_ENABLED`, default `false`, mencakup Quotation dan kedua jenis kalkulasi.
- Flag `false` tidak memeriksa atau menanyakan kolom ownership baru. Flag `true` membutuhkan kolom Quotation, Trucking, dan Trading; schema yang belum lengkap menghasilkan respons aman/fail-closed.
- Migration lokal yang diperlukan berurutan: `2026_12_09_090000_add_quotation_department_ownership`, lalu `2026_12_09_100000_add_calculation_department_ownership`.
- Automated testing memakai `trustindo_ai_test`; migration kalkulasi baru diterapkan hanya di database test itu. Database development tidak dimigrasi atau diseed.
- Development read-only check: database `trustindo_ai`, 68 migration terpasang, dua migration ownership di atas masih pending, flag `false`. Email verification tetap `false`; password recovery tetap `admin_assisted`.
- Role grants development tidak berubah: Super Admin 112, Admin 79, User 58. Tidak ada permission role yang diperluas otomatis. Permission assignment historis Quotation tetap memerlukan grant eksplisit terpisah; seeder rutin tidak dijalankan.
- Neon Operational manifest tetap 66/66. Kedua migration ownership bersifat lokal dan tidak dimasukkan ke allowlist Neon.

## Regression dan Quality Gates

Database test yang digunakan diverifikasi efektif sebagai `trustindo_ai_test` / `trustindo_app`. Fixture sintetis dan write testing hanya dilakukan pada database test.

| Pemeriksaan                                                             | Hasil                                                                                                     |
| ----------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| Focused PostgreSQL regression                                           | PASS, 68/68; 725 assertions                                                                               |
| Full PostgreSQL regression working tree                                 | PASS, 664 ditemukan; 662 lulus, 2 skipped, 0 gagal; 6.453 assertions                                      |
| Full isolated PostgreSQL regression dari HEAD tanpa perubahan QMS lokal | PASS, 663 ditemukan; 661 lulus, 2 skipped, 0 gagal; 6.452 assertions                                      |
| Delta terhadap baseline                                                 | +8 test pada working tree dan isolated candidate; selisih satu test antara keduanya adalah test QMS lokal |
| Pint                                                                    | PASS                                                                                                      |
| PHPStan                                                                 | PASS, 0 error                                                                                             |
| TypeScript                                                              | PASS                                                                                                      |
| `npm run check`                                                         | PASS, 295 file format dan 209 file lint                                                                   |
| Frontend build                                                          | PASS                                                                                                      |
| Neon Operational migration checksum                                     | PASS, 66/66                                                                                               |
| `git diff --check`                                                      | PASS                                                                                                      |
| Provisioner credential-isolation self-test                              | PASS; mock values, tanpa database/cloud                                                                   |
| Secret scan tersanitasi                                                 | PASS; tidak ada JWT-shaped credential pada tracked/untracked source yang diperiksa                        |
| Environment ignore                                                      | PASS; `.env` dan `.env.testing` tetap di-ignore                                                           |

Kandidat isolated dibuat dari arsip HEAD dan menerima hanya perubahan Phase 7D.7B.2/7D.7B.2A, termasuk satu route Quotation yang diperlukan. Perubahan QMS lokal tidak dimasukkan. Asset build dan regression isolated menggunakan database test.

## Browser Verification

Browser automation tidak tersedia pada sesi ini. Tidak ada klaim visual walkthrough atau JavaScript-console verification. Checklist manual sebelum aktivasi:

1. Buat kalkulasi Trucking dan Trading sebagai User, Admin, dan Super Admin; periksa Department yang tersimpan dan penolakan request Department yang dimanipulasi.
2. Ubah Position creator setelah kalkulasi dibuat; pastikan Department ownership dan snapshot tidak ikut berubah.
3. Buat Quotation dari source yang Department-nya cocok; pastikan source historis NULL dan mismatch ditolak.
4. Masuk sebagai User OPS yang memiliki Schedule permission dan buka pilihan Quotation; pastikan hanya referensi Trucking Released yang eligible tampil.
5. Buat Schedule tanpa Customer PO dengan Customer yang cocok; pastikan detail Schedule hanya menampilkan reference fields yang terbatas.
6. Coba direct URL Quotation dan endpoint kalkulasi dengan akun OPS; pastikan authorization normal menolak akses penuh.
7. Uji historical assignment dengan UUID source, referensi eksternal tanpa review, dan review eksplisit; periksa audit trail.

## Risiko dan Aktivasi Lokal

- Aktivasi lokal masih memerlukan penerapan dua migration berurutan dan review/grant terpisah untuk permission assignment historis bila fitur itu akan dipakai. Jangan mengaktifkan flag sebelum kedua migration berhasil tersedia.
- Tidak ada data development yang diubah, tidak ada historical backfill, role grants tidak berubah, dan tidak ada migration/seeder development yang dijalankan.
- Browser walkthrough dan formal business-owner review masih diperlukan sebelum aktivasi operasional.
- Credential incident Vercel OIDC tetap **OPEN**. Pemeriksaan repository tidak menemukan token berbentuk JWT dan file environment tetap di-ignore; expiry tidak diverifikasi dan tidak ada bukti token dicabut/dirotasi. Pemilik akun perlu mencabut atau merotasi token melalui kanal Vercel yang berwenang. Tidak ada akses cloud atau perubahan remote dilakukan.

## Status

**IMPLEMENTED — NOT ACTIVATED.** Implementasi dan quality gates otomatis lulus. Aktivasi development menunggu migration lokal yang disetujui, walkthrough browser/manual, serta penyelesaian review credential dan business-owner.

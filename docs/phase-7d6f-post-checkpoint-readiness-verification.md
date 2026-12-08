# TRUSTINDO AI — Phase 7D.6F Post-Checkpoint Readiness Verification

**Tanggal verifikasi:** 7 Desember 2026
**Status Phase 7D.7A:** **NOT READY**

## Ringkasan

Checkpoint Phase 7D.6E dan baseline migration/grant/configuration terverifikasi. Perubahan QMS lokal dan tiga dokumen ERD/PRD masih tersedia, index tetap bersih, serta tidak ada migration, seeder, atau perubahan data development yang dijalankan oleh verifikasi ini.

Phase 7D.7A belum siap karena walkthrough browser belum lengkap; tombol controlled reactivation tidak selaras dengan hasil policy pada fixture test; dan keadaan runtime development berbeda dari laporan checkpoint sebelumnya (satu akun memerlukan access review serta terdapat tiga dokumen tambahan). Selisih ini tidak diubah dan memerlukan konfirmasi pemilik data. Status pencabutan token Vercel di sisi layanan juga belum diketahui.

## Checkpoint dan working tree

- Branch: `raska`.
- HEAD: `fea427883dd9a1dcac9191e7b8e3e3359a8acae3` (sesuai checkpoint Phase 7D.6E yang ditetapkan).
- Index: bersih.
- Working tree tetap memiliki tujuh path perubahan QMS lokal yang sudah ada sebelum tugas ini: dua file QMS dihapus, dua dokumen QMS berubah, serta perubahan bersama pada `routes/web.php` dan dua feature test QMS. Tiga dokumen ERD/PRD yang belum dilacak tetap tersedia: `docs/ERD-TRUSTINDO-AI.mmd`, `docs/ERD-TRUSTINDO-AI.svg`, dan `docs/PRD-TRUSTINDO-AI.md`.
- Tidak ada perubahan terhadap file QMS atau ERD/PRD selama verifikasi. Satu-satunya file baru dari tugas ini adalah laporan ini.

## Baseline development — pemeriksaan read-only

Koneksi efektif diverifikasi sebagai PostgreSQL lokal `trustindo_ai`, user `trustindo_app`, melalui Unix socket lokal; `DB_URL` kosong. Seluruh query database di bagian ini bersifat `SELECT`.

| Pemeriksaan                                    |                                               Hasil aktual |
| ---------------------------------------------- | ---------------------------------------------------------: |
| Migration development                          |                                          68 Ran, 0 Pending |
| Neon Operational manifest                      | 66 hash terdaftar; 66/66 cocok dengan file migration lokal |
| Permission Super Admin                         |                                                        112 |
| Permission Admin                               |                                                         79 |
| Permission User                                |                                                         58 |
| `BUSINESS_DATA_LIFECYCLE_ENABLED`              |                                                      aktif |
| `EMAIL_VERIFICATION_ENABLED`                   |                                                   nonaktif |
| `PASSWORD_RECOVERY_MODE`                       |                                           `admin_assisted` |
| Soft-deleted user                              |                                                          0 |
| Akun yang memerlukan restoration/access review |                                                          1 |
| User-module allowlist rows                     |                                                         14 |
| User-Department scope rows                     |                                                          3 |

Kelima tabel lifecycle (`quotations`, `vendor_quotations`, `vendor_purchase_orders`, `purchase_requests`, dan `operational_schedules`) memiliki schema soft-delete yang sudah diterapkan.

### Selisih terhadap laporan checkpoint 7D.6E

Laporan checkpoint mencatat 0 akun restoration review dan 8 dokumen pada lima tabel lifecycle. Kondisi saat verifikasi mencatat 1 akun restoration review serta 11 dokumen: Quotation 1, Vendor Quotation 1, Vendor PO 2, Purchase Request 7, Schedule 0. Semuanya memiliki `deleted_at` kosong. Jadi jumlah dokumen bertambah tiga sejak baseline laporan, tanpa soft-delete.

Verifikasi ini tidak mengubah akun, role assignment, grant, maupun dokumen development. Asal dan otorisasi perubahan yang membuat selisih tersebut tidak dapat ditentukan dari pemeriksaan read-only ini; konfirmasi pemilik data diperlukan sebelum menganggap baseline data development stabil.

## Credential exposure closure

- `.env` dan `.env.local` tetap di-ignore oleh Git.
- Pencarian lokal tidak menemukan assignment `VERCEL_OIDC_TOKEN=` pada file kerja non-log/non-vendor/non-node_modules; pencarian tracked files pada checkpoint juga tidak menemukan JWT berbentuk token.
- Variabel token masih ada di `.env.local` lokal yang di-ignore. Payload JWT didekode secara lokal saja untuk memeriksa `exp`; nilai token tidak ditampilkan atau digunakan. Waktu kedaluwarsa tercatat **2026-11-17 04:47:29 UTC**, sehingga token sudah tidak berlaku berdasarkan klaim expiry pada 7 Desember 2026.
- Tidak ada akses ke Vercel/cloud, rotasi, atau pencabutan token. Status pencabutan di sisi Vercel **tidak diketahui**; expiry tidak membuktikan server-side revocation.
- Tindakan pemilik akun: hapus token usang dari `.env.local`; melalui alur akun Vercel yang disetujui, periksa status dan cabut/rotasi jika token atau sesi terkait masih terdaftar/berisiko. Jangan membagikan token dalam chat atau log.

## Browser walkthrough

Chrome tersedia. Walkthrough parsial dijalankan pada server lokal port terpisah dengan `APP_ENV=testing`, database eksplisit `trustindo_ai_test`, dan akun/Department sintetis. Database development tidak digunakan untuk login atau tindakan browser. Tidak ada klaim bahwa regression HTTP menggantikan inspeksi visual.

| Area                                  | Status              | Bukti                                                                                                                                                                                                                                                                                                                                                                         |
| ------------------------------------- | ------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Login                                 | PASS visual         | Halaman tampil dan memuat link “Lupa Password?”.                                                                                                                                                                                                                                                                                                                              |
| Lupa Password                         | PASS visual         | Halaman `admin_assisted` menampilkan instruksi Super Admin dan tombol “Kembali ke Login”.                                                                                                                                                                                                                                                                                     |
| Initial password change               | PASS parsial visual | Halaman tampil; setelah reset sintetis, login mengarahkan ke initial password dan penggantian berhasil.                                                                                                                                                                                                                                                                       |
| User Management dan akses Super Admin | PASS visual         | Daftar dua fixture tampil, dengan aksi yang sesuai role.                                                                                                                                                                                                                                                                                                                      |
| Administrative password reset         | PASS parsial        | Dialog tampil; reset sintetis berhasil, `session_version` target naik menjadi 1, status wajib ganti password aktif, dan satu audit event tercatat. Sesi target yang sudah aktif tidak disiapkan sebelum reset sehingga invalidasi sesi aktif belum diverifikasi end-to-end di browser.                                                                                        |
| Account deletion                      | PASS pada fixture   | Dialog menjelaskan soft delete dan penghapusan akun sintetis berhasil.                                                                                                                                                                                                                                                                                                        |
| Account restoration                   | PASS pada fixture   | Dialog menjelaskan pemulihan nonaktif; akun sintetis pulih dan tetap nonaktif.                                                                                                                                                                                                                                                                                                |
| Controlled reactivation               | BLOCKED             | Setelah fixture diberi role User, Department SALES, Position aktif, dan module allowlist `sales`, pemeriksaan policy CLI menghasilkan izin; namun halaman detail browser mengirim `canReactivate=false` dan tidak menampilkan aksi “Aktifkan kembali”. Tidak ada request reaktivasi yang dipaksakan. Perlu diagnosis perbedaan authorization/runtime sebelum fase berikutnya. |
| Admin module dan Department scope     | NOT TESTED          | Belum ada fixture Admin dengan kombinasi module allowlist dan Department scope untuk walkthrough visual.                                                                                                                                                                                                                                                                      |
| User module restrictions              | NOT TESTED          | Login sintetis tanpa permission bisnis berakhir di halaman tanpa akses modul; pembatasan per modul/Department belum diuji dengan set permission yang lengkap.                                                                                                                                                                                                                 |
| Delete/Restore Quotation              | NOT TESTED          | Belum ada fixture dokumen draft sintetis.                                                                                                                                                                                                                                                                                                                                     |
| Delete/Restore Vendor Quotation       | NOT TESTED          | Belum ada fixture dokumen draft sintetis.                                                                                                                                                                                                                                                                                                                                     |
| Delete/Restore Vendor PO              | NOT TESTED          | Belum ada fixture dokumen draft sintetis.                                                                                                                                                                                                                                                                                                                                     |
| Delete/Restore Purchase Request       | NOT TESTED          | Belum ada fixture dokumen draft sintetis.                                                                                                                                                                                                                                                                                                                                     |
| Delete/Restore Schedule               | NOT TESTED          | Belum ada fixture dokumen draft sintetis.                                                                                                                                                                                                                                                                                                                                     |

### Checklist manual yang masih diperlukan

Lakukan pada lingkungan test terisolasi dengan akun dan dokumen sintetis, lalu catat URL/role, tindakan, hasil visual, dan status akhir:

1. Admin dengan dua module allowlist dan dua Department scope: verifikasi sidebar, dashboard, daftar/detail bisnis yang diizinkan, serta penolakan pada modul dan Department di luar scope.
2. User pada Department yang diberi izin: verifikasi modul yang diizinkan muncul dan modul/record Department lain tetap tertolak.
3. Selesaikan diagnosis controlled reactivation: akses valid harus menampilkan aksi yang benar; akses tidak valid harus tetap ditolak. Verifikasi sesi login lama dicabut setelah reaktivasi.
4. Untuk masing-masing Quotation, Vendor Quotation, Vendor PO, Purchase Request, dan Schedule, buat fixture draft yang eligible dan satu kondisi yang tidak eligible. Verifikasi Delete hanya muncul/berhasil untuk record yang memenuhi policy; verifikasi Restore mengembalikan record yang eligible.
5. Ulangi walkthrough sesi reset password dengan target yang sedang login saat Super Admin mereset, lalu buktikan sesi lama ditolak dan login baru mewajibkan initial password change.

Jangan menjalankan langkah tersebut pada `trustindo_ai` atau menghapus dokumen development.

Fixture browser di `trustindo_ai_test` telah dinonaktifkan dan seluruh kredensialnya dirotasi ke nilai acak yang tidak disimpan. Role, grant, Department, Position, module allowlist, dan scope sintetis telah dilepas. Dua record user sintetis tetap tersimpan nonaktif karena audit trail database bersifat append-only; audit event pengujian dipertahankan. Tidak ada fixture tersebut pada database development.

## Runtime safety dan workflow

- Tidak ada migration, seeder, grant, role assignment, perubahan akun, atau perubahan dokumen development yang dilakukan.
- Migration development tidak memiliki pending migration; grant role sama dengan baseline.
- Tidak ada schema mismatch yang ditemukan dari pemeriksaan migration/schema yang diminta.
- GET login, Lupa Password, dan User Management pada server test setelah konfigurasi test valid merespons normal. Satu startup awal server test menghasilkan HTTP 500 karena panjang `APP_KEY` sintetis yang tidak valid; konfigurasi test diperbaiki sebelum walkthrough, dan ini bukan pemeriksaan terhadap development runtime.
- Tidak dilakukan pemeriksaan menyeluruh atas seluruh route development; karenanya “tidak ada HTTP 500 di seluruh aplikasi” belum dapat dinyatakan.
- Existing business workflow didukung regression baseline checkpoint, tetapi browser walkthrough untuk alur dokumen belum selesai.

## Blocker dan kesiapan Phase 7D.7A

1. Selesaikan penyebab `canReactivate=false` pada halaman meskipun pemeriksaan policy terhadap fixture valid mengizinkan reaktivasi; buktikan alur UI/API secara konsisten tanpa bypass.
2. Selesaikan checklist visual yang tertunda, khususnya Admin/User scope dan Delete/Restore untuk kelima tipe dokumen.
3. Konfirmasikan apakah satu akun restoration review dan tiga dokumen tambahan sejak laporan checkpoint merupakan perubahan development yang diotorisasi. Tidak ada perubahan yang dilakukan untuk menyelaraskan data.
4. Pemilik akun perlu menuntaskan tindak lanjut token Vercel dan menyatakan status server-side revocation/rotation melalui kanal yang disetujui.

**Keputusan: NOT READY untuk Phase 7D.7A.** Baseline code, migrations, configuration, dan grants terverifikasi, tetapi blocker runtime/visual dan selisih data di atas belum ditutup. Phase 7D.7A belum dimulai.

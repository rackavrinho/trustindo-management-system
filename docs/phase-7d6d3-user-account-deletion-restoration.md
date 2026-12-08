# TRUSTINDO AI — Phase 7D.6D.3

## Status

**READY untuk review checkpoint Phase 7D.6E.** Implementasi belum diaktifkan pada database development: migration belum dijalankan, tidak ada akun yang dihapus/dipulihkan, dan tidak ada seeder, grant, atau perubahan data development. Browser walkthrough masih perlu dilakukan pada fase aktivasi lokal.

## Baseline dan batas perubahan

- Branch `raska`, HEAD `b21cdeb04efed8eaa5df34a76ea9bdee175f709b`; tidak ada checkpoint Phase 7D.6E.
- Working tree berisi 145 entri sebelum fase ini dan index kosong. Perubahan QMS lokal serta dokumen ERD/PRD dan laporan sebelumnya dipertahankan.
- PostgreSQL development diperiksa read-only: `trustindo_ai`, `trustindo_app`; 65 migration tercatat dan belum ada kolom `deleted_at` atau `restoration_review_required`.
- Grant runtime tetap Super Admin 102, Admin 69, User 58. Tidak ada permission catalogue atau role grant yang diubah.
- Automated test diarahkan eksplisit ke `trustindo_ai_test`, user `trustindo_app`, driver `pgsql`, socket `/var/run/postgresql`, dan `DB_URL` kosong. Test memigrasikan database test saja.

## Implementasi

Migration additive `2026_12_07_120000_add_soft_deletes_to_users_table.php` menambahkan `deleted_at` nullable dan `restoration_review_required` default false. Tidak ada migration historis yang diubah. `down()` menolak menghapus dukungan soft delete jika masih ada akun terhapus atau akun yang menunggu review. Manifest checksum kini mencakup 66 migration.

`User` memakai Laravel `SoftDeletes`. Daftar aktif memakai query normal; tab **Terhapus** memakai `onlyTrashed()`. Search dan pagination tetap tersedia. Akun terhapus tidak muncul pada query user aktif yang digunakan login, password broker, pemilihan assignee, atau penugasan baru. Unique email tetap berlaku atas seluruh baris termasuk soft-deleted; validasi pembuatan akun memberi arahan untuk memulihkan akun lama.

Halaman User Management menambahkan tab **Daftar Pengguna** dan **Terhapus**, aksi ikon Hapus Akun dan Pulihkan Akun, serta dialog konfirmasi berisi nama, email, role, konsekuensi tindakan, password Super Admin saat ini, loading state, dan feedback. Password hanya berada di state form saat dialog terbuka dan tidak dikirim ke log atau browser storage.

Hapus dan pulihkan menggunakan permission lifecycle existing `users.deactivate` dan `users.reactivate`. Policy membatasi tindakan pada Super Admin aktif dan target dengan tepat satu role bisnis `admin` atau `user`; self-delete, Super Admin, role legacy/sintetis, Admin, User, dan guest ditolak. Tidak dibuat permission baru dan tidak ada grant otomatis.

Hapus akun dijalankan dalam transaction dengan row lock dan pemeriksaan ulang password serta policy. Proses menonaktifkan akun, menaikkan `session_version`, merotasi `remember_token`, menghapus password-reset token, kemudian mengisi `deleted_at`. Account ID, password, email verification, 2FA, role, Position, module allowlist, Department scope, pivot, dokumen, dan audit tetap utuh. Foreign key database tetap mengacu pada user yang sama; penghapusan soft tidak memicu cascade. Pemeriksaan schema menemukan 42 foreign-key kolom yang menunjuk ke `users`, termasuk audit, role/scope, dokumen transaksi, approval, HRGA, QMS, dan assignment.

Pulihkan mengosongkan `deleted_at` pada record yang sama, mempertahankan seluruh assignment/credential, mencabut token reset, merotasi remember token, menaikkan versi sesi, serta menetapkan akun **nonaktif** dengan `restoration_review_required=true`. Policy reaktivasi menolak aktivasi sampai konfigurasi akses valid: role bisnis tunggal, allowlist module telah dikonfigurasi, Position/Department aktif dan cocok bila diperlukan, serta setiap Department scope aktif dan sejalan dengan module allowlist. Akun Admin tanpa Department utama tetap dapat memakai jabatan manual dan scope eksplisit. Flag review dibersihkan hanya oleh lifecycle reaktivasi yang lolos policy.

Relasi `belongsTo(User)` yang merepresentasikan pembuat, reviewer, peminta, penerima, approver, atau identitas historis memakai `withTrashed()` secara lokal agar nama pada dokumen/audit terdahulu tetap dapat ditampilkan. Tidak ada `withTrashed()` global pada autentikasi atau pilihan user aktif. Relasi audit actor juga menyertakan user terhapus agar aktor tetap dapat dikenali. Event `user.soft_deleted` dan `user.restored` hanya mencatat ID, status, hasil invalidasi sesi/token, waktu, dan aktor; tidak mencatat password, hash, reset token, atau data medis.

Soft-deleted user tidak ditemukan oleh provider login/session maupun password broker Fortify; administrative reset dan initial-password routes memakai model/query normal yang mengecualikan soft-deleted. Versi sesi dan remember token dicabut saat delete dan restore. Email verifikasi serta 2FA tidak diubah.

## File implementasi fase ini

- Backend: `app/Models/User.php`, `app/Models/AuditLog.php`, seluruh model dengan relasi historis `belongsTo(User::class)`, `app/Policies/UserPolicy.php`, `app/Http/Controllers/UserManagementController.php`, `app/Http/Controllers/AuditLogController.php`, `app/Services/AuditLogService.php`, `app/Http/Requests/Settings/DeleteUserAccountRequest.php`, `app/Http/Requests/Settings/RestoreUserAccountRequest.php`, `app/Http/Requests/Employees/StoreEmployeeRequest.php`, dan `routes/web.php`.
- Database: `database/migrations/2026_12_07_120000_add_soft_deletes_to_users_table.php` dan `scripts/neon-demo-migrations.sha256`.
- Frontend: `resources/js/pages/settings/users/index.tsx` dan `resources/js/components/employee-form.tsx`.
- Regression: `tests/Feature/Users/UserAccountDeletionRestorationTest.php`.
- Laporan: `docs/phase-7d6d3-user-account-deletion-restoration.md`.

## Pengujian dan quality gates

Baseline sebelum fase: full 619 discovered (617 passed, 2 skipped), isolated 618 (616 passed, 2 skipped), focused 216 (214 passed, 2 skipped), checksum 65/65.

Hasil fase final:

- Focused deletion/restoration: **9/9 passed, 96 assertions**.
- Full PostgreSQL regression: **628 discovered, 626 passed, 2 skipped, 0 failed; 6,043 assertions**.
- Full isolated regression: **627 discovered, 625 passed, 2 skipped, 0 failed; 6,014 assertions**.
- Discovery bertambah 9 dari baseline full 619 dan baseline isolated 618.

Isolated snapshot mengembalikan route QMS foundation yang memang dihapus pada working tree lokal untuk mencerminkan checkpoint pembanding. Percobaan snapshot pertama menemukan empat 404 akibat route itu belum disalin; route dipulihkan hanya di snapshot `/tmp`, lalu suite final isolated lulus. Tidak ada hunk QMS lokal yang dipulihkan, dihapus, atau diubah pada repository; perubahan `routes/web.php` fase ini menambahkan endpoint user lifecycle di dalam auth group yang sudah ada.

Pemeriksaan focused meliputi otorisasi, password saat ini, role protected, sesi/token, daftar aktif/terhapus, email uniqueness, integritas audit/role/scope/module/2FA, restore nonaktif, review sebelum reaktivasi, dan replay hapus/pulihkan. Operasi delete/restore memakai row lock; replay request setelah operasi pertama diuji untuk memastikan tidak terjadi penghapusan ganda atau audit ganda. Stress test paralel banyak worker tidak dijalankan.

Quality gates: Pint **PASS**; PHPStan **PASS, 0 error**; TypeScript **PASS**; `npm run check` **PASS** (281 formatted, 208 linted); frontend build **PASS** (2.441 modules); migration checksum **66/66 PASS**; `git diff --check` **PASS**; provisioner credential-isolation self-test **PASS** (mock only, no DB connection); secret-pattern scan **0 hit pada 175 file teks** (environment lokal dikecualikan). Browser visual verification tidak tersedia pada sesi ini.

## Aktivasi lokal dan tindak lanjut

Migration belum dijalankan sesuai batas fase. Aktivasi lokal memerlukan persetujuan fase berikutnya, kemudian jalankan migration additive pada development; jangan jalankan seeder. Setelah itu, verifikasi dengan akun sintetis: hapus oleh Super Admin dengan password saat ini, pastikan login/reset ditolak dan riwayat tetap tampil, pulihkan sebagai nonaktif, tinjau role/module/Department/Position/scope, lalu aktifkan melalui aksi lifecycle existing. Tidak perlu mengubah grant runtime.

Tidak ada staging, commit, push, deployment, akses Neon/production, atau Database Clean Reset pada fase ini.

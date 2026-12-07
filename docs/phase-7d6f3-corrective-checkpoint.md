# TRUSTINDO AI — Phase 7D.6F.3 Corrective Checkpoint

**Tanggal:** 7 Desember 2026
**Branch / checkpoint acuan:** `raska` / `fea427883dd9a1dcac9191e7b8e3e3359a8acae3`

## Ringkasan

Perbaikan Phase 7D.6F.1 dan 7D.6F.2 siap untuk checkpoint lokal. Kandidat dibuat dari checkpoint 7D.6E bersih ditambah patch staged eksplisit, tanpa perubahan QMS lokal dan dokumen ERD/PRD. Candidate regression dan seluruh quality gates lulus. Tidak ada migration, seeder, atau perubahan pada data development.

## Implementasi yang dikoreksi

- **Account reactivation (7D.6F.1):** pemeriksaan access review memakai data Position/Department lengkap; capability UI dan policy backend selaras; akun restore tetap nonaktif sampai role, module access, jabatan dan Department scope lolos pemeriksaan. Reaktivasi tetap aksi Super Admin yang diaudit dan session/login lifecycle tetap berlaku.
- **Delete/Restore:** policy memuat atribut ownership, Department, parent integrity, release dan trashed state yang dibutuhkan sebelum menghitung capability. User tidak mendapat Delete/Restore; lifecycle dan downstream dependency tetap divalidasi. Label Quotation mengikuti status aktual.
- **Dashboard (7D.6F.2):** Dashboard tersedia untuk akun aktif tanpa entri Dashboard di business module allowlist. Ini tidak menambah akses bisnis: data tetap difilter oleh module allowlist, Department aktif/scope, assignment dan permission yang berlaku. Login dan initial-password redirect menuju Dashboard.
- **Quotation shared visibility:** pembacaan bersama hanya di Department SALES aktif yang dapat divalidasi. Shared reader hanya menerima metadata; kalkulasi sumber dan snapshot sensitif, release, edit, Customer PO reference, Delete dan Restore tetap memakai authorization tersendiri. Record tanpa Department terklasifikasi tidak dibuka kepada User/Admin.

## Review Department Quotation

Tabel/model Quotation saat ini **tidak memiliki `department_id`**. `QuotationService` membuat record dengan `created_by` actor, relasi ke satu kalkulasi sumber, dan snapshot kalkulasi/harga. Kalkulasi sumber juga tidak menyimpan Department eksplisit. Untuk shared visibility saat ini, Department diturunkan dari Position aktif milik pembuat Quotation; bukan dari nama Customer atau role pembuat. Tidak ditemukan alur assignment Department eksplisit pada Quotation.

Karena itu Super Admin tanpa Department dapat membuat Quotation, tetapi record tersebut tidak memiliki Department yang bisa diverifikasi untuk dibagikan kepada User/Admin. Super Admin tetap dapat melihatnya. Quotation development yang menjadi temuan sebelumnya tidak diubah atau di-assign.

**Rekomendasi follow-up terpisah:** sediakan Department assignment eksplisit pada proses pembuatan Quotation, simpan relasi Department pada record, dan validasi pilihan terhadap authority/scope actor serta Department sumber yang sah. Historical record tanpa Department tetap dibatasi untuk Super Admin/pemilik yang sudah terotorisasi sampai ada review dan assignment eksplisit yang sah. Jangan menebak dari Customer atau role. Fase checkpoint ini tidak menambah fitur atau migration.

## Pemeriksaan development read-only

Koneksi efektif terverifikasi sebagai PostgreSQL `trustindo_ai`, user `trustindo_app`, Unix socket `/var/run/postgresql`; `DB_URL` kosong. Pemeriksaan DB berupa SELECT atau `migrate:status` saja.

| Pemeriksaan                                                            |                       Hasil |
| ---------------------------------------------------------------------- | --------------------------: |
| Migration                                                              |           68 Ran, 0 Pending |
| Neon Operational manifest lokal                                        |  66 entri; hash cocok 66/66 |
| Permission Super Admin / Admin / User                                  |               112 / 79 / 58 |
| Lifecycle feature flag                                                 |                       aktif |
| Email verification / password recovery                                 | nonaktif / `admin_assisted` |
| User total / aktif / deleted / restoration review                      |              10 / 9 / 0 / 1 |
| User module allowlist / Department scope rows                          |                      14 / 3 |
| Quotation / Vendor Quotation / Vendor PO / Purchase Request / Schedule |           1 / 1 / 2 / 7 / 0 |
| Dokumen soft-deleted                                                   |                           0 |

Default Dashboard dievaluasi sebagai capability workspace untuk akun aktif, tanpa mengubah business allowlist maupun grant. Pemeriksaan tidak mengubah akun, role, grant, dokumen, atau Department development.

## Browser evidence

Tidak ada browser walkthrough baru yang diklaim dalam checkpoint ini. Bukti visual terdokumentasi pada laporan 7D.6F.1 dan 7D.6F.2, memakai browser lokal serta fixture sintetis di `trustindo_ai_test`:

- 7D.6F.1 mencatat PASS untuk Login, Lupa Password, initial password change, User Management, reset password administratif, delete/restore akun, access review/reactivation, login setelah reactivation, Admin multi-module/scope, penolakan User/Admin di luar scope, dan Delete/Restore Quotation, Vendor Quotation, Vendor PO, Purchase Request, serta Schedule. Tidak ditemukan HTTP 500 atau JavaScript error pada walkthrough final.
- 7D.6F.2 mencatat visual PASS untuk Dashboard ketiga role dan shared Quotation di scope SALES; detail sensitif disembunyikan dan record tanpa Department tidak tampak bagi User/Admin. Tombol lifecycle hanya muncul untuk role/kondisi yang lolos policy.
- Regression HTTP bukan pengganti bukti visual; hasil browser di atas mengacu ke walkthrough visual yang sudah dicatat pada laporan fase terkait.

## Working tree separation dan kandidat

Index semula bersih. Perubahan implementasi yang staged mencakup account reactivation, business lifecycle, Dashboard, Quotation authorization/visibility, tests terkait, dan tiga laporan 7D.6F/6F.1/6F.2. Total kandidat sebelum laporan ini: 26 file.

Perubahan yang tetap di luar staging:

- QMS lokal: penghapusan `app/Http/Controllers/QmsFoundationController.php` dan `resources/js/pages/qms/foundation.tsx`; perubahan `docs/phase-6b-qms-foundation-decisions.md`, `docs/phase-6e-qms-final-validation.md`, `routes/web.php`, `tests/Feature/QmsFoundationTest.php`, dan `tests/Feature/QmsProblemRecordTest.php`.
- Tiga dokumen ERD/PRD: `docs/ERD-TRUSTINDO-AI.mmd`, `docs/ERD-TRUSTINDO-AI.svg`, dan `docs/PRD-TRUSTINDO-AI.md`.
- Tidak ada environment file, authentication state, database backup, atau artifact test dalam kandidat. `.env` dan `.env.local` tetap di-ignore.

File bersama diperiksa. Perubahan `routes/web.php` adalah perubahan QMS saja dan tidak diperlukan oleh corrective patch, jadi file tersebut tidak di-stage. Test discovery pada working tree menghasilkan 645 nama; kandidat menghasilkan 644. Selisih tepat satu test, `QmsFoundationTest::it_does_not_expose_a_QMS_content_landing_page__users_enter_through_authorized_sidebar_links`, berasal dari perubahan/hunk QMS lokal yang dikecualikan. Tidak ada dependency QMS yang dibutuhkan kandidat. Seluruh regression kandidat menggunakan versi QMS dari HEAD dan lulus.

Candidate dibangun dari `git archive HEAD` lalu staged binary patch diterapkan di direktori terisolasi; dependency Composer disalin dan Node modules ditautkan. Build frontend dijalankan di candidate. Regression memakai koneksi eksplisit PostgreSQL `trustindo_ai_test` / `trustindo_app` melalui socket lokal, `DB_URL` kosong, konfigurasi `phpunit.pgsql.xml`. Kandidat tidak memakai `.env` development.

## Regression dan quality gates kandidat

| Pemeriksaan                                                                                | Hasil                                                            |
| ------------------------------------------------------------------------------------------ | ---------------------------------------------------------------- |
| Focused User Management/Auth/Initial Password/Dashboard/Workspace/Quotation/Delete-Restore | 201 ditemukan; 199 passed, 2 skipped, 0 failed; 1.631 assertions |
| Full isolated PostgreSQL regression                                                        | 644 ditemukan; 642 passed, 2 skipped, 0 failed; 6.303 assertions |
| Pint                                                                                       | PASS                                                             |
| PHPStan                                                                                    | PASS, 0 errors                                                   |
| TypeScript (`npm run types:check`)                                                         | PASS                                                             |
| `npm run check`                                                                            | PASS, 288 file format; 210 file tanpa lint warning/error         |
| Frontend build                                                                             | PASS                                                             |
| Development migration status                                                               | PASS, 68 Ran / 0 Pending; tidak menjalankan migration            |
| Neon Operational migration manifest                                                        | PASS, 66/66; tidak mengakses Neon                                |
| `git diff --cached --check`                                                                | PASS setelah trailing whitespace pada laporan fase dibersihkan   |
| Provisioner credential-isolation self-test                                                 | PASS, mock values saja; tanpa koneksi database                   |
| Secret scan kandidat                                                                       | 0 credential/token matches; nilai credential tidak ditampilkan   |
| Environment ignore                                                                         | `.env` dan `.env.local` tetap di-ignore                          |

## Credential exposure dan kesiapan

Laporan terdahulu mencatat `VERCEL_OIDC_TOKEN` lokal kedaluwarsa pada 17 November 2026 04:47:29 UTC. Expiry lokal bukan bukti revokasi server-side. Status pencabutan/rotasi di sisi Vercel tetap **tidak terverifikasi**. Pada checkpoint ini tidak ada token yang digunakan, tidak ada akses ke Vercel/Neon/production, dan tidak ada perubahan konfigurasi remote. Tindak lanjut pemilik akun tetap terbuka: verifikasi invalidasi/revokasi melalui kanal Vercel yang disetujui dan rotasi credential terkait bila diperlukan.

- **Local technical readiness:** READY untuk corrective checkpoint ini; kandidat regression dan quality gates lulus.
- **Credential incident:** OPEN; status revokasi penyedia belum diketahui.
- **Phase 7D.7A:** NOT READY sampai tindak lanjut credential oleh pemilik akun diverifikasi. Fase berikutnya tidak dimulai.
- **Production readiness:** NOT ASSESSED; tidak ada pemeriksaan atau deployment production.

## Commit dan keadaan akhir

Commit lokal dibuat setelah staged snapshot akhir dibangun ulang dan diverifikasi identik dengan patch kandidat. Detail commit, jumlah file, HEAD, status index, perubahan tersisa, dan jarak terhadap ref lokal dicatat pada hasil akhir Phase 7D.6F.3. Tidak ada push atau deploy.

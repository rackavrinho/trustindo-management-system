# Phase 7D.3 — Cross-Module Master Data Integrity Validation

**Tanggal:** 6 Desember 2026
**Branch / HEAD:** `raska` / `78cf645a1934bbb467fcf0b5228119d62a46a121`
**Audit acuan:** `docs/phase-7d1-master-data-referential-integrity-audit.md` dan `docs/phase-7d2-master-data-integrity-remediation.md`

## Ringkasan

Phase 7D.3 memeriksa bukti test dan implementasi lintas Customer, Supplier, Department/Position, User, Employee, HRGA, QMS, Fleet/Operational, Accounting, serta print preview. Tidak ditemukan coverage gap yang memerlukan test tambahan untuk kontrak yang sudah ditetapkan. Risiko snapshot dan identitas master yang belum menjadi kebijakan bisnis tidak dikunci ke perilaku baru.

Tidak ada perubahan source code atau test pada fase ini. Full regression Phase 7D.2 digunakan sebagai baseline, sebagaimana diizinkan: **567 discovered, 565 passed, 2 skipped, 0 failed, 5.264 assertions**. Focused Phase 7D.2: **365 passed / 3.258 assertions**, ditambah focused print preview **11 passed / 248 assertions**. Dua skipped adalah test registrasi karena fitur registrasi dinonaktifkan dalam konfigurasi Fortify.

Discovery dijalankan ulang dan tetap 567. Quality gates dijalankan pada fase ini dan semuanya PASS. Pemeriksaan database hanya read-only untuk memastikan target test; tidak ada test penulis dijalankan ulang karena tidak ada perubahan source/test sejak Phase 7D.2.

## Baseline dan keselamatan

- Branch `raska`, HEAD `78cf645a1934bbb467fcf0b5228119d62a46a121`; `origin/raska...HEAD` = `0 3`; staging area kosong.
- Perubahan QMS lokal dan dokumen ERD/PRD untracked tetap dipertahankan tanpa perubahan.
- Read-only query Laravel: `current_database() = trustindo_ai_test`, `current_user = trustindo_app`, host `/var/run/postgresql`, server address null (Unix socket), `DB_URL` kosong.
- Discovery: `./vendor/bin/pest -c phpunit.pgsql.xml --list-tests` → **567**.
- Test fixture/suite penulis tidak diulang karena D3 hanya menambah dokumentasi. Tidak ada perubahan pada test atau source sejak D2; hasil D2 dipakai sebagai hasil regression yang terakhir benar-benar dieksekusi.

## Cross-Module Integrity Matrix

| Domain/relasi                            | Aturan dan kontrol existing                                                                                                                                                                                                                                 | Bukti regression existing                                                                                                                                                                  | Hasil validasi / gap                                                                                                                               |
| ---------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| Customer → Trading/Trucking calculation  | Calculation menyimpan `customer_id` nullable untuk kompatibilitas record lama; snapshot input/hasil dilindungi dan recalculation membuat snapshot baru.                                                                                                     | `tests/Feature/Trading/TradingCalculationTest.php`; `tests/Feature/Quotations/QuotationTest.php`; `tests/Feature/Trucking/TruckingCalculationTest.php`.                                    | Customer dan nilai calculation tidak dihitung ulang dari master. Tidak ada mismatch yang terukur pada audit D1.                                    |
| Customer → Quotation                     | Quotation mengikat Customer dan tepat satu source calculation; validasi menolak Customer yang berbeda dengan source; Quotation menyimpan snapshot.                                                                                                          | `tests/Feature/Quotations/QuotationTest.php` (Customer mismatch, referensi sumber, scope, snapshot); `tests/Feature/Trading/TradingCalculationTest.php`.                                   | Invalid reference ditolak server-side; tidak perlu test duplikat.                                                                                  |
| Customer PO → Quotation                  | Pivot pasangan unique; service memeriksa Customer dan izin/source. Customer PO dan pivot quotation menyimpan snapshot relevan.                                                                                                                              | `tests/Feature/CustomerPurchaseOrders/CustomerPurchaseOrderTest.php` (customer mismatch, referensi, snapshot, invalid/duplicate link).                                                     | Relasi yang ada tetap; kardinalitas belum dianggap keputusan final client.                                                                         |
| Customer → Operational Schedule          | Schedule memakai FK Customer/Quotation/Fleet; quotation Trucking released dan Customer konsisten divalidasi; Customer PO tidak diwajibkan. Nama/kode Customer pada detail dibaca dari master aktif.                                                         | `tests/Feature/Operational/OperationalScheduleTest.php` dan `tests/Feature/Workflows/Phase4TruckingWorkflowTest.php`.                                                                      | FK dan authorization tersedia. Tidak ada snapshot Customer pada Schedule; apakah histori harus dibekukan masih keputusan bisnis.                   |
| Customer → Delivery Note                 | Jalur Trading memakai PO; jalur Operational memakai Schedule. Exactly-one-source constraint membedakan sumber. Customer dan source harus konsisten. Snapshot customer/PO/perjalanan disimpan.                                                               | `tests/Feature/DeliveryNotes/DeliveryNoteTest.php` (mismatch sumber, snapshot stabil setelah Customer/PO berubah, source Trading vs Operational).                                          | Snapshot yang telah tersedia dipertahankan; tidak ada jalur pencampuran sumber.                                                                    |
| Customer → Operational Reconciliation    | Rekonsil mengacu ke Customer dan pivot Delivery Note; Delivery Note Operational yang dipilih harus konsisten Customer. Detail/print mengambil nama/kode Customer dari master saat ini.                                                                      | `tests/Feature/Operational/OperationalReconciliationTest.php`; `tests/Feature/DocumentPrinting/TruckingDocumentPrintTest.php` (actual notes, Customer/scope, no mutation).                 | Referential mismatch dan authorization diuji. Snapshot Customer untuk rekonsil tidak tersedia; tidak ditambahkan tanpa keputusan bisnis.           |
| Customer → Customer Invoice              | Invoice menyimpan Customer/amount/snapshot sendiri; PO dan Reconciliation opsional, wajib dalam scope dan customer-consistent. Nominal Invoice tidak disalin dari Reconciliation.                                                                           | `tests/Feature/CustomerInvoices/CustomerInvoiceTest.php`; `tests/Feature/DocumentPrinting/TradingDocumentPrintTest.php`; `TruckingDocumentPrintTest.php`.                                  | Invalid Customer/PO/Reconciliation ditolak; reuse referensi dan alokasi nilai belum diatur.                                                        |
| Supplier → Vendor Quotation/PO           | FK Supplier, snapshot nama, Purchasing scope. Vendor Quotation→PO Supplier harus konsisten; delete Supplier yang direferensikan ditolak.                                                                                                                    | `tests/Feature/Purchasing/SupplierTest.php`; `VendorQuotationTest.php`; `VendorPurchaseOrderTest.php`.                                                                                     | Referensi berdasarkan ID; nama duplicate diperbolehkan. Tidak ditemukan kebutuhan constraint unique nama.                                          |
| Supplier/VPO → Goods Receipt             | GR hanya merujuk released VPO, Department sama, item harus berasal dari PO; quantity kumulatif dikunci untuk mencegah kelebihan/repeat race. FK dan item composite FK menjaga parent PO.                                                                    | `tests/Feature/Purchasing/VendorGoodsReceiptTest.php` (invalid PO/item, mismatch Department, partial/cumulative quantity, concurrency, legacy); `VendorPurchaseOrderTest.php`.             | Constraint/service mengamankan referensi dan atomicity; GR draft bukan bukti penerimaan resmi.                                                     |
| Supplier/VPO/GR → Vendor Invoice         | Satu tabel Vendor Invoice; Purchasing memilih Supplier ID, PO harus released/same Supplier, GR harus terkait salah satu PO; `supplier_id` nullable menjaga invoice legacy.                                                                                  | `tests/Feature/Purchasing/PurchasingVendorInvoiceTest.php`; `tests/Feature/Accounting/VendorInvoiceTest.php`; `tests/Feature/Purchasing/VendorGoodsReceiptTest.php`.                       | Test menolak Supplier berbeda meski nama sama, PO/GR tidak tersedia atau salah kait. Tidak ada automatic name match/backfill.                      |
| Vendor Invoice/PR → Payment Request      | Pivot pasangan unique dan FK RESTRICT; referensi hanya diberikan kepada aktor berizin. Payment Request menyimpan referensi tanpa mengubah status/nominal sumber.                                                                                            | `tests/Feature/Accounting/PaymentRequestTest.php` (valid/invalid, duplicate, atomicity, FK, repeat reference tanpa alokasi).                                                               | Jalur aman secara referensial. Pencegahan permintaan pembayaran ganda/alokasi nominal adalah keputusan bisnis terbuka.                             |
| User → Department/Position dan dokumen   | User memperoleh Department melalui Position; scope memeriksa akun, permission, serta master aktif. Dokumen menyimpan Department/creator FK dan/atau snapshot sesuai desain domain; update posisi tidak memindahkan `department_id` dokumen lama.            | `tests/Feature/Database/OrganizationRelationshipTest.php`; `tests/Feature/Customers/CustomerScopedAuthorizationTest.php`; suite purchasing, accounting, operational dan QMS terkait scope. | Authorization default-deny dan department assignment diuji. Aturan akses setelah perpindahan User lintas Department tetap memerlukan Business UAT. |
| Employee → HRGA                          | Attendance/Leave/Training/Medical/Asset merujuk Employee. Pencatatan baru memerlukan Employee aktif sesuai aturan fitur; record lama tetap bisa dibaca setelah Employee nonaktif. Asset custodian harus aktif dan sesuai Department ketika assignment baru. | `tests/Feature/HrgaEmployeeAdministrationTest.php`; `HrgaAttendanceLeaveTest.php`; `HrgaTrainingMedicalTest.php`; `HrgaCompanyAssetsTest.php`; `HrgaIntegrationTest.php`.                  | FK RESTRICT, department checks, deactivation/history, authorization termasuk Medical isolation telah diuji. Isi medical tidak diakses dalam audit. |
| Employee → Internal Audit/Problem Record | Auditor/responsible assignment baru dicek aktif dan department-consistent; unchanged historical assignment dipertahankan sesudah deactivation/transfer. Tidak ada auto-link Internal Audit→Problem Record.                                                  | `tests/Feature/QmsInternalAuditTest.php` (inactive history, transfer, scope); `QmsProblemRecordTest.php` (assignment, history, scope); QMS integration tests.                              | Tidak ada transfer otomatis atau relasi implisit. Authorization QMS terpisah dari HRGA/Medical.                                                    |
| Fleet Unit → Operational Schedule        | `unit_code` dan plate unik/canonical; Schedule mempunyai FK RESTRICT. Fleet bukan Company Asset dan tidak ada hubungan master Fleet pada Company Assets.                                                                                                    | `tests/Feature/Operational/FleetUnitTest.php`; `OperationalScheduleTest.php`; `HrgaCompanyAssetsTest.php` menguji isolasi dari Fleet.                                                      | Identitas dan authorization diuji. Tidak ada lifecycle nonaktif atau overlap prevention; belum merupakan aturan bisnis terkonfirmasi.              |

### Integritas referensial yang dibuktikan test/schema

- FK tervalidasi menjaga orphan references; FK `RESTRICT` dan test terkait menjaga master/dokumen sumber yang sedang dipakai.
- Unique constraint pada pivot mencegah pasangan dokumen identik dibuat dua kali; pivot tidak menetapkan larangan alokasi/reuse lintas pasangan.
- Form Request dan service menolak ID tidak ada, tidak terlihat, tidak diizinkan, beda Department/Customer/Supplier, atau tidak memenuhi status sesuai kontrak.
- Transaction test mencakup rollback saat audit gagal, referensi tidak valid, serta pembentukan draft dokumen atomik pada jalur utama.
- Nullable source/identity fields dipertahankan untuk record legacy; tidak ada backfill otomatis.
- Aggregate mismatch/orphan count database development pada D1 adalah nol. D3 tidak mengulang scan data atau menulis ke database development.

## Document Printing Security Verification

Assertion pada dua test print mempertahankan larangan tag mentah pada seluruh response. Pada verifikasi checkpoint D4, test mengekstrak elemen `data-page` JSON, memastikan payload script tidak memuat karakter `<` mentah, mendecode JSON dan memastikan nilai prop teks tidak berubah. Bentuk literal escape JSON tidak dibandingkan byte-per-byte karena response bisa mencakup SSR HTML sekaligus serialized page JSON.

Pada source React, catatan Delivery Note dan driver ditampilkan dengan interpolasi teks (`{document.notes}`, `{document.driver ?? '—'}`); pencarian tidak menemukan `dangerouslySetInnerHTML` di halaman dokumen. Pemeriksaan response menunjukkan payload page JSON tetap membawa data teks yang benar tanpa tag mentah; source review menunjukkan field diperlakukan sebagai teks. Ini bukan pengujian browser DOM. **Browser XSS test tidak dilakukan** dan tidak diklaim.

## Coverage Gap dan Batas Validasi

Tidak ditemukan gap test yang membenarkan penambahan test redundan untuk perilaku kontraktual saat ini. Area berikut adalah batas kebijakan/struktur yang belum diputuskan, bukan bug yang aman untuk dikunci test-nya:

- Nama/kode Customer dalam Schedule dan Operational Reconciliation berasal dari master saat ini; belum ada keputusan snapshot untuk field tersebut.
- Supplier legacy dapat tidak mempunyai `supplier_id`; nama ganda sah sehingga pencocokan otomatis tidak aman.
- Customer/Supplier/Fleet Unit belum memiliki lifecycle nonaktif yang seragam.
- Business policy terhadap histori dan akses setelah Employee/User pindah Department/Position belum final.
- Fleet scheduling overlap belum diblokir.
- Pivot/reference tidak mengalokasikan kuantitas atau nilai. Reuse masih mungkin sesuai perilaku existing.
- Beberapa konsistensi multi-FK dijamin service, bukan composite FK. Semua penulis baru harus memakai service yang sama dan validasi diuji.

Tidak ada test tambahan pada D3 karena coverage existing mencakup invalid references, mismatch, scope, snapshot yang sudah ada, FK restriction, legacy nullable, serta atomicity. Menambah test yang menetapkan perilaku belum disepakati berisiko mengubah asumsi menjadi kontrak.

## Business Decision Register

| Keputusan                      | Perilaku existing                                                                                                                               | Risiko jika tidak diputuskan                                                                                                          | Skenario Business UAT                                                                                                     | Rekomendasi teknis                                                                                                     | Dampak bila ditunda                                                                 | Prioritas sebelum deployment |
| ------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- | ---------------------------- |
| Supplier identity              | Relasi ID; nama duplikat diizinkan; invoice legacy dapat null `supplier_id`.                                                                    | Invoice supplier berbeda dapat berbagi nama; fingerprint legacy berbasis nama dapat false-collide.                                    | Buat dua Supplier bernama sama, catat invoice berbeda; identifikasi bukti yang membedakan badan usaha.                    | Putuskan supplier code/legal identifier; mapping legacy manual dan auditable, tanpa auto-match.                        | Potensi salah deteksi duplikat atau laporan vendor ambigu.                          | Tinggi                       |
| Customer historical snapshot   | Beberapa dokumen menyimpan snapshot; Schedule/Reconciliation menampilkan Customer master saat ini.                                              | Rename Customer mengubah label tampilan record lama pada dua domain.                                                                  | Ubah nama/kode setelah Schedule/Reconciliation dibuat, lalu bandingkan daftar/detail/print.                               | Putuskan current-master vs record-time snapshot; tambah snapshot hanya jika disetujui dan migrasi/backfill dirancang.  | Dokumen lama dapat tampil dengan identitas Customer terkini, bukan saat pencatatan. | Tinggi                       |
| Master data lifecycle          | Customer/Supplier/Fleet tidak punya status inactive; Dept/Position punya `is_active`; delete dibatasi FK.                                       | Master lama tetap dapat muncul pada selector karena tidak ada lifecycle domain, atau penghapusan diblokir tanpa prosedur operasional. | Referensikan master ke transaksi, lalu uji perlakuan saat tidak lagi digunakan.                                           | Konfirmasi owner dan aturan deactivate; hindari hard delete atas master terpakai.                                      | Pilihan master dapat menumpuk dan cleanup menjadi sulit.                            | Sedang                       |
| Department/Position transfer   | User Department berasal dari Position; Employee mempunyai Department/Position sendiri; record dokumen punya scope/ID dan snapshot sesuai modul. | Transfer dapat mengubah effective scope/label current master dan akses record lama.                                                   | Pindahkan User/Employee setelah membuat dokumen; periksa akses departemen lama/baru dan histori.                          | Tetapkan aturan akses historic ownership; pertahankan Department dokumen yang sudah dicatat.                           | Akses/histori mungkin berbeda dari ekspektasi operasional.                          | Tinggi                       |
| Employee assignment            | Assignment baru memakai Employee aktif dan validasi Department pada fitur terkait; record lama tetap terhubung ke Employee.                     | Transfer/deactivation dapat menyebabkan assignment lama tampak lintas Department saat relasi master dibaca.                           | Nonaktifkan/transfer Employee yang menjadi custodian, auditor, atau responsible party; pastikan perubahan tidak otomatis. | Tentukan apakah assignment lama dipertahankan, diganti manual, atau disimpan snapshot; tidak ada perpindahan otomatis. | Kepemilikan tanggung jawab lama dapat perlu ditafsirkan manual.                     | Sedang                       |
| Alokasi nominal                | Referensi Invoice/Payment Request tidak mengalokasikan total invoice.                                                                           | Jumlah yang diminta pada beberapa Payment Request dapat melampaui invoice tanpa sistem mengetahui saldo.                              | Referensikan satu invoice pada beberapa Payment Request dan bandingkan total nominal bisnis.                              | Bila dibutuhkan, desain allocation ledger dengan currency, lock, dan remaining balance setelah aturan disetujui.       | Risiko permintaan pembayaran berulang/over-allocation.                              | Tinggi                       |
| Alokasi kuantitas              | Goods Receipt kumulatif dibatasi terhadap item PO; alokasi invoice/delivery antar sumber belum umum.                                            | Reuse sumber dapat membuat jumlah dokumen turunan tidak dapat direkonsiliasi otomatis.                                                | Catat penerimaan parsial dan beberapa invoice/delivery pada item yang sama.                                               | Tetapkan unit, toleransi, pembatalan dan allocation model sebelum menambah constraint.                                 | Tidak ada perhitungan remaining quantity lintas semua dokumen.                      | Tinggi                       |
| Pencegahan pembayaran berulang | Payment Request hanya menyimpan referensi; tidak ada pembayaran aktual atau alokasi.                                                            | Invoice dapat direferensikan kembali oleh permintaan lain tanpa pemeriksaan saldo.                                                    | Buat dua Payment Request dengan invoice sama dan tentukan apakah reuse sah.                                               | Bisnis tentukan partial payment/reuse, lalu implementasikan unique/allocated amount sesuai kontrak.                    | Potensi permintaan pembayaran berulang tidak dapat dinilai otomatis.                | Tinggi                       |
| Pencegahan penagihan ganda     | Customer Invoice dapat merujuk PO/Reconciliation; nominal berasal dari Invoice tersimpan dan tidak dialokasikan ke Reconciliation.              | Sumber Reconciliation/PO dapat dipakai kembali tanpa saldo/alokasi yang mencegah tagihan ganda.                                       | Buat beberapa invoice terhadap sumber sama dan konfirmasi skenario partial/multi-invoice yang sah.                        | Tetapkan sumber billing serta allocation/consumption rule; jangan mengunci cardinality terlebih dahulu.                | Potensi over-billing dan review manual.                                             | Tinggi                       |

Prioritas di atas adalah rekomendasi risiko teknis untuk diskusi UAT, bukan keputusan atau persetujuan bisnis. Business UAT belum dilakukan.

## Hasil Regression dan Quality Gates

### Regression yang menjadi bukti

D3 tidak mengubah test/source sehingga memakai hasil terakhir Phase 7D.2:

- Discovery sebelumnya dan sekarang: **567 test**.
- Focused domain tests: **365 passed, 3.258 assertions**.
- Focused document print tests: **11 passed, 248 assertions**.
- Full PostgreSQL suite: **565 passed, 2 skipped, 0 failed, 5.264 assertions**.
- Skipped: dua test registrasi pada `tests/Feature/Auth/RegistrationTest.php`, karena registration feature tidak aktif pada `config/fortify.php`.

Full suite tidak dijalankan ulang pada D3; test/source tidak berubah sejak run tersebut. Dalam D4, dua assertion diperkuat setelah focused rerun menemukan bahwa exact escape-string expectation tidak stabil lintas bentuk response Inertia/SSR. Setelah perubahan test D4:

- Focused print preview: **11 passed, 252 assertions**.
- Full PostgreSQL regression: **567 discovered, 565 passed, 2 skipped, 0 failed, 5.268 assertions**.
- Dua skipped tetap test registrasi yang tidak aktif di konfigurasi Fortify.

### Quality gates yang dijalankan pada D3

- `composer lint:check` (Pint): PASS.
- `composer types:check` (PHPStan): PASS, 0 error.
- `npm run check`: PASS, format/lint.
- `npm run types:check` (TypeScript): PASS.
- `npm run build`: PASS.
- `git diff --check`: PASS.
- `cd database/migrations && sha256sum -c ../../scripts/neon-demo-migrations.sha256`: **62/62 PASS**.
- `php scripts/provision-neon-demo-admin.php --self-test-credential-isolation`: PASS; mock-only, tidak membuat koneksi database/Neon.

## Kandidat File Checkpoint Phase 7D.4

File khusus validasi master data yang relevan untuk checkpoint berikutnya:

- `docs/phase-7d1-master-data-referential-integrity-audit.md`
- `docs/phase-7d2-master-data-integrity-remediation.md`
- `docs/phase-7d3-cross-module-integrity-validation.md`
- `tests/Feature/DocumentPrinting/TradingDocumentPrintTest.php`
- `tests/Feature/DocumentPrinting/TruckingDocumentPrintTest.php`

Kandidat ini harus ditinjau ulang dengan Git inventory sebelum staging. Jangan memasukkan perubahan QMS lokal atau tiga dokumen ERD/PRD ke checkpoint master-data tanpa instruksi terpisah.

## Status

**READY untuk Phase 7D.4 review/checkpoint planning**, dengan Business UAT dan keputusan pada register tetap terbuka. Status ini bukan production readiness dan bukan klaim bahwa Business UAT telah lulus. Tidak ada stage, commit, migration, seeder, backfill, grant, provisioning, push, atau deployment pada D3.

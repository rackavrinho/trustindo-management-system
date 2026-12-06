# Phase 7D.2 — Master Data Integrity Remediation

**Tanggal:** 6 Desember 2026
**Branch / HEAD:** `raska` / `78cf645a1934bbb467fcf0b5228119d62a46a121`
**Referensi audit:** `docs/phase-7d1-master-data-referential-integrity-audit.md`

## Ringkasan

Audit ulang tidak menemukan defect pada jalur business logic master data atau referensi dokumen yang dapat diperbaiki tanpa mengubah kontrak bisnis. FK, unique constraints, authorization, dan validasi service yang dibahas pada Phase 7D.1 tetap digunakan. Hitungan mismatch database development pada audit sebelumnya adalah nol; fase ini tidak menulis ke database development.

Regression run menemukan dua assertion keamanan preview dokumen yang tidak sesuai cara Inertia mengirim JSON. Payload memakai `JSON_HEX_TAG` (`<`/`>` menjadi `\\u003C`/`\\u003E`) dalam elemen `application/json`; teks berbahaya tidak muncul sebagai tag HTML mentah, dan halaman React menampilkan field sebagai teks. Assertion test sebelumnya meminta HTML entity `&lt;...&gt;`, sehingga gagal walaupun escaping payload aman. Kedua assertion diperbaiki agar mempertahankan pemeriksaan anti-raw-tag dan memastikan encoding JSON yang benar. Tidak ada business logic yang berubah.

Tidak ada migration, seeder, grant, backfill, perubahan database, atau provisioning. Perubahan QMS lokal yang sudah ada serta dokumen ERD/PRD untracked tetap dipertahankan dan tidak dimasukkan dalam scope.

## Baseline dan keselamatan pengujian

- HEAD `78cf645a1934bbb467fcf0b5228119d62a46a121`, branch `raska`; `origin/raska...HEAD` = `0 3`.
- Working tree sebelumnya telah memuat perubahan QMS lokal; staging kosong.
- Target test diverifikasi dengan query read-only sebelum test penulis: `current_database() = trustindo_ai_test`, `current_user = trustindo_app`, Unix socket `/var/run/postgresql`, `DB_URL` kosong; Laravel connection `pgsql`.
- `phpunit.pgsql.xml` berisi placeholder `${DB_HOST:-127.0.0.1}` dan sejenisnya. Pemanggilan tanpa nilai environment eksplisit meneruskan placeholder literal dan gagal sebelum menyentuh data test. Pengujian diulang dengan environment proses eksplisit; file konfigurasi tidak diubah.
- Test tidak dijalankan terhadap development, UAT, Neon, atau production.

## Triage temuan Phase 7D.1

| Kategori                         | Verifikasi ulang                                                                                                                                                                                                                              | Hasil dan tindakan                                                                                                                                                                                                     |
| -------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Confirmed technical defect       | Jalur Customer/Supplier, relasi dokumen Trading/Trucking, Employee Department/Position, dan record QMS dicocokkan dengan request, service, constraint, dan test.                                                                              | Tidak ditemukan defect logic atau mismatch terukur. Tidak mengubah source business logic.                                                                                                                              |
| Confirmed security defect        | Selector dan record-level access memakai authorization service/policy/Form Request. Permission Medical tetap terpisah. Print response memiliki cache private/no-store; payload Inertia memakai JSON_HEX_TAG; React render field sebagai teks. | Tidak ditemukan security defect implementasi. Dua assertion test yang usang diperbaiki; tidak ada authorization bypass atau perubahan akses.                                                                           |
| Referential integrity risk       | Supplier legacy dapat tidak memiliki `supplier_id`; composite consistency untuk sebagian pasangan lintas entitas ditegakkan service; Customer snapshots tidak tersedia pada Schedule/Reconciliation.                                          | Risiko desain/legacy, bukan data mismatch saat ini. Tidak ada auto-match, backfill, migration, atau snapshot baru.                                                                                                     |
| Test coverage gap                | Supplier dengan nama sama tetapi ID berbeda dan invoice supplier mismatch telah diuji. Customer snapshot Delivery Note setelah perubahan Customer diuji. Department/Position mismatch dan akses lintas scope diuji.                           | Tidak menambah test domain karena validasi relevan sudah tercakup. Dua assertion output JSON diperbaiki. Perilaku historical Customer dinamis pada Schedule/Reconciliation sengaja tidak dikunci sebagai kontrak baru. |
| Business decision                | Supplier identity/duplikat, histori Customer yang memakai master terkini, master lifecycle, Employee/User transfer, fleet overlap, dan alokasi kuantitas/nilai.                                                                               | Tidak ditetapkan oleh fase ini; daftar rinci tetap pada laporan 7D.1.                                                                                                                                                  |
| Verified existing implementation | FK `RESTRICT` menjaga referensi aktif; Customer PO/PR/VPO, Vendor Quotation/VPO/GR/Invoice/Payment Request, dan Schedule/Delivery Note/Reconciliation/Customer Invoice mempertahankan relasi yang ada.                                        | Tidak ada perubahan cardinality/workflow. Perilaku legacy tetap dipertahankan.                                                                                                                                         |

## Pemeriksaan domain

### Supplier dan Vendor documents

- `Supplier` tetap dirujuk dengan FK; validasi Purchasing memilih Supplier berdasarkan ID dan memeriksa kesesuaian ID terhadap setiap Vendor PO.
- Goods Receipt terikat ke Vendor PO; validasi item dan kuantitas kumulatif berada di service dan constraint item menjaga receipt/PO item satu PO yang sama.
- Vendor Invoice dapat memiliki `supplier_id` null untuk kompatibilitas legacy. Service Purchasing menolak PO dengan Supplier berbeda dan Goods Receipt yang tidak terkait dengan PO terpilih.
- `tests/Feature/Purchasing/VendorGoodsReceiptTest.php` mencakup Supplier mismatch termasuk Supplier lain yang namanya sama, ID PO tidak tersedia, dan referensi GR tidak sesuai. `tests/Feature/Purchasing/VendorQuotationTest.php` menguji snapshot Supplier dan FK delete restriction; `SupplierTest.php` membuktikan nama duplicate memang diperbolehkan.
- Tidak ada auto-matching nama, penggabungan Supplier, perubahan supplier, atau backfill.

### Customer dan histori

- Quotation, Customer PO, Delivery Note, dan Customer Invoice menggunakan snapshot yang tersimpan untuk informasi historis yang relevan.
- `DeliveryNoteTest.php` secara eksplisit mengubah data Customer/PO setelah pencatatan dan memverifikasi snapshot Delivery Note tetap stabil.
- Schedule dan Operational Reconciliation/print menampilkan relasi Customer master saat ini. Karena Phase 7D.1 tidak menemukan snapshot contract untuk field tersebut, perilaku ini dicatat sebagai keputusan bisnis, bukan diperbaiki dengan schema atau template baru.
- Test preview membuktikan response tidak memuat tag mentah, Inertia payload diencode JSON, preview tidak memutasi record, dan nilai props tetap sama. Komponen print menggunakan interpolasi React biasa, bukan `dangerouslySetInnerHTML`.

### Department, Position, lifecycle, dan akses historis

- `User` mendapatkan Department melalui Position; Employee menyimpan FK Department dan Position terpisah. Form Request Employee mengecek Position berada di Department terpilih dan assignment baru menggunakan master aktif.
- Company Asset memvalidasi Department dan custodian aktif/satu Department; Internal Audit dan Problem Record memvalidasi department scope serta Employee assignment. Perubahan Employee ke department lain tidak memindahkan asset/auditor/responsible party secara otomatis.
- Dokumen transaksi menyimpan Department/creator snapshot atau FK sesuai desain domain; update posisi/department User tidak mengubah department dokumen historis.
- Penghapusan master yang masih direferensikan dibatasi FK `RESTRICT`; user lifecycle menggunakan deactivate/reactivate dan audit, bukan hard-delete.
- Permission assignment Department Purchasing `vendor_purchase_orders.assign_department` dan `goods_receipts.assign_department` tidak diubah atau diperluas.

## Regression coverage

Test discovery menggunakan `./vendor/bin/pest -c phpunit.pgsql.xml --list-tests`: **567 test**.

Focused run (environment proses menetapkan DB test dan Unix socket secara eksplisit) mencakup Customer, Supplier, Vendor Quotation/PO/Goods Receipt/Invoice, Purchase Request/Payment Request, Quotation, Customer PO/Invoice, Delivery Note, Fleet/Schedule/Reconciliation, Trading, workflow end-to-end, HRGA Employee/Attendance/Training/Medical/Asset, QMS Internal Audit/Problem Record, Users/Auth/RBAC dan organization relationship:

- **365 passed, 3.258 assertions, 0 failed.**
- Dua test preview yang awalnya gagal dijalankan ulang tersendiri: **11 passed, 248 assertions**.

Penyebab hasil full suite awal 563 passed + 2 skipped + 2 failed adalah dua assertion lama pada:

- `tests/Feature/DocumentPrinting/TradingDocumentPrintTest.php`
- `tests/Feature/DocumentPrinting/TruckingDocumentPrintTest.php`

Keduanya mengharapkan HTML entity, padahal serialized JSON Inertia memakai `JSON_HEX_TAG`. Ekspektasi sekarang menguji string JSON-escaped dan tetap memastikan raw `<img ...>` tidak ada.

Dua test skipped adalah `registration screen can be rendered` dan `new users can register` pada `tests/Feature/Auth/RegistrationTest.php`. Keduanya dilewati karena `Features::registration()` dinonaktifkan di `config/fortify.php`; guard ini disengaja dan tidak diubah. Test PostgreSQL-guarded berjalan pada konfigurasi PostgreSQL.

## Perubahan file

1. `tests/Feature/DocumentPrinting/TradingDocumentPrintTest.php` — assertion escaping diselaraskan dengan JSON_HEX_TAG.
2. `tests/Feature/DocumentPrinting/TruckingDocumentPrintTest.php` — assertion escaping diselaraskan dengan JSON_HEX_TAG.
3. `docs/phase-7d2-master-data-integrity-remediation.md` — laporan remediation ini.

`docs/phase-7d1-master-data-referential-integrity-audit.md` diformat untuk quality check; selain formatting laporan yang sama, tidak ada perubahan source dari audit 7D.1. Perubahan QMS sebelumnya tidak diubah.

## Risiko tersisa dan keputusan bisnis

- Supplier identifier stabil, aturan nama ganda, dan pemetaan invoice legacy tanpa auto-match.
- Apakah Schedule/Reconciliation mempertahankan snapshot Customer historis atau menampilkan master terkini.
- Lifecycle/deactivation Customer, Supplier, Fleet Unit serta kepemilikan pengelolaan master.
- Semantik histori dan authorization setelah User/Employee pindah Department/Position.
- Kebijakan benturan waktu Fleet Unit.
- Kardinalitas final serta alokasi kuantitas/nilai antar dokumen untuk mencegah penggunaan referensi, permintaan pembayaran, atau tagihan berulang.

Rincian dan rekomendasi bisnis tetap di `docs/phase-7d1-master-data-referential-integrity-audit.md`. Tidak ada risiko tersebut yang diubah menjadi aturan baru dalam fase ini.

## Rekomendasi Phase 7D.3

Lanjutkan dengan Business UAT untuk keputusan di atas. Setelah keputusan terdokumentasi, pilih hanya remediation yang diperlukan: aturan identity Supplier, snapshot histori Customer bila disepakati, atau constraint/integration coverage tambahan. Jangan menjalankan backfill atau migration sampai definisi sumber data dan kompatibilitas record legacy disetujui.

**Status akhir:** full regression dan seluruh quality gates lulus setelah pembaruan assertion. Tidak ada commit, staging, migration, seeder, grant, provisioning, push, atau deployment.

# Phase 7D.1 — Master Data & Referential Integrity Audit

**Tanggal pemeriksaan:** 6 Desember 2026
**Branch / HEAD:** `raska` / `78cf645a1934bbb467fcf0b5228119d62a46a121`
**Jenis pemeriksaan:** read-only source, schema, test-inventory, dan aggregate database audit

## 1. Ringkasan

Pemeriksaan dilakukan pada database development lokal `trustindo_ai` melalui Unix socket PostgreSQL, sebagai `trustindo_app`, dengan `DB_URL` kosong. Query data dijalankan dalam transaksi `READ ONLY`. Seluruh 62 migration yang terdaftar berstatus `Ran`; tidak ada migration pending. Foreign key pada schema yang diperiksa tervalidasi; tidak ditemukan constraint `NOT VALID`.

Hitungan mismatch untuk kelompok relasi yang diperiksa bernilai nol, termasuk Customer terhadap dokumen Sales/Operational, Supplier terhadap quotation/purchase order/invoice, Employee terhadap Department/Position, serta assignment QMS. Ini menggambarkan data saat audit, bukan jaminan untuk semua jalur penulisan mendatang.

Risiko desain/keputusan yang perlu ditangani:

1. Supplier tidak mempunyai kode unik atau identitas stabil; nama duplikat diperbolehkan. Jalur invoice legacy menggunakan nama vendor ternormalisasi dan nomor invoice untuk fingerprint duplikasi.
2. Schedule dan Operational Reconciliation menampilkan nama/kode Customer dari master saat ini; beberapa dokumen terkait menyimpan snapshot. Perubahan master dapat mengubah tampilan histori pada dua domain tersebut.
3. Sebagian konsistensi lintas entitas dijaga oleh service aplikasi, bukan composite foreign key. Penulisan di luar jalur service berpotensi melewati aturan.
4. Customer, Supplier, dan Fleet Unit belum memiliki lifecycle aktif/nonaktif seragam. Perlu dikonfirmasi apakah master harus dinonaktifkan dengan tetap menjaga referensi historis.
5. Perpindahan Department/Position Employee atau User dapat memengaruhi interpretasi data historis dan authorization scope; perilaku yang diharapkan perlu ditentukan.

Tidak ada source code atau database yang diubah. Test suite tidak dijalankan; cakupan test dirangkum dari file yang tersedia. Dokumen ini adalah satu-satunya file baru yang dihasilkan audit.

## 2. Status Repository dan Batas Audit

Branch aktif `raska`, HEAD sesuai baseline di atas; lokal tiga commit lebih maju dari `origin/raska` dan tidak tertinggal. Staging area kosong saat audit dimulai.

Working tree sudah memiliki perubahan QMS lokal sebelum audit: penghapusan halaman/controller foundation dan perubahan route, layout, breadcrumb, test, serta dokumentasi QMS. Perubahan itu tidak terkait audit ini dan dipertahankan tanpa disentuh. Tiga dokumen berikut tetap untracked dan tidak diubah:

- `docs/ERD-TRUSTINDO-AI.mmd`
- `docs/ERD-TRUSTINDO-AI.svg`
- `docs/PRD-TRUSTINDO-AI.md`

Pemeriksaan database terbatas pada metadata schema/constraint, jumlah baris agregat, dan hitungan mismatch. Nilai kredensial, hash/password, session, isi data personal, serta isi data medical tidak dibaca atau dicantumkan. Pada medical record hanya relasi/count yang dibutuhkan untuk integritas referensial diperiksa.

## 3. Data dan Foreign Key

Hitungan agregat pada database development saat pemeriksaan:

| Tabel           | Jumlah |
| --------------- | -----: |
| customers       |      0 |
| suppliers       |      1 |
| departments     |      6 |
| positions       |     12 |
| users           |      3 |
| fleet_units     |      0 |
| employees       |      0 |
| company_assets  |      0 |
| internal_audits |      1 |
| problem_records |      1 |

Angka tersebut hanya snapshot database lokal dan dapat berubah. Tabel kosong membatasi verifikasi dengan contoh record, terutama lifecycle Fleet Unit, Employee, dan transaksi.

Kelompok mismatch/orphan yang dihitung bernilai nol:

- Customer code/nama ternormalisasi duplikat; Supplier name ternormalisasi duplikat; Employee number duplikat; Fleet unit code/plat nomor duplikat.
- Employee–Position/Department dan User–Position/Department tidak cocok atau menunjuk master nonaktif.
- Internal Audit auditor dan Problem Record penanggung jawab tidak sesuai Department record.
- Schedule–Quotation customer; Delivery Note–Customer PO atau Schedule; Reconciliation–Delivery Note; Customer Invoice–Customer PO atau Reconciliation.
- Vendor PO–Vendor Quotation supplier; Vendor Invoice–Vendor PO/Goods Receipt/Supplier; Goods Receipt–Vendor PO department.

Tidak ditemukan Supplier name mismatch terhadap Supplier terkini pada invoice dengan `supplier_id`. Invoice legacy dengan `supplier_id` null dipertahankan; tidak dilakukan pencocokan atau backfill berdasarkan nama.

## 4. Inventaris Master Data

### 4.1 Customer

Tabel `customers` memiliki `customer_code` nullable dan unique, `name`, `responsible_user_id` nullable, `created_by` nullable, notes, dan timestamps (`database/migrations/2026_11_01_045008_create_customers_table.php`). Implementasi terdapat di `app/Models/Customer.php`, `app/Services/CustomerService.php`, `app/Http/Controllers/CustomerController.php`, Form Request `app/Http/Requests/Customers/StoreCustomerRequest.php` dan `UpdateCustomerRequest.php`, serta route `sales.customers.*` di `routes/web.php`.

Kode Customer unik menurut unique constraint biasa, bukan aturan case-insensitive/trim. Form Request menerapkan validasi unique pada nilai masuk. Tidak ada kolom status aktif/nonaktif atau endpoint deactivation; update dapat mengubah nama/kode. Tidak ada route penghapusan pada modul yang diperiksa. Dokumen yang merujuk Customer memakai FK untuk menjaga record sumber, umumnya `RESTRICT`.

Snapshot Customer tersimpan pada Quotation, Customer PO, Delivery Note, dan Customer Invoice. Operational Schedule dan Operational Reconciliation menyimpan FK tetapi controller/detail/print mengambil nama/kode melalui relasi Customer saat ini (`app/Http/Controllers/OperationalScheduleController.php`, `app/Http/Controllers/OperationalReconciliationController.php`, `app/Services/OperationalReconciliationPrintData.php`). Ini risiko tampilan histori, bukan mismatch FK.

### 4.2 Supplier

Tabel `suppliers` berisi nama dan informasi kontak, `created_by` dengan FK `RESTRICT`, dan timestamps (`database/migrations/2026_11_10_110000_create_suppliers_table.php`). Tidak ada supplier code, identitas legal unik, unique constraint nama, atau kolom aktif. Implementasi berupa `Supplier`, `SupplierService`, `SupplierController`, `StoreSupplierRequest`, authorization/policy, dan route `purchasing.suppliers.*`. Daftar, create, dan detail tersedia; update/nonaktif/hapus tidak tersedia.

`tests/Feature/Purchasing/SupplierTest.php` secara eksplisit membuktikan nama Supplier duplikat diizinkan. Vendor Quotation, Vendor PO, Goods Receipt, dan invoice dengan `supplier_id` menjaga relasi Supplier; dokumen terkait menyimpan snapshot nama. FK mencegah penghapusan Supplier yang sudah direferensikan.

`vendor_invoices.supplier_id` nullable ditambahkan secara additive oleh `database/migrations/2026_11_24_110000_add_supplier_identity_to_vendor_invoices.php`; null dipertahankan untuk legacy. Pada invoice Purchasing, `VendorInvoiceService` mengunci Supplier terpilih, membandingkan ID Supplier pada setiap Vendor PO, lalu membuat fingerprint duplikasi dari nama vendor ternormalisasi dan nomor invoice. Jalur legacy Accounting masih menerima nama vendor bebas. Karena nama Supplier ganda diizinkan, fingerprint berbasis nama dapat menganggap invoice dua Supplier berbeda sebagai duplikat. Kejadian tersebut tidak ditemukan pada data sekarang; jangan menyelesaikannya dengan auto-match nama.

### 4.3 Department dan Position

Department memiliki kode unique, nama, `is_active`; Position memiliki kode unique, FK Department `RESTRICT`, nama, dan `is_active` (`database/migrations/2026_10_24_143045_create_departments_table.php`, `2026_10_24_143449_create_positions_table.php`). Master ini digunakan lintas modul. Tidak ditemukan controller/service/halaman CRUD Department atau Position dalam route aplikasi yang diperiksa.

`users` menyimpan `position_id` nullable; Department user diturunkan dari Position. Employee memiliki `department_id` wajib dan `position_id` nullable. Request Employee memvalidasi bahwa Position termasuk Department yang dipilih dan pilihan master baru aktif (`app/Http/Requests/Employees/StoreHrgaEmployeeRequest.php`, `UpdateHrgaEmployeeRequest.php`). Foreign key tidak menegakkan pasangan Department–Position sebagai composite constraint; pasangan diperiksa aplikasi. Hitungan mismatch saat ini nol.

Menonaktifkan Department/Position dapat memengaruhi authorization yang mensyaratkan master aktif, tanpa menghapus referensi historis. Prosedur perubahan perlu mengidentifikasi account/assignment terdampak.

### 4.4 User Account dan Employee Record

`users` adalah identitas login sekaligus aktor RBAC/audit; memiliki unique email, `is_active`, `position_id`, role, permission, dan module allowlist. `User::hasPermission()` memeriksa grant role dan, bila allowlist dikonfigurasi, modul terkait (`app/Models/User.php`). Account dinonaktifkan lewat lifecycle User Management; identitas audit tetap dipertahankan.

`employees` adalah catatan kepegawaian terpisah: employee number nullable unique, nama, Department, Position nullable, employment status, join date, dan creator User dengan FK `RESTRICT` (`database/migrations/2026_12_01_100100_create_employees_table.php`, `app/Models/Employee.php`). Employee tidak mempunyai `user_id`. Akun aplikasi tidak otomatis dibuat ketika Employee dibuat; karyawan yang tidak perlu login dapat tetap dicatat sebagai Employee.

Attendance, Leave, Training, Medical, Company Asset custodian, Internal Audit auditor, dan Problem Record responsible party merujuk Employee sesuai domain. FK `RESTRICT` melindungi record Employee yang sudah dipakai. Medical memakai authorization khusus; isi rekam medical tidak diperiksa dalam audit ini.

Relasi `employee_id` menjaga identitas Employee, tetapi bukan snapshot nama/Department/Position pada saat transaksi. Perpindahan Employee dapat membuat halaman yang memuat relasi Employee menampilkan master saat ini. Konfirmasi apakah histori harus menampilkan data terkini atau snapshot sebelum perluasan workflow.

### 4.5 Fleet Unit

`fleet_units` mempunyai `unit_code` unique, `license_plate` unique, `unit_name` nullable, creator User `RESTRICT`, serta CHECK canonicalization (`database/migrations/2026_11_14_000001_create_fleet_units_table.php`). Tidak ada status aktif/nonaktif. Operational Schedule mempunyai FK Fleet Unit `RESTRICT`; Trucking Calculation dan actual vehicle pada Delivery Note menggunakan string/snapshot, bukan relasi master. `FleetUnitController` menyediakan daftar/create/store/show; route lifecycle nonaktif/hapus tidak ditemukan.

Tidak ditemukan constraint untuk mencegah Fleet Unit dipakai oleh Schedule yang waktunya overlap. Tabel Fleet Unit kosong pada database development saat audit; keputusan apakah benturan harus diblokir, diperingatkan, atau hanya dicatat belum dapat diuji dengan data.

## 5. Relasi Lintas Modul dan Retensi Histori

| Jalur                                                                          | Relasi dan proteksi                                                                                                           | Catatan                                                                                                               |
| ------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| Customer → Quotation/PO/Delivery Note/Schedule/Reconciliation/Customer Invoice | FK; dokumen sumber umumnya `RESTRICT`; beberapa asosiasi invoice/PO memakai pivot unique.                                     | Snapshot ada pada sebagian dokumen; Schedule/Reconciliation menampilkan nama/kode master saat ini.                    |
| Calculation → Quotation                                                        | FK sumber dan aturan tepat satu sumber; snapshot kalkulasi disimpan.                                                          | Jalur Trading dan Trucking tetap dibedakan.                                                                           |
| Customer PO → Purchase Request/Vendor PO                                       | Dua pivot many-to-many, pasangan unique, FK `RESTRICT`.                                                                       | Kardinalitas masih keputusan teknis sementara, belum konfirmasi final client.                                         |
| Supplier → Vendor Quotation/Vendor PO/Goods Receipt/Vendor Invoice             | FK dan snapshot Supplier.                                                                                                     | Validasi supplier VQ/PO/invoice juga dilakukan di service; Supplier legacy invoice dapat null.                        |
| Vendor PO → Goods Receipt → Vendor Invoice                                     | GR terikat ke PO; composite FK pada item menjaga receipt dan PO item berasal dari PO yang sama; invoice memakai pivot unik.   | Service memvalidasi Supplier dan keterkaitan GR/PO. Tidak seluruh pasangan customer/supplier ditegakkan composite FK. |
| Vendor Invoice → Payment Request                                               | Pivot unique dan FK `RESTRICT`.                                                                                               | Referensi tidak melakukan pembayaran; belum ada alokasi nilai.                                                        |
| Schedule → Operational Delivery Note → Reconciliation → Customer Invoice       | Jalur Operational dibedakan dari Delivery Note Trading; validasi customer/reference di aplikasi; pivot menjaga pasangan unik. | Belum ada alokasi nominal Reconciliation terhadap Invoice; risiko reuse/penagihan ganda perlu aturan bisnis.          |
| Employee → HRGA/QMS                                                            | FK Employee; record domain mempunyai Department sendiri bila relevan.                                                         | Employee transfer tidak mengubah FK Employee historis, tetapi atribut master dapat berubah.                           |
| User → creator/actor/audit                                                     | FK User `RESTRICT` atau `SET NULL` sesuai tujuan retensi.                                                                     | Deactivation mempertahankan jejak actor; User bukan Employee.                                                         |

FK mencegah orphan pada sisi yang direferensikan dan unique pivot mencegah pasangan identik berulang. FK terpisah tidak selalu membuktikan dua FK berbagi Customer/Supplier/Department yang sama. Service dan test mencakup jalur aplikasi utama; SQL langsung atau jalur baru yang melewati service dapat melanggar konsistensi.

## 6. Authorization dan Data Sensitif

- `User::hasPermission()` menggabungkan grant role dan module allowlist bila dikonfigurasi. Authorization service juga memeriksa account aktif dan scope Department.
- Department scope diterapkan melalui service/policy, query pilihan, dan Form Request. Nama role saja tidak menjadi bypass lintas department; permission lintas department eksplisit tersedia pada domain tertentu.
- Customer master memakai authorization Sales/PIC scope. Selector lintas modul membatasi field sesuai kebutuhan; detail dan selector tetap memerlukan pemeriksaan server-side untuk mencegah IDOR.
- Supplier memakai `SupplierAuthorization` dan permission Purchasing. Invoice Vendor memiliki jalur authorization Purchasing dan Accounting yang terpisah.
- Medical terpisah dari permission HRGA umum melalui authorization/permission Medical khusus.
- Internal Audit dan Problem Record memakai authorization QMS serta Department scope sendiri; tidak ada relasi otomatis di antara keduanya.
- Audit trail disimpan oleh service untuk aksi yang didukung. Snapshot/FK membantu retensi, tetapi tidak semua relasi master menyimpan snapshot.

Test inventory relevan: `tests/Feature/Customers/*`; `tests/Feature/Purchasing/SupplierTest.php` dan suite Vendor Quotation/PO/Goods Receipt/Invoice/Payment Request; `tests/Feature/FleetUnitTest.php`; suite Users/Auth/ModuleAccess; suite Employee/Attendance/Leave/Training/Medical/Company Asset; suite QMS Internal Audit/Problem Record; serta Customer PO, Customer Invoice, Delivery Note, Operational Schedule, Operational Reconciliation. Test tersebut mencakup authorization/IDOR, department scope, referensi tidak valid, legacy/null, snapshot, lifecycle, dan sebagian concurrency. Audit ini tidak menjalankan suite.

## 7. Temuan dan Risiko

| ID    | Prioritas | Temuan                                                                                                                                                                 | Bukti dan status                                                                                                           | Rekomendasi                                                                                                                                      |
| ----- | --------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| MD-01 | Tinggi    | Supplier tidak memiliki identifier stabil/status; nama duplikat diizinkan, sedangkan fingerprint invoice legacy berbasis nama ternormalisasi + nomor invoice.          | Schema, service, dan test mengonfirmasi; hitungan duplikat nama saat ini nol. Risiko salah deteksi belum terbukti terjadi. | Konfirmasi kebutuhan Supplier code/identitas legal dan aturan nama ganda. Pemetaan legacy harus manual; jangan auto-match atau mengubah histori. |
| MD-02 | Tinggi    | Schedule dan Operational Reconciliation/print membaca nama/kode Customer saat ini, bukan snapshot Customer.                                                            | Controller/service; FK mismatch nol.                                                                                       | Konfirmasi perilaku histori. Jika butuh snapshot, rencanakan migrasi additive dan backfill hanya setelah sumber nilai lama disepakati.           |
| MD-03 | Sedang    | Konsistensi Customer/Supplier lintas dokumen sebagian ditegakkan service, bukan composite FK.                                                                          | Jalur aplikasi memvalidasi; mismatch database sekarang nol.                                                                | Pertahankan semua write melalui service dan uji aturan di setiap jalur baru. Evaluasi composite FK tanpa mengganggu legacy.                      |
| MD-04 | Sedang    | Customer, Supplier, Fleet Unit belum mempunyai status lifecycle; Department/Position punya status, tetapi CRUD master tidak ditemukan pada aplikasi.                   | Schema dan route.                                                                                                          | Konfirmasi pemilik master dan kebutuhan nonaktif; jangan menghapus row yang telah direferensikan.                                                |
| MD-05 | Sedang    | Perpindahan Employee/User Department/Position dapat mengubah interpretasi master pada histori dan effective scope.                                                     | Relasi master saat ini; mismatch terukur nol.                                                                              | Tetapkan aturan histori, assignment lama, dan akses setelah perpindahan.                                                                         |
| MD-06 | Sedang    | Schedule overlap untuk Fleet Unit tidak dicegah oleh constraint yang ditemukan.                                                                                        | Tidak ada exclusion/overlap constraint; fleet table kosong di development.                                                 | Konfirmasi aturan konflik, toleransi waktu/durasi dan perilaku yang diharapkan.                                                                  |
| MD-07 | Sedang    | Relasi many-to-many dokumen dan pivot unique tidak mengalokasikan kuantitas/nilai; reuse dapat menimbulkan pencatatan, permintaan pembayaran, atau penagihan berulang. | Struktur pivot; belum ada aturan alokasi.                                                                                  | Business UAT menentukan kardinalitas, alokasi, dan pencegahan ganda sebelum menambah otomasi.                                                    |
| MD-08 | Rendah    | Kode Customer/Department/Position dan employee number tidak semuanya memiliki canonicalization database seperti Fleet Unit/Company Asset/QMS.                          | Perbedaan migration; duplikat ternormalisasi terhitung nol pada data kini.                                                 | Jika format case-insensitive/kanonik diperlukan, tentukan aturan kompatibel sebelum menambah constraint.                                         |

## 8. Keputusan Bisnis yang Perlu Dikonfirmasi

1. Apakah Supplier diidentifikasi dengan kode, nomor pajak/identitas legal, atau kombinasi? Apakah nama ganda sah?
2. Bagaimana memetakan invoice legacy tanpa `supplier_id` secara aman, tanpa pencocokan nama otomatis?
3. Apakah perubahan nama/kode Customer atau Supplier mengubah histori, atau dokumen mempertahankan nilai saat pencatatan?
4. Apakah Customer, Supplier, Fleet Unit perlu status nonaktif; siapa yang mengelola master?
5. Bagaimana perpindahan User/Employee memengaruhi label histori, dokumen aktif, dan akses ke dokumen Department sebelumnya?
6. Bolehkah satu Fleet Unit mempunyai Schedule dengan waktu tumpang tindih? Apakah sistem memblokir, memperingatkan, atau hanya mencatat?
7. Apakah kuantitas/nominal perlu dialokasikan di antara PO/GR/Invoice/Payment Request/Reconciliation/Customer Invoice; bagaimana mencegah pemakaian ganda?
8. Apakah Department code harus stabil dan bagaimana perubahan nama/code ditampilkan pada histori serta authorization?

Hal-hal di atas bukan kebutuhan final client sampai dikonfirmasi melalui Business UAT.

## 9. Rekomendasi Tindak Lanjut

1. Jadikan MD-01 dan MD-02 prioritas UAT karena menyangkut identitas Supplier dan tampilan histori.
2. Tetapkan lifecycle master serta dampak perpindahan Department/Position sebelum menambah UI pengelolaan atau mengubah scope.
3. Setiap relasi lintas dokumen baru harus memakai validasi Form Request/service, authorization server-side, FK, dan test mismatch. Jangan mengandalkan selector frontend.
4. Perubahan schema berikutnya harus additive, tidak mengubah migration historis, dan menyertakan rencana kompatibilitas record legacy/null.
5. Setelah aturan bisnis diputuskan, tambahkan test integrasi untuk memverifikasi validasi service dan constraint database bersama-sama.

## 10. Bukti Source Utama

- Customer: `database/migrations/2026_11_01_045008_create_customers_table.php`; `app/Http/Requests/Customers/StoreCustomerRequest.php`; `app/Http/Requests/Customers/UpdateCustomerRequest.php`; `app/Services/CustomerService.php`; `routes/web.php`.
- Supplier: `database/migrations/2026_11_10_110000_create_suppliers_table.php`; `database/migrations/2026_11_24_110000_add_supplier_identity_to_vendor_invoices.php`; `app/Services/SupplierService.php`; `app/Services/VendorInvoiceService.php`; `tests/Feature/Purchasing/SupplierTest.php`.
- Department/Position/User/Employee: `database/migrations/2026_10_24_143045_create_departments_table.php`; `database/migrations/2026_10_24_143449_create_positions_table.php`; `database/migrations/2026_12_01_100100_create_employees_table.php`; `app/Models/User.php`; `app/Models/Employee.php`; `app/Services/HrgaEmployeeService.php`.
- Fleet/Schedule: `database/migrations/2026_11_14_000001_create_fleet_units_table.php`; `database/migrations/2026_11_14_000002_create_operational_schedules_table.php`; `app/Http/Controllers/OperationalScheduleController.php`; `app/Services/OperationalScheduleAuthorization.php`.
- Customer history: `app/Services/QuotationService.php`; `app/Services/CustomerPurchaseOrderService.php`; `app/Services/DeliveryNoteService.php`; `app/Services/CustomerInvoiceService.php`; `app/Services/OperationalReconciliationPrintData.php`.
- Cross-document integrity: `app/Services/VendorPurchaseOrderService.php`; `app/Services/VendorGoodsReceiptService.php`; `database/migrations/2026_11_10_140000_create_vendor_goods_receipts_tables.php`; `app/Services/InternalAuditService.php`; `app/Services/ProblemRecordService.php`.

## 11. Kesimpulan

**Kondisi data:** tidak ditemukan anomali referensial pada kelompok yang dihitung; seluruh migration terdaftar sudah diterapkan dan FK tervalidasi.
**Kondisi desain:** risiko identitas master, snapshot histori, dan integritas lintas entitas memerlukan keputusan bisnis/teknis sebelum pengembangan lanjutan.
**Status:** audit read-only selesai; ini bukan pernyataan bahwa semua risiko operasional selesai atau bahwa Business UAT telah dilakukan.

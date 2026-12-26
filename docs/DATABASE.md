# Database TRUSTINDO

Sumber dokumen ini adalah 72 file di `database/migrations`. Hasilnya 64 tabel aplikasi, ditambah tabel `migrations` milik Laravel. Kalau ada migration baru, perbarui dokumen ini.

## 1. Aturan umum

- Database wajib PostgreSQL. CI memakai versi 18. SQLite gagal karena migration membuat trigger, fungsi PL/pgSQL, dan constraint yang hanya dikenal PostgreSQL.
- `php artisan migrate` membuat semua tabel, satu profil perusahaan, dan lima template dokumen kosong. Perintah ini tidak membuat akun atau departemen.
- `php artisan db:seed --class=WorkspaceSeeder` mengisi enam departemen, tiga role, dan seluruh permission.
- `php artisan db:seed` tanpa `--class` tidak mengisi apa pun, karena `DatabaseSeeder` sengaja dikosongkan.
- Nominal uang disimpan sebagai `decimal`, bukan `float`. Waktu disimpan dalam UTC.
- Kolom `*_snapshot` menyimpan salinan data saat dokumen dibuat.

## 2. Akun dan akses

```mermaid
erDiagram
    departments ||--o{ positions : memiliki
    positions |o--o{ users : jabatan
    users ||--o{ role_user : ""
    roles ||--o{ role_user : ""
    roles ||--o{ permission_role : ""
    permissions ||--o{ permission_role : ""
    users ||--o{ user_module_access : "modul dibuka"
    users ||--o{ user_department_access : "scope Admin"
    departments ||--o{ user_department_access : ""
    users |o--o{ audit_logs : pelaku
```

| Tabel                            | Isi                                                                                                                                  |
| -------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| `users`                          | Akun. Kolom penting: `is_active`, `position_id`, `session_version`, `must_change_password_at`, `module_access_configured`, kolom 2FA |
| `departments`                    | Enam departemen dengan `code`: `SALES`, `PURCHASING`, `OPS`, `HRGA`, `ACC`, `QMS`                                                    |
| `positions`                      | Jabatan per departemen. Nama tidak boleh sama dalam satu departemen                                                                  |
| `roles`, `role_user`             | Role `super_admin`, `admin`, `user`, dan pemiliknya                                                                                  |
| `permissions`, `permission_role` | Katalog permission dan pemberiannya ke role                                                                                          |
| `user_module_access`             | Modul yang dibuka untuk akun                                                                                                         |
| `user_department_access`         | Department Scope untuk Admin                                                                                                         |
| `audit_logs`                     | Catatan aktivitas. `subject_type` dan `subject_id` menunjuk data terkait tanpa foreign key                                           |

## 3. Sales & Marketing

```mermaid
erDiagram
    customers |o--o{ trucking_calculations : ""
    customers |o--o{ trading_calculations : ""
    customers ||--o{ quotations : ""
    trucking_calculations |o--o{ quotations : "salah satu sumber"
    trading_calculations |o--o{ quotations : "salah satu sumber"
    customers ||--o{ customer_purchase_orders : ""
    quotations ||--o{ customer_purchase_order_quotation : ""
    customer_purchase_orders ||--o{ customer_purchase_order_quotation : ""
    customer_purchase_orders |o--o{ delivery_notes : ""
    delivery_notes ||--o{ delivery_note_items : ""
    customer_purchase_orders ||--o{ service_completion_records : ""
    customer_invoices ||--o{ customer_invoice_purchase_order : ""
    customer_purchase_orders ||--o{ customer_invoice_purchase_order : ""
```

| Tabel                                                  | Isi                                               | Status              |
| ------------------------------------------------------ | ------------------------------------------------- | ------------------- |
| `customers`                                            | Data pelanggan dan penanggung jawab               | -                   |
| `trucking_calculations`                                | Hasil hitung harga jasa angkut                    | `calculated`        |
| `trading_calculations`                                 | Hasil hitung harga barang                         | `draft`             |
| `quotations`                                           | Penawaran, wajib dari tepat satu kalkulasi        | `draft`, `released` |
| `customer_purchase_orders`                             | PO yang diterima dari pelanggan                   | `recorded`          |
| `customer_purchase_order_quotation`                    | Hubungan PO dan Quotation, dengan selisih nominal | -                   |
| `delivery_notes`, `delivery_note_items`                | Surat jalan, dari PO atau dari jadwal operasional | `recorded`          |
| `service_completion_records`                           | Bukti jasa selesai                                | `recorded`          |
| `customer_invoices`, `customer_invoice_purchase_order` | Invoice pelanggan dan PO-nya                      | `draft`             |

## 4. Purchasing dan Accounting

```mermaid
erDiagram
    suppliers ||--o{ vendor_quotations : ""
    suppliers ||--o{ vendor_purchase_orders : ""
    vendor_quotations |o--o{ vendor_purchase_orders : ""
    vendor_purchase_orders ||--o{ vendor_purchase_order_items : ""
    vendor_purchase_orders ||--o{ vendor_goods_receipts : ""
    vendor_goods_receipts ||--o{ vendor_goods_receipt_items : ""
    vendor_purchase_order_items ||--o{ vendor_goods_receipt_items : ""
    suppliers |o--o{ vendor_invoices : ""
    vendor_invoices }o--o{ vendor_purchase_orders : ""
    vendor_invoices }o--o{ vendor_goods_receipts : ""
    purchase_requests ||--o{ purchase_request_items : ""
    payment_requests }o--o{ vendor_invoices : ""
    payment_requests }o--o{ purchase_requests : ""
    company_bank_accounts ||--o{ bank_movement_references : ""
```

| Tabel                                                   | Isi                                             | Status                                       |
| ------------------------------------------------------- | ----------------------------------------------- | -------------------------------------------- |
| `suppliers`                                             | Data vendor                                     | -                                            |
| `vendor_quotations`                                     | Penawaran dari vendor                           | `draft`                                      |
| `vendor_purchase_orders`, `vendor_purchase_order_items` | PO ke vendor                                    | `draft`, `released`                          |
| `vendor_goods_receipts`, `vendor_goods_receipt_items`   | Penerimaan barang per item PO                   | `draft`                                      |
| `vendor_invoices`                                       | Invoice dari vendor                             | `draft`                                      |
| `purchase_requests`, `purchase_request_items`           | Permintaan pembelian                            | `draft`, `submitted`, `approved`, `rejected` |
| `payment_requests`                                      | Permintaan pembayaran                           | `draft`                                      |
| `company_bank_accounts`                                 | Rekening perusahaan. Nomor rekening terenkripsi | `active`, `inactive`                         |
| `bank_movement_references`                              | Catatan mutasi rekening                         | `unverified` dan `unmatched`                 |

Tabel penghubung: `customer_purchase_order_purchase_request`, `customer_purchase_order_vendor_purchase_order`, `vendor_invoice_vendor_purchase_order`, `vendor_invoice_vendor_goods_receipt`, `payment_request_vendor_invoice`, dan `payment_request_purchase_request`. Pasangan yang sama tidak bisa disimpan dua kali.

## 5. Operasional

```mermaid
erDiagram
    customers ||--o{ operational_schedules : ""
    fleet_units ||--o{ operational_schedules : ""
    quotations |o--o{ operational_schedules : ""
    operational_schedules |o--o{ delivery_notes : ""
    customers ||--o{ operational_reconciliations : ""
    operational_reconciliations }o--o{ delivery_notes : ""
    operational_reconciliations }o--o{ customer_invoices : ""
```

| Tabel                                         | Isi                                     | Status  |
| --------------------------------------------- | --------------------------------------- | ------- |
| `fleet_units`                                 | Unit kendaraan dan nomor polisi         | -       |
| `operational_schedules`                       | Jadwal unit, driver, dan rute           | `draft` |
| `operational_reconciliations`                 | Pengelompokan surat jalan per pelanggan | -       |
| `operational_reconciliation_delivery_note`    | Penghubung rekonsiliasi dan surat jalan | -       |
| `customer_invoice_operational_reconciliation` | Penghubung rekonsiliasi dan invoice     | -       |

## 6. HR & GA dan QMS

```mermaid
erDiagram
    departments ||--o{ employees : ""
    positions |o--o{ employees : ""
    employees ||--o{ employee_attendance_records : ""
    employees ||--o{ employee_leave_records : ""
    employees ||--o{ employee_training_records : ""
    employees ||--o{ medical_administration_records : ""
    employees |o--o{ company_assets : "penanggung jawab"
    departments ||--o{ company_assets : ""
    departments ||--o{ internal_audits : ""
    employees |o--o{ internal_audits : auditor
    departments ||--o{ problem_records : ""
    employees |o--o{ problem_records : "penanggung jawab"
```

| Tabel                            | Isi                                  | Status                                  |
| -------------------------------- | ------------------------------------ | --------------------------------------- |
| `employees`                      | Data karyawan, terpisah dari `users` | `active`, `inactive`                    |
| `employee_attendance_records`    | Presensi                             | -                                       |
| `employee_leave_records`         | Cuti                                 | -                                       |
| `employee_training_records`      | Training                             | -                                       |
| `medical_administration_records` | Jadwal administrasi medis            | -                                       |
| `company_assets`                 | Barang perusahaan                    | `active`, `inactive`                    |
| `internal_audits`                | Audit internal                       | `scheduled`, `in_progress`, `completed` |
| `problem_records`                | Catatan masalah                      | `open`, `in_progress`, `completed`      |

`employees` adalah data karyawan dan `users` adalah akun login. Keduanya tidak terhubung lewat foreign key.

## 7. Workspace dan tabel Laravel

| Tabel                                                        | Isi                                                          |
| ------------------------------------------------------------ | ------------------------------------------------------------ |
| `company_profiles`                                           | Satu baris profil perusahaan, logo, dan ikon                 |
| `document_templates`, `document_template_versions`           | Lima template dokumen dan riwayat versinya                   |
| `system_settings`                                            | Pengaturan sistem berbentuk key dan value                    |
| `work_items`                                                 | Pekerjaan. Bisa diisi data demo dengan `trustindo:demo-work` |
| `sessions`, `password_reset_tokens`                          | Session login dan token reset                                |
| `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` | Infrastruktur Laravel                                        |

## 8. Aturan yang dijaga database

| Aturan                                                  | Cara                                                                                                                                   |
| ------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| Audit log tidak bisa diubah atau dihapus                | Trigger `trg_audit_logs_prevent_changes` dan `trg_audit_logs_prevent_truncate`                                                         |
| Isi kalkulasi trucking dan trading tidak bisa diubah    | Trigger `trucking_calculations_immutable` dan `trading_calculations_immutable`. Hanya `deleted_at` dan `updated_at` yang boleh berubah |
| Quotation berasal dari tepat satu kalkulasi             | Constraint `quotations_exactly_one_source`                                                                                             |
| Surat jalan berasal dari PO atau jadwal, tidak keduanya | Constraint `delivery_notes_exactly_one_source`                                                                                         |
| Status dokumen hanya bernilai yang diizinkan            | Constraint `CHECK` pada kolom `status`                                                                                                 |
| Data persetujuan Purchase Request sesuai statusnya      | Constraint `purchase_requests_approval_metadata_check`                                                                                 |
| Item penerimaan sesuai dengan PO-nya                    | Foreign key gabungan pada `vendor_goods_receipt_items`                                                                                 |
| Invoice vendor yang sama tidak tercatat dua kali        | `duplicate_fingerprint` unik pada `vendor_invoices`                                                                                    |

Kolom soft-delete `deleted_at` tersedia di `users`, `customers`, `suppliers`, `fleet_units`, `trucking_calculations`, `trading_calculations`, `quotations`, `purchase_requests`, `operational_schedules`, `vendor_quotations`, dan `vendor_purchase_orders`. Fitur Delete dan Restore tidak tersedia melalui UI atau endpoint aplikasi. Data historis yang sudah memiliki `deleted_at` tetap tersimpan.

## 9. Menambah migration

1. Buat dengan `php artisan make:migration nama_perubahan`. Jangan mengubah migration lama yang sudah pernah dijalankan orang lain.
2. Tulis `down()` supaya perubahan bisa dibatalkan.
3. Jalankan di database lokal, lalu jalankan test dengan `phpunit.pgsql.xml`.
4. Jangan pakai `migrate:fresh` pada database yang berisi data.

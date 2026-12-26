# Route dan API TRUSTINDO

Dokumen ini merangkum route aplikasi dari `routes/web.php`, `routes/settings.php`, controller, dan Form Request. Route internal framework/devtools dan penyajian file lokal tidak dirinci. Kalau route aplikasi berubah, cocokkan dengan `php artisan route:list --except-vendor`.

## 1. Bentuk API

Aplikasi ini tidak punya REST API publik. File `routes/api.php` tidak ada, dan tidak ada token API. Semua endpoint adalah route web untuk halaman React lewat Inertia, dengan autentikasi session.

| Permintaan                                                  | Respons                                                                                   |
| ----------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| GET biasa dari browser                                      | HTML berisi komponen React dan props awal                                                 |
| GET dengan header `X-Inertia: true` dan `X-Inertia-Version` | JSON berisi `component`, `props`, `url`, dan `version`                                    |
| POST, PUT, PATCH, DELETE yang berhasil                      | Redirect ke halaman terkait atau memberi respons sesuai endpoint                          |
| Validasi gagal                                              | Kembali ke halaman sebelumnya dengan `errors`, atau `422` bila `Accept: application/json` |

## 2. Syarat setiap request

1. **Session login.** Tanpa login, request dialihkan ke `/login` (atau `401` untuk JSON).
2. **CSRF.** Semua request yang mengubah data membutuhkan token CSRF. Inertia mengirimkannya otomatis.
3. **Password awal.** Akun baru dan akun yang baru di-reset selalu dialihkan ke `/account/initial-password` sampai password diganti.
4. **Session masih berlaku.** Perubahan role, posisi, atau akses menaikkan `session_version`, sehingga session lama pengguna itu ditolak.
5. **Izin.** Kolom Permission di bawah adalah syarat dasar. Akses tetap dibatasi Module Access, Department, dan kepemilikan record. Rinciannya ada di [matriks akses](RBAC-ACCESS-CONTROL-MATRIX.md).

## 3. Kode status

| Kode | Arti                                                                                 |
| ---- | ------------------------------------------------------------------------------------ |
| 302  | Berhasil disimpan, belum login, atau validasi gagal (lihat `errors`)                 |
| 401  | Belum login atau session tidak berlaku, untuk request JSON                           |
| 403  | Tidak punya izin. Penolakan dicatat di audit log sebagai `authorization.denied`      |
| 404  | Data tidak ada, atau fitur dimatikan (misalnya `/ai` dan reset password lewat email) |
| 409  | Versi aset Inertia berbeda. Browser memuat ulang halaman                             |
| 419  | Token CSRF tidak ada atau kedaluwarsa                                                |
| 422  | Validasi gagal, untuk request JSON                                                   |
| 429  | Terlalu banyak request                                                               |

Batas request: hampir semua penyimpanan data 10 kali per menit, ganti password dan reset password 6 kali per menit, login dan 2FA 5 kali per menit. Pembuatan dan perubahan akun di `/settings/users` tidak punya batas khusus.

## 4. Autentikasi

Disediakan Laravel Fortify dan diatur di `config/fortify.php`.

| Method | Path                                        | Keterangan                                                               |
| ------ | ------------------------------------------- | ------------------------------------------------------------------------ |
| GET    | `/`                                         | Dialihkan ke `/login`                                                    |
| GET    | `/login`                                    | Halaman login                                                            |
| POST   | `/login`                                    | Field `email`, `password`, `remember`                                    |
| POST   | `/logout`                                   | Mengakhiri session                                                       |
| GET    | `/forgot-password`                          | Halaman petunjuk menghubungi Super Admin                                 |
| POST   | `/forgot-password`                          | `404`; permintaan reset lewat email dinonaktifkan                        |
| GET    | `/reset-password/{token}`                   | `404`; token reset email tidak dapat digunakan                           |
| POST   | `/reset-password`                           | `404`; reset lewat email dinonaktifkan                                   |
| GET    | `/email/verify`                             | Halaman verifikasi, hanya diwajibkan jika konfigurasi diaktifkan         |
| GET    | `/email/verify/{id}/{hash}`                 | Tautan verifikasi bertanda tangan, opsional sesuai konfigurasi           |
| POST   | `/email/verification-notification`          | Kirim ulang verifikasi; dinonaktifkan tanpa email saat konfigurasi false |
| GET    | `/two-factor-challenge`                     | Halaman kode 2FA                                                         |
| POST   | `/two-factor-challenge`                     | Field `code` atau `recovery_code`                                        |
| POST   | `/user/confirm-password`                    | Field `password`, diminta sebelum mengubah 2FA                           |
| GET    | `/user/confirm-password`                    | Form konfirmasi password untuk tindakan sensitif                         |
| GET    | `/user/confirmed-password-status`           | Status konfirmasi password                                               |
| POST   | `/user/two-factor-authentication`           | Mengaktifkan 2FA. Method DELETE mematikannya                             |
| DELETE | `/user/two-factor-authentication`           | Mematikan 2FA setelah konfirmasi password                                |
| POST   | `/user/confirmed-two-factor-authentication` | Field `code`, mengonfirmasi 2FA                                          |
| GET    | `/user/two-factor-qr-code`                  | QR code 2FA                                                              |
| GET    | `/user/two-factor-recovery-codes`           | Kode pemulihan                                                           |
| POST   | `/user/two-factor-recovery-codes`           | Membuat ulang kode pemulihan                                             |
| GET    | `/user/two-factor-secret-key`               | Kunci 2FA untuk diketik manual                                           |
| GET    | `/up`                                       | Health check, tanpa login                                                |
| GET    | `/settings`                                 | Redirect ke pengaturan profil pribadi                                    |
| GET    | `/settings/security`                        | Redirect ke pengaturan profil pribadi                                    |

Registrasi publik tidak aktif. Reset password lewat email selalu ditolak, termasuk penggunaan token lama. Verifikasi email bersifat opsional dan nonaktif secara default (`EMAIL_VERIFICATION_ENABLED=false`). Reset password hanya dilakukan oleh Super Admin.

## 5. Daftar endpoint

`login` berarti cukup login dengan akun aktif. Path `/create` dan `/edit` adalah halaman form.

### Akun dan pengaturan pribadi

| Method | Path                        | Nama route                        | Permission |
| ------ | --------------------------- | --------------------------------- | ---------- |
| GET    | `/account/initial-password` | `account.initial-password.edit`   | login      |
| PUT    | `/account/initial-password` | `account.initial-password.update` | login      |
| GET    | `/settings/profile`         | `profile.edit`                    | login      |
| PATCH  | `/settings/profile`         | `profile.update`                  | login      |
| GET    | `/settings/appearance`      | `appearance.edit`                 | login      |
| PUT    | `/settings/password`        | `user-password.update`            | login      |

### Dashboard, profil perusahaan, dan template

| Method | Path                           | Nama route                  | Permission        |
| ------ | ------------------------------ | --------------------------- | ----------------- |
| GET    | `/dashboard`                   | `dashboard`                 | login             |
| GET    | `/ai`                          | `workspace.ai`              | login             |
| GET    | `/perusahaan/profil`           | `workspace.company`         | `settings.view`   |
| PUT    | `/perusahaan/profil`           | `workspace.company.update`  | `settings.update` |
| GET    | `/dokumen/template`            | `workspace.templates`       | `settings.view`   |
| GET    | `/dokumen/template/{template}` | `workspace.template`        | `settings.view`   |
| PUT    | `/dokumen/template/{template}` | `workspace.template.update` | `settings.update` |

### Settings dan administrasi

| Method | Path                                    | Nama route                      | Permission         |
| ------ | --------------------------------------- | ------------------------------- | ------------------ |
| POST   | `/settings/users`                       | `settings.users.store`          | `users.create`     |
| GET    | `/settings/users`                       | `settings.users.index`          | `users.view`       |
| GET    | `/settings/users/create`                | `settings.users.create`         | `users.create`     |
| GET    | `/settings/users/{user}`                | `settings.users.show`           | `users.view`       |
| PUT    | `/settings/users/{user}`                | `settings.users.update`         | `users.update`     |
| POST   | `/settings/users/{user}/password-reset` | `settings.users.password-reset` | `users.update`     |
| PATCH  | `/settings/users/{user}/deactivate`     | `settings.users.deactivate`     | `users.deactivate` |
| PATCH  | `/settings/users/{user}/reactivate`     | `settings.users.reactivate`     | `users.reactivate` |
| GET    | `/settings/audit-logs`                  | `settings.audit-logs.index`     | `audit_logs.view`  |
| GET    | `/settings/audit-logs/{auditLog}`       | `settings.audit-logs.show`      | `audit_logs.view`  |
| GET    | `/settings/system`                      | `settings.system.index`         | `settings.view`    |
| GET    | `/settings/integrations`                | `settings.integrations.index`   | `settings.view`    |
| PATCH  | `/settings/system`                      | `settings.system.update`        | `settings.update`  |

### Sales & Marketing

| Method | Path                                                                | Nama route                                       | Permission                                |
| ------ | ------------------------------------------------------------------- | ------------------------------------------------ | ----------------------------------------- |
| POST   | `/sales/customers`                                                  | `sales.customers.store`                          | `customers.create`                        |
| GET    | `/sales/customers`                                                  | `sales.customers.index`                          | `customers.view`                          |
| GET    | `/sales/customers/{customer}`                                       | `sales.customers.show`                           | `customers.view`                          |
| PATCH  | `/sales/customers/{customer}`                                       | `sales.customers.update`                         | `customers.update`                        |
| GET    | `/sales/trucking`                                                   | `sales.trucking.index`                           | `trucking_calculations.view`              |
| GET    | `/sales/trucking/create`                                            | `sales.trucking.create`                          | `trucking_calculations.create`            |
| POST   | `/sales/trucking`                                                   | `sales.trucking.store`                           | `trucking_calculations.create`            |
| GET    | `/sales/trucking/{truckingCalculation}`                             | `sales.trucking.show`                            | `trucking_calculations.view`              |
| POST   | `/sales/trucking/{truckingCalculation}/recalculate`                 | `sales.trucking.recalculate`                     | `trucking_calculations.create`            |
| GET    | `/sales/trading`                                                    | `sales.trading.index`                            | `trading_calculations.view`               |
| GET    | `/sales/trading/create`                                             | `sales.trading.create`                           | `trading_calculations.create`             |
| POST   | `/sales/trading`                                                    | `sales.trading.store`                            | `trading_calculations.create`             |
| GET    | `/sales/trading/{tradingCalculation}`                               | `sales.trading.show`                             | `trading_calculations.view`               |
| POST   | `/sales/trading/{tradingCalculation}/recalculate`                   | `sales.trading.recalculate`                      | `trading_calculations.create`             |
| GET    | `/sales/quotations`                                                 | `sales.quotations.index`                         | `quotations.view`                         |
| GET    | `/sales/quotations/create`                                          | `sales.quotations.create`                        | `quotations.create`                       |
| POST   | `/sales/quotations`                                                 | `sales.quotations.store`                         | `quotations.create`                       |
| PATCH  | `/sales/quotations/{quotation}/department`                          | `sales.quotations.assign-department`             | `quotations.assign_historical_department` |
| POST   | `/sales/quotations/{quotation}/release`                             | `sales.quotations.release`                       | `quotations.release`                      |
| GET    | `/sales/quotations/{quotation}`                                     | `sales.quotations.show`                          | `quotations.view`                         |
| GET    | `/sales/customer-pos`                                               | `sales.customer-pos.index`                       | `customer_pos.view`                       |
| GET    | `/sales/customer-pos/create`                                        | `sales.customer-pos.create`                      | `customer_pos.create`                     |
| POST   | `/sales/customer-pos`                                               | `sales.customer-pos.store`                       | `customer_pos.create`                     |
| GET    | `/sales/customer-pos/{customerPurchaseOrder}`                       | `sales.customer-pos.show`                        | `customer_pos.view`                       |
| GET    | `/sales/customer-invoices`                                          | `sales.customer-invoices.index`                  | `customer_invoices.view`                  |
| GET    | `/sales/customer-invoices/create`                                   | `sales.customer-invoices.create`                 | `customer_invoices.create`                |
| POST   | `/sales/customer-invoices`                                          | `sales.customer-invoices.store`                  | `customer_invoices.create`                |
| GET    | `/sales/customer-invoices/{customerInvoice}/trucking-print-preview` | `sales.customer-invoices.trucking-print-preview` | `customer_invoices.view`                  |
| GET    | `/sales/customer-invoices/{customerInvoice}/print-preview`          | `sales.customer-invoices.print-preview`          | `customer_invoices.view`                  |
| GET    | `/sales/customer-invoices/{customerInvoice}`                        | `sales.customer-invoices.show`                   | `customer_invoices.view`                  |
| GET    | `/sales/delivery-notes`                                             | `sales.delivery-notes.index`                     | `delivery_notes.view`                     |
| GET    | `/sales/delivery-notes/create`                                      | `sales.delivery-notes.create`                    | `delivery_notes.create`                   |
| POST   | `/sales/delivery-notes`                                             | `sales.delivery-notes.store`                     | `delivery_notes.create`                   |
| GET    | `/sales/delivery-notes/{deliveryNote}/print-preview`                | `sales.delivery-notes.print-preview`             | `delivery_notes.view`                     |
| GET    | `/sales/delivery-notes/{deliveryNote}`                              | `sales.delivery-notes.show`                      | `delivery_notes.view`                     |
| GET    | `/sales/service-completions`                                        | `sales.service-completions.index`                | `service_completions.view`                |
| GET    | `/sales/service-completions/create`                                 | `sales.service-completions.create`               | `service_completions.create`              |
| POST   | `/sales/service-completions`                                        | `sales.service-completions.store`                | `service_completions.create`              |
| GET    | `/sales/service-completions/{serviceCompletion}`                    | `sales.service-completions.show`                 | `service_completions.view`                |

### Purchasing

| Method | Path                                                               | Nama route                                    | Permission                                   |
| ------ | ------------------------------------------------------------------ | --------------------------------------------- | -------------------------------------------- |
| GET    | `/purchasing/suppliers`                                            | `purchasing.suppliers.index`                  | `suppliers.view`                             |
| GET    | `/purchasing/suppliers/create`                                     | `purchasing.suppliers.create`                 | `suppliers.create`                           |
| POST   | `/purchasing/suppliers`                                            | `purchasing.suppliers.store`                  | `suppliers.create`                           |
| GET    | `/purchasing/suppliers/{supplier}`                                 | `purchasing.suppliers.show`                   | `suppliers.view`                             |
| GET    | `/purchasing/vendor-quotations`                                    | `purchasing.vendor-quotations.index`          | `vendor_quotations.view`                     |
| GET    | `/purchasing/vendor-quotations/create`                             | `purchasing.vendor-quotations.create`         | `vendor_quotations.create`                   |
| POST   | `/purchasing/vendor-quotations`                                    | `purchasing.vendor-quotations.store`          | `vendor_quotations.create`                   |
| GET    | `/purchasing/vendor-quotations/{vendorQuotation}`                  | `purchasing.vendor-quotations.show`           | `vendor_quotations.view`                     |
| GET    | `/purchasing/vendor-purchase-orders`                               | `purchasing.vendor-purchase-orders.index`     | `vendor_purchase_orders.view`                |
| GET    | `/purchasing/vendor-purchase-orders/create`                        | `purchasing.vendor-purchase-orders.create`    | `vendor_purchase_orders.create`              |
| POST   | `/purchasing/vendor-purchase-orders`                               | `purchasing.vendor-purchase-orders.store`     | `vendor_purchase_orders.create`              |
| POST   | `/purchasing/vendor-purchase-orders/{vendorPurchaseOrder}/release` | `purchasing.vendor-purchase-orders.release`   | `vendor_purchase_orders.release`             |
| GET    | `/purchasing/vendor-purchase-orders/{vendorPurchaseOrder}`         | `purchasing.vendor-purchase-orders.show`      | `vendor_purchase_orders.view`                |
| GET    | `/purchasing/goods-receipts`                                       | `purchasing.goods-receipts.index`             | `goods_receipts.view`                        |
| GET    | `/purchasing/goods-receipts/create`                                | `purchasing.goods-receipts.create`            | `goods_receipts.create`                      |
| POST   | `/purchasing/goods-receipts`                                       | `purchasing.goods-receipts.store`             | `goods_receipts.create`                      |
| GET    | `/purchasing/goods-receipts/{goodsReceipt}`                        | `purchasing.goods-receipts.show`              | `goods_receipts.view`                        |
| GET    | `/purchasing/approved-purchase-requests`                           | `purchasing.approved-purchase-requests.index` | `purchasing.approved_purchase_requests.view` |
| GET    | `/purchasing/approved-purchase-requests/{purchaseRequest}`         | `purchasing.approved-purchase-requests.show`  | `purchasing.approved_purchase_requests.view` |
| GET    | `/purchasing/vendor-invoices`                                      | `purchasing.vendor-invoices.index`            | `purchasing.vendor_invoices.view`            |
| GET    | `/purchasing/vendor-invoices/create`                               | `purchasing.vendor-invoices.create`           | `purchasing.vendor_invoices.create`          |
| POST   | `/purchasing/vendor-invoices`                                      | `purchasing.vendor-invoices.store`            | `purchasing.vendor_invoices.create`          |
| GET    | `/purchasing/vendor-invoices/{vendorInvoice}`                      | `purchasing.vendor-invoices.show`             | `purchasing.vendor_invoices.view`            |

### Operasional

| Method | Path                                                                     | Nama route                                  | Permission                           |
| ------ | ------------------------------------------------------------------------ | ------------------------------------------- | ------------------------------------ |
| GET    | `/operational/fleet-units`                                               | `operational.fleet-units.index`             | `fleet_units.view`                   |
| GET    | `/operational/fleet-units/create`                                        | `operational.fleet-units.create`            | `fleet_units.create`                 |
| POST   | `/operational/fleet-units`                                               | `operational.fleet-units.store`             | `fleet_units.create`                 |
| GET    | `/operational/fleet-units/{fleetUnit}`                                   | `operational.fleet-units.show`              | `fleet_units.view`                   |
| GET    | `/operational/schedules`                                                 | `operational.schedules.index`               | `operational_schedules.view`         |
| GET    | `/operational/schedules/create`                                          | `operational.schedules.create`              | `operational_schedules.create`       |
| POST   | `/operational/schedules`                                                 | `operational.schedules.store`               | `operational_schedules.create`       |
| GET    | `/operational/schedules/{operationalSchedule}`                           | `operational.schedules.show`                | `operational_schedules.view`         |
| GET    | `/operational/reconciliations`                                           | `operational.reconciliations.index`         | `operational_reconciliations.view`   |
| GET    | `/operational/reconciliations/create`                                    | `operational.reconciliations.create`        | `operational_reconciliations.create` |
| POST   | `/operational/reconciliations`                                           | `operational.reconciliations.store`         | `operational_reconciliations.create` |
| GET    | `/operational/reconciliations/{operationalReconciliation}/print-preview` | `operational.reconciliations.print-preview` | `operational_reconciliations.view`   |
| GET    | `/operational/reconciliations/{operationalReconciliation}`               | `operational.reconciliations.show`          | `operational_reconciliations.view`   |
| GET    | `/operational/fleet-monitoring`                                          | `operational.monitoring.index`              | `operational_monitoring.view`        |
| GET    | `/operational/delivery-notes/create`                                     | `operational.delivery-notes.create`         | `operational_delivery_notes.create`  |
| POST   | `/operational/delivery-notes`                                            | `operational.delivery-notes.store`          | `operational_delivery_notes.create`  |
| GET    | `/operational/delivery-notes/{deliveryNote}`                             | `operational.delivery-notes.show`           | `operational_delivery_notes.view`    |

### Accounting

| Method | Path                                                      | Nama route                                  | Permission                          |
| ------ | --------------------------------------------------------- | ------------------------------------------- | ----------------------------------- |
| GET    | `/accounting/customer-invoices`                           | `accounting.customer-invoices.index`        | `customer_invoices.accounting_view` |
| GET    | `/accounting/customer-invoices/{customerInvoice}`         | `accounting.customer-invoices.show`         | `customer_invoices.accounting_view` |
| GET    | `/accounting/purchase-requests`                           | `accounting.purchase-requests.index`        | `purchase_requests.view`            |
| GET    | `/accounting/purchase-requests/create`                    | `accounting.purchase-requests.create`       | `purchase_requests.create`          |
| GET    | `/accounting/purchase-requests/review`                    | `accounting.purchase-requests.review.index` | `purchase_requests.review`          |
| GET    | `/accounting/purchase-requests/review/{purchaseRequest}`  | `accounting.purchase-requests.review.show`  | `purchase_requests.review`          |
| POST   | `/accounting/purchase-requests`                           | `accounting.purchase-requests.store`        | `purchase_requests.create`          |
| POST   | `/accounting/purchase-requests/{purchaseRequest}/submit`  | `accounting.purchase-requests.submit`       | `purchase_requests.submit`          |
| POST   | `/accounting/purchase-requests/{purchaseRequest}/approve` | `accounting.purchase-requests.approve`      | `purchase_requests.approve`         |
| POST   | `/accounting/purchase-requests/{purchaseRequest}/reject`  | `accounting.purchase-requests.reject`       | `purchase_requests.reject`          |
| GET    | `/accounting/purchase-requests/{purchaseRequest}`         | `accounting.purchase-requests.show`         | `purchase_requests.view`            |
| GET    | `/accounting/payment-requests`                            | `accounting.payment-requests.index`         | `payment_requests.view`             |
| GET    | `/accounting/payment-requests/create`                     | `accounting.payment-requests.create`        | `payment_requests.create`           |
| POST   | `/accounting/payment-requests`                            | `accounting.payment-requests.store`         | `payment_requests.create`           |
| GET    | `/accounting/payment-requests/{paymentRequest}`           | `accounting.payment-requests.show`          | `payment_requests.view`             |
| GET    | `/accounting/accounts`                                    | `accounting.accounts.index`                 | `accounting_accounts.view`          |
| GET    | `/accounting/accounts/create`                             | `accounting.accounts.create`                | `accounting_accounts.create`        |
| POST   | `/accounting/accounts`                                    | `accounting.accounts.store`                 | `accounting_accounts.create`        |
| GET    | `/accounting/accounts/{account}`                          | `accounting.accounts.show`                  | `accounting_accounts.view`          |
| GET    | `/accounting/vendor-invoices`                             | `accounting.vendor-invoices.index`          | `vendor_invoices.view`              |
| GET    | `/accounting/vendor-invoices/create`                      | `accounting.vendor-invoices.create`         | `vendor_invoices.create`            |
| POST   | `/accounting/vendor-invoices`                             | `accounting.vendor-invoices.store`          | `vendor_invoices.create`            |
| GET    | `/accounting/vendor-invoices/{vendorInvoice}`             | `accounting.vendor-invoices.show`           | `vendor_invoices.view`              |
| GET    | `/accounting/reconciliation`                              | `accounting.reconciliation.index`           | `reconciliation.view`               |
| GET    | `/accounting/reconciliation/create`                       | `accounting.reconciliation.create`          | `reconciliation.create`             |
| POST   | `/accounting/reconciliation`                              | `accounting.reconciliation.store`           | `reconciliation.create`             |
| GET    | `/accounting/reconciliation/{movement}`                   | `accounting.reconciliation.show`            | `reconciliation.view`               |

### HR & GA

| Method | Path                                       | Nama route                        | Permission                  |
| ------ | ------------------------------------------ | --------------------------------- | --------------------------- |
| GET    | `/hr-ga`                                   | `hr-ga.index`                     | `hr_ga.access`              |
| GET    | `/hr-ga/employees`                         | `hr-ga.employees.index`           | `employees.view`            |
| GET    | `/hr-ga/employees/create`                  | `hr-ga.employees.create`          | `employees.create`          |
| POST   | `/hr-ga/employees`                         | `hr-ga.employees.store`           | `employees.create`          |
| GET    | `/hr-ga/employees/{employee}/edit`         | `hr-ga.employees.edit`            | `employees.update`          |
| PUT    | `/hr-ga/employees/{employee}`              | `hr-ga.employees.update`          | `employees.update`          |
| PATCH  | `/hr-ga/employees/{employee}/deactivate`   | `hr-ga.employees.deactivate`      | `employees.deactivate`      |
| PATCH  | `/hr-ga/employees/{employee}/reactivate`   | `hr-ga.employees.reactivate`      | `employees.reactivate`      |
| GET    | `/hr-ga/employees/{employee}`              | `hr-ga.employees.show`            | `employees.view`            |
| GET    | `/hr-ga/attendance`                        | `hr-ga.attendance.index`          | `attendance.view`           |
| GET    | `/hr-ga/attendance/create`                 | `hr-ga.attendance.create`         | `attendance.create`         |
| POST   | `/hr-ga/attendance`                        | `hr-ga.attendance.store`          | `attendance.create`         |
| GET    | `/hr-ga/attendance/{attendance}/edit`      | `hr-ga.attendance.edit`           | `attendance.update`         |
| PUT    | `/hr-ga/attendance/{attendance}`           | `hr-ga.attendance.update`         | `attendance.update`         |
| GET    | `/hr-ga/attendance/{attendance}`           | `hr-ga.attendance.show`           | `attendance.view`           |
| GET    | `/hr-ga/leave`                             | `hr-ga.leave.index`               | `leave.view`                |
| GET    | `/hr-ga/leave/create`                      | `hr-ga.leave.create`              | `leave.create`              |
| POST   | `/hr-ga/leave`                             | `hr-ga.leave.store`               | `leave.create`              |
| GET    | `/hr-ga/leave/{leave}/edit`                | `hr-ga.leave.edit`                | `leave.update`              |
| PUT    | `/hr-ga/leave/{leave}`                     | `hr-ga.leave.update`              | `leave.update`              |
| GET    | `/hr-ga/leave/{leave}`                     | `hr-ga.leave.show`                | `leave.view`                |
| GET    | `/hr-ga/training`                          | `hr-ga.training.index`            | `employee_trainings.view`   |
| GET    | `/hr-ga/training/create`                   | `hr-ga.training.create`           | `employee_trainings.create` |
| POST   | `/hr-ga/training`                          | `hr-ga.training.store`            | `employee_trainings.create` |
| GET    | `/hr-ga/training/{training}/edit`          | `hr-ga.training.edit`             | `employee_trainings.update` |
| PUT    | `/hr-ga/training/{training}`               | `hr-ga.training.update`           | `employee_trainings.update` |
| GET    | `/hr-ga/training/{training}`               | `hr-ga.training.show`             | `employee_trainings.view`   |
| GET    | `/hr-ga/medical`                           | `hr-ga.medical.index`             | `medical_records.view`      |
| GET    | `/hr-ga/medical/create`                    | `hr-ga.medical.create`            | `medical_records.create`    |
| POST   | `/hr-ga/medical`                           | `hr-ga.medical.store`             | `medical_records.create`    |
| GET    | `/hr-ga/medical/{medical}/edit`            | `hr-ga.medical.edit`              | `medical_records.update`    |
| PUT    | `/hr-ga/medical/{medical}`                 | `hr-ga.medical.update`            | `medical_records.update`    |
| GET    | `/hr-ga/medical/{medical}`                 | `hr-ga.medical.show`              | `medical_records.view`      |
| GET    | `/hr-ga/company-assets`                    | `hr-ga.company-assets.index`      | `company_assets.view`       |
| GET    | `/hr-ga/company-assets/create`             | `hr-ga.company-assets.create`     | `company_assets.create`     |
| POST   | `/hr-ga/company-assets`                    | `hr-ga.company-assets.store`      | `company_assets.create`     |
| GET    | `/hr-ga/company-assets/{asset}/edit`       | `hr-ga.company-assets.edit`       | `company_assets.update`     |
| PUT    | `/hr-ga/company-assets/{asset}`            | `hr-ga.company-assets.update`     | `company_assets.update`     |
| PATCH  | `/hr-ga/company-assets/{asset}/custodian`  | `hr-ga.company-assets.assign`     | `company_assets.assign`     |
| PATCH  | `/hr-ga/company-assets/{asset}/deactivate` | `hr-ga.company-assets.deactivate` | `company_assets.deactivate` |
| PATCH  | `/hr-ga/company-assets/{asset}/reactivate` | `hr-ga.company-assets.reactivate` | `company_assets.reactivate` |
| GET    | `/hr-ga/company-assets/{asset}`            | `hr-ga.company-assets.show`       | `company_assets.view`       |

### QMS

| Method | Path                                          | Nama route                          | Permission                      |
| ------ | --------------------------------------------- | ----------------------------------- | ------------------------------- |
| GET    | `/qms/internal-audits`                        | `qms.internal-audits.index`         | `internal_audits.view`          |
| GET    | `/qms/internal-audits/create`                 | `qms.internal-audits.create`        | `internal_audits.create`        |
| POST   | `/qms/internal-audits`                        | `qms.internal-audits.store`         | `internal_audits.create`        |
| GET    | `/qms/internal-audits/{internalAudit}/edit`   | `qms.internal-audits.edit`          | `internal_audits.update`        |
| PUT    | `/qms/internal-audits/{internalAudit}`        | `qms.internal-audits.update`        | `internal_audits.update`        |
| PATCH  | `/qms/internal-audits/{internalAudit}/status` | `qms.internal-audits.change-status` | `internal_audits.change_status` |
| GET    | `/qms/internal-audits/{internalAudit}`        | `qms.internal-audits.show`          | `internal_audits.view`          |
| GET    | `/qms/problem-records`                        | `qms.problem-records.index`         | `problem_records.view`          |
| GET    | `/qms/problem-records/create`                 | `qms.problem-records.create`        | `problem_records.create`        |
| POST   | `/qms/problem-records`                        | `qms.problem-records.store`         | `problem_records.create`        |
| GET    | `/qms/problem-records/{problemRecord}/edit`   | `qms.problem-records.edit`          | `problem_records.update`        |
| PUT    | `/qms/problem-records/{problemRecord}`        | `qms.problem-records.update`        | `problem_records.update`        |
| PATCH  | `/qms/problem-records/{problemRecord}/status` | `qms.problem-records.change-status` | `problem_records.change_status` |
| GET    | `/qms/problem-records/{problemRecord}`        | `qms.problem-records.show`          | `problem_records.view`          |

## 6. Field untuk menyimpan data

Field dengan `.*` adalah isi array. Batas panjang dan format lengkap ada di `app/Http/Requests`.

| Method | Path                                    | Wajib                                                                                                                                                                                        | Opsional                                                                                                                                                                                                                                                                                                                       |
| ------ | --------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| PUT    | `/account/initial-password`             | `current_password`, `password`, `password_confirmation`                                                                                                                                      | -                                                                                                                                                                                                                                                                                                                              |
| POST   | `/settings/users`                       | `name`, `email`, `password`, `password_confirmation`, `role_slug`                                                                                                                            | `department_id`, `position`, `module_access`, `department_access`                                                                                                                                                                                                                                                              |
| PUT    | `/settings/users/{user}`                | `name`, `email`                                                                                                                                                                              | `department_id`, `position`, `role_slug`, `module_access`, `department_access`, `department_transfer_reviewed`, `department_module_omission_confirmed`                                                                                                                                                                         |
| POST   | `/settings/users/{user}/password-reset` | `password`, `password_confirmation`, `current_password`                                                                                                                                      | -                                                                                                                                                                                                                                                                                                                              |
| POST   | `/sales/customers`                      | `name`                                                                                                                                                                                       | `customer_code`, `responsible_user_id`, `notes`                                                                                                                                                                                                                                                                                |
| POST   | `/sales/trucking`                       | `vehicle_unit`, `pickup`, `pickup.name`, `destinations`, `destinations.*.name`, `destinations.*.distance_km`, `costs`, `costs.*.code`, `costs.*.label`, `costs.*.amount`                     | `department_id`, `customer_id`, `pickup.address`, `destinations.*.address`, `distance_km`, `toll_cost`, `operational_parameters`, `operational_parameters.fuel_price_per_liter`, `operational_parameters.fuel_efficiency_km_per_liter`, `operational_parameters.working_hours`, `costs.*.quantity`, `costs.*.unit`, `currency` |
| POST   | `/sales/trading`                        | `transaction_name`, `items`, `items.*.name`, `items.*.quantity`, `items.*.unit`, `items.*.capital_price`, `additional_costs.*.code`, `additional_costs.*.label`, `additional_costs.*.amount` | `department_id`, `customer_id`, `currency`, `items.*.description`, `additional_costs`, `additional_costs.*.quantity`, `additional_costs.*.unit`                                                                                                                                                                                |
| POST   | `/sales/quotations`                     | `source_type`, `source_id`, `customer_id`                                                                                                                                                    | `title`                                                                                                                                                                                                                                                                                                                        |
| POST   | `/sales/customer-pos`                   | `customer_id`, `external_po_number`, `po_date`, `received_at`, `currency`, `order_amount`                                                                                                    | `quotation_ids`, `quotation_amount_confirmation`                                                                                                                                                                                                                                                                               |
| POST   | `/sales/delivery-notes`                 | `customer_purchase_order_id`, `customer_id`, `delivery_date`, `origin_address`, `destination_address`, `items`, `items.*.description`, `items.*.quantity`, `items.*.unit`                    | `vehicle_details`, `driver_name`, `recipient_name`, `notes`                                                                                                                                                                                                                                                                    |
| POST   | `/sales/service-completions`            | `customer_purchase_order_id`, `customer_id`, `completion_date`, `service_description`                                                                                                        | `work_location`, `recipient_name`, `notes`                                                                                                                                                                                                                                                                                     |
| POST   | `/sales/customer-invoices`              | `customer_purchase_order_id`, `customer_id`, `draft_date`, `currency`                                                                                                                        | `operational_reconciliation_ids`                                                                                                                                                                                                                                                                                               |
| POST   | `/purchasing/suppliers`                 | `name`                                                                                                                                                                                       | `contact_person`, `email`, `phone`, `address`                                                                                                                                                                                                                                                                                  |
| POST   | `/purchasing/vendor-quotations`         | `supplier_id`, `quotation_date`, `currency`, `amount`                                                                                                                                        | `vendor_reference_number`, `notes`                                                                                                                                                                                                                                                                                             |
| POST   | `/purchasing/vendor-purchase-orders`    | `supplier_id`, `draft_date`, `currency`, `items`, `items.*.description`, `items.*.quantity`, `items.*.unit`, `items.*.unit_price`                                                            | `vendor_quotation_id`, `notes`, `customer_purchase_order_ids`                                                                                                                                                                                                                                                                  |
| POST   | `/purchasing/goods-receipts`            | `vendor_purchase_order_id`, `recorded_date`, `items`, `items.*.vendor_purchase_order_item_id`, `items.*.quantity`                                                                            | `source_reference`, `notes`                                                                                                                                                                                                                                                                                                    |
| POST   | `/accounting/vendor-invoices`           | `vendor_invoice_number`, `invoice_date`, `amount`, `currency`                                                                                                                                | `supplier_id`, `vendor_name`, `description`, `vendor_purchase_order_ids`, `goods_receipt_ids`                                                                                                                                                                                                                                  |
| POST   | `/operational/fleet-units`              | `unit_code`, `license_plate`                                                                                                                                                                 | `unit_name`                                                                                                                                                                                                                                                                                                                    |
| POST   | `/operational/schedules`                | `scheduled_at`, `customer_id`, `fleet_unit_id`, `driver_name`, `route_description`                                                                                                           | `quotation_id`                                                                                                                                                                                                                                                                                                                 |
| POST   | `/operational/delivery-notes`           | `operational_schedule_id`, `customer_id`, `delivery_date`, `origin_address`, `destination_address`                                                                                           | `vehicle_details`, `driver_name`, `recipient_name`, `notes`                                                                                                                                                                                                                                                                    |
| POST   | `/operational/reconciliations`          | `delivery_note_ids`                                                                                                                                                                          | -                                                                                                                                                                                                                                                                                                                              |
| POST   | `/accounting/purchase-requests`         | `description`, `items`, `items.*.description`, `items.*.quantity`, `items.*.unit`, `items.*.estimated_unit_price`                                                                            | `customer_purchase_order_ids`                                                                                                                                                                                                                                                                                                  |
| POST   | `/accounting/payment-requests`          | `payment_purpose`, `recipient`, `amount`, `currency`, `requested_at`                                                                                                                         | `notes`, `vendor_invoice_ids`, `purchase_request_ids`                                                                                                                                                                                                                                                                          |
| POST   | `/accounting/accounts`                  | `bank_name`, `account_holder`, `account_number`, `currency`                                                                                                                                  | `status`                                                                                                                                                                                                                                                                                                                       |
| POST   | `/accounting/reconciliation`            | `company_bank_account_id`, `transaction_date`, `direction`, `amount`, `source_description`                                                                                                   | `transaction_reference`                                                                                                                                                                                                                                                                                                        |
| POST   | `/hr-ga/employees`                      | `name`, `department_id`                                                                                                                                                                      | `employee_number`, `position_id`, `join_date`                                                                                                                                                                                                                                                                                  |
| POST   | `/hr-ga/attendance`                     | `submission_token`, `employee_id`, `attendance_date`                                                                                                                                         | `check_in_at`, `check_out_at`, `notes`                                                                                                                                                                                                                                                                                         |
| POST   | `/hr-ga/leave`                          | `submission_token`, `employee_id`, `leave_type`, `start_date`, `end_date`                                                                                                                    | `notes`                                                                                                                                                                                                                                                                                                                        |
| POST   | `/hr-ga/training`                       | `submission_token`, `employee_id`, `training_name`, `start_date`                                                                                                                             | `provider`, `end_date`, `notes`                                                                                                                                                                                                                                                                                                |
| POST   | `/hr-ga/medical`                        | `submission_token`, `employee_id`, `scheduled_date`                                                                                                                                          | `completed_date`                                                                                                                                                                                                                                                                                                               |
| POST   | `/hr-ga/company-assets`                 | `submission_token`, `asset_number`, `name`, `asset_type`, `department_id`                                                                                                                    | `custodian_employee_id`, `location`, `notes`                                                                                                                                                                                                                                                                                   |
| POST   | `/qms/internal-audits`                  | `submission_token`, `audit_number`, `title`, `audit_type`, `department_id`, `scheduled_date`                                                                                                 | `auditor_employee_id`, `scope`                                                                                                                                                                                                                                                                                                 |
| POST   | `/qms/problem-records`                  | `submission_token`, `problem_number`, `title`, `problem_type`, `description`, `department_id`, `reported_date`                                                                               | `responsible_employee_id`, `due_date`, `follow_up`                                                                                                                                                                                                                                                                             |

Catatan:

- `/purchasing/vendor-invoices` memakai field yang sama dengan `/accounting/vendor-invoices`. Isi `supplier_id` untuk supplier terdaftar, atau `vendor_name` untuk vendor yang belum terdaftar, sesuai yang diminta form.
- `department_id` pada Quotation, Purchase Request, Payment Request, dan dokumen Purchasing hanya diterima dari pengguna yang boleh memilih Department. Untuk pengguna lain, Department diambil dari akun.
- `submission_token` adalah UUID dari halaman form. Fungsinya mencegah data tersimpan dua kali saat tombol ditekan berulang.
- `quotation_amount_confirmation` dikirim saat nominal PO Customer berbeda dari Quotation dan pengguna sudah mengonfirmasi.
- Endpoint PUT memakai field yang sama dengan POST, tanpa `submission_token`. PUT presensi, cuti, training, dan medical juga tanpa `employee_id`.

Aksi tanpa form lengkap:

| Aksi                                             | Field                                                                                   |
| ------------------------------------------------ | --------------------------------------------------------------------------------------- |
| Status Internal Audit                            | `status`: `scheduled`, `in_progress`, `completed`                                       |
| Status Problem Record                            | `status`: `open`, `in_progress`, `completed`                                            |
| Tolak Purchase Request                           | `reason`, 3 sampai 2000 karakter                                                        |
| Penanggung jawab barang (`/custodian`)           | `custodian_employee_id`, kosong berarti dilepas                                         |
| Ajukan atau setujui Purchase Request             | Tanpa field                                                                             |
| Release Quotation atau PO Vendor                 | Tanpa field                                                                             |
| Aktifkan atau nonaktifkan akun, karyawan, barang | Tanpa field                                                                             |
| Pengaturan sistem                                | `key` (hanya `app.company_name`) dan `value`                                            |
| Template dokumen                                 | `version`, `heading`, `introduction`, `footer`                                          |
| Profil perusahaan                                | `version`, `name`, dan field profil. Logo dan ikon maksimal 2 MB, favicon maksimal 1 MB |

`version` pada template dan profil harus sama dengan versi yang sedang tersimpan. Kalau orang lain sudah menyimpan lebih dulu, permintaan ditolak dan halaman perlu dimuat ulang.

## 7. Menambah endpoint

1. Tambahkan route di `routes/web.php`, di dalam grup yang sudah memakai middleware `auth`.
2. Buat Form Request untuk validasi, dan Policy untuk izin.
3. Taruh aturan bisnis di Service, dalam satu transaksi dengan pencatatan audit log.
4. Daftarkan permission baru di `config/permissions.php`, `config/rbac.php`, dan `config/module_access.php`.
5. Tambahkan test di `tests/Feature`, termasuk kasus ditolak (403).
6. Perbarui dokumen ini.

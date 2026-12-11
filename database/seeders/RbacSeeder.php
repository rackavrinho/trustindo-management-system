<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RbacSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $role = Role::firstOrCreate(
                ['slug' => 'super_admin'],
                [
                    'name' => 'Super Admin',
                    'description' => 'Administrator utama sistem TRUSTINDO AI',
                ]
            );
            $initializeSuperAdminGrants = $role->wasRecentlyCreated;

            $role->forceFill([
                'is_system' => true,
            ])->save();

            Permission::firstOrCreate(
                ['slug' => 'dashboard.view_department'],
                [
                    'name' => 'Lihat dashboard departemen',
                    'module' => 'dashboard',
                    'description' => 'Melihat pekerjaan dalam departemen sendiri',
                ]
            );

            $permissions = [
                [
                    'name' => 'View Users',
                    'slug' => 'users.view',
                    'module' => 'users',
                    'description' => 'Melihat daftar pengguna',
                ],
                [
                    'name' => 'Create Users',
                    'slug' => 'users.create',
                    'module' => 'users',
                    'description' => 'Membuat akun pengguna',
                ],
                [
                    'name' => 'Update Users',
                    'slug' => 'users.update',
                    'module' => 'users',
                    'description' => 'Memperbarui data pengguna',
                ],
                [
                    'name' => 'Deactivate Users',
                    'slug' => 'users.deactivate',
                    'module' => 'users',
                    'description' => 'Menonaktifkan akun pengguna',
                ],
                [
                    'name' => 'Assign Roles',
                    'slug' => 'roles.assign',
                    'module' => 'roles',
                    'description' => 'Mengatur role pengguna',
                ],
                [
                    'name' => 'Reactivate Users',
                    'slug' => 'users.reactivate',
                    'module' => 'users',
                    'description' => 'Mengaktifkan kembali akun karyawan',
                ],
                [
                    'name' => 'View Audit Logs',
                    'slug' => 'audit_logs.view',
                    'module' => 'audit_logs',
                    'description' => 'Melihat riwayat aktivitas administratif sistem',
                ],
                [
                    'name' => 'View System Settings',
                    'slug' => 'settings.view',
                    'module' => 'settings',
                    'description' => 'Melihat konfigurasi sistem',
                ],
                [
                    'name' => 'Update System Settings',
                    'slug' => 'settings.update',
                    'module' => 'settings',
                    'description' => 'Memperbarui konfigurasi sistem',
                ],
                [
                    'name' => 'View Customers',
                    'slug' => 'customers.view',
                    'module' => 'customers',
                    'description' => 'Melihat daftar dan detail customer',
                ],
                [
                    'name' => 'Create Customers',
                    'slug' => 'customers.create',
                    'module' => 'customers',
                    'description' => 'Menambahkan customer baru',
                ],
                [
                    'name' => 'Delete Unused Customers',
                    'slug' => 'customers.delete',
                    'module' => 'customers',
                    'description' => 'Menghapus sementara customer tanpa referensi transaksi',
                ],
                [
                    'name' => 'Restore Customers',
                    'slug' => 'customers.restore',
                    'module' => 'customers',
                    'description' => 'Memulihkan customer yang dihapus sementara',
                ],
                [
                    'name' => 'View Suppliers & Vendors',
                    'slug' => 'suppliers.view',
                    'module' => 'suppliers',
                    'description' => 'Melihat daftar dan detail Supplier/Vendor Purchasing',
                ],
                [
                    'name' => 'Create Suppliers & Vendors',
                    'slug' => 'suppliers.create',
                    'module' => 'suppliers',
                    'description' => 'Menambahkan Supplier/Vendor pada master Purchasing',
                ],
                [
                    'name' => 'Delete Unused Suppliers & Vendors',
                    'slug' => 'suppliers.delete',
                    'module' => 'suppliers',
                    'description' => 'Menghapus sementara Supplier tanpa referensi transaksi',
                ],
                [
                    'name' => 'Restore Suppliers & Vendors',
                    'slug' => 'suppliers.restore',
                    'module' => 'suppliers',
                    'description' => 'Memulihkan Supplier yang dihapus sementara',
                ],
                [
                    'name' => 'View Vendor Quotations',
                    'slug' => 'vendor_quotations.view',
                    'module' => 'vendor_quotations',
                    'description' => 'Melihat draft Quotation Vendor sesuai scope Purchasing',
                ],
                [
                    'name' => 'Create Vendor Quotations',
                    'slug' => 'vendor_quotations.create',
                    'module' => 'vendor_quotations',
                    'description' => 'Mencatat draft Quotation Vendor pada Purchasing',
                ],
                [
                    'name' => 'Assign Department for Vendor Quotations',
                    'slug' => 'vendor_quotations.assign_department',
                    'module' => 'vendor_quotations',
                    'description' => 'Menetapkan Department Purchasing aktif saat membuat Quotation Vendor tanpa Department akun',
                ],
                [
                    'name' => 'Update Customers',
                    'slug' => 'customers.update',
                    'module' => 'customers',
                    'description' => 'Memperbarui data customer',
                ],
                [
                    'name' => 'View Trucking Calculations',
                    'slug' => 'trucking_calculations.view',
                    'module' => 'trucking_calculations',
                    'description' => 'Melihat kalkulasi trucking sesuai cakupan akses',
                ],
                [
                    'name' => 'Create Trucking Calculations',
                    'slug' => 'trucking_calculations.create',
                    'module' => 'trucking_calculations',
                    'description' => 'Membuat dan menghitung ulang snapshot trucking',
                ],
                [
                    'name' => 'Delete Unused Trucking Calculations',
                    'slug' => 'trucking_calculations.delete',
                    'module' => 'trucking_calculations',
                    'description' => 'Menghapus sementara kalkulasi trucking yang tidak digunakan transaksi',
                ],
                [
                    'name' => 'Restore Trucking Calculations',
                    'slug' => 'trucking_calculations.restore',
                    'module' => 'trucking_calculations',
                    'description' => 'Memulihkan kalkulasi trucking yang dihapus sementara',
                ],
                [
                    'name' => 'View Trading Calculations',
                    'slug' => 'trading_calculations.view',
                    'module' => 'trading_calculations',
                    'description' => 'Melihat kalkulasi trading sesuai cakupan akses',
                ],
                [
                    'name' => 'Create Trading Calculations',
                    'slug' => 'trading_calculations.create',
                    'module' => 'trading_calculations',
                    'description' => 'Membuat dan menghitung ulang snapshot trading',
                ],
                [
                    'name' => 'Delete Unused Trading Calculations',
                    'slug' => 'trading_calculations.delete',
                    'module' => 'trading_calculations',
                    'description' => 'Menghapus sementara kalkulasi trading yang tidak digunakan transaksi',
                ],
                [
                    'name' => 'Restore Trading Calculations',
                    'slug' => 'trading_calculations.restore',
                    'module' => 'trading_calculations',
                    'description' => 'Memulihkan kalkulasi trading yang dihapus sementara',
                ],
                [
                    'name' => 'View Quotations',
                    'slug' => 'quotations.view',
                    'module' => 'quotations',
                    'description' => 'Melihat quotation sesuai cakupan akses',
                ],
                [
                    'name' => 'Create Quotations',
                    'slug' => 'quotations.create',
                    'module' => 'quotations',
                    'description' => 'Membuat draft quotation dari kalkulasi yang dapat diakses',
                ],
                [
                    'name' => 'Release Quotations',
                    'slug' => 'quotations.release',
                    'module' => 'quotations',
                    'description' => 'Menerbitkan quotation draft untuk customer',
                ],
                [
                    'name' => 'View Customer POs',
                    'slug' => 'customer_pos.view',
                    'module' => 'customer_pos',
                    'description' => 'Melihat catatan PO Customer sesuai cakupan akses',
                ],
                [
                    'name' => 'Record Customer POs',
                    'slug' => 'customer_pos.create',
                    'module' => 'customer_pos',
                    'description' => 'Mencatat PO yang diterima dari Customer',
                ],
                [
                    'name' => 'View Customer Invoices',
                    'slug' => 'customer_invoices.view',
                    'module' => 'customer_invoices',
                    'description' => 'Melihat draft invoice sesuai cakupan akses',
                ],
                [
                    'name' => 'Read Customer Invoices in Accounting',
                    'slug' => 'customer_invoices.accounting_view',
                    'module' => 'accounting',
                    'description' => 'Membaca draft Invoice Customer lintas pembuat melalui ruang Accounting',
                ],
                [
                    'name' => 'View Own Purchase Requests',
                    'slug' => 'purchase_requests.view',
                    'module' => 'purchase_requests',
                    'description' => 'Melihat Purchase Request draft milik sendiri',
                ],
                [
                    'name' => 'Create Purchase Request Drafts',
                    'slug' => 'purchase_requests.create',
                    'module' => 'purchase_requests',
                    'description' => 'Membuat draft Purchase Request pada departemen pengguna',
                ],
                [
                    'name' => 'Submit Purchase Requests',
                    'slug' => 'purchase_requests.submit',
                    'module' => 'purchase_requests',
                    'description' => 'Mengajukan Purchase Request milik sendiri untuk ditinjau',
                ],
                [
                    'name' => 'Review Purchase Requests',
                    'slug' => 'purchase_requests.review',
                    'module' => 'purchase_requests',
                    'description' => 'Membuka antrean review Purchase Request dalam Department Accounting aktif',
                ],
                [
                    'name' => 'Approve Purchase Requests',
                    'slug' => 'purchase_requests.approve',
                    'module' => 'purchase_requests',
                    'description' => 'Menyetujui Purchase Request setelah memiliki permission review',
                ],
                [
                    'name' => 'Reject Purchase Requests',
                    'slug' => 'purchase_requests.reject',
                    'module' => 'purchase_requests',
                    'description' => 'Menolak Purchase Request setelah memiliki permission review',
                ],
                [
                    'name' => 'Assign Department for Purchase Requests',
                    'slug' => 'purchase_requests.assign_department',
                    'module' => 'purchase_requests',
                    'description' => 'Menetapkan Department Accounting aktif saat membuat Purchase Request tanpa Department akun',
                ],
                [
                    'name' => 'Reference Trading Customer POs in Purchase Requests',
                    'slug' => 'purchase_requests.customer_po_reference',
                    'module' => 'purchase_requests',
                    'description' => 'Memilih ringkasan Customer PO Trading sebagai referensi manual Purchase Request',
                ],
                [
                    'name' => 'View Approved Purchase Requests in Purchasing',
                    'slug' => 'purchasing.approved_purchase_requests.view',
                    'module' => 'purchasing',
                    'description' => 'Melihat Purchase Request yang kelak disetujui dengan bukti approval yang sah',
                ],
                [
                    'name' => 'View Vendor Invoices in Purchasing',
                    'slug' => 'purchasing.vendor_invoices.view',
                    'module' => 'purchasing',
                    'description' => 'Membuka halaman integrasi read-only Invoice Vendor Purchasing; tidak memperluas scope Accounting',
                ],
                [
                    'name' => 'Create Vendor Invoice Drafts in Purchasing',
                    'slug' => 'purchasing.vendor_invoices.create',
                    'module' => 'purchasing',
                    'description' => 'Mencatat draft pada tabel Invoice Vendor bersama menggunakan scope Purchasing',
                ],
                [
                    'name' => 'View Vendor Purchase Orders',
                    'slug' => 'vendor_purchase_orders.view',
                    'module' => 'vendor_purchase_orders',
                    'description' => 'Melihat draft Purchase Order sesuai scope Purchasing',
                ],
                [
                    'name' => 'Create Vendor Purchase Orders',
                    'slug' => 'vendor_purchase_orders.create',
                    'module' => 'vendor_purchase_orders',
                    'description' => 'Membuat draft Purchase Order pada Purchasing',
                ],
                [
                    'name' => 'Assign Department for Vendor Purchase Orders',
                    'slug' => 'vendor_purchase_orders.assign_department',
                    'module' => 'vendor_purchase_orders',
                    'description' => 'Menetapkan Department Purchasing aktif saat membuat Vendor Purchase Order tanpa Department akun',
                ],
                [
                    'name' => 'Release Vendor Purchase Orders',
                    'slug' => 'vendor_purchase_orders.release',
                    'module' => 'vendor_purchase_orders',
                    'description' => 'Menerbitkan Vendor Purchase Order draft sesuai scope Purchasing',
                ],
                [
                    'name' => 'Reference Trading Customer POs in Vendor Purchase Orders',
                    'slug' => 'vendor_purchase_orders.customer_po_reference',
                    'module' => 'vendor_purchase_orders',
                    'description' => 'Memilih ringkasan Customer PO Trading sebagai referensi manual Vendor Purchase Order',
                ],
                [
                    'name' => 'View Goods Receipt Drafts',
                    'slug' => 'goods_receipts.view',
                    'module' => 'goods_receipts',
                    'description' => 'Melihat draft catatan penerimaan sementara sesuai scope Purchasing',
                ],
                [
                    'name' => 'Create Goods Receipt Drafts',
                    'slug' => 'goods_receipts.create',
                    'module' => 'goods_receipts',
                    'description' => 'Mencatat draft penerimaan sementara dari PO yang dapat diakses',
                ],
                [
                    'name' => 'Assign Department for Goods Receipts',
                    'slug' => 'goods_receipts.assign_department',
                    'module' => 'goods_receipts',
                    'description' => 'Menetapkan Department Purchasing aktif saat membuat Goods Receipt tanpa Department akun',
                ],
                [
                    'name' => 'View Own Payment Requests',
                    'slug' => 'payment_requests.view',
                    'module' => 'payment_requests',
                    'description' => 'Melihat Payment Request draft milik sendiri',
                ],
                [
                    'name' => 'Create Payment Request Drafts',
                    'slug' => 'payment_requests.create',
                    'module' => 'payment_requests',
                    'description' => 'Membuat draft Payment Request pada departemen pengguna',
                ],
                [
                    'name' => 'Assign Department for Payment Requests',
                    'slug' => 'payment_requests.assign_department',
                    'module' => 'payment_requests',
                    'description' => 'Menetapkan Department Accounting aktif saat membuat Payment Request tanpa Department akun',
                ],
                [
                    'name' => 'View Company Bank Accounts',
                    'slug' => 'accounting_accounts.view',
                    'module' => 'accounting_accounts',
                    'description' => 'Melihat master rekening perusahaan sesuai akses Accounting',
                ],
                [
                    'name' => 'Create Company Bank Accounts',
                    'slug' => 'accounting_accounts.create',
                    'module' => 'accounting_accounts',
                    'description' => 'Mencatat rekening perusahaan dengan nomor terenkripsi',
                ],
                [
                    'name' => 'View Vendor Invoice Drafts',
                    'slug' => 'vendor_invoices.view',
                    'module' => 'vendor_invoices',
                    'description' => 'Melihat draft Invoice Vendor sesuai scope pencatat',
                ],
                [
                    'name' => 'Create Vendor Invoice Drafts',
                    'slug' => 'vendor_invoices.create',
                    'module' => 'vendor_invoices',
                    'description' => 'Mencatat draft Invoice Vendor pada departemen Accounting',
                ],
                [
                    'name' => 'Reference Purchasing Vendor Invoices in Payment Requests',
                    'slug' => 'vendor_invoices.payment_request_reference',
                    'module' => 'vendor_invoices',
                    'description' => 'Memilih draft Invoice Vendor Purchasing sebagai referensi Payment Request Accounting',
                ],
                [
                    'name' => 'View Manual Bank Movement References',
                    'slug' => 'reconciliation.view',
                    'module' => 'reconciliation',
                    'description' => 'Melihat referensi mutasi manual sesuai scope pencatat',
                ],
                [
                    'name' => 'Create Manual Bank Movement References',
                    'slug' => 'reconciliation.create',
                    'module' => 'reconciliation',
                    'description' => 'Mencatat referensi mutasi manual yang belum diverifikasi',
                ],
                [
                    'name' => 'Create Customer Invoice Drafts',
                    'slug' => 'customer_invoices.create',
                    'module' => 'customer_invoices',
                    'description' => 'Membuat draft invoice dari PO yang dapat diakses',
                ],
                [
                    'name' => 'View Customer PO for Invoicing',
                    'slug' => 'customer_pos.view_for_invoicing',
                    'module' => 'customer_pos',
                    'description' => 'Permission eksplisit bagi Accounting untuk mengakses PO saat menyiapkan invoice',
                ],
                [
                    'name' => 'View Delivery Notes',
                    'slug' => 'delivery_notes.view',
                    'module' => 'delivery_notes',
                    'description' => 'Melihat catatan pengiriman sesuai scope PO',
                ],
                [
                    'name' => 'Create Delivery Notes',
                    'slug' => 'delivery_notes.create',
                    'module' => 'delivery_notes',
                    'description' => 'Mencatat pengiriman barang pada PO yang dapat diakses',
                ],
                [
                    'name' => 'View Service Completion Records',
                    'slug' => 'service_completions.view',
                    'module' => 'service_completions',
                    'description' => 'Melihat catatan penyelesaian jasa sesuai scope PO',
                ],
                [
                    'name' => 'Create Service Completion Records',
                    'slug' => 'service_completions.create',
                    'module' => 'service_completions',
                    'description' => 'Mencatat penyelesaian jasa pada PO yang dapat diakses',
                ],
                [
                    'name' => 'View Fleet Units',
                    'slug' => 'fleet_units.view',
                    'module' => 'fleet_units',
                    'description' => 'Melihat master Unit Armada sesuai akses Operasional',
                ],
                [
                    'name' => 'Create Fleet Units',
                    'slug' => 'fleet_units.create',
                    'module' => 'fleet_units',
                    'description' => 'Mencatat Unit Armada pada Operasional',
                ],
                [
                    'name' => 'Delete Unused Fleet Units',
                    'slug' => 'fleet_units.delete',
                    'module' => 'fleet_units',
                    'description' => 'Menghapus sementara unit yang belum memiliki Schedule',
                ],
                [
                    'name' => 'Restore Fleet Units',
                    'slug' => 'fleet_units.restore',
                    'module' => 'fleet_units',
                    'description' => 'Memulihkan unit armada yang dihapus sementara',
                ],
                [
                    'name' => 'View Operational Schedules',
                    'slug' => 'operational_schedules.view',
                    'module' => 'operational_schedules',
                    'description' => 'Melihat draft Schedule sesuai akses Operasional',
                ],
                [
                    'name' => 'Create Operational Schedule Drafts',
                    'slug' => 'operational_schedules.create',
                    'module' => 'operational_schedules',
                    'description' => 'Mencatat draft Schedule pada Operasional',
                ],
                [
                    'name' => 'Reference Released Trucking Quotations in Operational Schedules',
                    'slug' => 'operational_schedules.quotation_reference',
                    'module' => 'operational_schedules',
                    'description' => 'Memilih ringkasan Quotation Trucking released sebagai referensi manual Schedule',
                ],
                [
                    'name' => 'View Operational Fleet Monitoring',
                    'slug' => 'operational_monitoring.view',
                    'module' => 'operational_monitoring',
                    'description' => 'Melihat ringkasan Unit dan Schedule draft pada Operasional',
                ],
                [
                    'name' => 'View Operational Customer Delivery Notes',
                    'slug' => 'operational_delivery_notes.view',
                    'module' => 'operational_delivery_notes',
                    'description' => 'Melihat Surat Jalan yang terhubung dengan Schedule dalam scope Operasional',
                ],
                [
                    'name' => 'Create Operational Customer Delivery Notes',
                    'slug' => 'operational_delivery_notes.create',
                    'module' => 'operational_delivery_notes',
                    'description' => 'Mencatat Surat Jalan Customer dari Schedule yang diizinkan',
                ],
                [
                    'name' => 'View Operational Reconciliations',
                    'slug' => 'operational_reconciliations.view',
                    'module' => 'operational_reconciliations',
                    'description' => 'Melihat pencatatan Rekonsil Operational',
                ],
                [
                    'name' => 'Create Operational Reconciliations',
                    'slug' => 'operational_reconciliations.create',
                    'module' => 'operational_reconciliations',
                    'description' => 'Mencatat Rekonsil dari Surat Jalan Operational yang sesuai',
                ],
                [
                    'name' => 'Access HR & GA',
                    'slug' => 'hr_ga.access',
                    'module' => 'hr_ga',
                    'description' => 'Mengakses area HR & GA',
                ],
                [
                    'name' => 'View Employees',
                    'slug' => 'employees.view',
                    'module' => 'hr_ga',
                    'description' => 'Melihat record karyawan lintas department sesuai grant role',
                ],
                [
                    'name' => 'Create Employees',
                    'slug' => 'employees.create',
                    'module' => 'hr_ga',
                    'description' => 'Mencatat Employee Record tanpa membuat User Account',
                ],
                [
                    'name' => 'Update Employees',
                    'slug' => 'employees.update',
                    'module' => 'hr_ga',
                    'description' => 'Memperbarui field Employee Record yang diizinkan',
                ],
                [
                    'name' => 'Deactivate Employees',
                    'slug' => 'employees.deactivate',
                    'module' => 'hr_ga',
                    'description' => 'Menonaktifkan Employee Record tanpa mengubah User Account',
                ],
                [
                    'name' => 'Reactivate Employees',
                    'slug' => 'employees.reactivate',
                    'module' => 'hr_ga',
                    'description' => 'Mengaktifkan kembali Employee Record',
                ],
                [
                    'name' => 'View Attendance Records',
                    'slug' => 'attendance.view',
                    'module' => 'hr_ga',
                    'description' => 'Melihat pencatatan presensi karyawan',
                ],
                [
                    'name' => 'Create Attendance Records',
                    'slug' => 'attendance.create',
                    'module' => 'hr_ga',
                    'description' => 'Mencatat presensi secara manual',
                ],
                [
                    'name' => 'Correct Attendance Records',
                    'slug' => 'attendance.update',
                    'module' => 'hr_ga',
                    'description' => 'Mengoreksi pencatatan presensi',
                ],
                [
                    'name' => 'View Leave Records',
                    'slug' => 'leave.view',
                    'module' => 'hr_ga',
                    'description' => 'Melihat pencatatan cuti administratif',
                ],
                [
                    'name' => 'Create Leave Records',
                    'slug' => 'leave.create',
                    'module' => 'hr_ga',
                    'description' => 'Mencatat cuti secara administratif',
                ],
                [
                    'name' => 'Update Leave Records',
                    'slug' => 'leave.update',
                    'module' => 'hr_ga',
                    'description' => 'Memperbarui pencatatan cuti administratif',
                ],
                [
                    'name' => 'View Employee Training Records',
                    'slug' => 'employee_trainings.view',
                    'module' => 'hr_ga',
                    'description' => 'Melihat catatan training karyawan',
                ],
                [
                    'name' => 'Create Employee Training Records',
                    'slug' => 'employee_trainings.create',
                    'module' => 'hr_ga',
                    'description' => 'Mencatat training karyawan secara administratif',
                ],
                [
                    'name' => 'Update Employee Training Records',
                    'slug' => 'employee_trainings.update',
                    'module' => 'hr_ga',
                    'description' => 'Memperbarui catatan training karyawan',
                ],
                [
                    'name' => 'View Medical Administration Records',
                    'slug' => 'medical_records.view',
                    'module' => 'hr_ga',
                    'description' => 'Melihat metadata administrasi Medical dengan grant eksplisit',
                ],
                [
                    'name' => 'Create Medical Administration Records',
                    'slug' => 'medical_records.create',
                    'module' => 'hr_ga',
                    'description' => 'Mencatat metadata administrasi Medical dengan grant eksplisit',
                ],
                [
                    'name' => 'Update Medical Administration Records',
                    'slug' => 'medical_records.update',
                    'module' => 'hr_ga',
                    'description' => 'Memperbarui metadata administrasi Medical dengan grant eksplisit',
                ],
                [
                    'name' => 'View Company Assets',
                    'slug' => 'company_assets.view',
                    'module' => 'hr_ga',
                    'description' => 'Melihat inventaris administratif barang perusahaan',
                ],
                [
                    'name' => 'Create Company Assets',
                    'slug' => 'company_assets.create',
                    'module' => 'hr_ga',
                    'description' => 'Mencatat barang perusahaan',
                ],
                [
                    'name' => 'Update Company Assets',
                    'slug' => 'company_assets.update',
                    'module' => 'hr_ga',
                    'description' => 'Memperbarui atribut barang perusahaan',
                ],
                [
                    'name' => 'Assign Company Asset Custodians',
                    'slug' => 'company_assets.assign',
                    'module' => 'hr_ga',
                    'description' => 'Menetapkan atau melepas Employee penanggung jawab barang',
                ],
                [
                    'name' => 'Deactivate Company Assets',
                    'slug' => 'company_assets.deactivate',
                    'module' => 'hr_ga',
                    'description' => 'Menonaktifkan status administratif barang',
                ],
                [
                    'name' => 'Reactivate Company Assets',
                    'slug' => 'company_assets.reactivate',
                    'module' => 'hr_ga',
                    'description' => 'Mengaktifkan kembali status administratif barang',
                ],
                [
                    'name' => 'Reference Operational Reconciliations in Customer Invoices',
                    'slug' => 'customer_invoices.operational_reconciliation_reference',
                    'module' => 'customer_invoices',
                    'description' => 'Memilih referensi Rekonsil Operational yang sesuai Customer pada draft Invoice',
                ],
                [
                    'name' => 'Access QMS',
                    'slug' => 'qms.access',
                    'module' => 'qms',
                    'description' => 'Mengakses area QMS yang telah diberikan melalui Role',
                ],
                [
                    'name' => 'View Internal Audits',
                    'slug' => 'internal_audits.view',
                    'module' => 'qms',
                    'description' => 'Melihat Internal Audit dalam cakupan department yang diizinkan',
                ],
                [
                    'name' => 'Create Internal Audits',
                    'slug' => 'internal_audits.create',
                    'module' => 'qms',
                    'description' => 'Mencatat Internal Audit dalam cakupan department yang diizinkan',
                ],
                [
                    'name' => 'Update Internal Audits',
                    'slug' => 'internal_audits.update',
                    'module' => 'qms',
                    'description' => 'Memperbarui data administratif Internal Audit yang diizinkan',
                ],
                [
                    'name' => 'Change Internal Audit Status',
                    'slug' => 'internal_audits.change_status',
                    'module' => 'qms',
                    'description' => 'Mengubah status administratif Internal Audit secara manual',
                ],
                [
                    'name' => 'Access Internal Audits Across Departments',
                    'slug' => 'internal_audits.cross_department',
                    'module' => 'qms',
                    'description' => 'Melihat dan mengelola Internal Audit lintas department dengan grant eksplisit',
                ],
                [
                    'name' => 'View Problem Records',
                    'slug' => 'problem_records.view',
                    'module' => 'qms',
                    'description' => 'Melihat Problem Record dalam cakupan department yang diizinkan',
                ],
                [
                    'name' => 'Create Problem Records',
                    'slug' => 'problem_records.create',
                    'module' => 'qms',
                    'description' => 'Mencatat Problem Record dalam cakupan department yang diizinkan',
                ],
                [
                    'name' => 'Update Problem Records',
                    'slug' => 'problem_records.update',
                    'module' => 'qms',
                    'description' => 'Memperbarui data administratif Problem Record',
                ],
                [
                    'name' => 'Change Problem Record Status',
                    'slug' => 'problem_records.change_status',
                    'module' => 'qms',
                    'description' => 'Mengubah status administratif Problem Record secara manual',
                ],
                [
                    'name' => 'Access Problem Records Across Departments',
                    'slug' => 'problem_records.cross_department',
                    'module' => 'qms',
                    'description' => 'Melihat dan mengelola Problem Record lintas department dengan grant eksplisit',
                ],
            ];

            $superAdminDefaultPermissionIds = [];
            $permissionIdsBySlug = [];
            $superAdminSalesPermissionSlugs = [
                'trucking_calculations.view',
                'trucking_calculations.create',
                'trading_calculations.view',
                'trading_calculations.create',
                'quotations.view',
                'quotations.create',
                'quotations.release',
                'customer_pos.view',
                'customer_pos.create',
                'delivery_notes.view',
                'delivery_notes.create',
                'service_completions.view',
                'service_completions.create',
                'customer_invoices.view',
                'customer_invoices.create',
                'customer_invoices.operational_reconciliation_reference',
            ];
            $superAdminAccountingPermissionSlugs = [
                'purchase_requests.view',
                'purchase_requests.create',
                'purchase_requests.customer_po_reference',
                'payment_requests.view',
                'payment_requests.create',
                'accounting_accounts.view',
                'accounting_accounts.create',
                'customer_invoices.accounting_view',
                'vendor_invoices.view',
                'vendor_invoices.create',
                'vendor_invoices.payment_request_reference',
                'reconciliation.view',
                'reconciliation.create',
            ];
            $superAdminPurchasingPermissionSlugs = [
                'suppliers.view',
                'suppliers.create',
                'vendor_quotations.view',
                'vendor_quotations.create',
                'purchasing.approved_purchase_requests.view',
                'vendor_purchase_orders.view',
                'vendor_purchase_orders.create',
                'vendor_purchase_orders.release',
                'vendor_purchase_orders.customer_po_reference',
                'goods_receipts.view',
                'goods_receipts.create',
                'purchasing.vendor_invoices.view',
                'purchasing.vendor_invoices.create',
            ];
            $superAdminOperationalPermissionSlugs = [
                'fleet_units.view',
                'fleet_units.create',
                'operational_schedules.view',
                'operational_schedules.create',
                'operational_schedules.quotation_reference',
                'operational_monitoring.view',
                'operational_delivery_notes.view',
                'operational_delivery_notes.create',
                'operational_reconciliations.view',
                'operational_reconciliations.create',
            ];
            $superAdminHrgaPermissionSlugs = [
                'hr_ga.access',
                'employees.view',
                'employees.create',
                'employees.update',
                'employees.deactivate',
                'employees.reactivate',
                'attendance.view',
                'attendance.create',
                'attendance.update',
                'leave.view',
                'leave.create',
                'leave.update',
                'employee_trainings.view',
                'employee_trainings.create',
                'employee_trainings.update',
                'company_assets.view',
                'company_assets.create',
                'company_assets.update',
                'company_assets.assign',
                'company_assets.deactivate',
                'company_assets.reactivate',
            ];
            $controlledDeletePermissionSlugs = [
                'customers.delete', 'customers.restore',
                'suppliers.delete', 'suppliers.restore',
                'fleet_units.delete', 'fleet_units.restore',
                'trucking_calculations.delete', 'trucking_calculations.restore',
                'trading_calculations.delete', 'trading_calculations.restore',
            ];

            foreach ($permissions as $data) {
                $permission = Permission::updateOrCreate(
                    ['slug' => $data['slug']],
                    $data
                );
                $permissionIdsBySlug[$data['slug']] = $permission->id;

                if (! in_array($data['slug'], $controlledDeletePermissionSlugs, true)
                    && (! in_array($data['module'], ['trading_calculations', 'quotations', 'customer_pos', 'delivery_notes', 'service_completions', 'customer_invoices', 'accounting', 'purchase_requests', 'payment_requests', 'accounting_accounts', 'vendor_invoices', 'reconciliation', 'suppliers', 'vendor_quotations', 'purchasing', 'vendor_purchase_orders', 'goods_receipts', 'fleet_units', 'operational_schedules', 'operational_monitoring', 'operational_delivery_notes', 'operational_reconciliations', 'hr_ga', 'qms'], true)
                    || in_array($data['slug'], $superAdminSalesPermissionSlugs, true)
                    || in_array($data['slug'], $superAdminAccountingPermissionSlugs, true)
                    || in_array($data['slug'], $superAdminPurchasingPermissionSlugs, true)
                    || in_array($data['slug'], $superAdminOperationalPermissionSlugs, true))) {
                    $superAdminDefaultPermissionIds[] = $permission->id;
                } elseif (! in_array($data['slug'], $controlledDeletePermissionSlugs, true)
                    && in_array($data['slug'], $superAdminHrgaPermissionSlugs, true)) {
                    $superAdminDefaultPermissionIds[] = $permission->id;
                }
            }

            if ($initializeSuperAdminGrants) {
                $role->permissions()->syncWithoutDetaching($superAdminDefaultPermissionIds);
            }

            $admin = Role::firstOrCreate(
                ['slug' => 'admin'],
                ['name' => 'Admin', 'description' => 'Pengelola modul sesuai Department dan permission yang diberikan.']
            );
            if ($admin->wasRecentlyCreated) {
                $adminPermissionIds = $this->initialPermissionIds($permissions, $permissionIdsBySlug, 'admin');
                $admin->permissions()->syncWithoutDetaching($adminPermissionIds);
            }

            $user = Role::firstOrCreate(
                ['slug' => 'user'],
                ['name' => 'User', 'description' => 'Pengguna operasional sesuai Department dan permission yang diberikan.']
            );
            if ($user->wasRecentlyCreated) {
                $userPermissionIds = $this->initialPermissionIds($permissions, $permissionIdsBySlug, 'user');
                $user->permissions()->syncWithoutDetaching($userPermissionIds);
            }
        });
    }

    /** @param list<array{name: string, slug: string, module: string, description: string}> $permissions
     * @param  array<string, int>  $permissionIdsBySlug
     * @return list<int>
     */
    private function initialPermissionIds(array $permissions, array $permissionIdsBySlug, string $role): array
    {
        if ($role === 'user') {
            $baseline = config('rbac.new_user_default_permissions', []);
            if (! is_array($baseline)) {
                throw new \LogicException('The User role permission baseline must be an array.');
            }

            $permissionIds = [];
            foreach ($baseline as $slug) {
                if (! is_string($slug) || ! isset($permissionIdsBySlug[$slug])) {
                    throw new \LogicException('The User role permission baseline contains an unknown permission.');
                }
                $permissionIds[] = $permissionIdsBySlug[$slug];
            }

            return array_values(array_unique($permissionIds));
        }

        $permissionModules = config('module_access.permission_modules', []);
        $selected = [];
        $masterPrefixes = ['customers.', 'suppliers.', 'employees.', 'company_assets.', 'accounting_accounts.'];
        $sensitiveExact = [
            'users.view', 'users.create', 'users.update', 'users.deactivate', 'users.reactivate',
            'roles.assign', 'audit_logs.view', 'settings.view', 'settings.update',
            'purchase_requests.submit', 'purchase_requests.review', 'purchase_requests.approve',
            'purchase_requests.reject', 'purchase_requests.assign_department',
            'payment_requests.assign_department', 'vendor_quotations.assign_department',
            'vendor_purchase_orders.assign_department', 'goods_receipts.assign_department',
        ];

        foreach ($permissions as $permission) {
            $slug = $permission['slug'];
            $action = strrchr($slug, '.');
            $action = is_string($action) ? substr($action, 1) : '';
            $module = is_array($permissionModules) ? ($permissionModules[$slug] ?? null) : null;
            if (! is_string($module) || in_array($slug, $sensitiveExact, true)
                || str_starts_with($slug, 'medical_records.')
                || str_ends_with($slug, '.review')
                || str_ends_with($slug, '.approve')
                || str_ends_with($slug, '.reject')
                || str_ends_with($slug, '.assign_department')
                || str_ends_with($slug, '.cross_department')
                || str_ends_with($slug, '.release')
                || str_contains($slug, 'status')
                || str_ends_with($slug, '.deactivate')
                || str_ends_with($slug, '.reactivate')
                || str_ends_with($slug, '.assign')) {
                continue;
            }

            if ($role === 'user' && collect($masterPrefixes)->contains(fn (string $prefix): bool => str_starts_with($slug, $prefix))) {
                continue;
            }

            $allowedActions = ['view', 'create', 'update', 'access'];
            if (in_array($action, $allowedActions, true) && isset($permissionIdsBySlug[$slug])) {
                $selected[] = $permissionIdsBySlug[$slug];
            }
        }

        return array_values(array_unique($selected));
    }
}

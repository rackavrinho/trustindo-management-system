<?php

use App\Http\Controllers\AccountingCustomerInvoiceController;
use App\Http\Controllers\ApprovedPurchaseRequestController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BankMovementReferenceController;
use App\Http\Controllers\BusinessDraftDataLifecycleController;
use App\Http\Controllers\CompanyBankAccountController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerInvoiceController;
use App\Http\Controllers\CustomerPurchaseOrderController;
use App\Http\Controllers\DeliveryNoteController;
use App\Http\Controllers\FleetUnitController;
use App\Http\Controllers\HrgaAttendanceController;
use App\Http\Controllers\HrgaCompanyAssetController;
use App\Http\Controllers\HrgaEmployeeController;
use App\Http\Controllers\HrgaFoundationController;
use App\Http\Controllers\HrgaLeaveController;
use App\Http\Controllers\HrgaMedicalController;
use App\Http\Controllers\HrgaTrainingController;
use App\Http\Controllers\InitialPasswordController;
use App\Http\Controllers\InternalAuditController;
use App\Http\Controllers\OperationalMonitoringController;
use App\Http\Controllers\OperationalReconciliationController;
use App\Http\Controllers\OperationalScheduleController;
use App\Http\Controllers\PaymentRequestController;
use App\Http\Controllers\ProblemRecordController;
use App\Http\Controllers\PurchaseRequestController;
use App\Http\Controllers\PurchasingVendorInvoiceController;
use App\Http\Controllers\QmsFoundationController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\ServiceCompletionController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\TradingCalculationController;
use App\Http\Controllers\TruckingCalculationController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\VendorGoodsReceiptController;
use App\Http\Controllers\VendorInvoiceController;
use App\Http\Controllers\VendorPurchaseOrderController;
use App\Http\Controllers\VendorQuotationController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Middleware\PrivateNoStore;
use App\Http\Middleware\RequireEmailVerificationIfEnabled;
use App\Http\Middleware\RequireInitialPasswordChange;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', RequireEmailVerificationIfEnabled::class, RequireInitialPasswordChange::class])->group(function () {
    Route::get('qms', [QmsFoundationController::class, 'index'])->name('qms.index');
    Route::delete('/business-data/{type}/{record}', [BusinessDraftDataLifecycleController::class, 'destroy'])
        ->whereIn('type', ['quotation', 'purchase-request', 'schedule', 'vendor-quotation', 'vendor-po', 'customer', 'supplier', 'fleet-unit', 'trucking-calculation', 'trading-calculation'])->whereNumber('record')
        ->middleware('throttle:10,1')->name('business-data.destroy');
    Route::post('/business-data/{type}/{record}/restore', [BusinessDraftDataLifecycleController::class, 'restore'])
        ->whereIn('type', ['quotation', 'purchase-request', 'schedule', 'vendor-quotation', 'vendor-po', 'customer', 'supplier', 'fleet-unit', 'trucking-calculation', 'trading-calculation'])->whereNumber('record')
        ->middleware('throttle:10,1')->name('business-data.restore');
    Route::get('/account/initial-password', [InitialPasswordController::class, 'edit'])->name('account.initial-password.edit');
    Route::put('/account/initial-password', [InitialPasswordController::class, 'update'])->middleware('throttle:6,1')->name('account.initial-password.update');
    Route::prefix('qms/internal-audits')->name('qms.internal-audits.')->group(function (): void {
        Route::get('/', [InternalAuditController::class, 'index'])->name('index');
        Route::get('/create', [InternalAuditController::class, 'create'])->name('create');
        Route::post('/', [InternalAuditController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{internalAudit}/edit', [InternalAuditController::class, 'edit'])->whereNumber('internalAudit')->name('edit');
        Route::put('/{internalAudit}', [InternalAuditController::class, 'update'])->whereNumber('internalAudit')->middleware('throttle:10,1')->name('update');
        Route::patch('/{internalAudit}/status', [InternalAuditController::class, 'changeStatus'])->whereNumber('internalAudit')->middleware('throttle:10,1')->name('change-status');
        Route::get('/{internalAudit}', [InternalAuditController::class, 'show'])->whereNumber('internalAudit')->name('show');
    });
    Route::prefix('qms/problem-records')->name('qms.problem-records.')->group(function (): void {
        Route::get('/', [ProblemRecordController::class, 'index'])->name('index');
        Route::get('/create', [ProblemRecordController::class, 'create'])->name('create');
        Route::post('/', [ProblemRecordController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{problemRecord}/edit', [ProblemRecordController::class, 'edit'])->whereNumber('problemRecord')->name('edit');
        Route::put('/{problemRecord}', [ProblemRecordController::class, 'update'])->whereNumber('problemRecord')->middleware('throttle:10,1')->name('update');
        Route::patch('/{problemRecord}/status', [ProblemRecordController::class, 'changeStatus'])->whereNumber('problemRecord')->middleware('throttle:10,1')->name('change-status');
        Route::get('/{problemRecord}', [ProblemRecordController::class, 'show'])->whereNumber('problemRecord')->name('show');
    });
    Route::get('hr-ga', [HrgaFoundationController::class, 'index'])->name('hr-ga.index');
    Route::prefix('hr-ga/employees')->name('hr-ga.employees.')->group(function (): void {
        Route::get('/', [HrgaEmployeeController::class, 'index'])->name('index');
        Route::get('/create', [HrgaEmployeeController::class, 'create'])->name('create');
        Route::post('/', [HrgaEmployeeController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{employee}/edit', [HrgaEmployeeController::class, 'edit'])->whereNumber('employee')->name('edit');
        Route::put('/{employee}', [HrgaEmployeeController::class, 'update'])->whereNumber('employee')->middleware('throttle:10,1')->name('update');
        Route::patch('/{employee}/deactivate', [HrgaEmployeeController::class, 'deactivate'])->whereNumber('employee')->middleware('throttle:10,1')->name('deactivate');
        Route::patch('/{employee}/reactivate', [HrgaEmployeeController::class, 'reactivate'])->whereNumber('employee')->middleware('throttle:10,1')->name('reactivate');
        Route::get('/{employee}', [HrgaEmployeeController::class, 'show'])->whereNumber('employee')->name('show');
    });
    Route::prefix('hr-ga/attendance')->name('hr-ga.attendance.')->group(function (): void {
        Route::get('/', [HrgaAttendanceController::class, 'index'])->name('index');
        Route::get('/create', [HrgaAttendanceController::class, 'create'])->name('create');
        Route::post('/', [HrgaAttendanceController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{attendance}/edit', [HrgaAttendanceController::class, 'edit'])->whereNumber('attendance')->name('edit');
        Route::put('/{attendance}', [HrgaAttendanceController::class, 'update'])->whereNumber('attendance')->middleware('throttle:10,1')->name('update');
        Route::get('/{attendance}', [HrgaAttendanceController::class, 'show'])->whereNumber('attendance')->name('show');
    });
    Route::prefix('hr-ga/leave')->name('hr-ga.leave.')->group(function (): void {
        Route::get('/', [HrgaLeaveController::class, 'index'])->name('index');
        Route::get('/create', [HrgaLeaveController::class, 'create'])->name('create');
        Route::post('/', [HrgaLeaveController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{leave}/edit', [HrgaLeaveController::class, 'edit'])->whereNumber('leave')->name('edit');
        Route::put('/{leave}', [HrgaLeaveController::class, 'update'])->whereNumber('leave')->middleware('throttle:10,1')->name('update');
        Route::get('/{leave}', [HrgaLeaveController::class, 'show'])->whereNumber('leave')->name('show');
    });
    Route::prefix('hr-ga/training')->name('hr-ga.training.')->group(function (): void {
        Route::get('/', [HrgaTrainingController::class, 'index'])->name('index');
        Route::get('/create', [HrgaTrainingController::class, 'create'])->name('create');
        Route::post('/', [HrgaTrainingController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{training}/edit', [HrgaTrainingController::class, 'edit'])->whereNumber('training')->name('edit');
        Route::put('/{training}', [HrgaTrainingController::class, 'update'])->whereNumber('training')->middleware('throttle:10,1')->name('update');
        Route::get('/{training}', [HrgaTrainingController::class, 'show'])->whereNumber('training')->name('show');
    });
    Route::prefix('hr-ga/medical')->name('hr-ga.medical.')->middleware(PrivateNoStore::class)->group(function (): void {
        Route::get('/', [HrgaMedicalController::class, 'index'])->name('index');
        Route::get('/create', [HrgaMedicalController::class, 'create'])->name('create');
        Route::post('/', [HrgaMedicalController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{medical}/edit', [HrgaMedicalController::class, 'edit'])->whereNumber('medical')->name('edit');
        Route::put('/{medical}', [HrgaMedicalController::class, 'update'])->whereNumber('medical')->middleware('throttle:10,1')->name('update');
        Route::get('/{medical}', [HrgaMedicalController::class, 'show'])->whereNumber('medical')->name('show');
    });
    Route::prefix('hr-ga/company-assets')->name('hr-ga.company-assets.')->group(function (): void {
        Route::get('/', [HrgaCompanyAssetController::class, 'index'])->name('index');
        Route::get('/create', [HrgaCompanyAssetController::class, 'create'])->name('create');
        Route::post('/', [HrgaCompanyAssetController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{asset}/edit', [HrgaCompanyAssetController::class, 'edit'])->whereNumber('asset')->name('edit');
        Route::put('/{asset}', [HrgaCompanyAssetController::class, 'update'])->whereNumber('asset')->middleware('throttle:10,1')->name('update');
        Route::patch('/{asset}/custodian', [HrgaCompanyAssetController::class, 'assign'])->whereNumber('asset')->middleware('throttle:10,1')->name('assign');
        Route::patch('/{asset}/deactivate', [HrgaCompanyAssetController::class, 'deactivate'])->whereNumber('asset')->middleware('throttle:10,1')->name('deactivate');
        Route::patch('/{asset}/reactivate', [HrgaCompanyAssetController::class, 'reactivate'])->whereNumber('asset')->middleware('throttle:10,1')->name('reactivate');
        Route::get('/{asset}', [HrgaCompanyAssetController::class, 'show'])->whereNumber('asset')->name('show');
    });
    Route::get('dashboard', [WorkspaceController::class, 'dashboard'])->name('dashboard');
    Route::prefix('operational/fleet-units')->name('operational.fleet-units.')->group(function () {
        Route::get('/', [FleetUnitController::class, 'index'])->name('index');
        Route::get('/create', [FleetUnitController::class, 'create'])->name('create');
        Route::post('/', [FleetUnitController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{fleetUnit}', [FleetUnitController::class, 'show'])->whereNumber('fleetUnit')->name('show');
    });
    Route::prefix('operational/schedules')->name('operational.schedules.')->group(function () {
        Route::get('/', [OperationalScheduleController::class, 'index'])->name('index');
        Route::get('/create', [OperationalScheduleController::class, 'create'])->name('create');
        Route::post('/', [OperationalScheduleController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{operationalSchedule}', [OperationalScheduleController::class, 'show'])->whereNumber('operationalSchedule')->name('show');
    });
    Route::prefix('operational/reconciliations')->name('operational.reconciliations.')->group(function () {
        Route::get('/', [OperationalReconciliationController::class, 'index'])->name('index');
        Route::get('/create', [OperationalReconciliationController::class, 'create'])->name('create');
        Route::post('/', [OperationalReconciliationController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{operationalReconciliation}/print-preview', [OperationalReconciliationController::class, 'printPreview'])->whereNumber('operationalReconciliation')->name('print-preview');
        Route::get('/{operationalReconciliation}', [OperationalReconciliationController::class, 'show'])->whereNumber('operationalReconciliation')->name('show');
    });
    Route::get('operational/fleet-monitoring', [OperationalMonitoringController::class, 'index'])
        ->name('operational.monitoring.index');
    Route::prefix('purchasing/suppliers')->name('purchasing.suppliers.')->group(function () {
        Route::get('/', [SupplierController::class, 'index'])->name('index');
        Route::get('/create', [SupplierController::class, 'create'])->name('create');
        Route::post('/', [SupplierController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{supplier}', [SupplierController::class, 'show'])->whereNumber('supplier')->name('show');
    });
    Route::prefix('purchasing/vendor-quotations')->name('purchasing.vendor-quotations.')->group(function () {
        Route::get('/', [VendorQuotationController::class, 'index'])->name('index');
        Route::get('/create', [VendorQuotationController::class, 'create'])->name('create');
        Route::post('/', [VendorQuotationController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{vendorQuotation}', [VendorQuotationController::class, 'show'])->whereNumber('vendorQuotation')->name('show');
    });
    Route::prefix('purchasing/vendor-purchase-orders')->name('purchasing.vendor-purchase-orders.')->group(function () {
        Route::get('/', [VendorPurchaseOrderController::class, 'index'])->name('index');
        Route::get('/create', [VendorPurchaseOrderController::class, 'create'])->name('create');
        Route::post('/', [VendorPurchaseOrderController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::post('/{vendorPurchaseOrder}/release', [VendorPurchaseOrderController::class, 'release'])->whereNumber('vendorPurchaseOrder')->middleware('throttle:10,1')->name('release');
        Route::get('/{vendorPurchaseOrder}', [VendorPurchaseOrderController::class, 'show'])->whereNumber('vendorPurchaseOrder')->name('show');
    });
    Route::prefix('purchasing/goods-receipts')->name('purchasing.goods-receipts.')->group(function () {
        Route::get('/', [VendorGoodsReceiptController::class, 'index'])->name('index');
        Route::get('/create', [VendorGoodsReceiptController::class, 'create'])->name('create');
        Route::post('/', [VendorGoodsReceiptController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{goodsReceipt}', [VendorGoodsReceiptController::class, 'show'])->whereNumber('goodsReceipt')->name('show');
    });
    Route::get('purchasing/approved-purchase-requests', [ApprovedPurchaseRequestController::class, 'index'])
        ->name('purchasing.approved-purchase-requests.index');
    Route::get('purchasing/approved-purchase-requests/{purchaseRequest}', [ApprovedPurchaseRequestController::class, 'show'])
        ->whereNumber('purchaseRequest')->name('purchasing.approved-purchase-requests.show');
    Route::prefix('purchasing/vendor-invoices')->name('purchasing.vendor-invoices.')->group(function () {
        Route::get('/', [PurchasingVendorInvoiceController::class, 'index'])->name('index');
        Route::get('/create', [PurchasingVendorInvoiceController::class, 'create'])->name('create');
        Route::post('/', [PurchasingVendorInvoiceController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{vendorInvoice}', [PurchasingVendorInvoiceController::class, 'show'])->whereNumber('vendorInvoice')->name('show');
    });
    Route::get('ai', [WorkspaceController::class, 'ai'])->name('workspace.ai');
    Route::get('perusahaan/profil', [WorkspaceController::class, 'company'])->name('workspace.company');
    Route::put('perusahaan/profil', [WorkspaceController::class, 'updateCompany'])->middleware('throttle:10,1')->name('workspace.company.update');
    Route::get('dokumen/template', [WorkspaceController::class, 'templates'])->name('workspace.templates');
    Route::get('dokumen/template/{template}', [WorkspaceController::class, 'template'])->whereNumber('template')->name('workspace.template');
    Route::put('dokumen/template/{template}', [WorkspaceController::class, 'updateTemplate'])->whereNumber('template')->middleware('throttle:10,1')->name('workspace.template.update');
    Route::post('/settings/users', [UserManagementController::class, 'store'])
        ->name('settings.users.store');
    Route::get('/settings/users', [UserManagementController::class, 'index'])
        ->name('settings.users.index');
    Route::get('/settings/users/create', [UserManagementController::class, 'create'])
        ->name('settings.users.create');
    Route::get('/settings/users/{user}', [UserManagementController::class, 'show'])
        ->name('settings.users.show');
    Route::put('/settings/users/{user}', [UserManagementController::class, 'update'])
        ->name('settings.users.update');
    Route::post('/settings/users/{user}/password-reset', [UserManagementController::class, 'resetPassword'])
        ->middleware('throttle:6,1')
        ->name('settings.users.password-reset');
    Route::patch('/settings/users/{user}/deactivate', [UserManagementController::class, 'deactivate'])
        ->name('settings.users.deactivate');
    Route::patch('/settings/users/{user}/reactivate', [UserManagementController::class, 'reactivate'])
        ->name('settings.users.reactivate');
    Route::delete('/settings/users/{user}', [UserManagementController::class, 'deleteAccount'])
        ->middleware('throttle:6,1')
        ->name('settings.users.delete');
    Route::post('/settings/users/{user}/restore', [UserManagementController::class, 'restoreAccount'])
        ->whereNumber('user')
        ->middleware('throttle:6,1')
        ->name('settings.users.restore');
    Route::get('/settings/audit-logs', [AuditLogController::class, 'index'])
        ->name('settings.audit-logs.index');
    Route::get('/settings/audit-logs/{auditLog}', [AuditLogController::class, 'show'])
        ->name('settings.audit-logs.show');
    Route::post('/sales/customers', [CustomerController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('sales.customers.store');
    Route::get('/sales/customers', [CustomerController::class, 'index'])
        ->name('sales.customers.index');
    Route::get('/sales/customers/{customer}', [CustomerController::class, 'show'])
        ->whereNumber('customer')
        ->name('sales.customers.show');
    Route::patch('sales/customers/{customer}', [CustomerController::class, 'update'])
        ->middleware('throttle:10,1')
        ->name('sales.customers.update');
    Route::prefix('sales/trucking')->name('sales.trucking.')->group(function () {
        Route::get('/', [TruckingCalculationController::class, 'index'])->name('index');
        Route::get('/create', [TruckingCalculationController::class, 'create'])->name('create');
        Route::post('/', [TruckingCalculationController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{truckingCalculation}', [TruckingCalculationController::class, 'show'])->whereNumber('truckingCalculation')->name('show');
        Route::post('/{truckingCalculation}/recalculate', [TruckingCalculationController::class, 'recalculate'])->whereNumber('truckingCalculation')->middleware('throttle:10,1')->name('recalculate');
    });
    Route::prefix('sales/trading')->name('sales.trading.')->group(function () {
        Route::get('/', [TradingCalculationController::class, 'index'])->name('index');
        Route::get('/create', [TradingCalculationController::class, 'create'])->name('create');
        Route::post('/', [TradingCalculationController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{tradingCalculation}', [TradingCalculationController::class, 'show'])->whereNumber('tradingCalculation')->name('show');
        Route::post('/{tradingCalculation}/recalculate', [TradingCalculationController::class, 'recalculate'])->whereNumber('tradingCalculation')->middleware('throttle:10,1')->name('recalculate');
    });
    Route::prefix('sales/quotations')->name('sales.quotations.')->group(function () {
        Route::get('/', [QuotationController::class, 'index'])->name('index');
        Route::get('/create', [QuotationController::class, 'create'])->name('create');
        Route::post('/', [QuotationController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::patch('/{quotation}/department', [QuotationController::class, 'assignHistoricalDepartment'])->whereNumber('quotation')->middleware('throttle:10,1')->name('assign-department');
        Route::post('/{quotation}/release', [QuotationController::class, 'release'])->middleware('throttle:10,1')->name('release');
        Route::get('/{quotation}', [QuotationController::class, 'show'])->whereNumber('quotation')->name('show');
    });
    Route::prefix('sales/customer-pos')->name('sales.customer-pos.')->group(function () {
        Route::get('/', [CustomerPurchaseOrderController::class, 'index'])->name('index');
        Route::get('/create', [CustomerPurchaseOrderController::class, 'create'])->name('create');
        Route::post('/', [CustomerPurchaseOrderController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{customerPurchaseOrder}', [CustomerPurchaseOrderController::class, 'show'])->whereNumber('customerPurchaseOrder')->name('show');
    });
    Route::prefix('sales/customer-invoices')->name('sales.customer-invoices.')->group(function () {
        Route::get('/', [CustomerInvoiceController::class, 'index'])->name('index');
        Route::get('/create', [CustomerInvoiceController::class, 'create'])->name('create');
        Route::post('/', [CustomerInvoiceController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{customerInvoice}/trucking-print-preview', [CustomerInvoiceController::class, 'printTruckingPreview'])->whereNumber('customerInvoice')->name('trucking-print-preview');
        Route::get('/{customerInvoice}/print-preview', [CustomerInvoiceController::class, 'printPreview'])->whereNumber('customerInvoice')->name('print-preview');
        Route::get('/{customerInvoice}', [CustomerInvoiceController::class, 'show'])->whereNumber('customerInvoice')->name('show');
    });
    Route::prefix('accounting/customer-invoices')->name('accounting.customer-invoices.')->group(function () {
        Route::get('/', [AccountingCustomerInvoiceController::class, 'index'])->name('index');
        Route::get('/{customerInvoice}', [AccountingCustomerInvoiceController::class, 'show'])->whereNumber('customerInvoice')->name('show');
    });
    Route::prefix('accounting/purchase-requests')->name('accounting.purchase-requests.')->group(function () {
        Route::get('/', [PurchaseRequestController::class, 'index'])->name('index');
        Route::get('/create', [PurchaseRequestController::class, 'create'])->name('create');
        Route::get('/review', [PurchaseRequestController::class, 'reviewIndex'])->name('review.index');
        Route::get('/review/{purchaseRequest}', [PurchaseRequestController::class, 'reviewShow'])->whereNumber('purchaseRequest')->name('review.show');
        Route::post('/', [PurchaseRequestController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::post('/{purchaseRequest}/submit', [PurchaseRequestController::class, 'submit'])->whereNumber('purchaseRequest')->middleware('throttle:10,1')->name('submit');
        Route::post('/{purchaseRequest}/approve', [PurchaseRequestController::class, 'approve'])->whereNumber('purchaseRequest')->middleware('throttle:10,1')->name('approve');
        Route::post('/{purchaseRequest}/reject', [PurchaseRequestController::class, 'reject'])->whereNumber('purchaseRequest')->middleware('throttle:10,1')->name('reject');
        Route::get('/{purchaseRequest}', [PurchaseRequestController::class, 'show'])->whereNumber('purchaseRequest')->name('show');
    });
    Route::prefix('accounting/payment-requests')->name('accounting.payment-requests.')->group(function () {
        Route::get('/', [PaymentRequestController::class, 'index'])->name('index');
        Route::get('/create', [PaymentRequestController::class, 'create'])->name('create');
        Route::post('/', [PaymentRequestController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{paymentRequest}', [PaymentRequestController::class, 'show'])->whereNumber('paymentRequest')->name('show');
    });
    Route::prefix('accounting/accounts')->name('accounting.accounts.')->group(function () {
        Route::get('/', [CompanyBankAccountController::class, 'index'])->name('index');
        Route::get('/create', [CompanyBankAccountController::class, 'create'])->name('create');
        Route::post('/', [CompanyBankAccountController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{account}', [CompanyBankAccountController::class, 'show'])->whereNumber('account')->name('show');
    });
    Route::prefix('accounting/vendor-invoices')->name('accounting.vendor-invoices.')->group(function () {
        Route::get('/', [VendorInvoiceController::class, 'index'])->name('index');
        Route::get('/create', [VendorInvoiceController::class, 'create'])->name('create');
        Route::post('/', [VendorInvoiceController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{vendorInvoice}', [VendorInvoiceController::class, 'show'])->whereNumber('vendorInvoice')->name('show');
    });
    Route::prefix('accounting/reconciliation')->name('accounting.reconciliation.')->group(function () {
        Route::get('/', [BankMovementReferenceController::class, 'index'])->name('index');
        Route::get('/create', [BankMovementReferenceController::class, 'create'])->name('create');
        Route::post('/', [BankMovementReferenceController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{movement}', [BankMovementReferenceController::class, 'show'])->whereNumber('movement')->name('show');
    });
    Route::prefix('sales/delivery-notes')->name('sales.delivery-notes.')->group(function () {
        Route::get('/', [DeliveryNoteController::class, 'index'])->name('index');
        Route::get('/create', [DeliveryNoteController::class, 'create'])->name('create');
        Route::post('/', [DeliveryNoteController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{deliveryNote}/print-preview', [DeliveryNoteController::class, 'printPreview'])->whereNumber('deliveryNote')->name('print-preview');
        Route::get('/{deliveryNote}', [DeliveryNoteController::class, 'show'])->whereNumber('deliveryNote')->name('show');
    });
    Route::prefix('operational/delivery-notes')->name('operational.delivery-notes.')->group(function () {
        Route::get('/create', [DeliveryNoteController::class, 'createOperational'])->name('create');
        Route::post('/', [DeliveryNoteController::class, 'storeOperational'])->middleware('throttle:10,1')->name('store');
        Route::get('/{deliveryNote}', [DeliveryNoteController::class, 'showOperational'])->whereNumber('deliveryNote')->name('show');
    });
    Route::prefix('sales/service-completions')->name('sales.service-completions.')->group(function () {
        Route::get('/', [ServiceCompletionController::class, 'index'])->name('index');
        Route::get('/create', [ServiceCompletionController::class, 'create'])->name('create');
        Route::post('/', [ServiceCompletionController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{serviceCompletion}', [ServiceCompletionController::class, 'show'])->whereNumber('serviceCompletion')->name('show');
    });
});

require __DIR__.'/settings.php';

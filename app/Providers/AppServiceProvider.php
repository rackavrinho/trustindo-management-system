<?php

namespace App\Providers;

use App\Models\BankMovementReference;
use App\Models\CompanyAsset;
use App\Models\CompanyBankAccount;
use App\Models\CustomerInvoice;
use App\Models\CustomerPurchaseOrder;
use App\Models\DeliveryNote;
use App\Models\Employee;
use App\Models\EmployeeAttendanceRecord;
use App\Models\EmployeeLeaveRecord;
use App\Models\EmployeeTrainingRecord;
use App\Models\FleetUnit;
use App\Models\InternalAudit;
use App\Models\MedicalAdministrationRecord;
use App\Models\OperationalReconciliation;
use App\Models\OperationalSchedule;
use App\Models\PaymentRequest;
use App\Models\ProblemRecord;
use App\Models\PurchaseRequest;
use App\Models\Quotation;
use App\Models\ServiceCompletionRecord;
use App\Models\Supplier;
use App\Models\TradingCalculation;
use App\Models\TruckingCalculation;
use App\Models\User;
use App\Models\VendorGoodsReceipt;
use App\Models\VendorInvoice;
use App\Models\VendorPurchaseOrder;
use App\Models\VendorQuotation;
use App\Policies\BankMovementReferencePolicy;
use App\Policies\CompanyAssetPolicy;
use App\Policies\CompanyBankAccountPolicy;
use App\Policies\CustomerInvoicePolicy;
use App\Policies\CustomerPurchaseOrderPolicy;
use App\Policies\DeliveryNotePolicy;
use App\Policies\EmployeeAttendanceRecordPolicy;
use App\Policies\EmployeeLeaveRecordPolicy;
use App\Policies\EmployeePolicy;
use App\Policies\EmployeeTrainingRecordPolicy;
use App\Policies\FleetUnitPolicy;
use App\Policies\InternalAuditPolicy;
use App\Policies\MedicalAdministrationRecordPolicy;
use App\Policies\OperationalMonitoringPolicy;
use App\Policies\OperationalReconciliationPolicy;
use App\Policies\OperationalSchedulePolicy;
use App\Policies\PaymentRequestPolicy;
use App\Policies\ProblemRecordPolicy;
use App\Policies\PurchaseRequestPolicy;
use App\Policies\PurchasingVendorInvoicePolicy;
use App\Policies\QuotationPolicy;
use App\Policies\ServiceCompletionRecordPolicy;
use App\Policies\SupplierPolicy;
use App\Policies\TradingCalculationPolicy;
use App\Policies\TruckingCalculationPolicy;
use App\Policies\UserPolicy;
use App\Policies\VendorGoodsReceiptPolicy;
use App\Policies\VendorInvoicePolicy;
use App\Policies\VendorPurchaseOrderPolicy;
use App\Policies\VendorQuotationPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(TruckingCalculation::class, TruckingCalculationPolicy::class);
        Gate::policy(TradingCalculation::class, TradingCalculationPolicy::class);
        Gate::policy(Quotation::class, QuotationPolicy::class);
        Gate::policy(CustomerPurchaseOrder::class, CustomerPurchaseOrderPolicy::class);
        Gate::policy(CustomerInvoice::class, CustomerInvoicePolicy::class);
        Gate::policy(PurchaseRequest::class, PurchaseRequestPolicy::class);
        Gate::policy(PaymentRequest::class, PaymentRequestPolicy::class);
        Gate::policy(CompanyBankAccount::class, CompanyBankAccountPolicy::class);
        Gate::policy(CompanyAsset::class, CompanyAssetPolicy::class);
        Gate::policy(BankMovementReference::class, BankMovementReferencePolicy::class);
        Gate::policy(DeliveryNote::class, DeliveryNotePolicy::class);
        Gate::policy(Employee::class, EmployeePolicy::class);
        Gate::policy(EmployeeAttendanceRecord::class, EmployeeAttendanceRecordPolicy::class);
        Gate::policy(EmployeeLeaveRecord::class, EmployeeLeaveRecordPolicy::class);
        Gate::policy(EmployeeTrainingRecord::class, EmployeeTrainingRecordPolicy::class);
        Gate::policy(MedicalAdministrationRecord::class, MedicalAdministrationRecordPolicy::class);
        Gate::policy(FleetUnit::class, FleetUnitPolicy::class);
        Gate::policy(OperationalSchedule::class, OperationalSchedulePolicy::class);
        Gate::policy(OperationalReconciliation::class, OperationalReconciliationPolicy::class);
        Gate::policy(InternalAudit::class, InternalAuditPolicy::class);
        Gate::policy(ProblemRecord::class, ProblemRecordPolicy::class);
        Gate::define('viewAnyOperationalMonitoring', [OperationalMonitoringPolicy::class, 'viewAny']);
        Gate::policy(ServiceCompletionRecord::class, ServiceCompletionRecordPolicy::class);
        Gate::policy(VendorInvoice::class, VendorInvoicePolicy::class);
        Gate::define('viewAnyPurchasing', [PurchasingVendorInvoicePolicy::class, 'viewAny']);
        Gate::define('viewPurchasing', [PurchasingVendorInvoicePolicy::class, 'view']);
        Gate::define('createPurchasingVendorInvoice', [PurchasingVendorInvoicePolicy::class, 'create']);
        Gate::policy(Supplier::class, SupplierPolicy::class);
        Gate::policy(VendorQuotation::class, VendorQuotationPolicy::class);
        Gate::policy(VendorPurchaseOrder::class, VendorPurchaseOrderPolicy::class);
        Gate::policy(VendorGoodsReceipt::class, VendorGoodsReceiptPolicy::class);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}

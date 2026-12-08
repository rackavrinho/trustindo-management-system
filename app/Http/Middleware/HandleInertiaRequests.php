<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use App\Models\BankMovementReference;
use App\Models\CompanyAsset;
use App\Models\CompanyBankAccount;
use App\Models\Customer;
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
use App\Models\SystemSetting;
use App\Models\TradingCalculation;
use App\Models\TruckingCalculation;
use App\Models\User;
use App\Models\VendorGoodsReceipt;
use App\Models\VendorInvoice;
use App\Models\VendorPurchaseOrder;
use App\Models\VendorQuotation;
use App\Services\OperationalMonitoringAuthorization;
use App\Services\PurchasingVendorInvoiceAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    public function rootView(Request $request): string
    {
        if ($request->routeIs(
            'sales.delivery-notes.print-preview',
            'sales.customer-invoices.print-preview',
            'sales.customer-invoices.trucking-print-preview',
            'operational.reconciliations.print-preview',
        )) {
            return 'document';
        }

        return parent::rootView($request);
    }

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $companyBranding = fn (): array => $this->companyBranding();

        if ($request->routeIs(
            'sales.delivery-notes.print-preview',
            'sales.customer-invoices.print-preview',
            'sales.customer-invoices.trucking-print-preview',
            'operational.reconciliations.print-preview',
        )) {
            return [
                ...parent::share($request),
                'name' => config('app.name'),
                'companyBranding' => $companyBranding,
                'auth' => ['user' => $request->user()?->only(['id', 'name'])],
            ];
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'companyBranding' => $companyBranding,
            'auth' => [
                'emailVerificationEnabled' => (bool) config('fortify.email_verification_enabled', true),
                'user' => $request->user()?->only([
                    'id',
                    'name',
                    'email',
                    'email_verified_at',
                    'is_active',
                ]),
                'canManageUsers' => $request->user()?->can('viewAny', User::class) ?? false,
                'canViewDashboard' => $request->user()?->hasModuleAccess('dashboard') ?? false,
                'canViewAiManager' => false,
                'canViewAudit' => $request->user()?->can('viewAny', AuditLog::class) ?? false,
                'canViewSettings' => $request->user()?->can('viewAny', SystemSetting::class) ?? false,
                'canViewCustomers' => $request->user()?->can('viewAny', Customer::class) ?? false,
                'canViewTrucking' => $request->user()?->can('viewAny', TruckingCalculation::class) ?? false,
                'canViewTrading' => $request->user()?->can('viewAny', TradingCalculation::class) ?? false,
                'canViewQuotations' => $request->user()?->can('viewAny', Quotation::class) ?? false,
                'canViewCustomerPos' => $request->user()?->can('viewAny', CustomerPurchaseOrder::class) ?? false,
                'canViewDeliveryNotes' => $request->user()?->can('viewAny', DeliveryNote::class) ?? false,
                'canViewFleetUnits' => $request->user()?->can('viewAny', FleetUnit::class) ?? false,
                'canViewOperationalSchedules' => $request->user()?->can('viewAny', OperationalSchedule::class) ?? false,
                'canViewOperationalReconciliations' => $request->user()?->can('viewAny', OperationalReconciliation::class) ?? false,
                'canViewOperationalMonitoring' => $request->user() !== null && app(OperationalMonitoringAuthorization::class)->canViewAny($request->user()),
                'canViewServiceCompletions' => $request->user()?->can('viewAny', ServiceCompletionRecord::class) ?? false,
                'canViewCustomerInvoices' => $request->user()?->can('viewAny', CustomerInvoice::class) ?? false,
                'canViewAccountingCustomerInvoices' => $request->user()?->can('viewAnyForAccounting', CustomerInvoice::class) ?? false,
                'canViewPurchaseRequests' => $request->user()?->can('viewAny', PurchaseRequest::class) ?? false,
                'canReviewPurchaseRequests' => $request->user()?->can('reviewAny', PurchaseRequest::class) ?? false,
                'canViewApprovedPurchaseRequests' => $request->user()?->can('viewApprovedAny', PurchaseRequest::class) ?? false,
                'canViewPaymentRequests' => $request->user()?->can('viewAny', PaymentRequest::class) ?? false,
                'canViewAccountingAccounts' => $request->user()?->can('viewAny', CompanyBankAccount::class) ?? false,
                'canViewVendorInvoices' => $request->user()?->can('viewAny', VendorInvoice::class) ?? false,
                'canViewPurchasingVendorInvoices' => $request->user() !== null && app(PurchasingVendorInvoiceAuthorization::class)->canOpen($request->user()),
                'canViewSuppliers' => $request->user()?->can('viewAny', Supplier::class) ?? false,
                'canViewVendorQuotations' => $request->user()?->can('viewAny', VendorQuotation::class) ?? false,
                'canViewVendorPurchaseOrders' => $request->user()?->can('viewAny', VendorPurchaseOrder::class) ?? false,
                'canViewGoodsReceipts' => $request->user()?->can('viewAny', VendorGoodsReceipt::class) ?? false,
                'canViewReconciliation' => $request->user()?->can('viewAny', BankMovementReference::class) ?? false,
                'canAccessHrga' => $request->user()?->hasPermission('hr_ga.access') ?? false,
                'canAccessQms' => $request->user()?->hasPermission('qms.access') ?? false,
                'canViewInternalAudits' => $request->user()?->can('viewAny', InternalAudit::class) ?? false,
                'canViewProblemRecords' => $request->user()?->can('viewAny', ProblemRecord::class) ?? false,
                'canViewEmployees' => $request->user()?->can('viewAny', Employee::class) ?? false,
                'canViewAttendance' => $request->user()?->can('viewAny', EmployeeAttendanceRecord::class) ?? false,
                'canViewLeave' => $request->user()?->can('viewAny', EmployeeLeaveRecord::class) ?? false,
                'canViewEmployeeTrainings' => $request->user()?->can('viewAny', EmployeeTrainingRecord::class) ?? false,
                'canViewMedicalRecords' => $request->user()?->can('viewAny', MedicalAdministrationRecord::class) ?? false,
                'canViewCompanyAssets' => $request->user()?->can('viewAny', CompanyAsset::class) ?? false,
                'roleLabel' => $request->user()?->roles()->pluck('name')->join(', ') ?? '',
                'scope' => $request->user()?->hasRole('super_admin') ? 'Seluruh perusahaan' : ($request->user()?->position?->department->name ?? 'Belum memiliki departemen'),
            ],
            'flash' => ['status' => fn () => $request->session()->get('status'), 'warning' => fn () => $request->session()->get('warning')],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /** @return array{name: string, app_tagline: ?string, app_icon_url: string, favicon_url: string, favicon_type: string} */
    private function companyBranding(): array
    {
        $profile = DB::table('company_profiles')
            ->where('id', 1)
            ->first(['name', 'app_tagline', 'app_icon_path', 'favicon_path', 'version']);

        $appIconUrl = $profile?->app_icon_path
            ? Storage::disk('public')->url($profile->app_icon_path)
            : asset('brand/trustindo-icon-blue-green.png');
        $faviconPath = $profile?->favicon_path;
        $faviconUrl = $faviconPath
            ? Storage::disk('public')->url($faviconPath).'?v='.rawurlencode((string) $profile->version)
            : asset('favicon.png?v=4');

        return [
            'name' => $profile !== null ? $profile->name : '',
            'app_tagline' => $profile?->app_tagline,
            'app_icon_url' => $appIconUrl,
            'favicon_url' => $faviconUrl,
            'favicon_type' => $faviconPath !== null && strtolower(pathinfo($faviconPath, PATHINFO_EXTENSION)) === 'ico'
                ? 'image/x-icon'
                : 'image/png',
        ];
    }
}

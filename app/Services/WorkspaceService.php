<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPurchaseOrder;
use App\Models\DeliveryNote;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAttendanceRecord;
use App\Models\EmployeeLeaveRecord;
use App\Models\FleetUnit;
use App\Models\InternalAudit;
use App\Models\OperationalSchedule;
use App\Models\PaymentRequest;
use App\Models\ProblemRecord;
use App\Models\PurchaseRequest;
use App\Models\Quotation;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorGoodsReceipt;
use App\Models\VendorInvoice;
use App\Models\VendorPurchaseOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class WorkspaceService
{
    /**
     * @return array{summary: list<array{name: string, metrics: list<array{label: string, count: int}>}>, activities: list<array{id: int, type: string, department: string, status: string|null, updated_at: mixed}>}
     */
    public function businessSummary(User $user): array
    {
        $summary = [];
        $activities = [];

        $add = function (string $department, string $label, string $model, Builder $query, ?string $activityType = null, bool $hasStatus = true) use ($user, &$summary, &$activities): void {
            if (! Gate::forUser($user)->allows('viewAny', $model)) {
                return;
            }

            $summary[$department] ??= [];
            $summary[$department][] = ['label' => $label, 'count' => (clone $query)->count()];

            if ($activityType !== null) {
                array_push($activities, ...$this->recentActivities($query, $activityType, $department, $hasStatus));
            }
        };

        $add('Sales & Marketing', 'Customer', Customer::class, app(CustomerAuthorization::class)->visibleQuery($user));
        $add('Sales & Marketing', 'Quotation', Quotation::class, app(QuotationAuthorization::class)->visibleQuery($user), 'Quotation');
        $add('Sales & Marketing', 'PO Customer', CustomerPurchaseOrder::class, app(CustomerPurchaseOrderAuthorization::class)->visibleQuery($user), 'PO Customer');

        $add('Purchasing', 'Supplier', Supplier::class, app(SupplierAuthorization::class)->visibleQuery($user));
        $add('Purchasing', 'Vendor PO', VendorPurchaseOrder::class, app(VendorPurchaseOrderAuthorization::class)->visibleQuery($user), 'Vendor PO');
        $add('Purchasing', 'Penerimaan Barang', VendorGoodsReceipt::class, app(VendorGoodsReceiptAuthorization::class)->visibleQuery($user), 'Penerimaan Barang');

        $add('Operasional', 'Unit', FleetUnit::class, app(FleetUnitAuthorization::class)->visibleQuery($user));
        $scheduleAuthorization = app(OperationalScheduleAuthorization::class);
        $scheduleQuery = $scheduleAuthorization->visibleQuery($user);
        $add('Operasional', 'Schedule', OperationalSchedule::class, $scheduleQuery, 'Schedule');
        $deliveryAuthorization = app(DeliveryNoteAuthorization::class);
        if ($deliveryAuthorization->canViewOperationalAny($user)) {
            $operationalDeliveryNotes = DeliveryNote::query()->whereIn(
                'operational_schedule_id',
                (clone $scheduleQuery)->select('id'),
            );
            $summary['Operasional'] ??= [];
            $summary['Operasional'][] = ['label' => 'Surat Jalan', 'count' => (clone $operationalDeliveryNotes)->count()];
            array_push($activities, ...$this->recentActivities($operationalDeliveryNotes, 'Surat Jalan', 'Operasional'));
        }

        $add('HR & GA', 'Karyawan', Employee::class, app(EmployeeAuthorization::class)->visibleQuery($user));
        $add('HR & GA', 'Presensi', EmployeeAttendanceRecord::class, app(AttendanceAuthorization::class)->visibleQuery($user), 'Presensi', false);
        $add('HR & GA', 'Cuti', EmployeeLeaveRecord::class, app(LeaveAuthorization::class)->visibleQuery($user), 'Cuti', false);

        $purchaseRequestAuthorization = app(PurchaseRequestAuthorization::class);
        $purchaseRequestQuery = $purchaseRequestAuthorization->visibleQuery($user);
        $canViewOwnRequests = Gate::forUser($user)->allows('viewAny', PurchaseRequest::class);
        $canReviewRequests = Gate::forUser($user)->allows('reviewAny', PurchaseRequest::class);
        if ($canViewOwnRequests || $canReviewRequests) {
            $reviewQuery = $purchaseRequestAuthorization->reviewQuery($user);
            if ($canViewOwnRequests && $canReviewRequests) {
                $visibleIds = (clone $purchaseRequestQuery)->select('id')->union((clone $reviewQuery)->select('id'));
                $purchaseRequestCount = DB::query()->fromSub($visibleIds, 'visible_purchase_requests')->count();
            } else {
                $purchaseRequestCount = $canViewOwnRequests
                    ? (clone $purchaseRequestQuery)->count()
                    : (clone $reviewQuery)->count();
            }
            $summary['Accounting'] = [['label' => 'Purchase Request', 'count' => $purchaseRequestCount]];
            if ($canViewOwnRequests) {
                array_push($activities, ...$this->recentActivities($purchaseRequestQuery, 'Purchase Request', 'Accounting'));
            }
            if ($canReviewRequests) {
                array_push($activities, ...$this->recentActivities($reviewQuery, 'Purchase Request', 'Accounting'));
            }
        }
        $add('Accounting', 'Payment Request', PaymentRequest::class, app(PaymentRequestAuthorization::class)->visibleQuery($user), 'Payment Request');

        $customerInvoiceAuthorization = app(CustomerInvoiceAuthorization::class);
        $customerInvoiceQuery = null;
        if (Gate::forUser($user)->allows('viewAnyForAccounting', CustomerInvoice::class)) {
            $customerInvoiceQuery = $customerInvoiceAuthorization->accountingVisibleQuery($user);
        } elseif ($user->hasRole('super_admin') && Gate::forUser($user)->allows('viewAny', CustomerInvoice::class)) {
            $customerInvoiceQuery = $customerInvoiceAuthorization->visibleQuery($user);
        }
        $vendorInvoiceAuthorization = app(VendorInvoiceAuthorization::class);
        $vendorInvoiceQuery = Gate::forUser($user)->allows('viewAny', VendorInvoice::class)
            ? $vendorInvoiceAuthorization->visibleQuery($user)
            : null;
        if ($customerInvoiceQuery !== null || $vendorInvoiceQuery !== null) {
            $summary['Accounting'] ??= [];
            $invoiceCount = $customerInvoiceQuery?->count() ?? 0;
            $invoiceCount += $vendorInvoiceQuery?->count() ?? 0;
            $summary['Accounting'][] = ['label' => 'Invoice', 'count' => $invoiceCount];
            if ($customerInvoiceQuery !== null) {
                array_push($activities, ...$this->recentActivities($customerInvoiceQuery, 'Invoice Pelanggan', 'Accounting'));
            }
            if ($vendorInvoiceQuery !== null) {
                array_push($activities, ...$this->recentActivities($vendorInvoiceQuery, 'Invoice Vendor', 'Accounting'));
            }
        }
        if ($customerInvoiceQuery === null
            && Gate::forUser($user)->allows('viewAny', CustomerInvoice::class)) {
            array_push($activities, ...$this->recentActivities(
                $customerInvoiceAuthorization->visibleQuery($user),
                'Invoice Pelanggan',
                'Accounting',
            ));
        }

        $add('QMS', 'Internal Audit', InternalAudit::class, app(InternalAuditAuthorization::class)->visibleQuery($user), 'Internal Audit');
        $add('QMS', 'Problem Record', ProblemRecord::class, app(ProblemRecordAuthorization::class)->visibleQuery($user), 'Problem Record');

        $sections = [];
        foreach ($summary as $name => $metrics) {
            if ($metrics !== []) {
                $sections[] = ['name' => $name, 'metrics' => $metrics];
            }
        }

        $activities = collect($activities)
            ->unique(fn (array $activity): string => $activity['type'].':'.$activity['id'])
            ->sortByDesc(fn (array $activity): int => $activity['updated_at'] instanceof \DateTimeInterface
                ? $activity['updated_at']->getTimestamp()
                : (strtotime((string) $activity['updated_at']) ?: 0))
            ->values()
            ->all();

        return ['summary' => $sections, 'activities' => array_slice($activities, 0, 10)];
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return list<array{id: int, type: string, department: string, status: string|null, updated_at: mixed}>
     */
    private function recentActivities(Builder $query, string $type, string $department, bool $hasStatus = true): array
    {
        $model = $query->getModel();
        $hasDepartmentRelation = method_exists($model, 'department');
        $columns = $hasStatus ? ['id', 'status', 'updated_at'] : ['id', 'updated_at'];
        if ($hasDepartmentRelation) {
            $columns[] = 'department_id';
        }

        $activityQuery = clone $query;
        if ($hasDepartmentRelation) {
            $activityQuery->with('department:id,name');
        }

        return array_values($activityQuery
            ->orderByDesc('updated_at')
            ->limit(5)
            ->get($columns)
            ->map(function (Model $record) use ($type, $department, $hasDepartmentRelation, $hasStatus): array {
                $recordDepartment = $hasDepartmentRelation ? $record->getRelation('department') : null;

                return [
                    'id' => (int) $record->getAttribute('id'),
                    'type' => $type,
                    'department' => $recordDepartment instanceof Department ? $recordDepartment->name : $department,
                    'status' => $hasStatus ? (string) $record->getAttribute('status') : null,
                    'updated_at' => $record->getAttribute('updated_at'),
                ];
            })
            ->values()
            ->all());
    }

    /** @return Collection<int, Department> */
    public function departments(User $user): Collection
    {
        return Department::query()->where('is_active', true)
            ->when(! $user->hasRole('super_admin'), fn ($query) => $query->whereIn('departments.id', $this->dashboardDepartmentIds($user) ?: [-1]))
            ->orderBy('name')->get(['id', 'name']);
    }

    /** @return list<int> */
    private function dashboardDepartmentIds(User $user): array
    {
        $departmentModules = config('rbac.department_modules', []);
        $ids = [];
        foreach ($user->departmentAccessIds() as $departmentId) {
            $department = Department::query()->whereKey($departmentId)->where('is_active', true)->first(['id', 'code']);
            $module = $department instanceof Department && is_array($departmentModules)
                ? ($departmentModules[$department->code] ?? null)
                : null;

            if (is_string($module) && $user->hasModuleAccess($module)) {
                $ids[] = $departmentId;
            }
        }

        return $ids;
    }

    public function canEdit(User $user): bool
    {
        return $user->is_active && $user->hasRole('super_admin') && $user->hasPermission('settings.update');
    }
}

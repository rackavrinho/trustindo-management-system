<?php

namespace App\Services;

use App\Contracts\BusinessSoftDeletable;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\FleetUnit;
use App\Models\OperationalSchedule;
use App\Models\PurchaseRequest;
use App\Models\Quotation;
use App\Models\Supplier;
use App\Models\TradingCalculation;
use App\Models\TruckingCalculation;
use App\Models\User;
use App\Models\VendorPurchaseOrder;
use App\Models\VendorQuotation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BusinessDraftDataLifecycle
{
    private ?bool $schemaReady = null;

    public function enabled(): bool
    {
        return (bool) config('business_data_lifecycle.enabled') && ($this->schemaReady ??= (
            Schema::hasColumn('quotations', 'deleted_at')
            && Schema::hasColumn('purchase_requests', 'deleted_at')
            && Schema::hasColumn('operational_schedules', 'deleted_at')
            && Schema::hasColumn('vendor_quotations', 'deleted_at')
            && Schema::hasColumn('vendor_purchase_orders', 'deleted_at')
        ));
    }

    public function enabledForType(string $type): bool
    {
        $table = $this->tableForType($type);

        return $this->enabled() && $table !== null && Schema::hasColumn($table, 'deleted_at');
    }

    public function find(string $type, int $id): Model&BusinessSoftDeletable
    {
        $record = match ($type) {
            'quotation' => Quotation::query()->findOrFail($id),
            'purchase-request' => PurchaseRequest::query()->findOrFail($id),
            'schedule' => OperationalSchedule::query()->findOrFail($id),
            'vendor-quotation' => VendorQuotation::query()->findOrFail($id),
            'vendor-po' => VendorPurchaseOrder::query()->findOrFail($id),
            'customer' => Customer::query()->findOrFail($id),
            'supplier' => Supplier::query()->findOrFail($id),
            'fleet-unit' => FleetUnit::query()->findOrFail($id),
            'trucking-calculation' => TruckingCalculation::query()->findOrFail($id),
            'trading-calculation' => TradingCalculation::query()->findOrFail($id),
            default => abort(404),
        };

        return $record;
    }

    public function canDelete(User $actor, Model&BusinessSoftDeletable $record): bool
    {
        return $this->enabledForType($this->type($record))
            && $this->canAccess($actor, $record, 'delete')
            && ! $record->trashed()
            && $this->isEligibleForDeletion($record)
            && $this->hasNoBusinessReferences($record);
    }

    public function delete(User $actor, Model&BusinessSoftDeletable $record, ?string $ip, ?string $userAgent): void
    {
        DB::transaction(function () use ($actor, $record, $ip, $userAgent): void {
            $locked = $this->lock($record);
            abort_unless($this->canDelete($actor, $locked), 403);

            $locked->delete();
            $this->audit($actor, $locked, 'business_data.soft_deleted', $ip, $userAgent);
        });
    }

    /** @return list<string> */
    public function supportedTypes(): array
    {
        return ['quotation', 'purchase-request', 'schedule', 'vendor-quotation', 'vendor-po', 'customer', 'supplier', 'fleet-unit', 'trucking-calculation', 'trading-calculation'];
    }

    private function canAccess(User $actor, Model&BusinessSoftDeletable $record, string $action): bool
    {
        if (! $actor->is_active || ! $actor->hasPermission($this->permission($record, $action))) {
            return false;
        }

        if ($actor->hasRole('admin') && ! $actor->hasRole('super_admin')
            && ($record instanceof Quotation || $record instanceof TruckingCalculation || $record instanceof TradingCalculation)) {
            $departmentId = $record->getAttribute('department_id');
            if ((! is_int($departmentId) && ! (is_string($departmentId) && ctype_digit($departmentId)))
                || ! $actor->hasDepartmentAccess((int) $departmentId)) {
                return false;
            }
        }

        if ($record instanceof Quotation) {
            return app(QuotationAuthorization::class)->canManageLifecycle($actor, $record);
        }

        if ($record instanceof PurchaseRequest) {
            return $record->requester_id === $actor->getKey()
                && $actor->hasDepartmentAccess((int) $record->department_id)
                && $record->department()->where('is_active', true)->exists();
        }

        if ($record instanceof OperationalSchedule) {
            return app(OperationalScheduleAuthorization::class)->canView($actor, $record);
        }

        if ($record instanceof VendorQuotation) {
            return app(VendorQuotationAuthorization::class)->canView($actor, $record);
        }

        if ($record instanceof VendorPurchaseOrder) {
            return app(VendorPurchaseOrderAuthorization::class)->canView($actor, $record);
        }

        if ($this->isTargetEntity($record)) {
            if (! $this->isAdministrator($actor)) {
                return false;
            }

            return match (true) {
                $record instanceof Customer => app(CustomerAuthorization::class)->canView($actor, $record),
                $record instanceof Supplier => app(SupplierAuthorization::class)->canView($actor, $record),
                $record instanceof FleetUnit => app(FleetUnitAuthorization::class)->canView($actor, $record),
                $record instanceof TruckingCalculation => app(TruckingCalculationAuthorization::class)->canView($actor, $record),
                $record instanceof TradingCalculation => app(TradingCalculationAuthorization::class)->canView($actor, $record),
                default => false,
            };
        }

        return false;
    }

    private function permission(Model $record, string $action): string
    {
        return match (true) {
            $record instanceof Quotation => 'quotations.'.$action,
            $record instanceof PurchaseRequest => 'purchase_requests.'.$action,
            $record instanceof OperationalSchedule => 'operational_schedules.'.$action,
            $record instanceof VendorQuotation => 'vendor_quotations.'.$action,
            $record instanceof VendorPurchaseOrder => 'vendor_purchase_orders.'.$action,
            $record instanceof Customer => 'customers.'.$action,
            $record instanceof Supplier => 'suppliers.'.$action,
            $record instanceof FleetUnit => 'fleet_units.'.$action,
            $record instanceof TruckingCalculation => 'trucking_calculations.'.$action,
            $record instanceof TradingCalculation => 'trading_calculations.'.$action,
            default => 'unsupported.'.$action,
        };
    }

    private function tableForType(string $type): ?string
    {
        return match ($type) {
            'quotation' => 'quotations',
            'purchase-request' => 'purchase_requests',
            'schedule' => 'operational_schedules',
            'vendor-quotation' => 'vendor_quotations',
            'vendor-po' => 'vendor_purchase_orders',
            'customer' => 'customers',
            'supplier' => 'suppliers',
            'fleet-unit' => 'fleet_units',
            'trucking-calculation' => 'trucking_calculations',
            'trading-calculation' => 'trading_calculations',
            default => null,
        };
    }

    private function type(Model $record): string
    {
        return match (true) {
            $record instanceof Quotation => 'quotation',
            $record instanceof PurchaseRequest => 'purchase-request',
            $record instanceof OperationalSchedule => 'schedule',
            $record instanceof VendorQuotation => 'vendor-quotation',
            $record instanceof VendorPurchaseOrder => 'vendor-po',
            $record instanceof Customer => 'customer',
            $record instanceof Supplier => 'supplier',
            $record instanceof FleetUnit => 'fleet-unit',
            $record instanceof TruckingCalculation => 'trucking-calculation',
            $record instanceof TradingCalculation => 'trading-calculation',
            default => 'unsupported',
        };
    }

    private function isTargetEntity(Model $record): bool
    {
        return $record instanceof Customer || $record instanceof Supplier || $record instanceof FleetUnit
            || $record instanceof TruckingCalculation || $record instanceof TradingCalculation;
    }

    private function isAdministrator(User $actor): bool
    {
        return $actor->is_active && ($actor->hasRole('super_admin') || $actor->hasRole('admin'));
    }

    private function hasNoBusinessReferences(Model&BusinessSoftDeletable $record): bool
    {
        $references = match (true) {
            $record instanceof Customer => [
                ['trucking_calculations', 'customer_id'], ['trading_calculations', 'customer_id'],
                ['quotations', 'customer_id'], ['customer_purchase_orders', 'customer_id'],
                ['delivery_notes', 'customer_id'], ['service_completion_records', 'customer_id'],
                ['customer_invoices', 'customer_id'], ['operational_schedules', 'customer_id'],
            ],
            $record instanceof Supplier => [
                ['vendor_quotations', 'supplier_id'], ['vendor_purchase_orders', 'supplier_id'],
                ['vendor_invoices', 'supplier_id'],
            ],
            $record instanceof FleetUnit => [['operational_schedules', 'fleet_unit_id']],
            $record instanceof TruckingCalculation => [
                ['quotations', 'trucking_calculation_id'], ['trucking_calculations', 'recalculated_from_id'],
            ],
            $record instanceof TradingCalculation => [
                ['quotations', 'trading_calculation_id'], ['trading_calculations', 'recalculated_from_id'],
            ],
            default => [],
        };

        if ($record instanceof Customer && $record->responsible_user_id !== null) {
            return false;
        }

        foreach ($references as [$table, $column]) {
            if (DB::table($table)->where($column, $record->getKey())->exists()) {
                return false;
            }
        }

        return true;
    }

    private function isEligibleForDeletion(Model&BusinessSoftDeletable $record): bool
    {
        if ($record instanceof Quotation) {
            return $record->status === 'draft'
                && $record->released_at === null
                && $record->customer_purchase_order_id === null
                && ! $record->customerPurchaseOrders()->exists()
                && ! $record->operationalSchedules()->exists();
        }

        if ($record instanceof PurchaseRequest) {
            return $record->status === 'draft'
                && $record->submitted_at === null
                && $record->approved_at === null
                && $record->rejected_at === null
                && ! $record->customerPurchaseOrders()->exists()
                && ! $record->paymentRequests()->exists();
        }

        if ($record instanceof OperationalSchedule) {
            return $record->status === 'draft' && ! $record->deliveryNotes()->exists();
        }

        if ($record instanceof VendorQuotation) {
            return $record->status === 'draft'
                && $record->department()->where('is_active', true)->exists()
                && ! $record->vendorPurchaseOrders()->withTrashed()->exists();
        }

        if ($record instanceof VendorPurchaseOrder) {
            return $record->status === 'draft'
                && $record->released_at === null
                && $record->department()->where('is_active', true)->exists()
                && ! $record->goodsReceipts()->exists()
                && ! DB::table('vendor_invoice_vendor_purchase_order')->where('vendor_purchase_order_id', $record->getKey())->exists()
                && ! DB::table('customer_purchase_order_vendor_purchase_order')->where('vendor_purchase_order_id', $record->getKey())->exists();
        }

        return $this->isTargetEntity($record);
    }

    private function audit(User $actor, Model $record, string $action, ?string $ip, ?string $userAgent): void
    {
        $identifier = match (true) {
            $record instanceof Quotation => $record->quotation_uuid,
            $record instanceof PurchaseRequest => $record->request_uuid,
            $record instanceof OperationalSchedule => $record->schedule_reference,
            $record instanceof VendorQuotation => $record->quotation_uuid,
            $record instanceof VendorPurchaseOrder => $record->purchase_order_uuid,
            $record instanceof Customer => $record->customer_code ?: (string) $record->getKey(),
            $record instanceof Supplier => (string) $record->getKey(),
            $record instanceof FleetUnit => $record->unit_code,
            $record instanceof TruckingCalculation,
            $record instanceof TradingCalculation => $record->calculation_uuid,
            default => (string) $record->getKey(),
        };
        $departmentId = match (true) {
            $record instanceof PurchaseRequest,
            $record instanceof VendorQuotation,
            $record instanceof VendorPurchaseOrder => $record->department_id,
            $record instanceof TruckingCalculation,
            $record instanceof TradingCalculation => $record->getAttribute('department_id'),
            default => null,
        };

        AuditLog::query()->create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $record->getMorphClass(),
            'subject_id' => $record->getKey(),
            'action' => $action,
            'old_values' => [],
            'new_values' => [
                'entity_type' => class_basename($record),
                'record_id' => $record->getKey(),
                'document_identifier' => $identifier,
                'department_id' => $departmentId,
                'result' => 'success',
            ],
            'ip_address' => $ip,
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 500),
        ]);
    }

    private function lock(Model&BusinessSoftDeletable $record): Model&BusinessSoftDeletable
    {
        return match (true) {
            $record instanceof Quotation => Quotation::withTrashed()->whereKey($record->getKey())->lockForUpdate()->firstOrFail(),
            $record instanceof PurchaseRequest => PurchaseRequest::withTrashed()->whereKey($record->getKey())->lockForUpdate()->firstOrFail(),
            $record instanceof OperationalSchedule => OperationalSchedule::withTrashed()->whereKey($record->getKey())->lockForUpdate()->firstOrFail(),
            $record instanceof VendorQuotation => VendorQuotation::withTrashed()->whereKey($record->getKey())->lockForUpdate()->firstOrFail(),
            $record instanceof VendorPurchaseOrder => VendorPurchaseOrder::withTrashed()->whereKey($record->getKey())->lockForUpdate()->firstOrFail(),
            $record instanceof Customer => Customer::withTrashed()->whereKey($record->getKey())->lockForUpdate()->firstOrFail(),
            $record instanceof Supplier => Supplier::withTrashed()->whereKey($record->getKey())->lockForUpdate()->firstOrFail(),
            $record instanceof FleetUnit => FleetUnit::withTrashed()->whereKey($record->getKey())->lockForUpdate()->firstOrFail(),
            $record instanceof TruckingCalculation => TruckingCalculation::withTrashed()->whereKey($record->getKey())->lockForUpdate()->firstOrFail(),
            $record instanceof TradingCalculation => TradingCalculation::withTrashed()->whereKey($record->getKey())->lockForUpdate()->firstOrFail(),
            default => abort(404),
        };
    }
}

<?php

namespace App\Services;

use App\Contracts\BusinessSoftDeletable;
use App\Models\AuditLog;
use App\Models\OperationalSchedule;
use App\Models\PurchaseRequest;
use App\Models\Quotation;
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

    public function find(string $type, int $id, bool $withTrashed = false): Model&BusinessSoftDeletable
    {
        $record = match ($type) {
            'quotation' => $withTrashed ? Quotation::withTrashed()->findOrFail($id) : Quotation::query()->findOrFail($id),
            'purchase-request' => $withTrashed ? PurchaseRequest::withTrashed()->findOrFail($id) : PurchaseRequest::query()->findOrFail($id),
            'schedule' => $withTrashed ? OperationalSchedule::withTrashed()->findOrFail($id) : OperationalSchedule::query()->findOrFail($id),
            'vendor-quotation' => $withTrashed ? VendorQuotation::withTrashed()->findOrFail($id) : VendorQuotation::query()->findOrFail($id),
            'vendor-po' => $withTrashed ? VendorPurchaseOrder::withTrashed()->findOrFail($id) : VendorPurchaseOrder::query()->findOrFail($id),
            default => abort(404),
        };

        return $record;
    }

    public function canDelete(User $actor, Model&BusinessSoftDeletable $record): bool
    {
        return $this->enabled()
            && $this->canAccess($actor, $record, 'delete')
            && $this->isSafeDraft($record);
    }

    public function canRestore(User $actor, Model&BusinessSoftDeletable $record): bool
    {
        return $this->enabled()
            && $record->trashed()
            && $this->canAccess($actor, $record, 'restore')
            && $this->hasValidParents($record);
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

    public function restore(User $actor, Model&BusinessSoftDeletable $record, ?string $ip, ?string $userAgent): void
    {
        DB::transaction(function () use ($actor, $record, $ip, $userAgent): void {
            $locked = $this->lock($record);
            abort_unless($this->canRestore($actor, $locked), 403);

            $locked->restore();
            $this->audit($actor, $locked, 'business_data.restored', $ip, $userAgent);
        });
    }

    /** @return list<string> */
    public function supportedTypes(): array
    {
        return ['quotation', 'purchase-request', 'schedule', 'vendor-quotation', 'vendor-po'];
    }

    private function canAccess(User $actor, Model&BusinessSoftDeletable $record, string $action): bool
    {
        if (! $actor->is_active || ! $actor->hasPermission($this->permission($record, $action))) {
            return false;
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
            default => 'unsupported.'.$action,
        };
    }

    private function isSafeDraft(Model&BusinessSoftDeletable $record): bool
    {
        if ($record->trashed()) {
            return false;
        }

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

        return false;
    }

    private function hasValidParents(Model&BusinessSoftDeletable $record): bool
    {
        if ($record instanceof Quotation) {
            return $record->customer()->exists()
                && ($record->truckingCalculation()->exists() xor $record->tradingCalculation()->exists())
                && ! $record->customerPurchaseOrders()->exists()
                && ! $record->operationalSchedules()->exists();
        }

        if ($record instanceof PurchaseRequest) {
            return $record->requester()->exists()
                && $record->department()
                    ->where('is_active', true)
                    ->where('code', 'ACC')
                    ->where('code', $record->department_code_snapshot)
                    ->exists()
                && ! $record->customerPurchaseOrders()->exists()
                && ! $record->paymentRequests()->exists()
                && $record->status === 'draft';
        }

        if ($record instanceof OperationalSchedule) {
            return $record->customer()->exists()
                && $record->fleetUnit()->exists()
                && ! $record->deliveryNotes()->exists()
                && $record->status === 'draft';
        }

        if ($record instanceof VendorQuotation) {
            return $record->status === 'draft'
                && $record->supplier()->exists()
                && $record->department()
                    ->where('is_active', true)
                    ->where('code', 'PURCHASING')
                    ->where('code', $record->department_code_snapshot)
                    ->exists()
                && ! $record->vendorPurchaseOrders()->withTrashed()->exists();
        }

        if ($record instanceof VendorPurchaseOrder) {
            return $record->status === 'draft'
                && $record->released_at === null
                && $record->supplier()->exists()
                && $record->department()
                    ->where('is_active', true)
                    ->where('code', 'PURCHASING')
                    ->where('code', $record->department_code_snapshot)
                    ->exists()
                && ($record->vendorQuotation()->exists() || $record->vendor_quotation_id === null)
                && ! $record->goodsReceipts()->exists()
                && ! DB::table('vendor_invoice_vendor_purchase_order')->where('vendor_purchase_order_id', $record->getKey())->exists()
                && ! DB::table('customer_purchase_order_vendor_purchase_order')->where('vendor_purchase_order_id', $record->getKey())->exists();
        }

        return false;
    }

    private function audit(User $actor, Model $record, string $action, ?string $ip, ?string $userAgent): void
    {
        $identifier = match (true) {
            $record instanceof Quotation => $record->quotation_uuid,
            $record instanceof PurchaseRequest => $record->request_uuid,
            $record instanceof OperationalSchedule => $record->schedule_reference,
            $record instanceof VendorQuotation => $record->quotation_uuid,
            $record instanceof VendorPurchaseOrder => $record->purchase_order_uuid,
            default => (string) $record->getKey(),
        };
        $departmentId = match (true) {
            $record instanceof PurchaseRequest,
            $record instanceof VendorQuotation,
            $record instanceof VendorPurchaseOrder => $record->department_id,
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
            default => abort(404),
        };
    }
}

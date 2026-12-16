<?php

namespace App\Services;

use App\Models\CustomerInvoice;
use App\Models\CustomerPurchaseOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class CustomerInvoiceAuthorization
{
    public function __construct(private readonly CustomerPurchaseOrderAuthorization $purchaseOrderAuthorization) {}

    public function canViewAny(User $user): bool
    {
        return $this->hasInvoiceAccess($user, 'customer_invoices.view');
    }

    public function canViewAnyForAccounting(User $user): bool
    {
        return $user->is_active
            && $user->hasPermission('customer_invoices.accounting_view')
            && ($user->hasRole('super_admin') || $this->isInDepartment($user, 'ACC'));
    }

    public function canViewForAccounting(User $user, CustomerInvoice $invoice): bool
    {
        return $this->canViewAnyForAccounting($user)
            && $invoice->status === 'draft'
            && $invoice->purchaseOrders()->exists();
    }

    /** @return Builder<CustomerInvoice> */
    public function accountingVisibleQuery(User $user): Builder
    {
        if (! $this->canViewAnyForAccounting($user)) {
            return CustomerInvoice::query()->whereRaw('1 = 0');
        }

        return CustomerInvoice::query()
            ->where('status', 'draft')
            ->whereHas('purchaseOrders');
    }

    public function canCreate(User $user): bool
    {
        return $this->hasInvoiceAccess($user, 'customer_invoices.create');
    }

    public function canView(User $user, CustomerInvoice $invoice): bool
    {
        if (! $this->canViewAny($user) || (! $user->hasRole('super_admin') && ! $user->hasRole('admin') && $invoice->created_by !== $user->getKey())) {
            return false;
        }

        foreach ($invoice->purchaseOrders as $purchaseOrder) {
            if (! $this->canAccessPurchaseOrder($user, $purchaseOrder)) {
                return false;
            }
        }

        return $invoice->purchaseOrders->isNotEmpty();
    }

    public function canAccessPurchaseOrder(User $user, CustomerPurchaseOrder $purchaseOrder): bool
    {
        if ($user->hasRole('super_admin') || $this->isInDepartment($user, 'SALES')) {
            return $this->purchaseOrderAuthorization->canView($user, $purchaseOrder);
        }

        return $this->isInDepartment($user, 'ACC')
            && $user->hasPermission('customer_pos.view_for_invoicing');
    }

    /** @return Builder<CustomerPurchaseOrder> */
    public function accessiblePurchaseOrdersQuery(User $user): Builder
    {
        if ($user->hasRole('super_admin') || $this->isInDepartment($user, 'SALES')) {
            return $this->purchaseOrderAuthorization->visibleQuery($user);
        }

        if ($this->isInDepartment($user, 'ACC') && $user->hasPermission('customer_pos.view_for_invoicing')) {
            return CustomerPurchaseOrder::query();
        }

        return CustomerPurchaseOrder::query()->whereRaw('1 = 0');
    }

    /** @return Builder<CustomerPurchaseOrder> */
    public function eligiblePurchaseOrdersQuery(User $user): Builder
    {
        return $this->withValidDeliveryEvidence($this->accessiblePurchaseOrdersQuery($user))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('customer_invoice_purchase_order')
                ->whereColumn('customer_invoice_purchase_order.customer_purchase_order_id', 'customer_purchase_orders.id'));
    }

    public function hasValidDeliveryEvidence(CustomerPurchaseOrder $purchaseOrder): bool
    {
        return $this->withValidDeliveryEvidence(CustomerPurchaseOrder::query()->whereKey($purchaseOrder->getKey()))->exists();
    }

    /** @return Builder<CustomerInvoice> */
    public function visibleQuery(User $user): Builder
    {
        $query = CustomerInvoice::query();
        if (! $this->canViewAny($user)) {
            return $query->whereRaw('1 = 0');
        }

        if (! $user->hasRole('super_admin') && ! $user->hasRole('admin')) {
            $query->where('created_by', $user->getKey());
        }

        if (! $user->hasRole('super_admin') && ! $user->hasRole('admin') && $this->isInDepartment($user, 'SALES')) {
            $query->whereHas('purchaseOrders', fn (Builder $purchaseOrders) => $purchaseOrders->where('received_by', $user->getKey()));
        }

        return $query->whereHas('purchaseOrders');
    }

    private function hasInvoiceAccess(User $user, string $permission): bool
    {
        if (! $user->is_active || ! $user->hasPermission($permission)) {
            return false;
        }

        return $user->hasRole('super_admin')
            || $this->isInDepartment($user, 'SALES')
            || ($this->isInDepartment($user, 'ACC') && $user->hasPermission('customer_pos.view_for_invoicing'));
    }

    private function isInDepartment(User $user, string $departmentCode): bool
    {
        return $user->hasDepartmentAccess($departmentCode);
    }

    /** @param Builder<CustomerPurchaseOrder> $query
     * @return Builder<CustomerPurchaseOrder>
     */
    private function withValidDeliveryEvidence(Builder $query): Builder
    {
        return $query->where(function (Builder $eligible): void {
            $eligible->where(function (Builder $trading): void {
                $trading->whereHas('quotations', fn (Builder $quotation) => $quotation
                    ->whereNotNull('trading_calculation_id')
                    ->whereNull('trucking_calculation_id')
                    ->whereColumn('quotations.customer_id', 'customer_purchase_orders.customer_id'))
                    ->whereDoesntHave('quotations', fn (Builder $quotation) => $quotation->where(function (Builder $invalid): void {
                        $invalid->whereNull('trading_calculation_id')->orWhereNotNull('trucking_calculation_id');
                    }))
                    ->whereExists(fn ($deliveryNotes) => $deliveryNotes->selectRaw('1')
                        ->from('delivery_notes')
                        ->whereColumn('delivery_notes.customer_purchase_order_id', 'customer_purchase_orders.id')
                        ->whereColumn('delivery_notes.customer_id', 'customer_purchase_orders.customer_id')
                        ->where('delivery_notes.status', 'recorded'));
            })->orWhere(function (Builder $trucking): void {
                $trucking->whereHas('quotations', fn (Builder $quotation) => $quotation
                    ->whereNotNull('trucking_calculation_id')
                    ->whereNull('trading_calculation_id')
                    ->whereColumn('quotations.customer_id', 'customer_purchase_orders.customer_id')
                    ->whereHas('operationalSchedules', fn (Builder $schedule) => $schedule
                        ->whereColumn('operational_schedules.customer_id', 'quotations.customer_id')
                        ->whereHas('deliveryNotes', fn (Builder $deliveryNote) => $deliveryNote
                            ->where('delivery_notes.status', 'recorded')
                            ->whereColumn('delivery_notes.customer_id', 'operational_schedules.customer_id'))))
                    ->whereDoesntHave('quotations', fn (Builder $quotation) => $quotation->where(function (Builder $invalid): void {
                        $invalid->whereNull('trucking_calculation_id')->orWhereNotNull('trading_calculation_id');
                    }));
            });
        });
    }
}

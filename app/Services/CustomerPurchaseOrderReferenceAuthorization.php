<?php

namespace App\Services;

use App\Models\CustomerPurchaseOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class CustomerPurchaseOrderReferenceAuthorization
{
    public function canReferenceForPurchaseRequest(User $user): bool
    {
        return $this->canReference($user, 'purchase_requests.customer_po_reference', 'ACC');
    }

    public function canReferenceForVendorPurchaseOrder(User $user): bool
    {
        return $this->canReference($user, 'vendor_purchase_orders.customer_po_reference', 'PURCHASING');
    }

    /** @return Builder<CustomerPurchaseOrder> */
    public function eligibleQuery(User $user, string $purpose): Builder
    {
        $canReference = match ($purpose) {
            'purchase_request' => $this->canReferenceForPurchaseRequest($user),
            'vendor_purchase_order' => $this->canReferenceForVendorPurchaseOrder($user),
            default => false,
        };

        return CustomerPurchaseOrder::query()
            ->select([
                'customer_purchase_orders.id',
                'customer_purchase_orders.external_po_number',
                'customer_purchase_orders.po_date',
                'customer_purchase_orders.currency',
                'customer_purchase_orders.customer_snapshot',
            ])
            ->whereHas('quotations', fn (Builder $query) => $query->whereNotNull('trading_calculation_id'))
            ->whereDoesntHave('quotations', fn (Builder $query) => $query->whereNotNull('trucking_calculation_id'))
            ->when(! $canReference, fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->orderByDesc('customer_purchase_orders.po_date')
            ->orderByDesc('customer_purchase_orders.id');
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function eligibleIds(User $user, string $purpose, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $eligibleIds = [];
        foreach ($this->eligibleQuery($user, $purpose)->whereIn('customer_purchase_orders.id', $ids)->pluck('customer_purchase_orders.id') as $id) {
            $eligibleIds[] = (int) $id;
        }

        return $eligibleIds;
    }

    public function customerName(CustomerPurchaseOrder $purchaseOrder): string
    {
        $snapshot = json_decode((string) $purchaseOrder->getRawOriginal('customer_snapshot'), true);
        $name = is_array($snapshot) ? ($snapshot['name'] ?? null) : null;

        return is_string($name) ? $name : 'Customer';
    }

    private function canReference(User $user, string $permission, string $departmentCode): bool
    {
        if (! $user->is_active || ! $user->hasPermission($permission)) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        return $user->hasRole('admin')
            ? $user->hasDepartmentAccess($departmentCode)
            : app(PurchaseRequestAuthorization::class)->activeDepartment($user)?->code === $departmentCode;
    }
}

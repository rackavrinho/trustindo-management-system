<?php

namespace App\Services;

use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorPurchaseOrder;
use Illuminate\Database\Eloquent\Builder;

class VendorPurchaseOrderAuthorization
{
    public function __construct(
        private readonly PurchaseRequestAuthorization $departmentAuthorization,
        private readonly SupplierAuthorization $supplierAuthorization,
    ) {}

    public function canViewAny(User $user): bool
    {
        return $this->hasAccess($user, 'vendor_purchase_orders.view');
    }

    public function canView(User $user, VendorPurchaseOrder $purchaseOrder): bool
    {
        return $this->canViewAny($user)
            && ($user->hasRole('super_admin') || $purchaseOrder->created_by === $user->getKey());
    }

    public function canRelease(User $user, VendorPurchaseOrder $purchaseOrder): bool
    {
        return $this->hasAccess($user, 'vendor_purchase_orders.release')
            && ($user->hasRole('super_admin') || $purchaseOrder->created_by === $user->getKey());
    }

    public function canCreate(User $user): bool
    {
        return $this->hasAccess($user, 'vendor_purchase_orders.create')
            && $this->supplierAuthorization->canViewAny($user)
            && $this->departmentAuthorization->activeDepartment($user) !== null;
    }

    public function canCreateForSupplier(User $user, Supplier $supplier): bool
    {
        return $this->canCreate($user) && $this->supplierAuthorization->canView($user, $supplier);
    }

    /** @return Builder<VendorPurchaseOrder> */
    public function visibleQuery(User $user): Builder
    {
        $query = VendorPurchaseOrder::query();
        if (! $this->canViewAny($user)) {
            return $query->whereRaw('1 = 0');
        }

        return $user->hasRole('super_admin') ? $query : $query->where('created_by', $user->getKey());
    }

    private function hasAccess(User $user, string $permission): bool
    {
        if (! $user->is_active || ! $user->hasPermission($permission)) {
            return false;
        }

        return $user->hasRole('super_admin')
            || $this->departmentAuthorization->activeDepartment($user)?->code === 'PURCHASING';
    }
}

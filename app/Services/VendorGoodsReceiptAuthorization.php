<?php

namespace App\Services;

use App\Models\User;
use App\Models\VendorGoodsReceipt;
use App\Models\VendorPurchaseOrder;
use Illuminate\Database\Eloquent\Builder;

class VendorGoodsReceiptAuthorization
{
    public function __construct(
        private readonly PurchaseRequestAuthorization $departmentAuthorization,
        private readonly VendorPurchaseOrderAuthorization $purchaseOrderAuthorization,
    ) {}

    public function canViewAny(User $user): bool
    {
        return $this->hasAccess($user, 'goods_receipts.view');
    }

    public function canView(User $user, VendorGoodsReceipt $receipt): bool
    {
        return $this->canViewAny($user)
            && ($user->hasRole('super_admin') || $receipt->created_by === $user->getKey());
    }

    public function canCreate(User $user): bool
    {
        return $this->hasAccess($user, 'goods_receipts.create')
            && $this->purchaseOrderAuthorization->canViewAny($user)
            && $this->departmentAuthorization->activeDepartment($user) !== null;
    }

    public function canCreateForPurchaseOrder(User $user, VendorPurchaseOrder $purchaseOrder): bool
    {
        return $this->canCreate($user)
            && $this->purchaseOrderAuthorization->canView($user, $purchaseOrder);
    }

    /** @return Builder<VendorGoodsReceipt> */
    public function visibleQuery(User $user): Builder
    {
        $query = VendorGoodsReceipt::query();
        if (! $this->canViewAny($user)) {
            return $query->whereRaw('1 = 0');
        }

        return $user->hasRole('super_admin') ? $query : $query->where('created_by', $user->getKey());
    }

    /** @return Builder<VendorPurchaseOrder> */
    public function selectablePurchaseOrders(User $user): Builder
    {
        return $this->purchaseOrderAuthorization->visibleQuery($user);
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

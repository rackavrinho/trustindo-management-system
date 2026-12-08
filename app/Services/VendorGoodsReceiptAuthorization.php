<?php

namespace App\Services;

use App\Models\Department;
use App\Models\User;
use App\Models\VendorGoodsReceipt;
use App\Models\VendorPurchaseOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class VendorGoodsReceiptAuthorization
{
    public function __construct(
        private readonly PurchaseRequestAuthorization $departmentAuthorization,
        private readonly VendorPurchaseOrderAuthorization $purchaseOrderAuthorization,
        private readonly PurchasingDepartmentResolver $departmentResolver,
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
        if (! $this->departmentResolver->canCreateInPurchasing(
            $user,
            'goods_receipts.create',
            'goods_receipts.assign_department',
        )) {
            return false;
        }

        return $this->purchaseOrderAuthorization->canViewAny($user);
    }

    public function canAssignDepartment(User $user): bool
    {
        return $this->departmentResolver->canAssignDepartment(
            $user,
            'goods_receipts.create',
            'goods_receipts.assign_department',
        );
    }

    public function requiresExplicitDepartment(User $user): bool
    {
        return $this->departmentResolver->requiresExplicitDepartment(
            $user,
            'goods_receipts.create',
            'goods_receipts.assign_department',
        );
    }

    /** @return Collection<int, Department> */
    public function selectableDepartments(User $user): Collection
    {
        return $this->departmentResolver->selectableDepartments(
            $user,
            'goods_receipts.create',
            'goods_receipts.assign_department',
        );
    }

    public function resolveDepartment(User $user, ?int $departmentId): Department
    {
        return $this->departmentResolver->resolve(
            $user,
            $departmentId,
            'goods_receipts.create',
            'goods_receipts.assign_department',
        );
    }

    public function canCreateForPurchaseOrder(User $user, VendorPurchaseOrder $purchaseOrder, Department $department): bool
    {
        if (! $this->canCreate($user)
            || ! $department->is_active
            || $department->code !== 'PURCHASING'
            || $purchaseOrder->status !== 'released'
            || (int) $purchaseOrder->department_id !== (int) $department->getKey()) {
            return false;
        }

        return $this->purchaseOrderAuthorization->canView($user, $purchaseOrder);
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

    /** @return Builder<VendorPurchaseOrder> */
    public function selectablePurchaseOrdersForCreate(User $user, ?Department $department): Builder
    {
        if ($department === null) {
            return VendorPurchaseOrder::query()->whereRaw('1 = 0');
        }

        return $this->purchaseOrderAuthorization->visibleQuery($user)
            ->where('department_id', $department->getKey());
    }

    private function hasAccess(User $user, string $permission): bool
    {
        if (! $user->is_active || ! $user->hasPermission($permission)) {
            return false;
        }

        $department = $this->departmentAuthorization->activeDepartment($user);

        return $user->hasRole('super_admin')
            || $user->hasDepartmentAccess('PURCHASING')
            || ($permission === 'goods_receipts.view'
                && $department === null
                && $user->position_id === null
                && $this->canAssignDepartment($user));
    }
}

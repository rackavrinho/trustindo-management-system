<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorPurchaseOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class VendorPurchaseOrderAuthorization
{
    public function __construct(
        private readonly PurchaseRequestAuthorization $departmentAuthorization,
        private readonly SupplierAuthorization $supplierAuthorization,
        private readonly PurchasingDepartmentResolver $departmentResolver,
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
        return $this->departmentResolver->canCreateInPurchasing(
            $user,
            'vendor_purchase_orders.create',
            'vendor_purchase_orders.assign_department',
        ) && $this->supplierAuthorization->canSelectForVendorPurchaseOrderCreate(
            $user,
            $this->canAssignDepartment($user),
        );
    }

    public function canCreateForSupplier(User $user, Supplier $supplier): bool
    {
        return $this->canCreate($user)
            && $this->supplierAuthorization->vendorPurchaseOrderCreateQuery($user, $this->canAssignDepartment($user))
                ->whereKey($supplier->getKey())->exists();
    }

    public function canAssignDepartment(User $user): bool
    {
        return $this->departmentResolver->canAssignDepartment(
            $user,
            'vendor_purchase_orders.create',
            'vendor_purchase_orders.assign_department',
        );
    }

    public function requiresExplicitDepartment(User $user): bool
    {
        return $this->departmentResolver->requiresExplicitDepartment(
            $user,
            'vendor_purchase_orders.create',
            'vendor_purchase_orders.assign_department',
        );
    }

    /** @return Collection<int, Department> */
    public function selectableDepartments(User $user): Collection
    {
        return $this->departmentResolver->selectableDepartments(
            $user,
            'vendor_purchase_orders.create',
            'vendor_purchase_orders.assign_department',
        );
    }

    public function resolveDepartment(User $user, ?int $departmentId): Department
    {
        return $this->departmentResolver->resolve(
            $user,
            $departmentId,
            'vendor_purchase_orders.create',
            'vendor_purchase_orders.assign_department',
        );
    }

    /** @return Builder<Supplier> */
    public function selectableSuppliersForCreate(User $user): Builder
    {
        return $this->supplierAuthorization->vendorPurchaseOrderCreateQuery($user, $this->canAssignDepartment($user));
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

        $department = $this->departmentAuthorization->activeDepartment($user);

        return $user->hasRole('super_admin')
            || $user->hasDepartmentAccess('PURCHASING')
            || ($permission === 'vendor_purchase_orders.view'
                && $department === null
                && $user->position_id === null
                && ($this->canAssignDepartment($user)
                    || $this->departmentResolver->canAssignDepartment(
                        $user,
                        'goods_receipts.create',
                        'goods_receipts.assign_department',
                    )));
    }
}

<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorQuotation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class VendorQuotationAuthorization
{
    public function __construct(
        private readonly PurchaseRequestAuthorization $departmentAuthorization,
        private readonly SupplierAuthorization $supplierAuthorization,
        private readonly PurchasingDepartmentResolver $departmentResolver,
    ) {}

    public function canViewAny(User $user): bool
    {
        return $this->hasAccess($user, 'vendor_quotations.view');
    }

    public function canCreate(User $user): bool
    {
        $assignedDepartment = $this->departmentAuthorization->activeDepartment($user);
        $requiresAssignment = $user->hasRole('admin')
            ? ($assignedDepartment?->code !== 'PURCHASING' || $user->departmentAccessScopes()->count() !== 1)
            : $assignedDepartment === null;
        $hasDepartmentAccess = ! $requiresAssignment
            && $assignedDepartment?->code === 'PURCHASING'
            && $this->hasAccess($user, 'vendor_quotations.create');
        $hasExplicitAssignment = $requiresAssignment && $this->departmentResolver->canCreateInPurchasing(
            $user,
            'vendor_quotations.create',
            'vendor_quotations.assign_department',
        );

        return ($hasDepartmentAccess || $hasExplicitAssignment)
            && $this->supplierAuthorization->canSelectForVendorQuotationCreate(
                $user,
                $hasExplicitAssignment,
            );
    }

    public function canCreateForSupplier(User $user, Supplier $supplier): bool
    {
        return $this->canCreate($user)
            && $this->selectableSuppliersForCreate($user)->whereKey($supplier->getKey())->exists();
    }

    public function canView(User $user, VendorQuotation $quotation): bool
    {
        return $this->canViewAny($user)
            && ($user->hasRole('super_admin') || $quotation->created_by === $user->getKey());
    }

    /** @return Builder<VendorQuotation> */
    public function visibleQuery(User $user): Builder
    {
        $query = VendorQuotation::query();
        if (! $this->canViewAny($user)) {
            return $query->whereRaw('1 = 0');
        }

        return $user->hasRole('super_admin') ? $query : $query->where('created_by', $user->getKey());
    }

    /** @return Builder<Supplier> */
    public function selectableSuppliers(User $user): Builder
    {
        return $this->supplierAuthorization->visibleQuery($user);
    }

    /** @return Builder<Supplier> */
    public function selectableSuppliersForCreate(User $user): Builder
    {
        return $this->supplierAuthorization->vendorQuotationCreateQuery($user, $this->canAssignDepartment($user));
    }

    public function canAssignDepartment(User $user): bool
    {
        return $this->departmentResolver->canAssignDepartment(
            $user,
            'vendor_quotations.create',
            'vendor_quotations.assign_department',
        );
    }

    public function requiresExplicitDepartment(User $user): bool
    {
        return $this->departmentResolver->requiresExplicitDepartment(
            $user,
            'vendor_quotations.create',
            'vendor_quotations.assign_department',
        );
    }

    /** @return Collection<int, Department> */
    public function selectableDepartments(User $user): Collection
    {
        return $this->departmentResolver->selectableDepartments(
            $user,
            'vendor_quotations.create',
            'vendor_quotations.assign_department',
        );
    }

    public function resolveDepartment(User $user, ?int $departmentId): Department
    {
        return $this->departmentResolver->resolve(
            $user,
            $departmentId,
            'vendor_quotations.create',
            'vendor_quotations.assign_department',
            'PURCHASING',
            $user->hasRole('super_admin'),
        );
    }

    private function hasAccess(User $user, string $permission): bool
    {
        if (! $user->is_active || ! $user->hasPermission($permission)) {
            return false;
        }

        return $user->hasRole('super_admin')
            || $user->hasDepartmentAccess('PURCHASING')
            || ($permission === 'vendor_quotations.view'
                && $this->departmentAuthorization->activeDepartment($user) === null
                && $user->position_id === null
                && $this->canAssignDepartment($user));
    }
}

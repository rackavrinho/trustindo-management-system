<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Quotation;
use App\Models\TradingCalculation;
use App\Models\TruckingCalculation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class QuotationAuthorization
{
    public function canViewAny(User $user): bool
    {
        return $this->hasPermissionAndRole($user, 'quotations.view');
    }

    public function canCreate(User $user): bool
    {
        return $this->ownershipSchemaReady() && $this->hasPermissionAndRole($user, 'quotations.create');
    }

    public function canRelease(User $user, Quotation $quotation): bool
    {
        return $this->canView($user, $quotation)
            && ($user->hasRole('super_admin') || $user->hasRole('admin') || (! $user->hasRole('user') && $quotation->created_by === $user->getKey()))
            && $this->hasPermissionAndRole($user, 'quotations.release');
    }

    public function canView(User $user, Quotation $quotation): bool
    {
        return $this->canViewAny($user)
            && ($user->hasRole('super_admin')
                || $quotation->created_by === $user->getKey()
                || $this->isDepartmentSharedRead($user, $quotation));
    }

    /** @return Builder<Quotation> */
    public function visibleQuery(User $user): Builder
    {
        $query = Quotation::query();
        if (! $this->ownershipSchemaReady() || ! $this->canViewAny($user)) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasRole('super_admin')) {
            return $query;
        }

        return $query->where(function (Builder $visible) use ($user): void {
            $visible->where('created_by', $user->getKey());
            if (config('business_data_lifecycle.quotation_department_ownership_enabled')) {
                $departmentIds = $user->departmentAccessIds();
                if ($departmentIds !== []) {
                    $visible->orWhereIn('department_id', $departmentIds);
                }
            } elseif ($user->hasDepartmentAccess('SALES')) {
                $visible->orWhereHas('creator', function (Builder $creator): void {
                    $creator->where('is_active', true)
                        ->whereNull('deleted_at')
                        ->whereHas('position', fn (Builder $position) => $position->where('is_active', true)
                            ->whereHas('department', fn (Builder $department) => $department->where('code', 'SALES')->where('is_active', true)));
                });
            }
        });
    }

    public function canViewSensitiveDetails(User $user, Quotation $quotation): bool
    {
        return $user->hasRole('super_admin')
            || $user->hasRole('admin')
            || $quotation->created_by === $user->getKey();
    }

    public function canAssignHistoricalDepartment(User $user, Quotation $quotation): bool
    {
        return config('business_data_lifecycle.quotation_department_ownership_enabled')
            && $this->ownershipSchemaReady()
            && $user->is_active
            && $user->hasPermission('quotations.assign_historical_department')
            && $this->canManageLifecycle($user, $quotation)
            && $quotation->department_id === null
            && $quotation->status === 'draft'
            && $quotation->released_at === null
            && $quotation->customer_purchase_order_id === null
            && ! $quotation->customerPurchaseOrders()->exists()
            && ! $quotation->operationalSchedules()->withTrashed()->exists()
            && $this->hasValidHistoricalSourceDepartment($quotation);
    }

    public function canReferenceInCustomerPurchaseOrder(User $user, Quotation $quotation): bool
    {
        return $this->canView($user, $quotation)
            && ($user->hasRole('super_admin') || $user->hasRole('admin') || $quotation->created_by === $user->getKey());
    }

    public function canManageLifecycle(User $user, Quotation $quotation): bool
    {
        return $this->canView($user, $quotation)
            && ($user->hasRole('super_admin') || $user->hasRole('admin') || $quotation->created_by === $user->getKey());
    }

    private function isDepartmentSharedRead(User $user, Quotation $quotation): bool
    {
        if ($user->hasRole('super_admin') || $quotation->created_by === $user->getKey() || ! $user->hasDepartmentAccess('SALES')) {
            return false;
        }

        if (config('business_data_lifecycle.quotation_department_ownership_enabled')) {
            return $quotation->department_id !== null && $user->hasDepartmentAccess((int) $quotation->department_id);
        }

        return $quotation->creator()
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->whereHas('position', fn (Builder $position) => $position->where('is_active', true)
                ->whereHas('department', fn (Builder $department) => $department->where('code', 'SALES')->where('is_active', true)))
            ->exists();
    }

    private function hasPermissionAndRole(User $user, string $permission): bool
    {
        if (! $user->is_active || ! $this->ownershipSchemaReady() || ! $user->hasPermission($permission)) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        return $user->hasDepartmentAccess('SALES');
    }

    private function hasValidHistoricalSourceDepartment(Quotation $quotation): bool
    {
        $sourceDepartmentId = $quotation->trucking_calculation_id !== null
            ? TruckingCalculation::query()->whereKey($quotation->trucking_calculation_id)->value('department_id')
            : TradingCalculation::query()->whereKey($quotation->trading_calculation_id)->value('department_id');

        return $sourceDepartmentId !== null
            && Department::query()
                ->whereKey($sourceDepartmentId)
                ->where('code', 'SALES')
                ->where('is_active', true)
                ->exists();
    }

    private function ownershipSchemaReady(): bool
    {
        return ! config('business_data_lifecycle.quotation_department_ownership_enabled')
            || app(QuotationDepartmentOwnership::class)->schemaReady();
    }
}

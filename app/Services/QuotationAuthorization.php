<?php

namespace App\Services;

use App\Models\Quotation;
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
        return $this->hasPermissionAndRole($user, 'quotations.create');
    }

    public function canRelease(User $user, Quotation $quotation): bool
    {
        return $this->canView($user, $quotation)
            && ($user->hasRole('super_admin') || $user->hasRole('admin') || $quotation->created_by === $user->getKey())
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
        if (! $this->canViewAny($user)) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasRole('super_admin')) {
            return $query;
        }

        return $query->where(function (Builder $visible) use ($user): void {
            $visible->where('created_by', $user->getKey());
            if ($user->hasDepartmentAccess('SALES')) {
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

        return $quotation->creator()
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->whereHas('position', fn (Builder $position) => $position->where('is_active', true)
                ->whereHas('department', fn (Builder $department) => $department->where('code', 'SALES')->where('is_active', true)))
            ->exists();
    }

    private function hasPermissionAndRole(User $user, string $permission): bool
    {
        if (! $user->is_active || ! $user->hasPermission($permission)) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        return $user->hasDepartmentAccess('SALES');
    }
}

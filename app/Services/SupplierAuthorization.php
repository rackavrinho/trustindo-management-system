<?php

namespace App\Services;

use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class SupplierAuthorization
{
    public function __construct(private readonly PurchaseRequestAuthorization $departmentAuthorization) {}

    public function canViewAny(User $user): bool
    {
        return $this->hasAccess($user, 'suppliers.view');
    }

    public function canView(User $user, Supplier $supplier): bool
    {
        return $this->canViewAny($user);
    }

    public function canCreate(User $user): bool
    {
        return $this->hasAccess($user, 'suppliers.create');
    }

    /** @return Builder<Supplier> */
    public function visibleQuery(User $user): Builder
    {
        return Supplier::query()->when(! $this->canViewAny($user), fn (Builder $query) => $query->whereRaw('1 = 0'));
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

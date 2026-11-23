<?php

namespace App\Services;

use App\Models\FleetUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class FleetUnitAuthorization
{
    public function __construct(private readonly PurchaseRequestAuthorization $departmentAuthorization) {}

    public function canViewAny(User $user): bool
    {
        return $this->hasAccess($user, 'fleet_units.view');
    }

    public function canCreate(User $user): bool
    {
        return $this->hasAccess($user, 'fleet_units.create');
    }

    public function canView(User $user, FleetUnit $unit): bool
    {
        return $this->canViewAny($user);
    }

    /** @return Builder<FleetUnit> */
    public function visibleQuery(User $user): Builder
    {
        return FleetUnit::query()
            ->when(! $this->canViewAny($user), fn (Builder $query) => $query->whereRaw('1 = 0'));
    }

    private function hasAccess(User $user, string $permission): bool
    {
        if (! $user->is_active || ! $user->hasPermission($permission)) {
            return false;
        }

        return $user->hasRole('super_admin')
            || $this->departmentAuthorization->activeDepartment($user)?->code === 'OPS';
    }
}

<?php

namespace App\Services;

use App\Models\TruckingCalculation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class TruckingCalculationAuthorization
{
    public function canViewAny(User $user): bool
    {
        return $this->hasAccess($user, 'trucking_calculations.view');
    }

    public function canCreate(User $user): bool
    {
        return $this->hasAccess($user, 'trucking_calculations.create');
    }

    public function canView(User $user, TruckingCalculation $calculation): bool
    {
        if (! $this->canViewAny($user)) {
            return false;
        }

        return $user->hasRole('super_admin') || $calculation->created_by === $user->getKey();
    }

    /** @return Builder<TruckingCalculation> */
    public function visibleQuery(User $user): Builder
    {
        $query = TruckingCalculation::query();
        if (! $this->canViewAny($user)) {
            return $query->whereRaw('1 = 0');
        }

        return $user->hasRole('super_admin')
            ? $query
            : $query->where('created_by', $user->getKey());
    }

    private function hasAccess(User $user, string $permission): bool
    {
        if (! $user->is_active || ! $user->hasPermission($permission)) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        return $user->position()
            ->where('is_active', true)
            ->whereHas('department', fn (Builder $query) => $query->where('is_active', true)->where('code', 'SALES'))
            ->exists();
    }
}

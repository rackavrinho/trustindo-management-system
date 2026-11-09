<?php

namespace App\Services;

use App\Models\TradingCalculation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class TradingCalculationAuthorization
{
    public function canViewAny(User $user): bool
    {
        return $this->hasAccess($user, 'trading_calculations.view');
    }

    public function canCreate(User $user): bool
    {
        return $this->hasAccess($user, 'trading_calculations.create');
    }

    public function canView(User $user, TradingCalculation $calculation): bool
    {
        return $this->canViewAny($user) && ($user->hasRole('super_admin') || $calculation->created_by === $user->getKey());
    }

    /** @return Builder<TradingCalculation> */
    public function visibleQuery(User $user): Builder
    {
        $query = TradingCalculation::query();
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

        if ($user->hasRole('super_admin')) {
            return true;
        }

        return $user->position()
            ->where('is_active', true)
            ->whereHas('department', fn (Builder $query) => $query->where('is_active', true)->where('code', 'SALES'))
            ->exists();
    }
}

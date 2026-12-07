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

        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ($user->hasRole('admin')) {
            $departmentId = $calculation->getAttribute('department_id');

            return ! config('business_data_lifecycle.quotation_department_ownership_enabled')
                ? true
                : ((is_int($departmentId) || is_string($departmentId)) && $user->hasDepartmentAccess($departmentId));
        }

        return $calculation->created_by === $user->getKey();
    }

    /** @return Builder<TruckingCalculation> */
    public function visibleQuery(User $user): Builder
    {
        $query = TruckingCalculation::query();
        if (! $this->canViewAny($user)) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasRole('super_admin')) {
            return $query;
        }

        if ($user->hasRole('admin')) {
            if (! config('business_data_lifecycle.quotation_department_ownership_enabled')) {
                return $query;
            }

            $departmentIds = $user->departmentAccessIds();

            return $departmentIds === [] ? $query->whereRaw('1 = 0') : $query->whereIn('department_id', $departmentIds);
        }

        return $query->where('created_by', $user->getKey());
    }

    private function hasAccess(User $user, string $permission): bool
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

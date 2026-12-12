<?php

namespace App\Services;

use App\Models\CompanyAsset;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class CompanyAssetAuthorization
{
    public function can(User $user, string $action): bool
    {
        if ($user->hasRole('user') && $action !== 'view') {
            return false;
        }

        return $user->is_active && $user->hasPermission('hr_ga.access') && $user->hasPermission('company_assets.'.$action);
    }

    public function canManageVisible(User $user, string $action): bool
    {
        return $this->can($user, 'view') && $this->can($user, $action);
    }

    public function canAccessRecord(User $user, CompanyAsset $asset): bool
    {
        return ! ($user->hasRole('admin') || $user->hasRole('user'))
            || $user->hasDepartmentAccess((int) $asset->department_id);
    }

    public function canCreate(User $user): bool
    {
        return $this->canManageVisible($user, 'create');
    }

    /** @return Builder<CompanyAsset> */
    public function visibleQuery(User $user): Builder
    {
        return CompanyAsset::query()
            ->when(! $this->can($user, 'view'), fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->when($user->hasRole('admin') || $user->hasRole('user'), fn (Builder $query) => $query->whereIn('department_id', $user->departmentAccessIds() ?: [-1]));
    }
}

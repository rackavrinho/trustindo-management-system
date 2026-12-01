<?php

namespace App\Services;

use App\Models\CompanyAsset;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class CompanyAssetAuthorization
{
    public function can(User $user, string $action): bool
    {
        return $user->is_active && $user->hasPermission('hr_ga.access') && $user->hasPermission('company_assets.'.$action);
    }

    public function canManageVisible(User $user, string $action): bool
    {
        return $this->can($user, 'view') && $this->can($user, $action);
    }

    public function canCreate(User $user): bool
    {
        return $this->canManageVisible($user, 'create');
    }

    /** @return Builder<CompanyAsset> */
    public function visibleQuery(User $user): Builder
    {
        return CompanyAsset::query()->when(! $this->can($user, 'view'), fn (Builder $query) => $query->whereRaw('1 = 0'));
    }
}

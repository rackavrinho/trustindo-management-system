<?php

namespace App\Policies;

use App\Models\CompanyAsset;
use App\Models\User;
use App\Services\CompanyAssetAuthorization;

class CompanyAssetPolicy
{
    public function __construct(private readonly CompanyAssetAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->can($user, 'view');
    }

    public function view(User $user, CompanyAsset $asset): bool
    {
        return $this->authorization->can($user, 'view');
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function assignAny(User $user): bool
    {
        return $this->authorization->canManageVisible($user, 'assign');
    }

    public function update(User $user, CompanyAsset $asset): bool
    {
        return $this->authorization->canManageVisible($user, 'update');
    }

    public function assign(User $user, CompanyAsset $asset): bool
    {
        return $this->authorization->canManageVisible($user, 'assign');
    }

    public function deactivate(User $user, CompanyAsset $asset): bool
    {
        return $this->authorization->canManageVisible($user, 'deactivate');
    }

    public function reactivate(User $user, CompanyAsset $asset): bool
    {
        return $this->authorization->canManageVisible($user, 'reactivate');
    }
}

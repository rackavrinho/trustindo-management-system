<?php

namespace App\Services;

use App\Models\BankMovementReference;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class BankMovementReferenceAuthorization
{
    public function __construct(private readonly PurchaseRequestAuthorization $departmentAuthorization) {}

    public function canViewAny(User $user): bool
    {
        return $this->hasPermissionInAccountingScope($user, 'reconciliation.view');
    }

    public function canCreate(User $user): bool
    {
        return $this->hasPermissionInAccountingScope($user, 'reconciliation.create');
    }

    public function canView(User $user, BankMovementReference $movement): bool
    {
        return $this->canViewAny($user) && $movement->created_by === $user->getKey();
    }

    /** @return Builder<BankMovementReference> */
    public function visibleQuery(User $user): Builder
    {
        return BankMovementReference::query()
            ->where('created_by', $user->getKey())
            ->when(! $this->canViewAny($user), fn (Builder $query) => $query->whereRaw('1 = 0'));
    }

    private function hasPermissionInAccountingScope(User $user, string $permission): bool
    {
        if (! $user->is_active || ! $user->hasPermission($permission)) {
            return false;
        }

        return $user->hasRole('super_admin')
            || $this->departmentAuthorization->activeDepartment($user)?->code === 'ACC';
    }
}

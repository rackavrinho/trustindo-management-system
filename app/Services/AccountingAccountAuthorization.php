<?php

namespace App\Services;

use App\Models\CompanyBankAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class AccountingAccountAuthorization
{
    public function __construct(private readonly PurchaseRequestAuthorization $departmentAuthorization) {}

    public function canViewAny(User $user): bool
    {
        return $this->hasAccess($user, 'accounting_accounts.view');
    }

    public function canCreate(User $user): bool
    {
        return $this->hasAccess($user, 'accounting_accounts.create');
    }

    public function canView(User $user, CompanyBankAccount $account): bool
    {
        return $this->canViewAny($user);
    }

    /** @return Builder<CompanyBankAccount> */
    public function visibleQuery(User $user): Builder
    {
        return CompanyBankAccount::query()
            ->when(! $this->canViewAny($user), fn (Builder $query) => $query->whereRaw('1 = 0'));
    }

    private function hasAccess(User $user, string $permission): bool
    {
        if (! $user->is_active || ! $user->hasPermission($permission)) {
            return false;
        }

        return $user->hasRole('super_admin')
            || $this->departmentAuthorization->activeDepartment($user)?->code === 'ACC';
    }
}

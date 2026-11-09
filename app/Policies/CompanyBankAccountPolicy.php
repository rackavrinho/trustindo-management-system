<?php

namespace App\Policies;

use App\Models\CompanyBankAccount;
use App\Models\User;
use App\Services\AccountingAccountAuthorization;

class CompanyBankAccountPolicy
{
    public function __construct(private readonly AccountingAccountAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }

    public function view(User $user, CompanyBankAccount $account): bool
    {
        return $this->authorization->canView($user, $account);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function update(User $user, CompanyBankAccount $account): bool
    {
        return false;
    }

    public function delete(User $user, CompanyBankAccount $account): bool
    {
        return false;
    }
}

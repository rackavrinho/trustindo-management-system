<?php

namespace App\Policies;

use App\Models\BankMovementReference;
use App\Models\User;
use App\Services\BankMovementReferenceAuthorization;

class BankMovementReferencePolicy
{
    public function __construct(private readonly BankMovementReferenceAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }

    public function view(User $user, BankMovementReference $movement): bool
    {
        return $this->authorization->canView($user, $movement);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function update(User $user, BankMovementReference $movement): bool
    {
        return false;
    }

    public function delete(User $user, BankMovementReference $movement): bool
    {
        return false;
    }
}

<?php

namespace App\Policies;

use App\Models\OperationalReconciliation;
use App\Models\User;
use App\Services\OperationalReconciliationAuthorization;

class OperationalReconciliationPolicy
{
    public function __construct(private readonly OperationalReconciliationAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }

    public function view(User $user, OperationalReconciliation $reconciliation): bool
    {
        return $this->authorization->canView($user, $reconciliation);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }
}

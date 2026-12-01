<?php

namespace App\Policies;

use App\Models\User;
use App\Services\OperationalMonitoringAuthorization;

class OperationalMonitoringPolicy
{
    public function __construct(private readonly OperationalMonitoringAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }
}

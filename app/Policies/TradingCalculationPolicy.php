<?php

namespace App\Policies;

use App\Models\TradingCalculation;
use App\Models\User;
use App\Services\TradingCalculationAuthorization;

class TradingCalculationPolicy
{
    public function __construct(private readonly TradingCalculationAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }

    public function view(User $user, TradingCalculation $calculation): bool
    {
        return $this->authorization->canView($user, $calculation);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function update(User $user, TradingCalculation $calculation): bool
    {
        return false;
    }

    public function delete(User $user, TradingCalculation $calculation): bool
    {
        return false;
    }
}

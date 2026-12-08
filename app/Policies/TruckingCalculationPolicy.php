<?php

namespace App\Policies;

use App\Models\TruckingCalculation;
use App\Models\User;
use App\Services\BusinessDraftDataLifecycle;
use App\Services\TruckingCalculationAuthorization;

class TruckingCalculationPolicy
{
    public function __construct(
        private readonly TruckingCalculationAuthorization $authorization,
        private readonly BusinessDraftDataLifecycle $lifecycle,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }

    public function view(User $user, TruckingCalculation $calculation): bool
    {
        return $this->authorization->canView($user, $calculation);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function update(User $user, TruckingCalculation $calculation): bool
    {
        return false;
    }

    public function restore(User $user, TruckingCalculation $calculation): bool
    {
        return $this->lifecycle->canRestore($user, $calculation);
    }

    public function delete(User $user, TruckingCalculation $calculation): bool
    {
        return $this->lifecycle->canDelete($user, $calculation);
    }
}

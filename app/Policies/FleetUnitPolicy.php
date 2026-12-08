<?php

namespace App\Policies;

use App\Models\FleetUnit;
use App\Models\User;
use App\Services\BusinessDraftDataLifecycle;
use App\Services\FleetUnitAuthorization;

class FleetUnitPolicy
{
    public function __construct(
        private readonly FleetUnitAuthorization $authorization,
        private readonly BusinessDraftDataLifecycle $lifecycle,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }

    public function view(User $user, FleetUnit $unit): bool
    {
        return $this->authorization->canView($user, $unit);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function update(User $user, FleetUnit $unit): bool
    {
        return false;
    }

    public function restore(User $user, FleetUnit $unit): bool
    {
        return $this->lifecycle->canRestore($user, $unit);
    }

    public function delete(User $user, FleetUnit $unit): bool
    {
        return $this->lifecycle->canDelete($user, $unit);
    }
}

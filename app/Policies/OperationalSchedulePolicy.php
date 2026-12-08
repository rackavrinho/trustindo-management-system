<?php

namespace App\Policies;

use App\Models\OperationalSchedule;
use App\Models\User;
use App\Services\BusinessDraftDataLifecycle;
use App\Services\OperationalScheduleAuthorization;

class OperationalSchedulePolicy
{
    public function __construct(
        private readonly OperationalScheduleAuthorization $authorization,
        private readonly BusinessDraftDataLifecycle $lifecycle,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }

    public function view(User $user, OperationalSchedule $schedule): bool
    {
        return $this->authorization->canView($user, $schedule);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function update(User $user, OperationalSchedule $schedule): bool
    {
        return false;
    }

    public function delete(User $user, OperationalSchedule $schedule): bool
    {
        return $this->lifecycle->canDelete($user, $schedule);
    }

    public function restore(User $user, OperationalSchedule $schedule): bool
    {
        return $this->lifecycle->canRestore($user, $schedule);
    }
}

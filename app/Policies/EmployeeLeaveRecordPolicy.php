<?php

namespace App\Policies;

use App\Models\EmployeeLeaveRecord;
use App\Models\User;
use App\Services\LeaveAuthorization;

class EmployeeLeaveRecordPolicy
{
    public function __construct(private readonly LeaveAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->can($user, 'view');
    }

    public function view(User $user, EmployeeLeaveRecord $record): bool
    {
        return $this->authorization->can($user, 'view') && $this->authorization->canAccessRecord($user, $record);
    }

    public function create(User $user): bool
    {
        return $this->authorization->can($user, 'create');
    }

    public function update(User $user, EmployeeLeaveRecord $record): bool
    {
        return $this->authorization->can($user, 'update') && $this->authorization->canAccessRecord($user, $record);
    }
}

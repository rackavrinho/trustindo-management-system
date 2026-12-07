<?php

namespace App\Policies;

use App\Models\EmployeeAttendanceRecord;
use App\Models\User;
use App\Services\AttendanceAuthorization;

class EmployeeAttendanceRecordPolicy
{
    public function __construct(private readonly AttendanceAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->can($user, 'view');
    }

    public function view(User $user, EmployeeAttendanceRecord $record): bool
    {
        return $this->authorization->can($user, 'view') && $this->authorization->canAccessRecord($user, $record);
    }

    public function create(User $user): bool
    {
        return $this->authorization->can($user, 'create');
    }

    public function update(User $user, EmployeeAttendanceRecord $record): bool
    {
        return $this->authorization->can($user, 'update') && $this->authorization->canAccessRecord($user, $record);
    }
}

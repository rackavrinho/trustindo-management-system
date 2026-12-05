<?php

namespace App\Policies;

use App\Models\ProblemRecord;
use App\Models\User;
use App\Services\ProblemRecordAuthorization;

class ProblemRecordPolicy
{
    public function __construct(private readonly ProblemRecordAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->can($user, 'view');
    }

    public function view(User $user, ProblemRecord $record): bool
    {
        return $this->authorization->canViewRecord($user, $record);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function update(User $user, ProblemRecord $record): bool
    {
        return $this->authorization->can($user, 'view') && $this->authorization->can($user, 'update')
            && $this->authorization->canAccessDepartment($user, $record->department_id);
    }

    public function changeStatus(User $user, ProblemRecord $record): bool
    {
        return $this->authorization->can($user, 'view') && $this->authorization->can($user, 'change_status')
            && $this->authorization->canAccessDepartment($user, $record->department_id);
    }
}

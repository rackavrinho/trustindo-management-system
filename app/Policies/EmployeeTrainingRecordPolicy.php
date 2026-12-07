<?php

namespace App\Policies;

use App\Models\EmployeeTrainingRecord;
use App\Models\User;
use App\Services\EmployeeTrainingAuthorization;

class EmployeeTrainingRecordPolicy
{
    public function __construct(private readonly EmployeeTrainingAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->can($user, 'view');
    }

    public function view(User $user, EmployeeTrainingRecord $record): bool
    {
        return $this->authorization->can($user, 'view') && $this->authorization->canAccessRecord($user, $record);
    }

    public function create(User $user): bool
    {
        return $this->authorization->can($user, 'create');
    }

    public function update(User $user, EmployeeTrainingRecord $record): bool
    {
        return $this->authorization->can($user, 'update') && $this->authorization->canAccessRecord($user, $record);
    }
}

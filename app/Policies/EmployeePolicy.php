<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;
use App\Services\EmployeeAuthorization;

class EmployeePolicy
{
    public function __construct(private readonly EmployeeAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->can($user, 'view');
    }

    public function view(User $user, Employee $employee): bool
    {
        return $this->authorization->canView($user, $employee);
    }

    public function create(User $user): bool
    {
        return $this->authorization->can($user, 'create');
    }

    public function update(User $user, Employee $employee): bool
    {
        return $this->authorization->canManage($user, $employee, 'update');
    }

    public function deactivate(User $user, Employee $employee): bool
    {
        return $this->authorization->canManage($user, $employee, 'deactivate');
    }

    public function reactivate(User $user, Employee $employee): bool
    {
        return $this->authorization->canManage($user, $employee, 'reactivate');
    }
}

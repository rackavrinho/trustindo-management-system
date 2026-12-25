<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Employee reads for business users are limited to the department established by their access assignment. */
class EmployeeAuthorization
{
    public function can(User $user, string $action): bool
    {
        if ($user->hasRole('user') && $action !== 'view') {
            return false;
        }

        return $user->is_active
            && $user->hasPermission('hr_ga.access')
            && $user->hasPermission('employees.'.$action);
    }

    public function canView(User $user, Employee $employee): bool
    {
        return $this->can($user, 'view') && $this->inScope($user, $employee);
    }

    public function canManage(User $user, Employee $employee, string $action): bool
    {
        return $this->can($user, $action) && $this->inScope($user, $employee);
    }

    /** @return Builder<Employee> */
    public function visibleQuery(User $user): Builder
    {
        return Employee::query()
            ->when(! $this->can($user, 'view'), fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->when($user->hasRole('admin') || $user->hasRole('user'), fn (Builder $query) => $query->whereIn('department_id', $user->departmentAccessIds() ?: [-1]));
    }

    private function inScope(User $user, Employee $employee): bool
    {
        return ! ($user->hasRole('admin') || $user->hasRole('user'))
            || $user->hasDepartmentAccess((int) $employee->department_id);
    }
}

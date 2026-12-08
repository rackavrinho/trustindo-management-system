<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeTrainingRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class EmployeeTrainingAuthorization
{
    public function can(User $user, string $action): bool
    {
        return $user->is_active && $user->hasPermission('hr_ga.access') && $user->hasPermission('employee_trainings.'.$action);
    }

    public function canAccessRecord(User $user, EmployeeTrainingRecord $record): bool
    {
        return ! $user->hasRole('admin') || $user->hasDepartmentAccess((int) $record->employee()->value('department_id'));
    }

    /** @return Builder<EmployeeTrainingRecord> */
    public function visibleQuery(User $user): Builder
    {
        return EmployeeTrainingRecord::query()
            ->when(! $this->can($user, 'view'), fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->when($user->hasRole('admin'), fn (Builder $query) => $query->whereHas('employee', fn (Builder $employee) => $employee->whereIn('department_id', $user->departmentAccessIds() ?: [-1])));
    }

    /** @return Builder<Employee> */
    public function availableEmployees(User $user): Builder
    {
        return Employee::query()->where('employment_status', 'active')
            ->when($user->hasRole('admin'), fn (Builder $query) => $query->whereIn('department_id', $user->departmentAccessIds() ?: [-1]));
    }
}

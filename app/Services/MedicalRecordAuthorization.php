<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\MedicalAdministrationRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class MedicalRecordAuthorization
{
    public function can(User $user, string $action): bool
    {
        if (! $user->is_active || $user->hasRole('user')
            || ! $user->hasPermission('hr_ga.access')
            || ! $user->hasPermission('medical_records.'.$action)) {
            return false;
        }

        return ! $user->hasRole('admin') || $user->departmentAccessIds() !== [];
    }

    /** @return Builder<MedicalAdministrationRecord> */
    public function visibleQuery(User $user): Builder
    {
        return MedicalAdministrationRecord::query()
            ->when(! $this->can($user, 'view'), fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->when($user->hasRole('admin'), fn (Builder $query) => $query->whereHas('employee', fn (Builder $employees) => $employees->whereIn('department_id', $user->departmentAccessIds() ?: [-1])));
    }

    /** @return Builder<Employee> */
    public function availableEmployees(User $user): Builder
    {
        return $this->visibleEmployeeQuery($user, 'create')->where('employment_status', 'active');
    }

    /** @return Builder<Employee> */
    public function visibleEmployeeQuery(User $user, string $action = 'view'): Builder
    {
        return Employee::query()
            ->when(! $this->can($user, $action), fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->when($user->hasRole('admin'), fn (Builder $query) => $query->whereIn('department_id', $user->departmentAccessIds() ?: [-1]));
    }

    public function canAccessEmployee(User $user, Employee $employee, string $action): bool
    {
        return $this->can($user, $action)
            && (! $user->hasRole('admin') || $user->hasDepartmentAccess((int) $employee->department_id));
    }

    public function canViewRecord(User $user, MedicalAdministrationRecord $record): bool
    {
        return $this->canAccessEmployee($user, $record->employee, 'view');
    }

    public function canUpdateRecord(User $user, MedicalAdministrationRecord $record): bool
    {
        return $this->canAccessEmployee($user, $record->employee, 'update');
    }
}

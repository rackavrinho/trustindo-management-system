<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeAttendanceRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class AttendanceAuthorization
{
    public function can(User $user, string $action): bool
    {
        return $user->is_active && $user->hasPermission('hr_ga.access') && $user->hasPermission('attendance.'.$action);
    }

    /** @return Builder<EmployeeAttendanceRecord> */
    public function visibleQuery(User $user): Builder
    {
        return EmployeeAttendanceRecord::query()->when(! $this->can($user, 'view'), fn (Builder $query) => $query->whereRaw('1 = 0'));
    }

    /** @return Builder<Employee> */
    public function availableEmployees(): Builder
    {
        return Employee::query()->where('employment_status', 'active');
    }
}

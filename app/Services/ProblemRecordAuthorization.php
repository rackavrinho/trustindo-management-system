<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Employee;
use App\Models\ProblemRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ProblemRecordAuthorization
{
    public function can(User $user, string $action): bool
    {
        return $user->is_active
            && $user->hasPermission('qms.access')
            && $user->hasPermission('problem_records.'.$action);
    }

    public function canViewAcrossDepartments(User $user): bool
    {
        return $this->can($user, 'view') && $this->can($user, 'cross_department');
    }

    public function canCreate(User $user): bool
    {
        return $this->can($user, 'view') && $this->can($user, 'create')
            && ($this->departmentId($user) !== null || $this->canViewAcrossDepartments($user));
    }

    public function canAccessDepartment(User $user, int $departmentId): bool
    {
        return $this->can($user, 'view')
            && ($this->canViewAcrossDepartments($user) || $this->departmentId($user) === $departmentId);
    }

    public function canViewRecord(User $user, ProblemRecord $record): bool
    {
        return $this->can($user, 'view') && $this->canAccessDepartment($user, $record->department_id);
    }

    /** @return Builder<ProblemRecord> */
    public function visibleQuery(User $user): Builder
    {
        $query = ProblemRecord::query();
        if (! $this->can($user, 'view')) {
            return $query->whereRaw('1 = 0');
        }
        if (! $this->canViewAcrossDepartments($user)) {
            $department = $this->departmentId($user);

            return $department === null ? $query->whereRaw('1 = 0') : $query->where('department_id', $department);
        }

        return $query;
    }

    /** @return Builder<Department> */
    public function departments(User $user, ?int $selectedId = null): Builder
    {
        $query = Department::query()->where('is_active', true);
        if (! $this->canViewAcrossDepartments($user)) {
            $query->whereKey($this->departmentId($user) ?? 0);
        }
        if ($selectedId !== null) {
            $query->orWhereKey($selectedId);
        }

        return $query->orderBy('name');
    }

    /** @return Builder<Employee> */
    public function employees(User $user, ?int $departmentId = null, ?int $selectedId = null): Builder
    {
        $query = Employee::query()->where(function (Builder $employees) use ($user, $departmentId, $selectedId): void {
            $employees->where(function (Builder $active) use ($user, $departmentId): void {
                $active->where('employment_status', 'active');
                if ($departmentId !== null) {
                    $active->where('department_id', $departmentId);
                } elseif (! $this->canViewAcrossDepartments($user)) {
                    $active->where('department_id', $this->departmentId($user) ?? 0);
                }
            });
            if ($selectedId !== null) {
                $employees->orWhereKey($selectedId);
            }
        });

        return $query->with('department:id,name')->orderBy('name');
    }

    public function departmentId(User $user): ?int
    {
        $id = $user->position?->department_id;

        return $id === null ? null : (int) $id;
    }
}

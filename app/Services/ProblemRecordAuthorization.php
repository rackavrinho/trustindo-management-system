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
            && ($user->departmentAccessIds() !== [] || $this->canViewAcrossDepartments($user));
    }

    public function canAccessDepartment(User $user, int $departmentId): bool
    {
        return $this->can($user, 'view')
            && ($this->canViewAcrossDepartments($user) || $user->hasDepartmentAccess($departmentId));
    }

    public function canViewRecord(User $user, ProblemRecord $record): bool
    {
        return $this->can($user, 'view')
            && ($user->hasRole('super_admin') || $this->canAccessDepartment($user, $record->department_id));
    }

    /** @return Builder<ProblemRecord> */
    public function visibleQuery(User $user): Builder
    {
        $query = ProblemRecord::query();
        if (! $this->can($user, 'view')) {
            return $query->whereRaw('1 = 0');
        }
        if (! $user->hasRole('super_admin') && ! $this->canViewAcrossDepartments($user)) {
            return $query->whereIn('department_id', $user->departmentAccessIds() ?: [-1]);
        }

        return $query;
    }

    /** @return Builder<Department> */
    public function departments(User $user, ?int $selectedId = null): Builder
    {
        $query = Department::query()->where('is_active', true);
        if (! $user->hasRole('super_admin') && ! $this->canViewAcrossDepartments($user)) {
            $query->whereIn('departments.id', $user->departmentAccessIds() ?: [-1]);
        }
        if ($selectedId !== null) {
            $query->whereKey($selectedId);
        }

        return $query->orderBy('name');
    }

    /** @return Builder<Employee> */
    public function employees(User $user, ?int $departmentId = null, ?int $selectedId = null): Builder
    {
        $query = Employee::query()->where(function (Builder $employees) use ($user, $departmentId, $selectedId): void {
            $employees->where(function (Builder $active) use ($user, $departmentId): void {
                $active->where('employment_status', 'active');
                if ($departmentId !== null && ($user->hasRole('super_admin') || $this->canViewAcrossDepartments($user) || $user->hasDepartmentAccess($departmentId))) {
                    $active->where('department_id', $departmentId);
                } elseif ($departmentId !== null) {
                    $active->whereRaw('1 = 0');
                } elseif (! $user->hasRole('super_admin') && ! $this->canViewAcrossDepartments($user)) {
                    $active->whereIn('department_id', $user->departmentAccessIds() ?: [-1]);
                }
            });
            if ($selectedId !== null) {
                $employees->orWhere(function (Builder $selected) use ($user, $departmentId, $selectedId): void {
                    $selected->whereKey($selectedId);
                    if ($departmentId !== null) {
                        $selected->where(function (Builder $eligible) use ($departmentId): void {
                            $eligible->where('department_id', $departmentId)
                                ->orWhereExists(function ($records) use ($departmentId): void {
                                    $records->selectRaw('1')
                                        ->from('problem_records')
                                        ->whereColumn('problem_records.responsible_employee_id', 'employees.id')
                                        ->where('problem_records.department_id', $departmentId);
                                });
                        });
                        if (! $user->hasRole('super_admin') && ! $this->canViewAcrossDepartments($user) && ! $user->hasDepartmentAccess($departmentId)) {
                            $selected->whereRaw('1 = 0');
                        }
                    } elseif (! $user->hasRole('super_admin') && ! $this->canViewAcrossDepartments($user)) {
                        $selected->whereIn('department_id', $user->departmentAccessIds() ?: [-1]);
                    }
                });
            }
        });

        return $query->with('department:id,name')->orderBy('name');
    }

    public function departmentId(User $user): ?int
    {
        $departmentIds = $user->departmentAccessIds();

        return count($departmentIds) === 1 ? $departmentIds[0] : null;
    }
}

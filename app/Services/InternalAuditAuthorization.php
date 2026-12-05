<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Employee;
use App\Models\InternalAudit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class InternalAuditAuthorization
{
    public function can(User $user, string $action): bool
    {
        return $user->is_active
            && $user->hasPermission('qms.access')
            && $user->hasPermission('internal_audits.'.$action);
    }

    public function canViewAcrossDepartments(User $user): bool
    {
        return $this->can($user, 'view') && $this->can($user, 'cross_department');
    }

    public function canCreate(User $user): bool
    {
        return $this->can($user, 'view')
            && $this->can($user, 'create')
            && ($this->departmentId($user) !== null || $this->canViewAcrossDepartments($user));
    }

    public function canAccessDepartment(User $user, int $departmentId): bool
    {
        return $this->can($user, 'view')
            && ($this->canViewAcrossDepartments($user) || $this->departmentId($user) === $departmentId);
    }

    public function canViewAudit(User $user, InternalAudit $audit): bool
    {
        return $this->can($user, 'view') && $this->canAccessDepartment($user, $audit->department_id);
    }

    /** @return Builder<InternalAudit> */
    public function visibleQuery(User $user): Builder
    {
        $query = InternalAudit::query();

        if (! $this->can($user, 'view')) {
            return $query->whereRaw('1 = 0');
        }

        if (! $this->canViewAcrossDepartments($user)) {
            $departmentId = $this->departmentId($user);

            return $departmentId === null
                ? $query->whereRaw('1 = 0')
                : $query->where('department_id', $departmentId);
        }

        return $query;
    }

    /** @return Builder<Department> */
    public function availableDepartments(User $user, ?int $selectedId = null): Builder
    {
        $query = Department::query()->where('is_active', true);
        if (! $this->canViewAcrossDepartments($user)) {
            $departmentId = $this->departmentId($user);
            $query->whereKey($departmentId ?? 0);
        }

        if ($selectedId !== null) {
            $query->orWhere(function (Builder $selected) use ($selectedId): void {
                $selected->whereKey($selectedId);
            });
        }

        return $query->orderBy('name');
    }

    /** @return Builder<Employee> */
    public function availableAuditors(User $user, ?int $selectedId = null): Builder
    {
        $query = Employee::query()->where(function (Builder $employees) use ($user, $selectedId): void {
            $employees->where(function (Builder $active) use ($user): void {
                $active->where('employment_status', 'active');
                if (! $this->canViewAcrossDepartments($user)) {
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

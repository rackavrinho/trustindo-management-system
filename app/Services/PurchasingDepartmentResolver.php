<?php

namespace App\Services;

use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class PurchasingDepartmentResolver
{
    public function __construct(private readonly PurchaseRequestAuthorization $departmentAuthorization) {}

    public function canAssignDepartment(User $user, string $createPermission, string $assignPermission): bool
    {
        return $user->is_active
            && $user->position_id === null
            && $user->hasPermission($createPermission)
            && $user->hasPermission($assignPermission)
            && Department::query()->where('code', 'PURCHASING')->where('is_active', true)->exists();
    }

    public function canCreateInPurchasing(User $user, string $createPermission, string $assignPermission): bool
    {
        if (! $user->is_active || ! $user->hasPermission($createPermission)) {
            return false;
        }

        $department = $this->departmentAuthorization->activeDepartment($user);
        if ($department !== null) {
            return $department->code === 'PURCHASING';
        }

        // An inactive or invalid existing position is not treated as an unassigned account.
        return $this->canAssignDepartment($user, $createPermission, $assignPermission);
    }

    public function requiresExplicitDepartment(User $user, string $createPermission, string $assignPermission): bool
    {
        return $this->departmentAuthorization->activeDepartment($user) === null
            && $this->canAssignDepartment($user, $createPermission, $assignPermission);
    }

    /** @return Collection<int, Department> */
    public function selectableDepartments(User $user, string $createPermission, string $assignPermission): Collection
    {
        if (! $this->canAssignDepartment($user, $createPermission, $assignPermission)) {
            return collect();
        }

        return Department::query()
            ->where('code', 'PURCHASING')
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
    }

    public function resolve(User $user, ?int $departmentId, string $createPermission, string $assignPermission): Department
    {
        $assignedDepartment = $this->departmentAuthorization->activeDepartment($user);
        if ($assignedDepartment !== null) {
            abort_unless($assignedDepartment->code === 'PURCHASING', 403);
            if ($departmentId !== null && $departmentId !== $assignedDepartment->getKey()) {
                throw ValidationException::withMessages(['department_id' => 'Department dokumen harus mengikuti Department aktif akun Anda.']);
            }

            return $assignedDepartment;
        }

        abort_if($user->position_id !== null, 403, 'Akun dengan Position atau Department nonaktif tidak dapat menetapkan Department dokumen.');
        abort_unless($this->canAssignDepartment($user, $createPermission, $assignPermission), 403);

        if ($departmentId === null) {
            throw ValidationException::withMessages(['department_id' => 'Pilih Department Purchasing aktif.']);
        }

        $department = Department::query()
            ->whereKey($departmentId)
            ->where('code', 'PURCHASING')
            ->where('is_active', true)
            ->first();

        if ($department === null) {
            throw ValidationException::withMessages(['department_id' => 'Department harus aktif dan berada dalam scope Purchasing.']);
        }

        return $department;
    }
}

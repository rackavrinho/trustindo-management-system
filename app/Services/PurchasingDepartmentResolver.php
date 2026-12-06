<?php

namespace App\Services;

use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class PurchasingDepartmentResolver
{
    public function __construct(private readonly PurchaseRequestAuthorization $departmentAuthorization) {}

    public function canAssignDepartment(User $user, string $createPermission, string $assignPermission, string $departmentCode = 'PURCHASING'): bool
    {
        return $user->is_active
            && $user->position_id === null
            && $user->hasPermission($createPermission)
            && $user->hasPermission($assignPermission)
            && Department::query()->where('code', $departmentCode)->where('is_active', true)->exists();
    }

    public function canCreateInPurchasing(User $user, string $createPermission, string $assignPermission, string $departmentCode = 'PURCHASING'): bool
    {
        if (! $user->is_active || ! $user->hasPermission($createPermission)) {
            return false;
        }

        $department = $this->departmentAuthorization->activeDepartment($user);
        if ($department !== null) {
            return $department->code === $departmentCode;
        }

        // An inactive or invalid existing position is not treated as an unassigned account.
        return $this->canAssignDepartment($user, $createPermission, $assignPermission, $departmentCode);
    }

    public function requiresExplicitDepartment(User $user, string $createPermission, string $assignPermission, string $departmentCode = 'PURCHASING'): bool
    {
        return $this->departmentAuthorization->activeDepartment($user) === null
            && $this->canAssignDepartment($user, $createPermission, $assignPermission, $departmentCode);
    }

    /** @return Collection<int, Department> */
    public function selectableDepartments(User $user, string $createPermission, string $assignPermission, string $departmentCode = 'PURCHASING'): Collection
    {
        if (! $this->canAssignDepartment($user, $createPermission, $assignPermission, $departmentCode)) {
            return collect();
        }

        return Department::query()
            ->where('code', $departmentCode)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
    }

    public function resolve(
        User $user,
        ?int $departmentId,
        string $createPermission,
        string $assignPermission,
        string $departmentCode = 'PURCHASING',
        bool $allowAssignedDepartmentOutsideScope = false,
    ): Department {
        $assignedDepartment = $this->departmentAuthorization->activeDepartment($user);
        if ($assignedDepartment !== null) {
            abort_unless($allowAssignedDepartmentOutsideScope || $assignedDepartment->code === $departmentCode, 403);
            if ($departmentId !== null && $departmentId !== $assignedDepartment->getKey()) {
                throw ValidationException::withMessages(['department_id' => 'Department dokumen harus mengikuti Department aktif akun Anda.']);
            }

            return $assignedDepartment;
        }

        abort_if($user->position_id !== null, 403, 'Akun dengan Position atau Department nonaktif tidak dapat menetapkan Department dokumen.');
        abort_unless($this->canAssignDepartment($user, $createPermission, $assignPermission, $departmentCode), 403);

        if ($departmentId === null) {
            throw ValidationException::withMessages(['department_id' => 'Pilih Department dokumen yang aktif.']);
        }

        $department = Department::query()
            ->whereKey($departmentId)
            ->where('code', $departmentCode)
            ->where('is_active', true)
            ->first();

        if ($department === null) {
            throw ValidationException::withMessages(['department_id' => 'Department harus aktif dan sesuai dengan scope dokumen.']);
        }

        return $department;
    }
}

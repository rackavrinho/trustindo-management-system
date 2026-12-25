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
        if (! $user->is_active || ! $user->hasPermission($createPermission) || ! $user->hasPermission($assignPermission)) {
            return false;
        }

        if ($user->hasRole('admin')) {
            return $user->hasDepartmentAccess($departmentCode);
        }

        // Preserve the existing explicitly unassigned account flow. A broken
        // or inactive Position is never interpreted as unrestricted scope.
        return $user->position_id === null
            && Department::query()->where('code', $departmentCode)->where('is_active', true)->exists();
    }

    public function canCreateInPurchasing(User $user, string $createPermission, string $assignPermission, string $departmentCode = 'PURCHASING'): bool
    {
        if (! $user->is_active || ! $user->hasPermission($createPermission)) {
            return false;
        }

        if ($user->hasRole('admin')) {
            return $user->hasDepartmentAccess($departmentCode)
                && ($this->departmentAuthorization->activeDepartment($user)?->code === $departmentCode
                    || $user->hasPermission($assignPermission));
        }

        $department = $this->departmentAuthorization->activeDepartment($user);
        if ($department !== null) {
            return $department->code === $departmentCode;
        }

        return $this->canAssignDepartment($user, $createPermission, $assignPermission, $departmentCode);
    }

    public function requiresExplicitDepartment(User $user, string $createPermission, string $assignPermission, string $departmentCode = 'PURCHASING'): bool
    {
        if ($user->hasRole('admin')) {
            return $this->canCreateInPurchasing($user, $createPermission, $assignPermission, $departmentCode)
                && ($this->departmentAuthorization->activeDepartment($user)?->code !== $departmentCode
                    || $user->departmentAccessScopes()->count() !== 1);
        }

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
            ->when($user->hasRole('admin'), fn ($query) => $query->whereIn('id', $user->departmentAccessIds() ?: [-1]))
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
        if ($user->hasRole('admin')) {
            abort_unless($this->canCreateInPurchasing($user, $createPermission, $assignPermission, $departmentCode), 403);
            $mustAssign = $this->requiresExplicitDepartment($user, $createPermission, $assignPermission, $departmentCode);
            if ($mustAssign) {
                abort_unless($user->hasPermission($assignPermission), 403);
                if ($departmentId === null) {
                    throw ValidationException::withMessages(['department_id' => 'Pilih Department dokumen yang aktif.']);
                }
            } elseif ($departmentId !== null) {
                $primary = $this->departmentAuthorization->activeDepartment($user);
                if ($primary !== null && $primary->getKey() !== $departmentId) {
                    throw ValidationException::withMessages(['department_id' => 'Department dokumen harus mengikuti Department aktif akun Anda.']);
                }
            }

            $department = Department::query()
                ->where('code', $departmentCode)
                ->where('is_active', true)
                ->whereIn('id', $user->departmentAccessIds() ?: [-1])
                ->when($departmentId !== null, fn ($query) => $query->whereKey($departmentId))
                ->first();

            if ($department === null) {
                throw ValidationException::withMessages(['department_id' => 'Department harus aktif dan termasuk dalam scope akses akun.']);
            }

            return $department;
        }

        $assignedDepartment = $this->departmentAuthorization->activeDepartment($user);
        if ($assignedDepartment !== null) {
            abort_unless($allowAssignedDepartmentOutsideScope || $assignedDepartment->code === $departmentCode, 403);
            if ($departmentId !== null && $departmentId !== $assignedDepartment->getKey()) {
                throw ValidationException::withMessages(['department_id' => 'Department dokumen harus mengikuti Department aktif akun Anda.']);
            }

            return $assignedDepartment;
        }

        if ($user->position_id !== null) {
            throw ValidationException::withMessages([
                'department_id' => 'Akun Anda memiliki Position yang tidak terhubung ke Department aktif. Minta Super Admin memperbarui penempatan Department sebelum membuat dokumen.',
            ]);
        }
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

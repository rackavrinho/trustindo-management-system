<?php

namespace App\Services;

use App\Models\CompanyAsset;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompanyAssetService
{
    public function __construct(private readonly AuditLogService $audit) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor, ?Request $request = null): CompanyAsset
    {
        return DB::transaction(function () use ($data, $actor, $request): CompanyAsset {
            $department = Department::query()->whereKey($data['department_id'])->lockForUpdate()->firstOrFail();
            if (! $department->is_active) {
                throw ValidationException::withMessages(['department_id' => 'Department baru harus aktif.']);
            }
            if ($actor->hasRole('admin') && ! $actor->hasDepartmentAccess((int) $department->getKey())) {
                throw ValidationException::withMessages(['department_id' => 'Department berada di luar scope akun Anda.']);
            }
            if (! empty($data['custodian_employee_id'])) {
                $employee = Employee::query()->whereKey($data['custodian_employee_id'])->lockForUpdate()->firstOrFail();
                $this->assertAssignableEmployee($employee, (int) $department->getKey());
            }
            $asset = CompanyAsset::query()->create([...$data, 'status' => 'active', 'created_by' => $actor->getKey()]);
            $this->audit->recordCompanyAssetAction($asset, $actor, 'created', [], $asset->getAttributes(), $request);

            return $asset;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(CompanyAsset $asset, array $data, User $actor, ?Request $request = null): CompanyAsset
    {
        return DB::transaction(function () use ($asset, $data, $actor, $request): CompanyAsset {
            $locked = CompanyAsset::query()->whereKey($asset->getKey())->lockForUpdate()->firstOrFail();
            $department = Department::query()->whereKey($data['department_id'])->lockForUpdate()->firstOrFail();
            if ($actor->hasRole('admin') && (! $actor->hasDepartmentAccess((int) $locked->department_id) || ! $actor->hasDepartmentAccess((int) $department->getKey()))) {
                throw ValidationException::withMessages(['department_id' => 'Department berada di luar scope akun Anda.']);
            }
            if (! $department->is_active && (int) $department->getKey() !== (int) $locked->department_id) {
                throw ValidationException::withMessages(['department_id' => 'Department baru harus aktif.']);
            }
            if ($locked->custodian_employee_id !== null) {
                $custodian = Employee::query()->whereKey($locked->custodian_employee_id)->lockForUpdate()->firstOrFail();
                if ((int) $custodian->department_id !== (int) $department->getKey()) {
                    throw ValidationException::withMessages(['department_id' => 'Department barang harus sesuai dengan penanggung jawab.']);
                }
            }
            $before = $locked->only(['asset_number', 'name', 'asset_type', 'department_id', 'custodian_employee_id', 'location', 'status']);
            $locked->fill($data);
            $changed = array_values(array_intersect(array_keys($locked->getDirty()), ['asset_number', 'name', 'asset_type', 'department_id', 'location']));
            if ($changed !== []) {
                $locked->save();
                $after = $locked->only(['asset_number', 'name', 'asset_type', 'department_id', 'custodian_employee_id', 'location', 'status']);
                $this->audit->recordCompanyAssetAction($locked, $actor, 'updated', $before, $after, $request);
            }

            return $locked;
        });
    }

    public function assign(CompanyAsset $asset, ?int $employeeId, User $actor, ?Request $request = null): CompanyAsset
    {
        return DB::transaction(function () use ($asset, $employeeId, $actor, $request): CompanyAsset {
            $locked = CompanyAsset::query()->whereKey($asset->getKey())->lockForUpdate()->firstOrFail();
            if ($actor->hasRole('admin') && ! $actor->hasDepartmentAccess((int) $locked->department_id)) {
                throw ValidationException::withMessages(['asset' => 'Barang berada di luar Department scope akun Anda.']);
            }
            if ($employeeId !== null) {
                if ($employeeId < 1) {
                    throw ValidationException::withMessages(['custodian_employee_id' => 'Penanggung jawab tidak valid.']);
                }
                $employee = Employee::query()->whereKey($employeeId)->lockForUpdate()->firstOrFail();
                $this->assertAssignableEmployee($employee, (int) $locked->department_id);
            }
            $previousEmployeeId = $locked->custodian_employee_id;
            if ((int) $previousEmployeeId === (int) $employeeId || ($previousEmployeeId === null && $employeeId === null)) {
                return $locked;
            }
            if ($previousEmployeeId !== null && $employeeId !== null) {
                throw ValidationException::withMessages([
                    'custodian_employee_id' => 'Barang masih dipinjamkan kepada karyawan lain. Kembalikan barang terlebih dahulu sebelum mengalihkannya.',
                ]);
            }
            $locked->custodian_employee_id = $employeeId;
            $locked->save();
            $this->audit->recordCompanyAssetAction(
                $locked,
                $actor,
                'assigned',
                ['custodian_employee_id' => $previousEmployeeId],
                ['custodian_employee_id' => $employeeId],
                $request,
            );

            return $locked;
        });
    }

    public function setActive(CompanyAsset $asset, bool $active, User $actor, ?Request $request = null): CompanyAsset
    {
        return DB::transaction(function () use ($asset, $active, $actor, $request): CompanyAsset {
            $locked = CompanyAsset::query()->whereKey($asset->getKey())->lockForUpdate()->firstOrFail();
            if ($actor->hasRole('admin') && ! $actor->hasDepartmentAccess((int) $locked->department_id)) {
                throw ValidationException::withMessages(['asset' => 'Barang berada di luar Department scope akun Anda.']);
            }
            $target = $active ? 'active' : 'inactive';
            if ($locked->status === $target) {
                return $locked;
            }
            $previous = $locked->status;
            $locked->status = $target;
            $locked->save();
            $this->audit->recordCompanyAssetAction($locked, $actor, $active ? 'reactivated' : 'deactivated', ['status' => $previous], ['status' => $target], $request);

            return $locked;
        });
    }

    private function assertAssignableEmployee(Employee $employee, int $departmentId): void
    {
        if ($employee->employment_status !== 'active') {
            throw ValidationException::withMessages(['custodian_employee_id' => 'Penanggung jawab baru harus Employee aktif.']);
        }
        if ((int) $employee->department_id !== $departmentId) {
            throw ValidationException::withMessages(['custodian_employee_id' => 'Department Employee harus sesuai dengan Department barang.']);
        }
    }
}

<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeLeaveRecord;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeLeaveService
{
    public function __construct(private readonly AuditLogService $audit) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor, ?Request $request = null): EmployeeLeaveRecord
    {
        return DB::transaction(function () use ($data, $actor, $request): EmployeeLeaveRecord {
            $employee = Employee::query()->whereKey($data['employee_id'])->lockForUpdate()->firstOrFail();
            if ($actor->hasRole('admin') && ! $actor->hasDepartmentAccess((int) $employee->department_id)) {
                throw ValidationException::withMessages(['employee_id' => 'Employee berada di luar Department scope akun Anda.']);
            }
            if ($employee->employment_status !== 'active') {
                throw ValidationException::withMessages(['employee_id' => 'Pencatatan baru hanya tersedia untuk Employee aktif.']);
            }
            $record = EmployeeLeaveRecord::query()->create([...$data, 'created_by' => $actor->getKey()]);
            $this->audit->recordLeaveAction($record, $actor, 'created', ['employee_id', 'leave_type', 'start_date', 'end_date'], $request);

            return $record;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(EmployeeLeaveRecord $record, array $data, User $actor, ?Request $request = null): EmployeeLeaveRecord
    {
        return DB::transaction(function () use ($record, $data, $actor, $request): EmployeeLeaveRecord {
            $locked = EmployeeLeaveRecord::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $employeeId = (int) ($data['employee_id'] ?? $locked->employee_id);
            $employee = Employee::query()->whereKey($employeeId)->firstOrFail();
            if ($actor->hasRole('admin') && ! $actor->hasDepartmentAccess((int) $employee->department_id)) {
                throw ValidationException::withMessages(['employee_id' => 'Employee berada di luar Department scope akun Anda.']);
            }
            $locked->fill($data);
            $changed = array_keys($locked->getDirty());
            if ($changed !== []) {
                $locked->save();
                $this->audit->recordLeaveAction($locked, $actor, 'updated', $changed, $request);
            }

            return $locked;
        });
    }
}

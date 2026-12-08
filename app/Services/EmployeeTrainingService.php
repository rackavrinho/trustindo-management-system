<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeTrainingRecord;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeTrainingService
{
    public function __construct(private readonly AuditLogService $audit) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor, ?Request $request = null): EmployeeTrainingRecord
    {
        return DB::transaction(function () use ($data, $actor, $request): EmployeeTrainingRecord {
            $employee = Employee::query()->whereKey($data['employee_id'])->lockForUpdate()->firstOrFail();
            if ($actor->hasRole('admin') && ! $actor->hasDepartmentAccess((int) $employee->department_id)) {
                throw ValidationException::withMessages(['employee_id' => 'Employee berada di luar Department scope akun Anda.']);
            }
            if ($employee->employment_status !== 'active') {
                throw ValidationException::withMessages(['employee_id' => 'Training baru hanya dapat dicatat untuk Employee aktif.']);
            }
            $record = EmployeeTrainingRecord::query()->create([...$data, 'created_by' => $actor->getKey()]);
            $this->audit->recordTrainingAction($record, $actor, 'created', ['employee_id', 'training_name', 'provider', 'start_date', 'end_date'], $request);

            return $record;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(EmployeeTrainingRecord $record, array $data, User $actor, ?Request $request = null): EmployeeTrainingRecord
    {
        return DB::transaction(function () use ($record, $data, $actor, $request): EmployeeTrainingRecord {
            $locked = EmployeeTrainingRecord::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $employeeId = (int) ($data['employee_id'] ?? $locked->employee_id);
            $employee = Employee::query()->whereKey($employeeId)->firstOrFail();
            if ($actor->hasRole('admin') && ! $actor->hasDepartmentAccess((int) $employee->department_id)) {
                throw ValidationException::withMessages(['employee_id' => 'Employee berada di luar Department scope akun Anda.']);
            }
            $locked->fill($data);
            $changed = array_values(array_intersect(array_keys($locked->getDirty()), ['training_name', 'provider', 'start_date', 'end_date', 'notes']));
            if ($changed !== []) {
                $locked->save();
                $this->audit->recordTrainingAction($locked, $actor, 'updated', $changed, $request);
            }

            return $locked;
        });
    }
}

<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HrgaEmployeeService
{
    public function __construct(private readonly AuditLogService $audit) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor, ?Request $request = null): Employee
    {
        return DB::transaction(function () use ($data, $actor, $request): Employee {
            if ($actor->hasRole('admin') && ! $actor->hasDepartmentAccess((int) $data['department_id'])) {
                throw ValidationException::withMessages(['department_id' => 'Department berada di luar scope akun Anda.']);
            }
            $employee = Employee::query()->create([
                ...$data,
                'employment_status' => 'active',
                'created_by' => $actor->getKey(),
            ]);
            $this->audit->recordEmployeeAction($employee, $actor, 'created', [], $employee->only(['employee_number', 'name', 'department_id', 'position_id', 'employment_status', 'join_date']), $request);

            return $employee;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Employee $employee, array $data, User $actor, ?Request $request = null): Employee
    {
        return DB::transaction(function () use ($employee, $data, $actor, $request): Employee {
            $locked = Employee::query()->whereKey($employee->getKey())->lockForUpdate()->firstOrFail();
            if ($actor->hasRole('admin') && (! $actor->hasDepartmentAccess((int) $locked->department_id) || ! $actor->hasDepartmentAccess((int) $data['department_id']))) {
                throw ValidationException::withMessages(['department_id' => 'Department berada di luar scope akun Anda.']);
            }
            $fields = ['employee_number', 'name', 'department_id', 'position_id', 'join_date'];
            $before = $locked->only([...$fields, 'employment_status']);
            $locked->fill($data)->save();
            $after = $locked->only([...$fields, 'employment_status']);
            if ($before != $after) {
                $this->audit->recordEmployeeAction($locked, $actor, 'updated', $before, $after, $request);
            }

            return $locked;
        });
    }

    public function setActive(Employee $employee, bool $active, User $actor, ?Request $request = null): Employee
    {
        return DB::transaction(function () use ($employee, $active, $actor, $request): Employee {
            $locked = Employee::query()->whereKey($employee->getKey())->lockForUpdate()->firstOrFail();
            if ($actor->hasRole('admin') && ! $actor->hasDepartmentAccess((int) $locked->department_id)) {
                throw ValidationException::withMessages(['employee' => 'Employee berada di luar Department scope akun Anda.']);
            }
            $target = $active ? 'active' : 'inactive';
            if ($locked->employment_status === $target) {
                return $locked;
            }

            $previous = $locked->employment_status;
            $locked->employment_status = $target;
            $locked->save();
            $this->audit->recordEmployeeAction($locked, $actor, $active ? 'reactivated' : 'deactivated', ['employment_status' => $previous], ['employment_status' => $target], $request);

            return $locked;
        });
    }
}

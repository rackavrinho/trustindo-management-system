<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeAttendanceRecord;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeAttendanceService
{
    public function __construct(private readonly AuditLogService $audit) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor, ?Request $request = null): EmployeeAttendanceRecord
    {
        return DB::transaction(function () use ($data, $actor, $request): EmployeeAttendanceRecord {
            $employee = Employee::query()->whereKey($data['employee_id'])->lockForUpdate()->firstOrFail();
            if ($actor->hasRole('admin') && ! $actor->hasDepartmentAccess((int) $employee->department_id)) {
                throw ValidationException::withMessages(['employee_id' => 'Employee berada di luar Department scope akun Anda.']);
            }
            if ($employee->employment_status !== 'active') {
                throw ValidationException::withMessages(['employee_id' => 'Pencatatan baru hanya tersedia untuk Employee aktif.']);
            }
            $duplicateExists = EmployeeAttendanceRecord::query()
                ->where('employee_id', $employee->getKey())
                ->where('attendance_date', $data['attendance_date'])
                ->exists();
            if ($duplicateExists) {
                throw ValidationException::withMessages([
                    'attendance_date' => 'Karyawan sudah memiliki presensi pada tanggal tersebut. Gunakan Edit Presensi untuk koreksi.',
                ]);
            }

            $record = EmployeeAttendanceRecord::query()->create([...$data, 'created_by' => $actor->getKey()]);
            $this->audit->recordAttendanceAction($record, $actor, 'created', ['employee_id', 'attendance_date', 'check_in_at', 'check_out_at'], $request);

            return $record;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(EmployeeAttendanceRecord $record, array $data, User $actor, ?Request $request = null): EmployeeAttendanceRecord
    {
        return DB::transaction(function () use ($record, $data, $actor, $request): EmployeeAttendanceRecord {
            $locked = EmployeeAttendanceRecord::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $employeeId = (int) ($data['employee_id'] ?? $locked->employee_id);
            $employee = Employee::query()->whereKey($employeeId)->lockForUpdate()->firstOrFail();
            if ($actor->hasRole('admin') && ! $actor->hasDepartmentAccess((int) $employee->department_id)) {
                throw ValidationException::withMessages(['employee_id' => 'Employee berada di luar Department scope akun Anda.']);
            }
            $duplicateExists = EmployeeAttendanceRecord::query()
                ->where('employee_id', $employeeId)
                ->where('attendance_date', $data['attendance_date'])
                ->whereKeyNot($locked->getKey())
                ->exists();
            if ($duplicateExists) {
                throw ValidationException::withMessages([
                    'attendance_date' => 'Karyawan sudah memiliki presensi pada tanggal tersebut. Gunakan Edit Presensi untuk koreksi.',
                ]);
            }

            $locked->fill($data);
            $changed = array_keys($locked->getDirty());
            if ($changed !== []) {
                $locked->save();
                $this->audit->recordAttendanceAction($locked, $actor, 'corrected', $changed, $request);
            }

            return $locked;
        });
    }
}

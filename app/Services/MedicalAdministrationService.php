<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\MedicalAdministrationRecord;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MedicalAdministrationService
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly MedicalRecordAuthorization $authorization,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor, ?Request $request = null): MedicalAdministrationRecord
    {
        return DB::transaction(function () use ($data, $actor, $request): MedicalAdministrationRecord {
            $employee = Employee::query()->whereKey($data['employee_id'])->lockForUpdate()->firstOrFail();
            if (! $this->authorization->canAccessEmployee($actor, $employee, 'create')) {
                throw ValidationException::withMessages(['employee_id' => 'Employee berada di luar cakupan Department atau akses Medical Anda.']);
            }
            if ($employee->employment_status !== 'active') {
                throw ValidationException::withMessages(['employee_id' => 'Catatan Medical baru hanya dapat dibuat untuk Employee aktif.']);
            }
            $record = MedicalAdministrationRecord::query()->create([...$data, 'created_by' => $actor->getKey()]);
            $this->audit->recordMedicalAction($record, $actor, 'created', ['employee_id', 'scheduled_date', 'completed_date'], $request);

            return $record;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(MedicalAdministrationRecord $record, array $data, User $actor, ?Request $request = null): MedicalAdministrationRecord
    {
        return DB::transaction(function () use ($record, $data, $actor, $request): MedicalAdministrationRecord {
            $locked = MedicalAdministrationRecord::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $locked->fill($data);
            $changed = array_values(array_intersect(array_keys($locked->getDirty()), ['scheduled_date', 'completed_date']));
            if ($changed !== []) {
                $locked->save();
                $this->audit->recordMedicalAction($locked, $actor, 'updated', $changed, $request);
            }

            return $locked;
        });
    }
}

<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Employee;
use App\Models\InternalAudit;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InternalAuditService
{
    public function __construct(
        private readonly InternalAuditAuthorization $authorization,
        private readonly AuditLogService $audit,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor, ?Request $request = null): InternalAudit
    {
        abort_unless($this->authorization->canCreate($actor), 403);

        try {
            return DB::transaction(function () use ($data, $actor, $request): InternalAudit {
                $department = Department::query()->whereKey($data['department_id'])->lockForUpdate()->firstOrFail();
                $this->assertDepartmentAssignment($actor, $department, null);
                $auditor = $this->lockAuditor($actor, $data['auditor_employee_id'] ?? null, null, null, (int) $department->getKey());

                $record = InternalAudit::query()->create([
                    'submission_token' => $data['submission_token'],
                    'audit_number' => $this->normalizeAuditNumber((string) $data['audit_number']),
                    'title' => trim((string) $data['title']),
                    'audit_type' => trim((string) $data['audit_type']),
                    'department_id' => $department->getKey(),
                    'auditor_employee_id' => $auditor?->getKey(),
                    'scheduled_date' => $data['scheduled_date'],
                    'scope' => isset($data['scope']) ? trim((string) $data['scope']) : null,
                    'status' => 'scheduled',
                    'created_by' => $actor->getKey(),
                ]);

                $this->audit->recordInternalAuditAction(
                    $record,
                    $actor,
                    'created',
                    ['audit_number', 'title', 'audit_type', 'department_id', 'auditor_employee_id', 'scheduled_date', 'scope'],
                    $request,
                );

                return $record;
            });
        } catch (QueryException $exception) {
            $this->translateUniqueViolation($exception);
            throw $exception;
        }
    }

    /** @param array<string, mixed> $data */
    public function update(InternalAudit $record, array $data, User $actor, ?Request $request = null): InternalAudit
    {
        abort_unless($this->authorization->can($actor, 'view')
            && $this->authorization->can($actor, 'update')
            && $this->authorization->canAccessDepartment($actor, $record->department_id), 403);

        try {
            return DB::transaction(function () use ($record, $data, $actor, $request): InternalAudit {
                $locked = InternalAudit::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
                abort_unless($this->authorization->can($actor, 'view')
                    && $this->authorization->can($actor, 'update')
                    && $this->authorization->canAccessDepartment($actor, $locked->department_id), 403);

                $department = Department::query()->whereKey($data['department_id'])->lockForUpdate()->firstOrFail();
                $this->assertDepartmentAssignment($actor, $department, (int) $locked->department_id);
                $auditor = $this->lockAuditor(
                    $actor,
                    $data['auditor_employee_id'] ?? null,
                    $locked->auditor_employee_id === null ? null : (int) $locked->auditor_employee_id,
                    (int) $locked->department_id,
                    (int) $department->getKey(),
                );

                $locked->fill([
                    'audit_number' => $this->normalizeAuditNumber((string) $data['audit_number']),
                    'title' => trim((string) $data['title']),
                    'audit_type' => trim((string) $data['audit_type']),
                    'department_id' => $department->getKey(),
                    'auditor_employee_id' => $auditor?->getKey(),
                    'scheduled_date' => $data['scheduled_date'],
                    'scope' => isset($data['scope']) ? trim((string) $data['scope']) : null,
                ]);
                $changed = array_values(array_intersect(
                    ['audit_number', 'title', 'audit_type', 'department_id', 'auditor_employee_id', 'scheduled_date', 'scope'],
                    array_keys($locked->getDirty()),
                ));

                if ($changed !== []) {
                    $locked->save();
                    $this->audit->recordInternalAuditAction($locked, $actor, 'updated', $changed, $request);
                }

                return $locked;
            });
        } catch (QueryException $exception) {
            $this->translateUniqueViolation($exception);
            throw $exception;
        }
    }

    public function changeStatus(InternalAudit $record, string $status, User $actor, ?Request $request = null): InternalAudit
    {
        abort_unless($this->authorization->can($actor, 'view')
            && $this->authorization->can($actor, 'change_status')
            && $this->authorization->canAccessDepartment($actor, $record->department_id), 403);

        return DB::transaction(function () use ($record, $status, $actor, $request): InternalAudit {
            $locked = InternalAudit::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($this->authorization->can($actor, 'view')
                && $this->authorization->can($actor, 'change_status')
                && $this->authorization->canAccessDepartment($actor, $locked->department_id), 403);

            if (! in_array($status, ['scheduled', 'in_progress', 'completed'], true)) {
                throw ValidationException::withMessages(['status' => 'Status audit tidak valid.']);
            }

            if ($locked->status === $status) {
                return $locked;
            }

            $oldStatus = $locked->status;
            $locked->status = $status;
            $locked->save();
            $this->audit->recordInternalAuditAction($locked, $actor, 'status_changed', [], $request, $oldStatus, $status);

            return $locked;
        });
    }

    private function assertDepartmentAssignment(User $actor, Department $department, ?int $currentDepartmentId): void
    {
        if (! $department->is_active && $department->getKey() !== $currentDepartmentId) {
            throw ValidationException::withMessages(['department_id' => 'Department tidak aktif tidak dapat dipilih untuk penugasan baru.']);
        }

        if (! $this->authorization->canAccessDepartment($actor, (int) $department->getKey())) {
            throw new AuthorizationException('Tidak memiliki akses ke department audit ini.');
        }
    }

    private function lockAuditor(User $actor, mixed $employeeId, ?int $currentEmployeeId, ?int $currentAuditDepartmentId, int $targetDepartmentId): ?Employee
    {
        if ($employeeId === null || $employeeId === '') {
            return null;
        }

        $employee = Employee::query()->whereKey($employeeId)->lockForUpdate()->firstOrFail();
        $isUnchangedHistoricalAssignment = $currentEmployeeId !== null
            && (int) $employee->getKey() === $currentEmployeeId
            && $currentAuditDepartmentId === $targetDepartmentId;
        if ($employee->employment_status !== 'active' && ! $isUnchangedHistoricalAssignment) {
            throw ValidationException::withMessages(['auditor_employee_id' => 'Auditor baru harus merupakan Employee aktif.']);
        }

        if (! $isUnchangedHistoricalAssignment && ! $this->authorization->canAccessDepartment($actor, $employee->department_id)) {
            throw new AuthorizationException('Tidak memiliki akses untuk memilih Employee dari department ini.');
        }

        return $employee;
    }

    private function normalizeAuditNumber(string $number): string
    {
        return mb_strtoupper(trim($number));
    }

    private function translateUniqueViolation(QueryException $exception): void
    {
        $sqlState = $exception->errorInfo[0] ?? $exception->getCode();
        if ($sqlState !== '23505') {
            return;
        }

        $constraint = $exception->errorInfo[2] ?? '';
        if (str_contains($constraint, 'internal_audits_audit_number_unique')) {
            throw ValidationException::withMessages(['audit_number' => 'Nomor audit sudah digunakan.']);
        }
        if (str_contains($constraint, 'internal_audits_submission_token_unique')) {
            throw ValidationException::withMessages(['submission_token' => 'Form ini sudah pernah dikirim. Muat ulang halaman untuk membuat pengiriman baru.']);
        }
    }
}

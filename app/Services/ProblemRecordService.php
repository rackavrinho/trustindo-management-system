<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Employee;
use App\Models\ProblemRecord;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProblemRecordService
{
    public function __construct(
        private readonly ProblemRecordAuthorization $authorization,
        private readonly AuditLogService $audit,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor, ?Request $request = null): ProblemRecord
    {
        abort_unless($this->authorization->canCreate($actor), 403);

        try {
            return DB::transaction(function () use ($data, $actor, $request): ProblemRecord {
                $department = Department::query()->whereKey($data['department_id'])->lockForUpdate()->firstOrFail();
                $this->assertDepartment($actor, $department, null);
                $responsible = $this->lockResponsible($actor, $data['responsible_employee_id'] ?? null, (int) $department->getKey(), null, null);
                $record = ProblemRecord::query()->create([
                    'submission_token' => $data['submission_token'],
                    'problem_number' => $this->normalizeNumber((string) $data['problem_number']),
                    'title' => trim((string) $data['title']),
                    'problem_type' => trim((string) $data['problem_type']),
                    'description' => trim((string) $data['description']),
                    'department_id' => $department->getKey(),
                    'responsible_employee_id' => $responsible?->getKey(),
                    'reported_date' => $data['reported_date'],
                    'due_date' => $data['due_date'] ?? null,
                    'follow_up' => isset($data['follow_up']) ? trim((string) $data['follow_up']) : null,
                    'status' => 'open',
                    'created_by' => $actor->getKey(),
                ]);
                $this->audit->recordProblemRecordAction($record, $actor, 'created', [
                    'problem_number', 'title', 'problem_type', 'department_id', 'responsible_employee_id', 'reported_date', 'due_date', 'status',
                ], $request);

                return $record;
            });
        } catch (QueryException $exception) {
            $this->translateUniqueViolation($exception);
            throw $exception;
        }
    }

    /** @param array<string, mixed> $data */
    public function update(ProblemRecord $record, array $data, User $actor, ?Request $request = null): ProblemRecord
    {
        abort_unless($this->authorization->can($actor, 'view') && $this->authorization->can($actor, 'update')
            && $this->authorization->canAccessDepartment($actor, $record->department_id), 403);

        try {
            return DB::transaction(function () use ($record, $data, $actor, $request): ProblemRecord {
                $locked = ProblemRecord::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
                abort_unless($this->authorization->can($actor, 'view') && $this->authorization->can($actor, 'update')
                    && $this->authorization->canAccessDepartment($actor, $locked->department_id), 403);
                $department = Department::query()->whereKey($data['department_id'])->lockForUpdate()->firstOrFail();
                $this->assertDepartment($actor, $department, (int) $locked->department_id);
                $responsible = $this->lockResponsible(
                    $actor,
                    $data['responsible_employee_id'] ?? null,
                    (int) $department->getKey(),
                    $locked->responsible_employee_id === null ? null : (int) $locked->responsible_employee_id,
                    (int) $locked->department_id,
                );
                $oldValues = $locked->only([
                    'problem_number', 'title', 'problem_type', 'description', 'department_id',
                    'responsible_employee_id', 'reported_date', 'due_date', 'follow_up',
                ]);
                $locked->fill([
                    'problem_number' => $this->normalizeNumber((string) $data['problem_number']),
                    'title' => trim((string) $data['title']),
                    'problem_type' => trim((string) $data['problem_type']),
                    'description' => trim((string) $data['description']),
                    'department_id' => $department->getKey(),
                    'responsible_employee_id' => $responsible?->getKey(),
                    'reported_date' => $data['reported_date'],
                    'due_date' => $data['due_date'] ?? null,
                    'follow_up' => isset($data['follow_up']) ? trim((string) $data['follow_up']) : null,
                ]);
                $changed = array_values(array_intersect(
                    ['problem_number', 'title', 'problem_type', 'department_id', 'responsible_employee_id', 'reported_date', 'due_date', 'description', 'follow_up'],
                    array_keys($locked->getDirty()),
                ));
                if ($changed !== []) {
                    $auditedFields = array_values(array_intersect($changed, [
                        'problem_number', 'title', 'problem_type', 'department_id',
                        'responsible_employee_id', 'reported_date', 'due_date', 'description', 'follow_up',
                    ]));
                    $newValues = $locked->only($auditedFields);
                    $locked->save();
                    $this->audit->recordProblemRecordAction($locked, $actor, 'updated', $changed, $request, null, null,
                        array_intersect_key($oldValues, array_flip($auditedFields)), $newValues);
                }

                return $locked;
            });
        } catch (QueryException $exception) {
            $this->translateUniqueViolation($exception);
            throw $exception;
        }
    }

    public function changeStatus(ProblemRecord $record, string $status, User $actor, ?Request $request = null): ProblemRecord
    {
        abort_unless($this->authorization->can($actor, 'view') && $this->authorization->can($actor, 'change_status')
            && $this->authorization->canAccessDepartment($actor, $record->department_id), 403);

        return DB::transaction(function () use ($record, $status, $actor, $request): ProblemRecord {
            $locked = ProblemRecord::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($this->authorization->can($actor, 'view') && $this->authorization->can($actor, 'change_status')
                && $this->authorization->canAccessDepartment($actor, $locked->department_id), 403);
            if (! in_array($status, ['open', 'in_progress', 'completed'], true)) {
                throw ValidationException::withMessages(['status' => 'Status Problem Record tidak valid.']);
            }
            if ($locked->status === $status) {
                return $locked;
            }
            $old = $locked->status;
            $locked->status = $status;
            $locked->save();
            $this->audit->recordProblemRecordAction($locked, $actor, 'status_changed', [], $request, $old, $status);

            return $locked;
        });
    }

    private function assertDepartment(User $actor, Department $department, ?int $currentId): void
    {
        if (! $department->is_active && $department->getKey() !== $currentId) {
            throw ValidationException::withMessages(['department_id' => 'Department tidak aktif tidak dapat dipilih untuk penugasan baru.']);
        }
        if (! $this->authorization->canAccessDepartment($actor, (int) $department->getKey())) {
            throw new AuthorizationException('Tidak memiliki akses ke department Problem Record ini.');
        }
    }

    private function lockResponsible(User $actor, mixed $employeeId, int $departmentId, ?int $currentId, ?int $currentDepartmentId): ?Employee
    {
        if ($employeeId === null || $employeeId === '') {
            return null;
        }
        $employee = Employee::query()->whereKey($employeeId)->lockForUpdate()->firstOrFail();
        $sameHistorical = $currentId !== null && (int) $employee->getKey() === $currentId && $currentDepartmentId === $departmentId;
        if ($employee->employment_status !== 'active' && ! $sameHistorical) {
            throw ValidationException::withMessages(['responsible_employee_id' => 'Penanggung jawab baru harus merupakan Employee aktif.']);
        }
        if ((int) $employee->department_id !== $departmentId && ! $sameHistorical) {
            throw ValidationException::withMessages(['responsible_employee_id' => 'Penanggung jawab harus berasal dari department Problem Record.']);
        }
        if (! $this->authorization->canAccessDepartment($actor, $departmentId)) {
            throw new AuthorizationException('Tidak memiliki akses ke penanggung jawab ini.');
        }

        return $employee;
    }

    private function normalizeNumber(string $number): string
    {
        return mb_strtoupper(trim($number));
    }

    private function translateUniqueViolation(QueryException $exception): void
    {
        if (($exception->errorInfo[0] ?? $exception->getCode()) !== '23505') {
            return;
        }
        $constraint = $exception->errorInfo[2] ?? '';
        if (str_contains($constraint, 'problem_records_problem_number_unique')) {
            throw ValidationException::withMessages(['problem_number' => 'Nomor masalah sudah digunakan.']);
        }
        if (str_contains($constraint, 'problem_records_submission_token_unique')) {
            throw ValidationException::withMessages(['submission_token' => 'Form ini sudah pernah dikirim. Muat ulang halaman untuk membuat pengiriman baru.']);
        }
    }
}

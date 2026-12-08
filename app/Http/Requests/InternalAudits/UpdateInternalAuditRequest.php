<?php

namespace App\Http\Requests\InternalAudits;

use App\Models\Department;
use App\Models\Employee;
use App\Models\InternalAudit;
use App\Models\User;
use App\Services\InternalAuditAuthorization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateInternalAuditRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('audit_number'))) {
            $this->merge(['audit_number' => mb_strtoupper(trim($this->string('audit_number')->toString()))]);
        }
    }

    public function authorize(): bool
    {
        $audit = $this->route('internalAudit');

        return $audit instanceof InternalAudit && ($this->user()?->can('update', $audit) ?? false);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $audit = $this->route('internalAudit');

        return [
            'audit_number' => ['required', 'string', 'max:50', Rule::unique('internal_audits', 'audit_number')->ignore($audit instanceof InternalAudit ? $audit->getKey() : null)],
            'title' => ['required', 'string', 'max:180'],
            'audit_type' => ['required', 'string', 'max:80'],
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')],
            'auditor_employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'scheduled_date' => ['required', 'date_format:Y-m-d'],
            'scope' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $actor = $this->user();
            $audit = $this->route('internalAudit');
            if (! $actor instanceof User || ! $audit instanceof InternalAudit) {
                return;
            }

            $authorization = app(InternalAuditAuthorization::class);
            $department = is_numeric($this->input('department_id'))
                ? Department::query()->find((int) $this->input('department_id'))
                : null;
            if ($department !== null) {
                $sameDepartment = (int) $department->getKey() === (int) $audit->department_id;
                if (! $department->is_active && ! $sameDepartment) {
                    $validator->errors()->add('department_id', 'Department tidak aktif tidak dapat dipilih sebagai penugasan baru.');
                } elseif (! $authorization->canAccessDepartment($actor, (int) $department->getKey())) {
                    $validator->errors()->add('department_id', 'Department berada di luar akses Anda.');
                }
            }

            if (is_numeric($this->input('auditor_employee_id'))) {
                $employee = Employee::query()->find((int) $this->input('auditor_employee_id'));
                $sameAuditor = $employee !== null && (int) $employee->getKey() === (int) $audit->auditor_employee_id;
                $sameAuditDepartment = $department !== null && (int) $department->getKey() === (int) $audit->department_id;
                $sameHistoricalAssignment = $sameAuditor && $sameAuditDepartment;
                if ($employee !== null && $employee->employment_status !== 'active' && ! $sameHistoricalAssignment) {
                    $validator->errors()->add('auditor_employee_id', 'Auditor baru harus merupakan Employee aktif.');
                } elseif ($employee !== null && ! $authorization->canAccessDepartment($actor, $employee->department_id) && ! $sameHistoricalAssignment) {
                    $validator->errors()->add('auditor_employee_id', 'Employee berada di luar akses department Anda.');
                }
            }
        }];
    }
}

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

class StoreInternalAuditRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('audit_number'))) {
            $this->merge(['audit_number' => mb_strtoupper(trim($this->string('audit_number')->toString()))]);
        }
    }

    public function authorize(): bool
    {
        return $this->user()?->can('create', InternalAudit::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'submission_token' => ['required', 'uuid', Rule::unique('internal_audits', 'submission_token')],
            'audit_number' => ['required', 'string', 'max:50', Rule::unique('internal_audits', 'audit_number')],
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
            if (! $actor instanceof User) {
                return;
            }

            $authorization = app(InternalAuditAuthorization::class);
            if (is_numeric($this->input('department_id'))) {
                $department = Department::query()->find((int) $this->input('department_id'));
                if ($department !== null && ! $department->is_active) {
                    $validator->errors()->add('department_id', 'Pilih department yang aktif.');
                } elseif ($department !== null && ! $authorization->canAccessDepartment($actor, (int) $department->getKey())) {
                    $validator->errors()->add('department_id', 'Department berada di luar akses Anda.');
                }
            }

            if (is_numeric($this->input('auditor_employee_id'))) {
                $employee = Employee::query()->find((int) $this->input('auditor_employee_id'));
                if ($employee !== null && $employee->employment_status !== 'active') {
                    $validator->errors()->add('auditor_employee_id', 'Auditor baru harus merupakan Employee aktif.');
                } elseif ($employee !== null && ! $authorization->canAccessDepartment($actor, $employee->department_id)) {
                    $validator->errors()->add('auditor_employee_id', 'Employee berada di luar akses department Anda.');
                }
            }
        }];
    }
}

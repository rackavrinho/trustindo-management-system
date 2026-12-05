<?php

namespace App\Http\Requests\ProblemRecords;

use App\Models\Department;
use App\Models\Employee;
use App\Models\ProblemRecord;
use App\Models\User;
use App\Services\ProblemRecordAuthorization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreProblemRecordRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('problem_number'))) {
            $this->merge(['problem_number' => mb_strtoupper(trim($this->string('problem_number')->toString()))]);
        }
    }

    public function authorize(): bool
    {
        return $this->user()?->can('create', ProblemRecord::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'submission_token' => ['required', 'uuid', Rule::unique('problem_records', 'submission_token')],
            'problem_number' => ['required', 'string', 'max:50', Rule::unique('problem_records', 'problem_number')],
            'title' => ['required', 'string', 'max:180'],
            'problem_type' => ['required', 'string', 'max:80'],
            'description' => ['required', 'string', 'max:10000'],
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')],
            'responsible_employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'reported_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:reported_date'],
            'follow_up' => ['nullable', 'string', 'max:10000'],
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
            $authorization = app(ProblemRecordAuthorization::class);
            $department = is_numeric($this->input('department_id')) ? Department::query()->find((int) $this->input('department_id')) : null;
            if ($department !== null && ! $department->is_active) {
                $validator->errors()->add('department_id', 'Pilih department yang aktif.');
            } elseif ($department !== null && ! $authorization->canAccessDepartment($actor, (int) $department->getKey())) {
                $validator->errors()->add('department_id', 'Department berada di luar akses Anda.');
            }
            if (is_numeric($this->input('responsible_employee_id'))) {
                $employee = Employee::query()->find((int) $this->input('responsible_employee_id'));
                if ($employee !== null && $employee->employment_status !== 'active') {
                    $validator->errors()->add('responsible_employee_id', 'Penanggung jawab baru harus merupakan Employee aktif.');
                } elseif ($employee !== null && $department !== null && (int) $employee->department_id !== (int) $department->getKey()) {
                    $validator->errors()->add('responsible_employee_id', 'Penanggung jawab harus berasal dari department Problem Record.');
                }
            }
        }];
    }
}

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

class UpdateProblemRecordRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('problem_number'))) {
            $this->merge(['problem_number' => mb_strtoupper(trim($this->string('problem_number')->toString()))]);
        }
    }

    public function authorize(): bool
    {
        $record = $this->route('problemRecord');

        return $record instanceof ProblemRecord && ($this->user()?->can('update', $record) ?? false);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $record = $this->route('problemRecord');

        return [
            'problem_number' => ['required', 'string', 'max:50', Rule::unique('problem_records', 'problem_number')->ignore($record instanceof ProblemRecord ? $record->getKey() : null)],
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
            $record = $this->route('problemRecord');
            if (! $actor instanceof User || ! $record instanceof ProblemRecord) {
                return;
            }
            $authorization = app(ProblemRecordAuthorization::class);
            $department = is_numeric($this->input('department_id')) ? Department::query()->find((int) $this->input('department_id')) : null;
            $sameDepartment = $department !== null && (int) $department->getKey() === (int) $record->department_id;
            if ($department !== null && ! $department->is_active && ! $sameDepartment) {
                $validator->errors()->add('department_id', 'Department tidak aktif tidak dapat dipilih sebagai penugasan baru.');
            } elseif ($department !== null && ! $authorization->canAccessDepartment($actor, (int) $department->getKey())) {
                $validator->errors()->add('department_id', 'Department berada di luar akses Anda.');
            }
            if (is_numeric($this->input('responsible_employee_id'))) {
                $employee = Employee::query()->find((int) $this->input('responsible_employee_id'));
                $sameEmployee = $employee !== null && (int) $employee->getKey() === (int) $record->responsible_employee_id;
                $sameRecordDepartment = $department !== null && (int) $department->getKey() === (int) $record->department_id;
                $sameHistoricalAssignment = $sameEmployee && $sameRecordDepartment;
                if ($employee !== null && $employee->employment_status !== 'active' && ! $sameHistoricalAssignment) {
                    $validator->errors()->add('responsible_employee_id', 'Penanggung jawab baru harus merupakan Employee aktif.');
                } elseif ($employee !== null && $department !== null && (int) $employee->department_id !== (int) $department->getKey() && ! $sameHistoricalAssignment) {
                    $validator->errors()->add('responsible_employee_id', 'Penanggung jawab harus berasal dari department Problem Record.');
                }
            }
        }];
    }
}

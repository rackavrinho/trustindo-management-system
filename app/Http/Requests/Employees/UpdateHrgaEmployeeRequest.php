<?php

namespace App\Http\Requests\Employees;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateHrgaEmployeeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $number = $this->input('employee_number');
        $name = $this->input('name');
        $this->merge([
            'employee_number' => is_string($number) && trim($number) !== '' ? trim($number) : null,
            'name' => is_string($name) ? trim($name) : $name,
        ]);
    }

    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('employee')) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $employee = $this->route('employee');

        return [
            'employee_number' => ['nullable', 'string', 'max:50', Rule::unique('employees', 'employee_number')->ignore($employee)],
            'name' => ['required', 'string', 'max:160'],
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')],
            'position_id' => ['nullable', 'integer', Rule::exists('positions', 'id')],
            'join_date' => ['nullable', 'date'],
        ];
    }

    /** @return list<Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $employee = $this->route('employee');
            $departmentId = $this->integer('department_id');
            if ($employee instanceof Employee && $departmentId !== $employee->department_id
                && ! Department::query()->whereKey($departmentId)->where('is_active', true)->exists()) {
                $validator->errors()->add('department_id', 'Department baru harus aktif.');
            }
            $positionId = $this->integer('position_id');
            if ($positionId && ! Position::query()->whereKey($positionId)->where('department_id', $this->integer('department_id'))->exists()) {
                $validator->errors()->add('position_id', 'Position harus berada pada Department yang dipilih.');
            }
            if ($positionId && $employee instanceof Employee && $positionId !== $employee->position_id
                && ! Position::query()->whereKey($positionId)->where('is_active', true)->exists()) {
                $validator->errors()->add('position_id', 'Position baru harus aktif.');
            }
        }];
    }
}

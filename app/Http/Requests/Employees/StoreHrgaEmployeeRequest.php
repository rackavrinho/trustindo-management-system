<?php

namespace App\Http\Requests\Employees;

use App\Models\Employee;
use App\Models\Position;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreHrgaEmployeeRequest extends FormRequest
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
        return $this->user()?->can('create', Employee::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'employee_number' => ['nullable', 'string', 'max:50', Rule::unique('employees', 'employee_number')],
            'name' => ['required', 'string', 'max:160'],
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('is_active', true)],
            'position_id' => ['nullable', 'integer', Rule::exists('positions', 'id')->where('is_active', true)],
            'join_date' => ['nullable', 'date'],
        ];
    }

    /** @return list<Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $positionId = $this->integer('position_id');
            if ($positionId && ! Position::query()->whereKey($positionId)->where('department_id', $this->integer('department_id'))->exists()) {
                $validator->errors()->add('position_id', 'Position harus berada pada Department yang dipilih.');
            }
        }];
    }
}

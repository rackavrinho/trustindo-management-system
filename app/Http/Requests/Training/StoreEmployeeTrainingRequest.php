<?php

namespace App\Http\Requests\Training;

use App\Models\EmployeeTrainingRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEmployeeTrainingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', EmployeeTrainingRecord::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'submission_token' => ['required', 'uuid', Rule::unique('employee_training_records', 'submission_token')],
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->where('employment_status', 'active')],
            'training_name' => ['required', 'string', 'max:160'],
            'provider' => ['nullable', 'string', 'max:160'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ];
    }
}

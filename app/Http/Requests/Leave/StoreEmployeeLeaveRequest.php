<?php

namespace App\Http\Requests\Leave;

use App\Models\EmployeeLeaveRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEmployeeLeaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', EmployeeLeaveRecord::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'submission_token' => ['required', 'uuid', Rule::unique('employee_leave_records', 'submission_token')],
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->where('employment_status', 'active')],
            'leave_type' => ['required', 'string', 'max:100'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ];
    }
}

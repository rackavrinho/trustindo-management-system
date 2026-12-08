<?php

namespace App\Http\Requests\Medical;

use App\Models\MedicalAdministrationRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMedicalRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', MedicalAdministrationRecord::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'submission_token' => ['required', 'uuid', Rule::unique('medical_administration_records', 'submission_token')],
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->where('employment_status', 'active')],
            'scheduled_date' => ['required', 'date_format:Y-m-d'],
            'completed_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:scheduled_date'],
        ];
    }
}

<?php

namespace App\Http\Requests\Attendance;

use App\Models\EmployeeAttendanceRecord;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreEmployeeAttendanceRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $values = [];
        foreach (['check_in_at', 'check_out_at'] as $field) {
            $value = $this->input($field);
            if (! is_string($value) || trim($value) === '') {
                $values[$field] = null;

                continue;
            }
            if (preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}\z/', $value) !== 1) {
                $values[$field] = 'invalid-local-time';

                continue;
            }

            try {
                $local = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $value, 'Asia/Jakarta');
                $errors = CarbonImmutable::getLastErrors();
                $values[$field] = $local && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                    ? $local->utc()->format('Y-m-d H:i:sP')
                    : 'invalid-local-time';
            } catch (\Throwable) {
                $values[$field] = 'invalid-local-time';
            }
        }
        $this->merge($values);
    }

    public function authorize(): bool
    {
        return $this->user()?->can('create', EmployeeAttendanceRecord::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'submission_token' => ['required', 'uuid', Rule::unique('employee_attendance_records', 'submission_token')],
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->where('employment_status', 'active')],
            'attendance_date' => ['required', 'date_format:Y-m-d'],
            'check_in_at' => ['nullable', 'date'],
            'check_out_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ];
    }

    /** @return list<Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('check_in_at') || $validator->errors()->has('check_out_at')) {
                return;
            }
            try {
                $checkIn = $this->filled('check_in_at') ? CarbonImmutable::parse($this->input('check_in_at')) : null;
                $checkOut = $this->filled('check_out_at') ? CarbonImmutable::parse($this->input('check_out_at')) : null;
            } catch (\Throwable) {
                return;
            }
            if ($checkIn && $checkOut && $checkOut->lessThanOrEqualTo($checkIn)) {
                $validator->errors()->add('check_out_at', 'Waktu keluar harus setelah waktu masuk.');
            }
        }];
    }
}

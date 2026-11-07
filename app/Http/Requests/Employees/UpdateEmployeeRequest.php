<?php

namespace App\Http\Requests\Employees;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateEmployeeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $employee = $this->route('user');
        $actor = $this->user();

        return $employee instanceof User
            && $actor instanceof User
            && $actor->can('update', $employee)
            && $actor->can('assignRoles', $employee);
    }

    /**
     * Normalize email before validation.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge([
                'email' => Str::lower(trim($this->input('email'))),
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $employee = $this->route('user');

        return [
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($employee),
            ],

            'department_id' => [
                'required',
                'integer',
                Rule::exists('departments', 'id')
                    ->where('is_active', true),
            ],

            'position_id' => [
                'required',
                'integer',
                Rule::exists('positions', 'id')
                    ->where('department_id', $this->input('department_id'))
                    ->where('is_active', true),
            ],

            'role_ids' => [
                'required',
                'array',
                'min:1',
            ],

            'role_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('roles', 'id')
                    ->where(fn ($query) => $query
                        ->where('is_system', false)
                        ->where('slug', '!=', 'super_admin')),
            ],

            'password' => ['prohibited'],
            'password_confirmation' => ['prohibited'],
            'is_active' => ['prohibited'],
            'created_by' => ['prohibited'],
            'email_verified_at' => ['prohibited'],
        ];
    }
}

<?php

namespace App\Http\Requests\Employees;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreEmployeeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
    }

    /**
     * Normalize the email address before validation.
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
     * Get the validation rules .
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
            ],
            'password' => ['prohibited'],
            'password_confirmation' => ['prohibited'],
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
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('roles', 'id')
                    ->where(fn ($query) => $query
                        ->where('is_system', false)
                        ->where('slug', '!=', 'super_admin')),
            ],
            'module_access_action' => ['required', 'string', Rule::in(['configure'])],
            'module_access' => ['required', 'array'],
            'module_access.*' => [
                'required',
                'string',
                'distinct',
                Rule::in(array_keys(array_filter(
                    config('module_access.modules', []),
                    fn (array $module): bool => ($module['available'] ?? false) === true,
                ))),
            ],
        ];
    }
}

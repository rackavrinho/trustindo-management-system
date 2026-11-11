<?php

namespace App\Http\Requests\Employees;

use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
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

            'module_access_action' => ['sometimes', 'required', 'string', Rule::in(['configure', 'update'])],
            'module_access' => ['sometimes', 'array'],
            'module_access.*' => [
                'required',
                'string',
                'distinct',
                Rule::in(array_keys(array_filter(
                    config('module_access.modules', []),
                    fn (array $module): bool => ($module['available'] ?? false) === true,
                ))),
            ],

            'password' => ['prohibited'],
            'password_confirmation' => ['prohibited'],
            'is_active' => ['prohibited'],
            'created_by' => ['prohibited'],
            'email_verified_at' => ['prohibited'],
        ];
    }

    /**
     * Ensure the requested module-access operation matches the target's state.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $hasAction = $this->exists('module_access_action');
            $hasModuleAccess = $this->exists('module_access');

            if ($hasAction !== $hasModuleAccess) {
                $missingField = $hasAction ? 'module_access' : 'module_access_action';
                $validator->errors()->add($missingField, 'Aksi pembatas modul dan daftar modul harus dikirim bersama.');

                return;
            }

            $action = $this->input('module_access_action');
            if (! is_string($action)) {
                return;
            }

            $employee = $this->route('user');
            if (! $employee instanceof User) {
                return;
            }

            if ($action === 'configure' && $employee->module_access_configured) {
                $validator->errors()->add('module_access_action', 'Pembatas modul pengguna ini sudah dikonfigurasi.');
            }

            if ($action === 'update' && ! $employee->module_access_configured) {
                $validator->errors()->add('module_access_action', 'Aktifkan pembatas modul melalui operasi konfigurasi terlebih dahulu.');
            }
        });
    }
}

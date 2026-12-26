<?php

namespace App\Http\Requests\Employees;

use App\Models\Department;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreEmployeeRequest extends FormRequest
{
    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'email.unique' => 'Email ini pernah digunakan oleh akun yang sudah dihapus. Gunakan email lain.',
        ];
    }

    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        if (is_string($this->input('email'))) {
            $merge['email'] = Str::lower(trim($this->input('email')));
        }
        if (is_string($this->input('position'))) {
            $position = preg_replace('/[\p{Z}\s]+/u', ' ', trim($this->input('position')));
            $merge['position'] = is_string($position) ? $position : $this->input('position');
        }
        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $businessRoles = array_keys(config('rbac.business_roles', []));

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
            'password_confirmation' => ['required', 'string'],
            'role_slug' => ['required', 'string', Rule::in($businessRoles), Rule::exists('roles', 'slug')],
            'department_id' => [
                'nullable',
                'integer',
                Rule::exists('departments', 'id')->where('is_active', true),
                Rule::requiredIf(fn (): bool => $this->input('role_slug') === 'user'),
            ],
            'position' => ['nullable', 'string', 'max:100', Rule::requiredIf(fn (): bool => in_array($this->input('role_slug'), ['admin', 'user'], true) || ($this->input('role_slug') !== 'super_admin' && filled($this->input('department_id'))))],
            'role_ids' => ['prohibited'],
            'position_id' => ['prohibited'],
            'module_access' => ['sometimes', 'array'],
            'module_access.*' => ['string', Rule::in($this->availableModules())],
            'department_access' => ['sometimes', 'array'],
            'department_access.*' => ['integer', Rule::exists('departments', 'id')->where('is_active', true)],
            'module_access_action' => ['prohibited'],
            'is_active' => ['prohibited'],
            'created_by' => ['prohibited'],
            'email_verified_at' => ['prohibited'],
            'session_version' => ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $roleSlug = $this->input('role_slug');
            $hasDepartment = filled($this->input('department_id'));
            $hasPosition = filled($this->input('position'));

            if (in_array($roleSlug, ['admin', 'user'], true) && ! $this->exists('module_access')) {
                $validator->errors()->add('module_access', 'Pilih Hak Akses Modul untuk role Admin atau User.');
            }
            if ($roleSlug === 'admin' && ! $this->exists('department_access')) {
                $validator->errors()->add('department_access', 'Tentukan cakupan Department untuk role Admin. Pilihan kosong akan menolak akses data bisnis.');
            }
            if ($roleSlug !== 'admin' && count((array) $this->input('department_access', [])) > 0) {
                $validator->errors()->add('department_access', 'Cakupan Department tambahan hanya berlaku untuk role Admin.');
            }

            if ($roleSlug === 'user' && (! $hasDepartment || ! $hasPosition)) {
                $validator->errors()->add(! $hasDepartment ? 'department_id' : 'position', 'User wajib memiliki Department dan jabatan.');
            } elseif ($roleSlug === 'admin' && ! $hasPosition) {
                $validator->errors()->add('position', 'Jabatan wajib diisi untuk role Admin.');
            } elseif ($roleSlug !== 'super_admin' && $hasDepartment && ! $hasPosition) {
                $validator->errors()->add('position', 'Department dan jabatan harus diisi bersama.');
            } elseif ($roleSlug === 'super_admin' && ! $hasDepartment && $hasPosition) {
                $validator->errors()->add('department_id', 'Pilih Department jika akun Super Admin memiliki jabatan.');
                $validator->errors()->add('position', 'Jabatan Super Admin harus mengikuti Department yang dipilih.');
            }

            $this->validateDepartmentModuleScopes($validator);
        });
    }

    private function validateDepartmentModuleScopes(Validator $validator): void
    {
        if ($this->input('role_slug') !== 'admin') {
            return;
        }

        $moduleAccess = array_values(array_filter((array) $this->input('module_access', []), 'is_string'));
        $departmentModules = config('rbac.department_modules', []);
        foreach ((array) $this->input('department_access', []) as $departmentId) {
            $code = Department::query()->whereKey((int) $departmentId)->where('is_active', true)->value('code');
            $module = is_string($code) && is_array($departmentModules) ? ($departmentModules[$code] ?? null) : null;
            if (! is_string($module) || ! in_array($module, $moduleAccess, true)) {
                $validator->errors()->add('department_access', 'Setiap Department scope harus memiliki module access yang sesuai.');

                return;
            }
        }
    }

    /** @return list<string> */
    private function availableModules(): array
    {
        return array_keys(array_filter(config('module_access.modules', []), fn (mixed $module): bool => is_array($module) && ($module['available'] ?? false) === true));
    }
}

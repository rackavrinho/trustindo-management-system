<?php

namespace App\Http\Requests\Employees;

use App\Models\Department;
use App\Models\Position;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $employee = $this->route('user');
        $actor = $this->user();

        return $employee instanceof User
            && $actor instanceof User
            && $actor->can('update', $employee)
            && $actor->can('assignRoles', $employee);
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
        if (is_array($this->input('department_access'))) {
            $merge['department_access'] = array_values(array_unique(array_map('intval', $this->input('department_access'))));
        }
        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $employee = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($employee)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('is_active', true)],
            'position' => ['nullable', 'string', 'max:100'],
            'role_slug' => ['sometimes', 'nullable', 'string', Rule::in(array_keys(config('rbac.business_roles', []))), Rule::exists('roles', 'slug')],
            'role_ids' => ['prohibited'],
            'position_id' => ['prohibited'],
            'module_access' => ['sometimes', 'array'],
            'module_access.*' => ['string', Rule::in($this->availableModules())],
            'department_access' => ['sometimes', 'array'],
            'department_access.*' => ['integer', Rule::exists('departments', 'id')->where('is_active', true)],
            'department_transfer_reviewed' => ['sometimes', 'boolean'],
            'department_module_omission_confirmed' => ['sometimes', 'boolean'],
            'module_access_action' => ['prohibited'],
            'password' => ['prohibited'],
            'password_confirmation' => ['prohibited'],
            'is_active' => ['prohibited'],
            'created_by' => ['prohibited'],
            'email_verified_at' => ['prohibited'],
            'session_version' => ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $employee = $this->route('user');
            $selectedRole = $this->input('role_slug');

            if (! $employee instanceof User) {
                return;
            }

            $effectiveRole = is_string($selectedRole) && $selectedRole !== '' ? $selectedRole : $employee->roles()->value('slug');
            $currentRole = $employee->roles()->value('slug');
            $roleChanged = is_string($selectedRole) && $selectedRole !== '' && $selectedRole !== $currentRole;

            $currentDepartmentId = $employee->position_id === null
                ? null
                : Position::query()->whereKey($employee->position_id)->value('department_id');
            $currentDepartmentId = $currentDepartmentId === null ? null : (int) $currentDepartmentId;
            $requestedDepartmentId = filled($this->input('department_id')) ? (int) $this->input('department_id') : null;
            $departmentChanged = $currentDepartmentId !== $requestedDepartmentId;

            if ($departmentChanged && ! $this->boolean('department_transfer_reviewed')) {
                $validator->errors()->add('department_transfer_reviewed', 'Tinjau dan konfirmasi ringkasan perubahan Department dan akses modul sebelum menyimpan.');
            }

            if ($departmentChanged && in_array($effectiveRole, ['admin', 'user'], true)) {
                $departmentCode = $requestedDepartmentId === null
                    ? null
                    : Department::query()->whereKey($requestedDepartmentId)->where('is_active', true)->value('code');
                $departmentModules = config('rbac.department_modules', []);
                $targetModule = is_string($departmentCode) && is_array($departmentModules)
                    ? ($departmentModules[$departmentCode] ?? null)
                    : null;
                $selectedModules = array_values(array_filter((array) $this->input('module_access', []), 'is_string'));

                if ((! is_string($targetModule) || ! in_array($targetModule, $selectedModules, true))
                    && ! $this->boolean('department_module_omission_confirmed')) {
                    $validator->errors()->add('department_module_omission_confirmed', 'Konfirmasi secara eksplisit jika modul Department baru tidak akan diberikan kepada pengguna.');
                }
            }

            if (in_array($effectiveRole, ['admin', 'user'], true)
                && ! $this->exists('module_access')
                && ($departmentChanged || $roleChanged)) {
                $validator->errors()->add('module_access', 'Pilih Hak Akses Modul untuk role Admin atau User.');
            }
            if ($effectiveRole === 'super_admin' && $this->exists('module_access')) {
                $validator->errors()->add('module_access', 'Hak akses modul Super Admin tidak dapat diubah manual.');
            }
            if ($effectiveRole !== 'admin' && count((array) $this->input('department_access', [])) > 0) {
                $validator->errors()->add('department_access', 'Cakupan Department tambahan hanya berlaku untuk role Admin.');
            }
            if ($this->exists('module_access') && ! in_array($effectiveRole, ['admin', 'user'], true) && is_string($selectedRole) && $selectedRole !== '') {
                $validator->errors()->add('module_access', 'Hak akses modul hanya dapat diatur untuk role Admin atau User.');
            }

            if (! is_string($selectedRole) || $selectedRole === '') {
                return;
            }

            if ($employee->hasRole('super_admin')) {
                $validator->errors()->add('role_slug', 'Akun Super Admin tidak dapat diubah melalui form pengguna.');
            }

            $hasDepartment = filled($this->input('department_id'));
            $hasPosition = filled($this->input('position'));
            if ($effectiveRole === 'user' && (! $hasDepartment || ! $hasPosition)) {
                $validator->errors()->add(! $hasDepartment ? 'department_id' : 'position', 'User wajib memiliki Department dan jabatan.');
            } elseif ($effectiveRole === 'admin' && ! $hasPosition) {
                $validator->errors()->add('position', 'Jabatan wajib diisi untuk role Admin.');
            } elseif ($hasDepartment && ! $hasPosition) {
                $validator->errors()->add('position', 'Jabatan wajib diisi jika Department utama dipilih.');
            }

            if ($effectiveRole === 'admin') {
                $moduleAccess = array_values(array_filter((array) $this->input('module_access', []), 'is_string'));
                $departmentModules = config('rbac.department_modules', []);
                foreach ((array) $this->input('department_access', []) as $departmentId) {
                    $code = Department::query()->whereKey((int) $departmentId)->where('is_active', true)->value('code');
                    $module = is_string($code) && is_array($departmentModules) ? ($departmentModules[$code] ?? null) : null;
                    if (! is_string($module) || ! in_array($module, $moduleAccess, true)) {
                        $validator->errors()->add('department_access', 'Setiap Department scope harus memiliki module access yang sesuai.');
                        break;
                    }
                }
            }
        });
    }

    /** @return list<string> */
    private function availableModules(): array
    {
        return array_keys(array_filter(config('module_access.modules', []), fn (mixed $module): bool => is_array($module) && ($module['available'] ?? false) === true));
    }
}

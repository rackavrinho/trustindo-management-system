<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $position_title
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'session_version' => 'integer',
            'module_access_configured' => 'boolean',
            'restoration_review_required' => 'boolean',
        ];
    }

    /**
     * User who reviewed this account.
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    /**
     * User's position.
     *
     * @return BelongsTo<Position, $this>
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    /** @return BelongsToMany<Department, $this> */
    public function departmentAccessScopes(): BelongsToMany
    {
        return $this->belongsToMany(Department::class, 'user_department_access', 'user_id', 'department_id')
            ->where('departments.is_active', true)
            ->withTimestamps();
    }

    /** @return list<int> */
    public function departmentAccessIds(): array
    {
        if (! $this->is_active) {
            return [];
        }

        if ($this->hasRole('super_admin')) {
            return array_values(Department::query()->where('is_active', true)->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all());
        }

        if ($this->hasRole('admin')) {
            return array_values($this->departmentAccessScopes()
                ->orderBy('departments.id')
                ->pluck('departments.id')
                ->map(fn ($id): int => (int) $id)
                ->filter(fn (int $id): bool => $this->hasDepartmentAccess($id))
                ->values()
                ->all());
        }

        $departmentId = $this->position()
            ->where('positions.is_active', true)
            ->whereHas('department', fn ($query) => $query->where('is_active', true))
            ->value('department_id');

        return $departmentId === null ? [] : [(int) $departmentId];
    }

    public function hasDepartmentAccess(int|string $department): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->hasRole('super_admin')) {
            return true;
        }

        $query = Department::query()->where('is_active', true);
        if (is_int($department) || ctype_digit($department)) {
            $query->whereKey((int) $department);
        } else {
            $query->where('code', $department);
        }

        $departmentId = $query->value('id');
        if ($departmentId === null) {
            return false;
        }

        if ($this->hasRole('admin')) {
            $department = Department::query()->whereKey($departmentId)->first();
            $module = $department instanceof Department
                ? (config('rbac.department_modules.'.$department->code) ?? null)
                : null;

            return is_string($module)
                && in_array($module, $this->configuredModuleAccessModules(), true)
                && $this->departmentAccessScopes()->where('departments.id', $departmentId)->exists();
        }

        return $this->position()
            ->where('positions.is_active', true)
            ->where('positions.department_id', $departmentId)
            ->whereHas('department', fn ($q) => $q->where('is_active', true))
            ->exists();
    }

    public function departmentByCode(string $code): ?Department
    {
        if (! $this->hasDepartmentAccess($code)) {
            return null;
        }

        return Department::query()->where('code', $code)->where('is_active', true)->first();
    }

    /**
     * Explain which access assignments must be reviewed before a restored
     * business account can be reactivated.
     *
     * @return list<string>
     */
    public function restorationAccessReviewIssues(): array
    {
        $roles = $this->roles()->pluck('roles.slug')->all();
        if (count($roles) !== 1 || ! in_array($roles[0], ['admin', 'user'], true)) {
            return ['Akun harus memiliki tepat satu role bisnis Admin atau User.'];
        }

        if (! $this->module_access_configured) {
            return ['Hak akses modul belum ditinjau.'];
        }

        $issues = [];
        $moduleAccess = $this->configuredModuleAccessModules();
        $departmentModules = config('rbac.department_modules', []);
        $moduleForDepartment = static function (Department $department) use ($departmentModules): ?string {
            $module = is_array($departmentModules) ? ($departmentModules[$department->code] ?? null) : null;

            return is_string($module) ? $module : null;
        };

        if ($roles[0] === 'user') {
            $position = $this->position()->with('department')->first();
            $department = $position?->department;
            $module = $department instanceof Department ? $moduleForDepartment($department) : null;

            if ($position?->is_active !== true || $department?->is_active !== true) {
                $issues[] = 'User harus memiliki jabatan aktif pada Department aktif.';
            } elseif (! is_string($module) || ! in_array($module, $moduleAccess, true)) {
                $issues[] = 'Module access harus mencakup modul Department utama User.';
            }

            return $issues;
        }

        if ($this->position_id !== null) {
            $position = $this->position()->with('department')->first();
            $department = $position?->department;
            $module = $department instanceof Department ? $moduleForDepartment($department) : null;
            if ($position?->is_active !== true || $department?->is_active !== true || ! is_string($module) || ! in_array($module, $moduleAccess, true)) {
                $issues[] = 'Jabatan utama harus aktif dan sesuai dengan Department serta module access.';
            }
        } elseif (blank($this->position_title)) {
            $issues[] = 'Jabatan manual wajib diisi untuk Admin tanpa Department utama.';
        }

        $scopeIds = DB::table('user_department_access')->where('user_id', $this->getKey())->pluck('department_id');
        $scopedDepartments = Department::query()->whereIn('id', $scopeIds)->where('is_active', true)->get();
        if ($scopedDepartments->count() !== $scopeIds->count()) {
            $issues[] = 'Department scope berisi Department yang tidak aktif atau tidak tersedia.';
        }

        foreach ($scopedDepartments as $department) {
            $module = $moduleForDepartment($department);
            if (! is_string($module) || ! in_array($module, $moduleAccess, true)) {
                $issues[] = 'Setiap Department scope harus sesuai dengan module access yang diberikan.';
                break;
            }
        }

        return array_values(array_unique($issues));
    }

    /** Validate restored business-account access before its separate reactivation action. */
    public function hasValidRestorationAccessConfiguration(): bool
    {
        return $this->restorationAccessReviewIssues() === [];
    }

    /**
     * The roles that belong to the user.
     *
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user', 'user_id', 'role_id')
            ->withTimestamps();
    }

    /**
     * Determine if the user has a specific role.
     */
    public function hasRole(string $slug): bool
    {
        return $this->roles()
            ->where('roles.slug', $slug)
            ->exists();
    }

    /**
     * Determine if the user has a specific permission.
     */
    public function hasPermission(string $slug): bool
    {
        if (str_starts_with($slug, 'medical_records.') && ! $this->hasRole('super_admin') && $this->roles()->whereIn('roles.slug', ['admin', 'user'])->exists()) {
            return false;
        }

        $roleGrantsPermission = $this->roles()
            ->whereHas('permissions', function ($query) use ($slug) {
                $query->where('permissions.slug', $slug);
            })
            ->exists();

        if (! $roleGrantsPermission) {
            return false;
        }

        $businessScoped = ! $this->hasRole('super_admin') && $this->roles()
            ->whereIn('roles.slug', ['admin', 'user'])
            ->exists();

        if (! $this->module_access_configured) {
            return ! $businessScoped;
        }

        $permissionModules = config('module_access.permission_modules', []);
        $module = is_array($permissionModules)
            ? ($permissionModules[$slug] ?? null)
            : null;

        // A business role with a configured allowlist fails closed for unmapped
        // catalogue entries; legacy and Super Admin behavior stays explicit.
        if (! is_string($module)) {
            return ! $businessScoped;
        }

        $moduleGranted = DB::table('user_module_access')
            ->where('user_id', $this->getKey())
            ->where('module', $module)
            ->exists();

        if (! $moduleGranted || ! $businessScoped) {
            return $moduleGranted;
        }

        if ($module === 'dashboard') {
            return $this->departmentAccessIds() !== [];
        }

        $departmentModules = config('rbac.department_modules', []);
        foreach (is_array($departmentModules) ? $departmentModules : [] as $departmentCode => $departmentModule) {
            if ($departmentModule === $module && is_string($departmentCode) && $this->hasDepartmentAccess($departmentCode)) {
                return true;
            }
        }

        return false;
    }

    public function hasModuleAccess(string $module): bool
    {
        // Dashboard is the authenticated workspace landing page, not a business
        // module. Keep legacy allowlist rows readable but never require one to
        // open the dashboard.
        if ($module === 'dashboard') {
            return $this->exists && ! $this->trashed() && (bool) $this->is_active;
        }

        $businessScoped = ! $this->hasRole('super_admin') && $this->roles()->whereIn('roles.slug', ['admin', 'user'])->exists();
        if (! $this->module_access_configured) {
            return ! $businessScoped;
        }

        $granted = DB::table('user_module_access')
            ->where('user_id', $this->getKey())
            ->where('module', $module)
            ->exists();

        if (! $granted) {
            return false;
        }

        if (! $businessScoped) {
            return true;
        }

        if ($module === 'dashboard') {
            return $this->departmentAccessIds() !== [];
        }

        $departmentModules = config('rbac.department_modules', []);
        foreach (is_array($departmentModules) ? $departmentModules : [] as $departmentCode => $departmentModule) {
            if ($departmentModule === $module && is_string($departmentCode) && $this->hasDepartmentAccess($departmentCode)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    public function moduleAccessModules(): array
    {
        if (! $this->module_access_configured) {
            return $this->rolePermissionModuleKeys();
        }

        return $this->configuredModuleAccessModules();
    }

    /**
     * Return the module-level summary of grants and restrictions.
     *
     * @return array{configured: bool, role_permission_modules: list<string>, configured_modules: list<string>, effective_modules: list<string>}
     */
    public function moduleAccessSummary(): array
    {
        $rolePermissionModules = $this->rolePermissionModuleKeys();
        $configuredModules = $this->module_access_configured
            ? $this->configuredModuleAccessModules()
            : [];
        $effectiveModules = $this->module_access_configured
            ? array_values(array_intersect($rolePermissionModules, $this->effectiveModuleAccessModules()))
            : $rolePermissionModules;

        return [
            'configured' => (bool) $this->module_access_configured,
            'role_permission_modules' => $this->moduleLabels($rolePermissionModules),
            'configured_modules' => $this->moduleLabels($configuredModules),
            'effective_modules' => $this->moduleLabels($effectiveModules),
        ];
    }

    /** @return list<string> */
    private function effectiveModuleAccessModules(): array
    {
        $selected = $this->configuredModuleAccessModules();
        $departmentModules = config('rbac.department_modules', []);
        $allowedModules = [];
        foreach ($departmentModules as $departmentCode => $module) {
            if (is_string($departmentCode) && is_string($module) && $this->hasDepartmentAccess($departmentCode)) {
                $allowedModules[] = $module;
            }
        }

        if ($this->hasRole('admin') || $this->hasRole('user')) {
            if ($this->departmentAccessIds() !== []) {
                $allowedModules[] = 'dashboard';
            }

            return array_values(array_intersect($selected, array_unique($allowedModules)));
        }

        return $selected;
    }

    /** @return list<string> */
    private function rolePermissionModuleKeys(): array
    {
        $moduleDefinitions = config('module_access.modules', []);
        $availableModules = is_array($moduleDefinitions)
            ? array_keys(array_filter(
                $moduleDefinitions,
                fn (mixed $module): bool => is_array($module) && ($module['available'] ?? false) === true,
            ))
            : [];
        $permissionModules = config('module_access.permission_modules', []);
        $roles = $this->relationLoaded('roles')
            ? $this->roles
            : $this->roles()->with('permissions:id,slug')->get();
        $roles->loadMissing('permissions:id,slug');

        $grantedModules = $roles
            ->flatMap(fn (Role $role) => $role->permissions)
            ->map(fn (Permission $permission) => is_array($permissionModules)
                ? ($permissionModules[$permission->slug] ?? null)
                : null)
            ->filter(fn (mixed $module): bool => is_string($module))
            ->unique()
            ->values()
            ->all();

        return array_values(array_intersect($availableModules, $grantedModules));
    }

    /** @return list<string> */
    private function configuredModuleAccessModules(): array
    {
        $selectedModules = DB::table('user_module_access')
            ->where('user_id', $this->getKey())
            ->pluck('module')
            ->all();
        $moduleDefinitions = config('module_access.modules', []);
        $availableModules = is_array($moduleDefinitions)
            ? array_keys(array_filter(
                $moduleDefinitions,
                fn (mixed $module): bool => is_array($module) && ($module['available'] ?? false) === true,
            ))
            : [];

        return array_values(array_intersect($availableModules, $selectedModules));
    }

    /** @param list<string> $modules
     * @return list<string>
     */
    private function moduleLabels(array $modules): array
    {
        $definitions = config('module_access.modules', []);
        if (! is_array($definitions)) {
            return [];
        }

        $labels = [];
        foreach ($modules as $module) {
            $definition = $definitions[$module] ?? null;
            $label = is_array($definition) ? ($definition['label'] ?? null) : null;
            if (is_string($label)) {
                $labels[] = $label;
            }
        }

        return $labels;
    }

    /** @param list<string> $modules */
    public function configureModuleAccess(array $modules): void
    {
        $availableModules = array_keys(array_filter(
            config('module_access.modules', []),
            fn (array $module): bool => ($module['available'] ?? false) === true,
        ));
        $modules = array_values(array_intersect($availableModules, array_unique($modules)));

        $this->forceFill(['module_access_configured' => true])->save();

        DB::table('user_module_access')->where('user_id', $this->getKey())->delete();

        if ($modules !== []) {
            DB::table('user_module_access')->insert(array_map(
                fn (string $module): array => [
                    'user_id' => $this->getKey(),
                    'module' => $module,
                ],
                $modules,
            ));
        }
    }

    /**
     * Get the user who created this account.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /**
     * Send a password reset notification only to active users.
     */
    public function sendPasswordResetNotification($token): void
    {
        if (! $this->fresh()?->is_active) {
            $broker = Password::broker(config('fortify.passwords'));
            if (! $broker instanceof PasswordBroker) {
                throw new \LogicException('Password broker does not support token revocation.');
            }
            $broker->deleteToken($this);

            return;
        }

        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * Customers assigned to this user.
     *
     * @return HasMany<Customer, $this>
     */
    public function responsibleCustomers(): HasMany
    {
        return $this->hasMany(Customer::class, 'responsible_user_id');
    }

    /**
     * Customers created by this user.
     *
     * @return HasMany<Customer, $this>
     */
    public function createdCustomers(): HasMany
    {
        return $this->hasMany(Customer::class, 'created_by');
    }
}

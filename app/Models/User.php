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
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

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
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'session_version' => 'integer',
            'module_access_configured' => 'boolean',
        ];
    }

    /**
     * User who reviewed this account.
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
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
        $roleGrantsPermission = $this->roles()
            ->whereHas('permissions', function ($query) use ($slug) {
                $query->where('permissions.slug', $slug);
            })
            ->exists();

        if (! $roleGrantsPermission) {
            return false;
        }

        if (! $this->module_access_configured) {
            return true;
        }

        $permissionModules = config('module_access.permission_modules', []);
        $module = is_array($permissionModules)
            ? ($permissionModules[$slug] ?? null)
            : null;

        // Permissions outside the three MVP modules keep their existing rules.
        if (! is_string($module)) {
            return true;
        }

        return DB::table('user_module_access')
            ->where('user_id', $this->getKey())
            ->where('module', $module)
            ->exists();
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
            ? array_values(array_intersect($rolePermissionModules, $configuredModules))
            : $rolePermissionModules;

        return [
            'configured' => (bool) $this->module_access_configured,
            'role_permission_modules' => $this->moduleLabels($rolePermissionModules),
            'configured_modules' => $this->moduleLabels($configuredModules),
            'effective_modules' => $this->moduleLabels($effectiveModules),
        ];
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
        return $this->belongsTo(User::class, 'created_by');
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

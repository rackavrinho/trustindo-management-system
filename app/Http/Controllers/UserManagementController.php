<?php

namespace App\Http\Controllers;

use App\Http\Requests\Employees\StoreEmployeeRequest;
use App\Http\Requests\Employees\UpdateEmployeeRequest;
use App\Http\Requests\Settings\AdministrativePasswordResetRequest;
use App\Models\Department;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use App\Services\AdministrativePasswordResetService;
use App\Services\AuditLogService;
use App\Services\PositionManagementService;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password as PasswordFacade;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserManagementController extends Controller
{
    /** Display the employee account creation form. */
    public function create(): Response
    {
        Gate::authorize('create', User::class);

        return Inertia::render('settings/users/create', $this->options());
    }

    /**
     * Display a paginated list of users.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'department' => ['nullable', 'integer', 'exists:departments,id'],
            'role' => ['nullable', 'integer', 'exists:roles,id'],
            'status' => ['nullable', 'in:active,inactive'],
            'view' => ['nullable', 'in:active,deleted'],
        ]);

        $search = trim((string) ($validated['search'] ?? ''));
        $department = $validated['department'] ?? null;
        $roleId = $validated['role'] ?? null;
        $status = $validated['status'] ?? '';
        $view = $validated['view'] ?? 'active';
        abort_if($view === 'deleted', 404);

        $users = User::query()
            ->with([
                'position:id,name,department_id,is_active',
                'position.department:id,name',
                'departmentAccessScopes:id,name,code',
                'roles:id,name,slug',
                'roles.permissions:id,name,slug',
            ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->whereLike('name', "%{$search}%")
                        ->orWhereLike('email', "%{$search}%")
                        ->orWhereHas('position', fn ($position) => $position->whereLike('name', "%{$search}%"))
                        ->orWhereHas('roles', fn ($roles) => $roles->whereLike('name', "%{$search}%"))
                        ->orWhereHas('roles.permissions', fn ($permissions) => $permissions->whereLike('name', "%{$search}%")->orWhereLike('slug', "%{$search}%"));
                });
            })
            ->when($department, fn ($query) => $query->where(fn ($query) => $query
                ->whereHas('position.department', fn ($departments) => $departments->whereKey($department))
                ->orWhereHas('departmentAccessScopes', fn ($departments) => $departments->whereKey($department))))
            ->when($roleId, fn ($query) => $query->whereHas('roles', fn ($roles) => $roles->whereKey($roleId)))
            ->when($status !== '', fn ($query) => $query->where('is_active', $status === 'active'))
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString()
            ->through(function (User $user) {
                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'department' => $user->position?->department->name
                        ?? ($user->hasRole('super_admin') ? $user->departmentAccessScopes->first()->name ?? null : null),
                    'position' => $this->positionTitle($user),
                    'roles' => $user->roles->map(fn ($role) => [
                        'id' => $role->id,
                        'name' => config('rbac.business_roles.'.$role->slug.'.name', $role->name),
                        'slug' => $role->slug,
                    ])->values()->all(),
                    'is_active' => $user->is_active,
                    'restoration_review_required' => (bool) $user->restoration_review_required,
                    'is_email_verified' => $user->email_verified_at !== null,
                    'access' => $user->moduleAccessSummary(),
                    'last_active_at' => null,
                    'can_update' => Gate::allows('update', $user) && Gate::allows('assignRoles', $user),
                    'can_reset_password' => Gate::allows('resetPassword', $user),
                    'can_deactivate' => $user->is_active && Gate::allows('deactivate', $user),
                    'can_reactivate' => ! $user->is_active && Gate::allows('reactivate', $user),
                    'restoration_access_issues' => $user->restoration_review_required
                        ? $user->restorationAccessReviewIssues()
                        : [],
                    'created_at' => $user->created_at,
                ];
            });

        $canCreate = $request->user()?->can('create', User::class) ?? false;
        $viewer = $request->user();
        $canResetPassword = $viewer instanceof User
            && $viewer->is_active
            && $viewer->hasRole('super_admin')
            && $viewer->hasPermission('users.update');

        return Inertia::render('settings/users/index', [
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'filterRoles' => Role::query()->orderBy('name')->get(['id', 'name']),
            'canCreate' => $canCreate,
            'canResetPassword' => $canResetPassword,
            'users' => $users,
            'filters' => [
                'search' => $search,
                'department' => (string) ($department ?? ''),
                'role' => (string) ($roleId ?? ''),
                'status' => $status,
                'view' => $view,
            ],
        ]);
    }

    /** Set a temporary password for an eligible employee account. */
    public function resetPassword(AdministrativePasswordResetRequest $request, User $user, AdministrativePasswordResetService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $validated = $request->validated();
        abort_unless(is_string($validated['password'] ?? null) && is_string($validated['current_password'] ?? null), 422);

        $service->reset($actor, $user, $validated['password'], $validated['current_password'], $request);

        return back()->with('status', 'Password pengguna berhasil direset. Sampaikan password sementara melalui saluran internal yang aman.');
    }

    /**
     * Store a newly created employee account.
     */
    public function store(StoreEmployeeRequest $request, AuditLogService $auditLogService, PositionManagementService $positions): RedirectResponse
    {
        $data = $request->validated();
        $creator = $request->user();
        abort_unless($creator instanceof User, 401);

        $user = DB::transaction(function () use ($data, $creator, $request, $auditLogService, $positions) {
            $role = Role::query()->where('slug', $data['role_slug'])->lockForUpdate()->firstOrFail();
            abort_unless(in_array($role->slug, array_keys(config('rbac.business_roles', [])), true), 422);

            $position = null;
            if (filled($data['department_id'] ?? null) && filled($data['position'] ?? null)) {
                $position = $positions->resolve((int) $data['department_id'], $data['position']);
            }

            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            $user->forceFill([
                'position_id' => $position?->id,
                'position_title' => $position === null ? ($data['position'] ?? null) : null,
                'is_active' => true,
                'created_by' => $creator->id,
                'must_change_password_at' => now(),
            ])->save();

            $user->roles()->sync([$role->id]);
            if ($role->slug !== 'super_admin') {
                $user->configureModuleAccess($data['module_access']);
            }
            if ($role->slug === 'admin') {
                $user->departmentAccessScopes()->sync($data['department_access']);
            } elseif ($role->slug === 'super_admin' && $position === null && filled($data['department_id'] ?? null)) {
                $user->departmentAccessScopes()->sync([(int) $data['department_id']]);
            }

            $auditLogService->recordUserAction(
                subject: $user,
                actor: $creator,
                action: 'user.created',
                newValues: [
                    'name' => $user->name,
                    'email' => $user->email,
                    'position_id' => $user->position_id,
                    'position_title' => $user->position_title,
                    'role_ids' => $user->roles()
                        ->pluck('roles.id')
                        ->map(fn ($id) => (int) $id)
                        ->sort()
                        ->values()
                        ->all(),
                    'is_active' => $user->is_active,
                    'module_access_configured' => $role->slug !== 'super_admin',
                    'module_access' => $role->slug === 'super_admin' ? null : $user->moduleAccessModules(),
                    'department_access' => $role->slug === 'admin' ? $user->departmentAccessIds() : [],
                ],
                request: $request,
            );

            return $user;
        });

        $emailVerificationEnabled = (bool) config('fortify.email_verification_enabled', true);
        if ($emailVerificationEnabled) {
            $user->sendEmailVerificationNotification();
        }

        return to_route('settings.users.show', $user)->with(
            'status',
            $emailVerificationEnabled
                ? 'Akun dibuat. Pengguna perlu memverifikasi email sebelum login dan mengganti password awal.'
                : 'Akun dapat digunakan setelah dibuat. Password awal tidak dikirim melalui email dan wajib diganti pada login pertama.'
        );
    }

    /**
     * Display the specified user's details.
     */
    public function show(User $user): Response
    {
        Gate::authorize('view', $user);

        $user->load([
            'position:id,name,department_id,is_active',
            'position.department:id,name',
            'departmentAccessScopes:id,name,code',
            'roles:id,name,slug',
            'creator:id,name,email',
        ]);

        return Inertia::render('settings/users/show', [
            ...$this->options(),
            'canUpdate' => Gate::allows('update', $user) && Gate::allows('assignRoles', $user),
            'canDeactivate' => Gate::allows('deactivate', $user),
            'canReactivate' => Gate::allows('reactivate', $user),
            'restorationReviewRequired' => (bool) $user->restoration_review_required,
            'restorationAccessIssues' => $user->restoration_review_required
                ? $user->restorationAccessReviewIssues()
                : [],
            'employee' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'department' => $user->position?->department->name
                    ?? ($user->hasRole('super_admin') ? $user->departmentAccessScopes->first()->name ?? null : null),
                'position' => $this->positionTitle($user),
                'position_id' => $user->position_id,
                'department_id' => $user->position->department_id
                    ?? ($user->hasRole('super_admin') ? $user->departmentAccessScopes->first()->id ?? null : null),
                'roles' => $user->roles->map(fn ($role) => [
                    'id' => $role->id,
                    'name' => config('rbac.business_roles.'.$role->slug.'.name', $role->name),
                    'slug' => $role->slug,
                ])->values()->all(),
                'role_slug' => $user->roles->count() === 1 && in_array($user->roles->first()->slug, array_keys(config('rbac.business_roles', [])), true)
                    ? $user->roles->first()->slug
                    : null,
                'has_legacy_role_assignment' => $user->roles->contains(fn ($role): bool => ! in_array($role->slug, array_keys(config('rbac.business_roles', [])), true)),
                'module_access_configured' => (bool) $user->module_access_configured,
                'module_access' => $user->module_access_configured ? $user->moduleAccessModules() : [],
                'department_access' => $user->departmentAccessScopes()->pluck('departments.id')->map(fn ($id): int => (int) $id)->sort()->values()->all(),
                'is_active' => $user->is_active,
                'is_email_verified' => $user->email_verified_at !== null,
                'creator' => $user->creator ? [
                    'id' => $user->creator->id,
                    'name' => $user->creator->name,
                    'email' => $user->creator->email,
                ] : null,
                'created_at' => $user->created_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Update an employee and record the changes.
     */
    public function update(UpdateEmployeeRequest $request, User $user, AuditLogService $auditLogService, PositionManagementService $positions): RedirectResponse
    {
        $data = $request->validated();

        $emailChanged = false;

        DB::transaction(function () use ($user, $data, $request, $auditLogService, $positions, &$emailChanged) {
            $user = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $oldRoleIds = $user->roles()->pluck('roles.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $oldRoleSlugs = $user->roles()->orderBy('slug')->pluck('slug')->all();
            $oldDepartmentId = $user->position_id === null
                ? null
                : Position::query()->whereKey($user->position_id)->value('department_id');
            $oldValues = [
                'name' => $user->name,
                'email' => $user->email,
                'department_id' => $oldDepartmentId === null ? null : (int) $oldDepartmentId,
                'position_id' => $user->position_id === null ? null : (int) $user->position_id,
                'position_title' => $this->positionTitle($user),
                'role_ids' => $oldRoleIds,
                'module_access_configured' => (bool) $user->module_access_configured,
                'module_access' => $user->module_access_configured
                    ? $user->moduleAccessModules()
                    : null,
                'department_access' => $user->departmentAccessScopes()->pluck('departments.id')->map(fn ($id): int => (int) $id)->all(),
            ];

            $emailChanged = $user->email !== $data['email'];
            $position = filled($data['department_id'] ?? null) && filled($data['position'] ?? null)
                ? $positions->resolve((int) $data['department_id'], $data['position'])
                : null;
            $positionChanged = $user->position_id !== $position?->id
                || $user->position_title !== ($position === null ? ($data['position'] ?? null) : null);
            $roleChanged = false;
            if (is_string($data['role_slug'] ?? null) && $data['role_slug'] !== '') {
                $selectedRole = Role::query()->where('slug', $data['role_slug'])->lockForUpdate()->firstOrFail();
                abort_unless(in_array($selectedRole->slug, array_keys(config('rbac.business_roles', [])), true), 422);
                $roleChanged = count($oldRoleSlugs) !== 1 || $oldRoleSlugs[0] !== $selectedRole->slug;
                if ($roleChanged) {
                    $user->roles()->sync([$selectedRole->id]);
                }
            }

            $effectiveRole = is_string($data['role_slug'] ?? null) && $data['role_slug'] !== ''
                ? $data['role_slug']
                : ($oldRoleSlugs[0] ?? null);

            $newDepartmentId = $position?->department_id === null ? null : (int) $position->department_id;
            $departmentChanged = ($oldDepartmentId === null ? null : (int) $oldDepartmentId) !== $newDepartmentId;
            if ($departmentChanged && ! in_array($data['department_transfer_reviewed'] ?? false, [true, 1, '1'], true)) {
                throw ValidationException::withMessages([
                    'department_transfer_reviewed' => 'Tinjau dan konfirmasi ringkasan perubahan Department dan akses modul sebelum menyimpan.',
                ]);
            }

            if ($departmentChanged && in_array($effectiveRole, ['admin', 'user'], true)) {
                $departmentCode = $newDepartmentId === null
                    ? null
                    : Department::query()->whereKey($newDepartmentId)->where('is_active', true)->value('code');
                $departmentModules = config('rbac.department_modules', []);
                $targetModule = is_string($departmentCode) && is_array($departmentModules)
                    ? ($departmentModules[$departmentCode] ?? null)
                    : null;
                $selectedModules = is_array($data['module_access'] ?? null) ? $data['module_access'] : [];
                $moduleOmissionConfirmed = in_array($data['department_module_omission_confirmed'] ?? false, [true, 1, '1'], true);

                if ((! is_string($targetModule) || ! in_array($targetModule, $selectedModules, true)) && ! $moduleOmissionConfirmed) {
                    throw ValidationException::withMessages([
                        'department_module_omission_confirmed' => 'Konfirmasi secara eksplisit jika modul Department baru tidak akan diberikan kepada pengguna.',
                    ]);
                }
            }

            $moduleAccessChanged = array_key_exists('module_access', $data)
                && (! $user->module_access_configured || $user->moduleAccessModules() !== $data['module_access']);
            if ($moduleAccessChanged) {
                $user->configureModuleAccess($data['module_access']);
            }

            $oldDepartmentAccess = $user->departmentAccessScopes()->pluck('departments.id')->map(fn ($id): int => (int) $id)->sort()->values()->all();
            $newDepartmentAccess = $effectiveRole === 'admin'
                ? array_map('intval', $data['department_access'] ?? [])
                : [];
            sort($newDepartmentAccess);
            $departmentAccessChanged = $oldDepartmentAccess !== $newDepartmentAccess;
            if ($effectiveRole === 'admin' && array_key_exists('department_access', $data)) {
                $user->departmentAccessScopes()->sync($newDepartmentAccess);
            } elseif ($effectiveRole !== 'admin' && $oldDepartmentAccess !== []) {
                $user->departmentAccessScopes()->sync([]);
            }

            $accessChanged = $roleChanged || $positionChanged || $moduleAccessChanged || $departmentAccessChanged;

            $user->forceFill([
                'name' => $data['name'],
                'email' => $data['email'],
                'position_id' => $position?->id,
                'position_title' => $position === null ? ($data['position'] ?? null) : null,
                'email_verified_at' => $emailChanged ? null : $user->email_verified_at,
                'session_version' => $user->session_version + ($accessChanged ? 1 : 0),
                'remember_token' => $accessChanged ? Str::random(60) : $user->remember_token,
            ])->save();

            $newValues = [
                'name' => $user->name,
                'email' => $user->email,
                'department_id' => $position?->department_id === null ? null : (int) $position->department_id,
                'position_id' => $user->position_id === null ? null : (int) $user->position_id,
                'position_title' => $this->positionTitle($user),
                'role_ids' => $user->roles()
                    ->pluck('roles.id')
                    ->map(fn ($id) => (int) $id)
                    ->sort()
                    ->values()
                    ->all(),
                'module_access_configured' => (bool) $user->module_access_configured,
                'module_access' => $user->module_access_configured ? $user->moduleAccessModules() : null,
                'department_access' => $user->departmentAccessScopes()->pluck('departments.id')->map(fn ($id): int => (int) $id)->sort()->values()->all(),
            ];

            $changedOldValues = [];
            $changedNewValues = [];

            foreach ($oldValues as $field => $oldValue) {
                if ($oldValue !== $newValues[$field]) {
                    $changedOldValues[$field] = $oldValue;
                    $changedNewValues[$field] = $newValues[$field];
                }
            }

            if ($changedOldValues !== []) {
                $auditLogService->recordUserAction(
                    subject: $user,
                    actor: $request->user(),
                    action: 'user.updated',
                    oldValues: $changedOldValues,
                    newValues: $changedNewValues,
                    request: $request,
                );
            }

        });

        $user->refresh();

        if ($emailChanged && config('fortify.email_verification_enabled', true)) {
            $user->sendEmailVerificationNotification();
        }

        return back()->with(
            'status',
            'Data karyawan berhasil diperbarui.'
        );
    }

    /**
     * Deactivate an employee and record the action.
     */
    public function deactivate(User $user, Request $request, AuditLogService $auditLogService): RedirectResponse
    {
        $deactivated = DB::transaction(function () use ($user, $request, $auditLogService): bool {
            $employee = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            Gate::authorize('deactivate', $employee);

            if (! $employee->is_active) {
                return false;
            }

            $oldStatus = (bool) $employee->is_active;

            $employee->forceFill([
                'is_active' => false,
                'session_version' => $employee->session_version + 1,
                'remember_token' => Str::random(60),
            ])->save();

            $broker = PasswordFacade::broker(config('fortify.passwords'));
            if (! $broker instanceof PasswordBroker) {
                throw new \LogicException('Password broker does not support token revocation.');
            }
            $broker->deleteToken($employee);

            $auditLogService->recordUserAction(
                subject: $employee,
                actor: $request->user(),
                action: 'user.deactivated',
                oldValues: [
                    'is_active' => $oldStatus,
                ],
                newValues: [
                    'is_active' => false,
                ],
                request: $request,
            );

            return true;
        });

        if (! $deactivated) {
            return back()->with(
                'status',
                'Akun karyawan sudah dalam keadaan nonaktif.'
            );
        }

        return back()->with(
            'status',
            'Akun karyawan berhasil dinonaktifkan.'
        );
    }

    /**
     * Reactivate an employee and record the action.
     */
    public function reactivate(User $user, Request $request, AuditLogService $auditLogService): RedirectResponse
    {
        $actor = $request->user();
        $reactivated = DB::transaction(function () use ($user, $request, $auditLogService, $actor): bool {
            $employee = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            if ($employee->restoration_review_required && $employee->restorationAccessReviewIssues() !== []) {
                if ($actor instanceof User
                    && Gate::forUser($actor)->allows('view', $employee)
                    && Gate::forUser($actor)->allows('update', $employee)
                    && Gate::forUser($actor)->allows('assignRoles', $employee)) {
                    throw ValidationException::withMessages([
                        'restoration_access' => implode(' ', $employee->restorationAccessReviewIssues()),
                    ]);
                }
            }

            Gate::authorize('reactivate', $employee);

            if ($employee->is_active) {
                return false;
            }

            $oldStatus = (bool) $employee->is_active;

            $employee->forceFill([
                'is_active' => true,
                'restoration_review_required' => false,
            ])->save();

            $auditLogService->recordUserAction(
                subject: $employee,
                actor: $request->user(),
                action: 'user.reactivated',
                oldValues: [
                    'is_active' => $oldStatus,
                ],
                newValues: [
                    'is_active' => true,
                ],
                request: $request,
            );

            return true;
        });

        if (! $reactivated) {
            return back()->with(
                'status',
                'Akun karyawan sudah dalam keadaan aktif.'
            );
        }

        return back()->with(
            'status',
            'Akun karyawan berhasil diaktifkan kembali.'
        );
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        $moduleOptions = [];
        $moduleDefinitions = config('module_access.modules', []);
        if (is_array($moduleDefinitions)) {
            foreach ($moduleDefinitions as $key => $module) {
                if (! is_string($key) || ! is_array($module) || ! is_string($module['label'] ?? null)) {
                    continue;
                }
                $moduleOptions[] = [
                    'key' => $key,
                    'label' => $module['label'],
                    'description' => is_string($module['description'] ?? null) ? $module['description'] : '',
                    'available' => ($module['available'] ?? false) === true,
                ];
            }
        }
        $businessRoleDefinitions = config('rbac.business_roles', []);
        $existingRoles = Role::query()->whereIn('slug', array_keys(is_array($businessRoleDefinitions) ? $businessRoleDefinitions : []))->get()->keyBy('slug');
        $roles = [];
        foreach (['super_admin', 'admin', 'user'] as $slug) {
            $definition = config('rbac.business_roles.'.$slug, []);
            if (! is_array($definition)) {
                continue;
            }

            $role = $existingRoles->get($slug);
            $roles[] = [
                'id' => $role instanceof Role ? $role->id : null,
                'slug' => $slug,
                'name' => is_string($definition['name'] ?? null) ? $definition['name'] : $slug,
                'available' => $role instanceof Role,
            ];
        }

        return [
            'emailVerificationEnabled' => (bool) config('fortify.email_verification_enabled', true),
            'departments' => Department::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code'])->map(function (Department $department): array {
                $departmentModules = config('rbac.department_modules', []);

                return [
                    'id' => $department->id,
                    'name' => $department->name,
                    'code' => $department->code,
                    'module' => is_array($departmentModules) ? ($departmentModules[$department->code] ?? null) : null,
                ];
            }),
            'roles' => $roles,
            'modules' => $moduleOptions,
            'passwordRules' => $this->passwordRulesDescription(),
        ];
    }

    private function passwordRulesDescription(): string
    {
        $rules = Password::defaults()->toPasswordRulesString();
        preg_match('/minlength:\\s*(\\d+)/', $rules, $minimumMatch);
        preg_match('/maxlength:\\s*(\\d+)/', $rules, $maximumMatch);

        $requirements = [];
        foreach ([
            'lower' => 'huruf kecil',
            'upper' => 'huruf besar',
            'digit' => 'angka',
            'special' => 'simbol',
        ] as $rule => $label) {
            if (str_contains($rules, 'required: '.$rule)) {
                $requirements[] = $label;
            }
        }

        $description = 'Password harus terdiri dari minimal '.($minimumMatch[1] ?? '8').' karakter';
        if (isset($maximumMatch[1])) {
            $description .= ' dan maksimal '.$maximumMatch[1].' karakter';
        }
        if ($requirements !== []) {
            $description .= ', serta mengandung '.implode(', ', $requirements);
        }

        return $description.'.';
    }

    private function positionTitle(User $user): ?string
    {
        $position = $user->getRelationValue('position');

        return $position instanceof Position ? $position->name : $user->position_title;
    }
}

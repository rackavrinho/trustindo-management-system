<?php

namespace App\Http\Controllers;

use App\Http\Requests\Employees\StoreEmployeeRequest;
use App\Http\Requests\Employees\UpdateEmployeeRequest;
use App\Models\Department;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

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
        ]);

        $search = trim((string) ($validated['search'] ?? ''));
        $department = $validated['department'] ?? null;
        $roleId = $validated['role'] ?? null;
        $status = $validated['status'] ?? '';

        $users = User::query()
            ->with([
                'position:id,name,department_id',
                'position.department:id,name',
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
            ->when($department, fn ($query) => $query->whereHas('position.department', fn ($departments) => $departments->whereKey($department)))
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
                    'department' => $user->position?->department?->name,
                    'position' => $user->position?->name,
                    'roles' => $user->roles->map(fn ($role) => [
                        'id' => $role->id,
                        'name' => $role->name,
                        'slug' => $role->slug,
                    ])->values()->all(),
                    'is_active' => $user->is_active,
                    'is_email_verified' => $user->email_verified_at !== null,
                    'access' => $user->moduleAccessSummary(),
                    'last_active_at' => null,
                    'can_update' => Gate::allows('update', $user) && Gate::allows('assignRoles', $user),
                    'can_deactivate' => $user->is_active
                        ? Gate::allows('deactivate', $user)
                        : Gate::allows('reactivate', $user),
                    'created_at' => $user->created_at,
                ];
            });

        $canCreate = $request->user()?->can('create', User::class) ?? false;

        return Inertia::render('settings/users/index', [
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'filterRoles' => Role::query()->orderBy('name')->get(['id', 'name']),
            'canCreate' => $canCreate,
            'createOptions' => $canCreate ? $this->options() : null,
            'users' => $users,
            'filters' => [
                'search' => $search,
                'department' => (string) ($department ?? ''),
                'role' => (string) ($roleId ?? ''),
                'status' => $status,
            ],
        ]);
    }

    /**
     * Store a newly created employee account.
     */
    public function store(StoreEmployeeRequest $request, AuditLogService $auditLogService): RedirectResponse
    {
        $data = $request->validated();
        $creatorId = $request->user()->id;

        $user = DB::transaction(function () use ($data, $creatorId, $request, $auditLogService) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Str::random(64),
            ]);

            $user->forceFill([
                'position_id' => $data['position_id'],
                'is_active' => true,
                'created_by' => $creatorId,
            ])->save();

            $user->roles()->sync($data['role_ids']);
            $user->configureModuleAccess($data['module_access']);

            $auditLogService->recordUserAction(
                subject: $user,
                actor: $request->user(),
                action: 'user.created',
                newValues: [
                    'name' => $user->name,
                    'email' => $user->email,
                    'position_id' => $user->position_id,
                    'role_ids' => $user->roles()
                        ->pluck('roles.id')
                        ->map(fn ($id) => (int) $id)
                        ->sort()
                        ->values()
                        ->all(),
                    'is_active' => $user->is_active,
                    'module_access_configured' => true,
                    'module_access' => $user->moduleAccessModules(),
                ],
                request: $request,
            );

            return $user;
        });

        try {
            $status = Password::sendResetLink([
                'email' => $user->email,
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with(
                'warning',
                'Akun berhasil dibuat, tetapi pengiriman tautan pengaturan password gagal.'
            );
        }

        if ($status !== Password::ResetLinkSent) {
            return back()->with(
                'warning',
                'Akun berhasil dibuat, tetapi tautan pengaturan password belum dapat dikirim.'
            );
        }

        return back()->with(
            'status',
            'Akun berhasil dibuat. Tautan pengaturan password telah diproses.'
        );
    }

    /**
     * Display the specified user's details.
     */
    public function show(User $user): Response
    {
        Gate::authorize('view', $user);

        $user->load([
            'position:id,name,department_id',
            'position.department:id,name',
            'roles:id,name,slug',
            'creator:id,name,email',
        ]);

        return Inertia::render('settings/users/show', [
            ...$this->options(),
            'canUpdate' => Gate::allows('update', $user) && Gate::allows('assignRoles', $user),
            'canDeactivate' => Gate::allows('deactivate', $user),
            'canReactivate' => Gate::allows('reactivate', $user),
            'employee' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'department' => $user->position?->department?->name,
                'position' => $user->position?->name,
                'position_id' => $user->position_id,
                'department_id' => $user->position?->department_id,
                'roles' => $user->roles->map(fn ($role) => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'slug' => $role->slug,
                ])->values()->all(),
                'module_access_configured' => (bool) $user->module_access_configured,
                'module_access' => $user->moduleAccessModules(),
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
    public function update(UpdateEmployeeRequest $request, User $user, AuditLogService $auditLogService): RedirectResponse
    {
        $data = $request->validated();

        $emailChanged = DB::transaction(function () use ($user, $data, $request, $auditLogService) {
            $user->refresh();

            $moduleAccessAction = $data['module_access_action'] ?? null;

            $oldValues = [
                'name' => $user->name,
                'email' => $user->email,
                'position_id' => $user->position_id === null ? null : (int) $user->position_id,
                'role_ids' => $user->roles()
                    ->pluck('roles.id')
                    ->map(fn ($id) => (int) $id)
                    ->sort()
                    ->values()
                    ->all(),
                'module_access_configured' => (bool) $user->module_access_configured,
                'module_access' => $user->module_access_configured
                    ? $user->moduleAccessModules()
                    : null,
            ];

            $emailChanged = $user->email !== $data['email'];

            $user->forceFill([
                'name' => $data['name'],
                'email' => $data['email'],
                'position_id' => $data['position_id'],
                'email_verified_at' => $emailChanged
                    ? null
                    : $user->email_verified_at,
            ])->save();

            $user->roles()->sync($data['role_ids']);

            if (is_string($moduleAccessAction)) {
                $user->configureModuleAccess($data['module_access']);
            }

            $newValues = [
                'name' => $user->name,
                'email' => $user->email,
                'position_id' => $user->position_id === null ? null : (int) $user->position_id,
                'role_ids' => $user->roles()
                    ->pluck('roles.id')
                    ->map(fn ($id) => (int) $id)
                    ->sort()
                    ->values()
                    ->all(),
                'module_access_configured' => (bool) $user->module_access_configured,
                'module_access' => is_string($moduleAccessAction)
                    ? $user->moduleAccessModules()
                    : $oldValues['module_access'],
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

            return $emailChanged;
        });

        if ($emailChanged) {
            try {
                $user->sendEmailVerificationNotification();
            } catch (Throwable $exception) {
                report($exception);

                return back()->with(
                    'warning',
                    'Data karyawan berhasil diperbarui, tetapi email verifikasi belum terkirim.'
                );
            }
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

            $broker = Password::broker(config('fortify.passwords'));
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
        $reactivated = DB::transaction(function () use ($user, $request, $auditLogService): bool {
            $employee = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            Gate::authorize('reactivate', $employee);

            if ($employee->is_active) {
                return false;
            }

            $oldStatus = (bool) $employee->is_active;

            $employee->forceFill([
                'is_active' => true,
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
        return [
            'departments' => Department::query()->where('is_active', true)->get(['id', 'name']),
            'positions' => Position::query()->where('is_active', true)->get(['id', 'name', 'department_id']),
            'roles' => Role::query()->where('is_system', false)->where('slug', '!=', 'super_admin')->get(['id', 'name']),
            'moduleAccessModules' => $this->moduleAccessOptions(),
        ];
    }

    /** @return list<array{key: string, label: string, description: string, available: bool}> */
    private function moduleAccessOptions(): array
    {
        $configuredModules = config('module_access.modules', []);

        if (! is_array($configuredModules)) {
            return [];
        }

        $options = [];

        foreach ($configuredModules as $key => $module) {
            if (! is_string($key) || ! is_array($module)) {
                continue;
            }

            $label = $module['label'] ?? null;
            $description = $module['description'] ?? null;
            $available = $module['available'] ?? null;

            if (! is_string($label) || ! is_string($description) || ! is_bool($available)) {
                continue;
            }

            $options[] = [
                'key' => $key,
                'label' => $label,
                'description' => $description,
                'available' => $available,
            ];
        }

        return $options;
    }
}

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
    /**
     * Display a paginated list of users.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $search = trim((string) ($validated['search'] ?? ''));

        $users = User::query()
            ->select([
                'id',
                'name',
                'email',
                'position_id',
                'is_active',
                'email_verified_at',
                'created_at',
            ])
            ->with([
                'position:id,name,department_id',
                'position.department:id,name',
                'roles:id,name,slug',
            ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->whereLike('name', "%{$search}%")
                        ->orWhereLike('email', "%{$search}%");
                });
            })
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
                    'created_at' => $user->created_at,
                ];
            });

        return Inertia::render('settings/users/index', [
            ...$this->options(),
            'canCreate' => $request->user()?->can('create', User::class) ?? false,
            'users' => $users,
            'filters' => [
                'search' => $search,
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
        ];
    }
}

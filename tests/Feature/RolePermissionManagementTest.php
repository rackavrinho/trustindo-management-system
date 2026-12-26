<?php

use App\Models\Department;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use App\Services\PermissionCatalogService;
use App\Services\RolePermissionManagementService;
use Database\Seeders\RbacSeeder;
use Database\Seeders\WorkspaceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

function roleManagementActor(): array
{
    $actor = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $superAdmin = Role::query()->create(['name' => 'Super Admin', 'slug' => 'super_admin', 'is_system' => true]);
    $actor->roles()->attach($superAdmin);
    $protected = config('rbac.protected_super_admin_permissions');
    foreach (array_unique([...$protected, 'customers.view', 'medical_records.view']) as $slug) {
        $permission = Permission::query()->firstOrCreate(['slug' => $slug], ['name' => $slug, 'module' => 'test']);
        $superAdmin->permissions()->syncWithoutDetaching([$permission->id]);
    }

    return [$actor, $superAdmin];
}

it('removes the Role Management page and rejects direct editor endpoint requests', function (): void {
    [$actor] = roleManagementActor();
    $this->actingAs($actor)->get('/settings/roles')->assertNotFound();
    $this->get('/settings/roles/admin')->assertNotFound();
    $this->put('/settings/roles/admin', [
        'permission_version' => 1,
        'permission_slugs' => ['customers.view'],
    ])->assertNotFound();
});

it('updates internal role grants transactionally, invalidates affected sessions, and audits identifiers', function (): void {
    [$actor] = roleManagementActor();
    $admin = Role::query()->create(['name' => 'Administrator', 'slug' => 'admin']);
    $affected = User::factory()->create(['session_version' => 3]);
    $affected->roles()->attach($admin);
    Permission::query()->firstOrCreate(['slug' => 'customers.view'], ['name' => 'Lihat Customer', 'module' => 'customers']);

    $changed = app(RolePermissionManagementService::class)->update(
        role: $admin,
        expectedVersion: 1,
        permissionSlugs: ['customers.view'],
        actor: $actor,
        request: Request::create('/internal/rbac/roles/admin', 'PUT'),
    );

    expect($changed)->toBeTrue()
        ->and($admin->fresh()->permissions()->pluck('slug')->all())->toBe(['customers.view'])
        ->and($admin->fresh()->permission_version)->toBe(2)
        ->and($affected->fresh()->session_version)->toBe(4);
    $this->assertDatabaseHas('audit_logs', ['action' => 'role.permissions_updated', 'subject_id' => $admin->id]);
});

it('allows explicit Medical grants for Admin and rejects them for User', function (): void {
    [$actor] = roleManagementActor();
    $admin = Role::query()->create(['name' => 'Administrator', 'slug' => 'admin']);
    $user = Role::query()->create(['name' => 'User', 'slug' => 'user']);
    Permission::query()->firstOrCreate(['slug' => 'medical_records.view'], ['name' => 'Lihat Medical', 'module' => 'hr_ga']);
    $service = app(RolePermissionManagementService::class);
    $request = Request::create('/internal/rbac/roles/admin', 'PUT');

    expect($service->update($admin, 1, ['medical_records.view'], $actor, $request))->toBeTrue()
        ->and($admin->fresh()->permissions()->where('slug', 'medical_records.view')->exists())->toBeTrue()
        ->and(fn () => $service->update($user, 1, ['medical_records.view'], $actor, $request))
        ->toThrow(ValidationException::class);
    expect(fn () => $service->update($admin, 99, [], $actor, $request))
        ->toThrow(ValidationException::class);
});

it('seeds a limited operational User baseline only when the business role is first created', function (): void {
    app(RbacSeeder::class)->run();
    $userRole = Role::query()->where('slug', 'user')->firstOrFail();
    $baseline = $userRole->permissions()->pluck('permissions.slug')->all();

    expect($baseline)->toContain(
        'customers.view',
        'trucking_calculations.view',
        'vendor_quotations.view',
        'purchase_requests.create',
        'purchase_requests.submit',
        'qms.access',
        'problem_records.update',
    )
        ->and(count($baseline))->toBe(count(config('rbac.default_role_permissions.user')))
        ->and($baseline)->not->toContain(
            'purchase_requests.review', 'purchase_requests.approve', 'purchase_requests.reject',
            'purchase_requests.assign_department', 'medical_records.view', 'medical_records.create',
            'medical_records.update', 'roles.assign', 'users.create', 'settings.update',
        );
    expect(collect($baseline)->filter(fn (string $slug): bool => str_ends_with($slug, '.cross_department')
        || str_ends_with($slug, '.release')
        || str_ends_with($slug, '.assign_department')
        || str_contains($slug, 'status')))->toBeEmpty();

    $customGrant = Permission::query()->where('slug', 'quotations.release')->firstOrFail();
    $userRole->permissions()->attach($customGrant);
    app(RbacSeeder::class)->run();

    expect($userRole->fresh()->permissions()->where('permissions.slug', 'quotations.release')->exists())->toBeTrue();
});

it('adds only approved Medical view and create grants to existing Admin without removing grants', function (): void {
    $admin = Role::query()->create(['name' => 'Administrator', 'slug' => 'admin']);
    $existingPermission = Permission::query()->firstOrCreate(
        ['slug' => 'customers.view'],
        ['name' => 'Lihat Customer', 'module' => 'customers'],
    );
    $admin->permissions()->attach($existingPermission);

    app(RbacSeeder::class)->run();
    app(RbacSeeder::class)->run();

    $grants = $admin->fresh()->permissions()->pluck('slug')->all();
    expect($grants)->toContain('customers.view', 'medical_records.view', 'medical_records.create')
        ->not->toContain('medical_records.update')
        ->and(count($grants))->toBe(3);
});

it('maps only the confirmed Admin workflow grants in the fresh baseline', function (): void {
    app(RbacSeeder::class)->run();
    $superAdmin = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $admin = Role::query()->where('slug', 'admin')->firstOrFail();
    $user = Role::query()->where('slug', 'user')->firstOrFail();

    expect($superAdmin->permissions()->whereIn('slug', ['qms.access', 'internal_audits.view', 'problem_records.view'])->count())->toBe(3)
        ->and($superAdmin->permissions()->whereIn('slug', ['internal_audits.create', 'internal_audits.update', 'internal_audits.change_status', 'problem_records.create', 'problem_records.update', 'problem_records.change_status', 'problem_records.cross_department', 'medical_records.view'])->exists())->toBeFalse()
        ->and($admin->permissions()->whereIn('slug', [
            'purchase_requests.review', 'purchase_requests.approve', 'purchase_requests.reject',
            'problem_records.change_status', 'customer_invoices.accounting_view',
            'customer_invoices.operational_reconciliation_reference',
        ])->count())->toBe(6)
        ->and($admin->permissions()->whereIn('slug', ['medical_records.view', 'medical_records.create'])->count())->toBe(2)
        ->and($admin->permissions()->whereIn('slug', ['purchase_requests.assign_department', 'problem_records.cross_department', 'medical_records.update'])->exists())->toBeFalse()
        ->and($user->permissions()->whereIn('slug', [
            'purchase_requests.review', 'purchase_requests.approve', 'purchase_requests.reject',
            'problem_records.change_status',
        ])->exists())->toBeFalse();
    expect($user->permissions()->whereIn('slug', ['hr_ga.access', 'employees.view'])->count())->toBe(2)
        ->and($user->permissions()->whereIn('slug', ['employees.create', 'employees.update', 'attendance.view', 'leave.view', 'employee_trainings.view', 'company_assets.view', 'medical_records.view'])->exists())->toBeFalse();
});

it('maps every operational permission to a module and leaves only administrative permissions unmapped', function (): void {
    app(RbacSeeder::class)->run();
    $permissionModules = config('module_access.permission_modules', []);
    $unmapped = Permission::query()->pluck('slug')->filter(function (string $slug) use ($permissionModules): bool {
        return ! array_key_exists($slug, $permissionModules)
            && ! str_starts_with($slug, 'users.')
            && ! str_starts_with($slug, 'roles.')
            && ! str_starts_with($slug, 'audit_logs.')
            && ! str_starts_with($slug, 'settings.');
    })->values()->all();

    expect($unmapped)->toBeEmpty();
});

it('uses the shared User baseline with each account limited to its own module and Department', function (): void {
    app(RbacSeeder::class)->run();
    $role = Role::query()->where('slug', 'user')->firstOrFail();
    $dashboardPermission = Permission::query()->firstOrCreate(
        ['slug' => 'dashboard.view_department'],
        ['name' => 'Lihat dashboard departemen', 'module' => 'dashboard'],
    );
    $role->permissions()->attach($dashboardPermission);
    $sales = Department::query()->create(['code' => 'SALES', 'name' => 'Sales & Marketing', 'is_active' => true]);
    $purchasing = Department::query()->create(['code' => 'PURCHASING', 'name' => 'Purchasing', 'is_active' => true]);
    $salesPosition = Position::query()->create(['department_id' => $sales->id, 'code' => 'SALES-USER', 'name' => 'Sales User', 'is_active' => true]);
    $purchasingPosition = Position::query()->create(['department_id' => $purchasing->id, 'code' => 'PURCH-USER', 'name' => 'Purchasing User', 'is_active' => true]);
    $salesUser = User::factory()->create(['is_active' => true, 'position_id' => $salesPosition->id]);
    $salesUser->roles()->attach($role);
    $salesUser->configureModuleAccess(['sales']);
    $purchasingUser = User::factory()->create(['is_active' => true, 'position_id' => $purchasingPosition->id]);
    $purchasingUser->roles()->attach($role);
    $purchasingUser->configureModuleAccess(['purchasing']);

    $this->actingAs($salesUser)->get(route('sales.trucking.index'))->assertOk();
    $this->get(route('purchasing.vendor-quotations.index'))->assertForbidden();
    $this->actingAs($purchasingUser)->get(route('purchasing.vendor-quotations.index'))->assertOk();
    $this->get(route('sales.trucking.index'))->assertForbidden();
});

it('derives Inertia submenu capabilities from role grants and each user module allowlist', function (): void {
    app(RbacSeeder::class)->run();
    $role = Role::query()->where('slug', 'user')->firstOrFail();
    $sales = Department::query()->create(['code' => 'SALES', 'name' => 'Sales & Marketing', 'is_active' => true]);
    $position = Position::query()->create(['department_id' => $sales->id, 'code' => 'SALES-NAV', 'name' => 'Sales Navigation User', 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'position_id' => $position->id]);
    $user->roles()->attach($role);
    $user->configureModuleAccess(['sales', 'dashboard']);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.canManageUsers', false)
            ->where('auth.canViewDashboard', true)
            ->where('auth.canViewCustomers', true)
            ->where('auth.canViewTrucking', true)
            ->where('auth.canViewAiManager', false));

    $user->configureModuleAccess([]);
    $this->get(route('sales.trucking.index'))->assertForbidden();
});

it('fails business-role permissions closed outside each user module allowlist', function (): void {
    $role = Role::query()->create(['name' => 'Admin', 'slug' => 'admin']);
    foreach (['customers.view', 'suppliers.view', 'unmapped_feature.view'] as $slug) {
        $permission = Permission::query()->create(['name' => $slug, 'slug' => $slug, 'module' => 'test']);
        $role->permissions()->attach($permission);
    }
    $user = User::factory()->create(['is_active' => true]);
    $user->roles()->attach($role);
    $salesDepartment = Department::query()->create(['code' => 'SALES', 'name' => 'Sales', 'is_active' => true]);

    expect($user->hasPermission('customers.view'))->toBeFalse();
    $user->configureModuleAccess(['sales']);
    $user->departmentAccessScopes()->sync([$salesDepartment->id]);
    expect($user->fresh()->hasPermission('customers.view'))->toBeTrue()
        ->and($user->fresh()->hasPermission('suppliers.view'))->toBeFalse()
        ->and($user->fresh()->hasPermission('unmapped_feature.view'))->toBeFalse();
});

it('keeps the permission catalogue available to internal RBAC and provisioning code', function (): void {
    app(RbacSeeder::class)->run();
    app(WorkspaceSeeder::class)->run();
    $groups = app(PermissionCatalogService::class)->grouped();

    expect(count($groups))->toBeGreaterThan(100)
        ->and(collect($groups)->pluck('module')->contains('other'))->toBeFalse()
        ->and(collect($groups)->pluck('slug'))->toContain('dashboard.view_department');
});

it('keeps WorkspaceSeeder idempotent without overwriting existing permission metadata or role grants', function (): void {
    $seeder = app(WorkspaceSeeder::class);
    $seeder->run();

    $dashboardPermission = Permission::query()->where('slug', 'dashboard.view_department')->firstOrFail();
    $dashboardPermission->forceFill([
        'name' => 'Existing dashboard permission label',
        'module' => 'dashboard',
        'description' => 'Existing dashboard permission description',
    ])->save();
    $permissionMetadataBefore = Permission::query()
        ->orderBy('id')
        ->get(['id', 'name', 'slug', 'module', 'description'])
        ->map(fn (Permission $permission): array => $permission->only(['id', 'name', 'slug', 'module', 'description']))
        ->all();

    expect(Role::query()->where('slug', 'pic')->exists())->toBeFalse();

    $pic = Role::query()->create(['name' => 'Legacy PIC', 'slug' => 'pic', 'is_system' => false]);
    $pic->permissions()->syncWithoutDetaching([$dashboardPermission->id]);
    $customersPermission = Permission::query()->where('slug', 'customers.view')->firstOrFail();
    $pic->permissions()->syncWithoutDetaching([$customersPermission->id]);

    $grantsBefore = DB::table('permission_role')
        ->orderBy('role_id')
        ->orderBy('permission_id')
        ->get(['role_id', 'permission_id'])
        ->map(fn (object $grant): array => [(int) $grant->role_id, (int) $grant->permission_id])
        ->all();

    $seeder->run();

    expect(Department::query()->count())->toBe(6)
        ->and(Position::query()->count())->toBe(0)
        ->and(Role::query()->where('slug', 'user')->count())->toBe(1)
        ->and(Role::query()->where('slug', 'pic')->count())->toBe(1)
        ->and(Role::query()->where('slug', 'user')->firstOrFail()->permissions()->pluck('permissions.slug')->sort()->values()->all())
        ->toBe(collect(config('rbac.default_role_permissions.user'))->sort()->values()->all())
        ->and($dashboardPermission->fresh()->name)->toBe('Existing dashboard permission label')
        ->and($dashboardPermission->fresh()->module)->toBe('dashboard')
        ->and($dashboardPermission->fresh()->description)->toBe('Existing dashboard permission description')
        ->and(Permission::query()
            ->orderBy('id')
            ->get(['id', 'name', 'slug', 'module', 'description'])
            ->map(fn (Permission $permission): array => $permission->only(['id', 'name', 'slug', 'module', 'description']))
            ->all())->toBe($permissionMetadataBefore)
        ->and(DB::table('permission_role')
            ->orderBy('role_id')
            ->orderBy('permission_id')
            ->get(['role_id', 'permission_id'])
            ->map(fn (object $grant): array => [(int) $grant->role_id, (int) $grant->permission_id])
            ->all())->toBe($grantsBefore);
});

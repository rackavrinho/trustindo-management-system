<?php

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\DB;

const KAN102_QMS_SUPER_ADMIN_REVOKES = [
    'internal_audits.create',
    'internal_audits.update',
    'internal_audits.change_status',
    'internal_audits.cross_department',
    'problem_records.create',
    'problem_records.update',
    'problem_records.change_status',
    'problem_records.cross_department',
];

beforeEach(function (): void {
    app(RbacSeeder::class)->run();
});

it('dry-runs the approved delta without changing any grants', function (): void {
    $superAdmin = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $legacyPermissions = Permission::query()->whereIn('slug', KAN102_QMS_SUPER_ADMIN_REVOKES)->pluck('id');
    $superAdmin->permissions()->syncWithoutDetaching($legacyPermissions);
    $admin = Role::query()->where('slug', 'admin')->firstOrFail();
    $admin->permissions()->detach(Permission::query()->where('slug', 'quotations.release')->value('id'));
    $unrelatedGrant = Permission::query()->where('slug', 'customers.view')->firstOrFail();
    $before = DB::table('permission_role')->count();

    $this->artisan('rbac:kan102-grants')
        ->expectsOutputToContain('Mode: dry-run (no database writes)')
        ->expectsOutputToContain('To add: quotations.release')
        ->expectsOutputToContain('To revoke: '.implode(', ', KAN102_QMS_SUPER_ADMIN_REVOKES))
        ->expectsOutputToContain('Expected total after:')
        ->expectsOutputToContain('Dry-run complete; no database changes made.')
        ->assertSuccessful();

    expect(DB::table('permission_role')->count())->toBe($before)
        ->and($admin->fresh()->permissions()->whereKey($unrelatedGrant->id)->exists())->toBeTrue()
        ->and($admin->fresh()->permissions()->where('slug', 'quotations.release')->exists())->toBeFalse()
        ->and($superAdmin->fresh()->permissions()->whereIn('slug', KAN102_QMS_SUPER_ADMIN_REVOKES)->count())->toBe(8);
});

it('adds only missing grants and is idempotent while retaining unrelated grants', function (): void {
    $roles = Role::query()->whereIn('slug', ['super_admin', 'admin', 'user'])->get()->keyBy('slug');
    $legacyPermissionIds = Permission::query()->whereIn('slug', KAN102_QMS_SUPER_ADMIN_REVOKES)->pluck('id');
    $roles['super_admin']->permissions()->syncWithoutDetaching($legacyPermissionIds);
    $roles['admin']->permissions()->syncWithoutDetaching($legacyPermissionIds);
    $roles['user']->permissions()->syncWithoutDetaching($legacyPermissionIds);
    $targets = [
        'super_admin' => 'qms.access',
        'admin' => 'quotations.release',
        'user' => 'employees.view',
    ];
    $addedPermissions = [];
    foreach ($targets as $roleSlug => $permissionSlug) {
        $permission = Permission::query()->where('slug', $permissionSlug)->firstOrFail();
        $roles[$roleSlug]->permissions()->detach($permission->id);
        $addedPermissions[$roleSlug] = $permission;
    }
    $unrelated = Permission::query()->where('slug', 'customers.view')->firstOrFail();
    $roles['admin']->permissions()->syncWithoutDetaching([$unrelated->id]);
    $adminSlugsBefore = $roles['admin']->permissions()->orderBy('slug')->pluck('slug')->all();
    $userSlugsBefore = $roles['user']->permissions()->orderBy('slug')->pluck('slug')->all();
    sort($adminSlugsBefore);
    sort($userSlugsBefore);
    $countBefore = DB::table('permission_role')->count();

    $this->artisan('rbac:kan102-grants --apply')
        ->expectsConfirmation('Apply 3 addition(s) and 8 revocation(s) to database '.DB::selectOne('select current_database() as name')->name.'?', 'yes')
        ->expectsOutputToContain('Applied 3 addition(s) and 8 revocation(s); unrelated grants were preserved.')
        ->assertSuccessful();

    expect(DB::table('permission_role')->count())->toBe($countBefore + 3 - 8);
    foreach ($targets as $roleSlug => $_permissionSlug) {
        expect($roles[$roleSlug]->fresh()->permissions()->whereKey($addedPermissions[$roleSlug]->id)->exists())->toBeTrue();
    }
    expect($roles['admin']->fresh()->permissions()->whereKey($unrelated->id)->exists())->toBeTrue();
    $adminSlugsAfter = $roles['admin']->fresh()->permissions()->pluck('slug')->all();
    $expectedAdminSlugs = array_values(array_unique([...$adminSlugsBefore, 'quotations.release']));
    $userSlugsAfter = $roles['user']->fresh()->permissions()->pluck('slug')->all();
    $expectedUserSlugs = array_values(array_unique([...$userSlugsBefore, 'employees.view']));
    sort($adminSlugsAfter);
    sort($userSlugsAfter);
    sort($expectedAdminSlugs);
    sort($expectedUserSlugs);
    expect($roles['super_admin']->fresh()->permissions()->whereIn('slug', KAN102_QMS_SUPER_ADMIN_REVOKES)->exists())->toBeFalse()
        ->and($roles['super_admin']->fresh()->permissions()->whereIn('slug', ['qms.access', 'internal_audits.view', 'problem_records.view'])->count())->toBe(3)
        ->and($adminSlugsAfter)->toBe($expectedAdminSlugs)
        ->and($userSlugsAfter)->toBe($expectedUserSlugs);

    $countAfterFirstRun = DB::table('permission_role')->count();
    $this->artisan('rbac:kan102-grants --apply')
        ->expectsOutputToContain('All approved additions and revocations are already reconciled; no database changes made.')
        ->assertSuccessful();
    expect(DB::table('permission_role')->count())->toBe($countAfterFirstRun);
});

it('validates the complete permission catalog before any writes', function (): void {
    $user = Role::query()->where('slug', 'user')->firstOrFail();
    $permission = Permission::query()->where('slug', 'employees.view')->firstOrFail();
    DB::table('permission_role')->where('permission_id', $permission->id)->delete();
    $permission->delete();
    $countBefore = DB::table('permission_role')->count();

    $this->artisan('rbac:kan102-grants --apply')
        ->expectsOutputToContain('Missing permission: employees.view')
        ->assertExitCode(1);

    expect(DB::table('permission_role')->count())->toBe($countBefore)
        ->and($user->fresh()->permissions()->where('slug', 'employees.view')->exists())->toBeFalse();
});

it('rolls back grants inserted earlier in the transaction when a later grant fails', function (): void {
    $superAdmin = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $admin = Role::query()->where('slug', 'admin')->firstOrFail();
    $superAdminGrant = Permission::query()->where('slug', 'qms.access')->firstOrFail();
    $adminGrant = Permission::query()->where('slug', 'quotations.release')->firstOrFail();
    $legacyPermissions = Permission::query()->whereIn('slug', KAN102_QMS_SUPER_ADMIN_REVOKES)->pluck('id');
    $superAdmin->permissions()->syncWithoutDetaching($legacyPermissions);
    $superAdmin->permissions()->detach($superAdminGrant->id);
    $admin->permissions()->detach($adminGrant->id);

    $roleId = (int) $admin->id;
    $permissionId = (int) $adminGrant->id;
    DB::unprepared("CREATE FUNCTION test_fail_kan102_grant_insert() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF NEW.role_id = {$roleId} AND NEW.permission_id = {$permissionId} THEN RAISE EXCEPTION 'forced test failure'; END IF; RETURN NEW; END; \$\$");
    DB::unprepared('CREATE TRIGGER test_fail_kan102_grant_insert BEFORE INSERT ON permission_role FOR EACH ROW EXECUTE FUNCTION test_fail_kan102_grant_insert()');

    try {
        $this->artisan('rbac:kan102-grants --apply')
            ->expectsConfirmation('Apply 2 addition(s) and 8 revocation(s) to database '.DB::selectOne('select current_database() as name')->name.'?', 'yes')
            ->expectsOutputToContain('Grant update failed and the transaction was rolled back')
            ->assertExitCode(1);
    } finally {
        DB::unprepared('DROP TRIGGER IF EXISTS test_fail_kan102_grant_insert ON permission_role');
        DB::unprepared('DROP FUNCTION IF EXISTS test_fail_kan102_grant_insert()');
    }

    expect($superAdmin->fresh()->permissions()->whereKey($superAdminGrant->id)->exists())->toBeFalse()
        ->and($admin->fresh()->permissions()->whereKey($adminGrant->id)->exists())->toBeFalse()
        ->and($superAdmin->fresh()->permissions()->whereIn('slug', KAN102_QMS_SUPER_ADMIN_REVOKES)->count())->toBe(8);
});

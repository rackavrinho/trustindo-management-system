<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    $this->superRole = Role::create(['name' => 'Super Admin', 'slug' => 'super_admin']);
    $this->superRole->forceFill(['is_system' => true])->save();
    $this->adminRole = Role::create(['name' => 'Admin', 'slug' => 'admin']);
    $this->deletePermission = Permission::create(['name' => 'Deactivate Users', 'slug' => 'users.deactivate', 'module' => 'users']);
    $this->restorePermission = Permission::create(['name' => 'Reactivate Users', 'slug' => 'users.reactivate', 'module' => 'users']);
    $this->viewPermission = Permission::create(['name' => 'View Users', 'slug' => 'users.view', 'module' => 'users']);
    $updatePermission = Permission::create(['name' => 'Update Users', 'slug' => 'users.update', 'module' => 'users']);
    $assignPermission = Permission::create(['name' => 'Assign Roles', 'slug' => 'roles.assign', 'module' => 'users']);
    $this->superRole->permissions()->attach([
        $this->deletePermission->id,
        $this->restorePermission->id,
        $this->viewPermission->id,
        $updatePermission->id,
        $assignPermission->id,
    ]);
    $this->actor = User::factory()->create(['is_active' => true, 'password' => Hash::make('super-secret')]);
    $this->actor->roles()->attach($this->superRole->id);
    $this->target = User::factory()->create(['is_active' => true, 'password' => Hash::make('target-secret')]);
    $this->target->roles()->attach($this->adminRole->id);
});

function accountLifecyclePayload(string $password = 'super-secret'): array
{
    return ['current_password' => $password];
}

it('soft-deletes business accounts while preserving role links, history, and authentication invalidation markers', function (): void {
    DB::table('audit_logs')->insert([
        'actor_id' => $this->target->id,
        'subject_type' => User::class,
        'subject_id' => $this->target->id,
        'action' => 'user.updated',
        'old_values' => json_encode(['name' => 'Old']),
        'new_values' => json_encode(['name' => 'New']),
        'created_at' => now(),
    ]);
    $oldVersion = $this->target->session_version;
    $oldRememberToken = $this->target->remember_token;
    $resetToken = Password::broker()->createToken($this->target);

    $this->actingAs($this->actor)
        ->delete(route('settings.users.delete', $this->target), accountLifecyclePayload())
        ->assertRedirect(route('settings.users.index', ['view' => 'active']))
        ->assertSessionHasNoErrors();

    $trashed = User::withTrashed()->findOrFail($this->target->id);
    expect($trashed->trashed())->toBeTrue()
        ->and($trashed->is_active)->toBeFalse()
        ->and($trashed->session_version)->toBe($oldVersion + 1)
        ->and($trashed->remember_token)->not->toBe($oldRememberToken)
        ->and(Password::broker()->tokenExists($trashed, $resetToken))->toBeFalse()
        ->and($trashed->roles()->whereKey($this->adminRole->id)->exists())->toBeTrue();
    expect(User::query()->whereKey($this->target->id)->exists())->toBeFalse();
    $this->assertDatabaseHas('audit_logs', ['subject_id' => $this->target->id, 'action' => 'user.updated']);
    $this->assertDatabaseHas('audit_logs', ['subject_id' => $this->target->id, 'action' => 'user.soft_deleted']);
    expect(AuditLog::query()->where('action', 'user.updated')->firstOrFail()->actor->id)->toBe($this->target->id);
    $this->actingAs($trashed)->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();

    $userAccount = User::factory()->create(['is_active' => true]);
    $userAccount->roles()->attach($this->userRole = Role::create(['name' => 'User', 'slug' => 'user'])->id);
    $this->actingAs($this->actor)->delete(route('settings.users.delete', $userAccount), accountLifecyclePayload())->assertRedirect();
    expect(User::withTrashed()->findOrFail($userAccount->id)->trashed())->toBeTrue();
});

it('only deletes or restores an Admin or User through the Super Admin lifecycle permissions', function (): void {
    $role = Role::create(['name' => 'Finance Legacy', 'slug' => 'finance_legacy']);
    $legacy = User::factory()->create();
    $legacy->roles()->attach($role->id);

    $this->actingAs($this->actor)->delete(route('settings.users.delete', $legacy), accountLifecyclePayload())->assertForbidden();
    $this->assertDatabaseHas('users', ['id' => $legacy->id, 'deleted_at' => null]);

    $this->deletePermission->delete();
    $this->actingAs($this->actor)->delete(route('settings.users.delete', $this->target), accountLifecyclePayload())->assertForbidden();
    $this->assertDatabaseHas('users', ['id' => $this->target->id, 'deleted_at' => null]);
});

it('rejects guests, non-Super Admins, self deletion, Super Admin targets, and missing or incorrect confirmation passwords', function (): void {
    $this->delete(route('settings.users.delete', $this->target), accountLifecyclePayload())->assertRedirect(route('login'));
    $this->actingAs($this->actor)->delete(route('settings.users.delete', $this->target))->assertSessionHasErrors('current_password');
    $this->actingAs($this->actor)->delete(route('settings.users.delete', $this->target), accountLifecyclePayload('wrong-password'))->assertSessionHasErrors('current_password');
    $this->actingAs($this->actor)->delete(route('settings.users.delete', $this->actor), accountLifecyclePayload())->assertForbidden();

    $protected = User::factory()->create(['is_active' => true]);
    $protected->roles()->attach($this->superRole->id);
    $this->actingAs($this->actor)->delete(route('settings.users.delete', $protected), accountLifecyclePayload())->assertForbidden();

    $ordinaryRole = Role::create(['name' => 'User', 'slug' => 'user']);
    $ordinaryRole->permissions()->attach($this->deletePermission->id);
    $ordinary = User::factory()->create(['is_active' => true]);
    $ordinary->roles()->attach($ordinaryRole->id);
    $this->actingAs($ordinary)->delete(route('settings.users.delete', $this->target), accountLifecyclePayload())->assertForbidden();
});

it('separates active and deleted user lists and restores accounts as inactive without changing access assignments', function (): void {
    $department = Department::create(['code' => 'SALES', 'name' => 'Sales']);
    $this->target->forceFill(['position_title' => 'Direksi'])->save();
    $this->target->configureModuleAccess(['sales']);
    $this->target->departmentAccessScopes()->sync([$department->id]);
    $this->target->forceFill([
        'email_verified_at' => null,
        'two_factor_secret' => encrypt('secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
        'two_factor_confirmed_at' => now(),
    ])->save();
    $modules = DB::table('user_module_access')->where('user_id', $this->target->id)->pluck('module')->all();
    $scopes = DB::table('user_department_access')->where('user_id', $this->target->id)->pluck('department_id')->all();
    $twoFactorSecret = $this->target->two_factor_secret;
    $passwordHash = $this->target->password;
    $this->actingAs($this->actor)->delete(route('settings.users.delete', $this->target), accountLifecyclePayload())->assertRedirect();
    $this->actingAs($this->actor)->get(route('settings.users.index'))->assertOk()->assertInertia(fn ($page) => $page
        ->where('filters.view', 'active')
        ->where('users.data', fn ($users) => collect($users)->doesntContain(fn ($user) => $user['id'] === $this->target->id)));
    $this->actingAs($this->actor)->get(route('settings.users.index', ['view' => 'deleted']))->assertOk()->assertInertia(fn ($page) => $page
        ->where('filters.view', 'deleted')
        ->where('users.data.0.id', $this->target->id));

    $this->actingAs($this->actor)
        ->post(route('settings.users.restore', $this->target->id), accountLifecyclePayload())
        ->assertRedirect(route('settings.users.index', ['view' => 'deleted']))
        ->assertSessionHasNoErrors();

    $restored = User::findOrFail($this->target->id);
    expect($restored->trashed())->toBeFalse()
        ->and($restored->is_active)->toBeFalse()
        ->and($restored->roles()->whereKey($this->adminRole->id)->exists())->toBeTrue()
        ->and(DB::table('user_module_access')->where('user_id', $this->target->id)->pluck('module')->all())->toBe($modules)
        ->and(DB::table('user_department_access')->where('user_id', $this->target->id)->pluck('department_id')->all())->toBe($scopes)
        ->and($restored->email_verified_at)->toBeNull()
        ->and($restored->password)->toBe($passwordHash)
        ->and($restored->two_factor_secret)->toBe($twoFactorSecret)
        ->and($restored->two_factor_confirmed_at)->not->toBeNull();
    $this->assertDatabaseHas('audit_logs', ['subject_id' => $this->target->id, 'action' => 'user.restored']);

    $this->actingAs($this->actor)->patch(route('settings.users.reactivate', $restored->fresh()))->assertRedirect();
    expect($restored->fresh()->is_active)->toBeTrue()
        ->and($restored->fresh()->restoration_review_required)->toBeFalse();
});

it('requires authorization and the current Super Admin password to restore accounts', function (): void {
    $this->target->delete();
    $this->actingAs($this->actor)->post(route('settings.users.restore', $this->target->id))->assertSessionHasErrors('current_password');
    $this->actingAs($this->actor)->post(route('settings.users.restore', $this->target->id), accountLifecyclePayload('wrong-password'))->assertSessionHasErrors('current_password');

    $restoreRole = Role::create(['name' => 'User', 'slug' => 'user']);
    $restoreRole->permissions()->attach($this->restorePermission->id);
    $ordinary = User::factory()->create(['is_active' => true]);
    $ordinary->roles()->attach($restoreRole->id);
    $this->actingAs($ordinary)->post(route('settings.users.restore', $this->target->id), accountLifecyclePayload())->assertForbidden();
    expect(User::onlyTrashed()->whereKey($this->target->id)->exists())->toBeTrue();

    $this->restorePermission->delete();
    $this->actingAs($this->actor)->post(route('settings.users.restore', $this->target->id), accountLifecyclePayload())->assertForbidden();
    expect(User::onlyTrashed()->whereKey($this->target->id)->exists())->toBeTrue();
});

it('prevents reactivation until restored account access configuration is valid', function (): void {
    $this->target->forceFill(['is_active' => false, 'restoration_review_required' => true])->save();

    $this->actingAs($this->actor)->get(route('settings.users.show', $this->target))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canReactivate', false)
            ->where('restorationReviewRequired', true)
            ->where('restorationAccessIssues.0', 'Hak akses modul belum ditinjau.'));

    $this->actingAs($this->actor)->get(route('settings.users.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('users.data.0.can_reactivate', false)
            ->where('users.data.0.can_deactivate', false)
            ->where('users.data.0.restoration_access_issues.0', 'Hak akses modul belum ditinjau.'));

    $this->actingAs($this->actor)
        ->patch(route('settings.users.reactivate', $this->target))
        ->assertSessionHasErrors('restoration_access');
    expect($this->target->fresh()->is_active)->toBeFalse();

    $this->target->forceFill(['position_title' => 'Direksi'])->save();
    $this->target->configureModuleAccess(['sales']);

    $this->actingAs($this->actor)->get(route('settings.users.show', $this->target->fresh()))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canReactivate', true)
            ->where('restorationReviewRequired', true)
            ->where('restorationAccessIssues', []));

    $this->actingAs($this->actor)->get(route('settings.users.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('users.data.0.can_reactivate', true)
            ->where('users.data.0.can_deactivate', false)
            ->where('users.data.0.restoration_access_issues', []));

    $this->actingAs($this->actor)->patch(route('settings.users.reactivate', $this->target->fresh()))->assertRedirect();
    expect($this->target->fresh()->is_active)->toBeTrue()
        ->and($this->target->fresh()->restoration_review_required)->toBeFalse();
});

it('reports invalid Department scopes and returns access review feedback before reactivation', function (): void {
    $department = Department::query()->create(['code' => 'PURCHASING', 'name' => 'Purchasing', 'is_active' => true]);
    $this->target->forceFill([
        'is_active' => false,
        'restoration_review_required' => true,
        'position_title' => 'Direksi',
    ])->save();
    $this->target->configureModuleAccess(['sales']);
    $this->target->departmentAccessScopes()->sync([$department->id]);

    $this->actingAs($this->actor)->get(route('settings.users.show', $this->target->fresh()))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canReactivate', false)
            ->where('restorationAccessIssues.0', 'Setiap Department scope harus sesuai dengan module access yang diberikan.'));

    $this->actingAs($this->actor)
        ->patch(route('settings.users.reactivate', $this->target->fresh()))
        ->assertSessionHasErrors('restoration_access');

    expect($this->target->fresh()->is_active)->toBeFalse()
        ->and($this->target->fresh()->restoration_review_required)->toBeTrue();
});

it('rejects access review for a User without an active Department position', function (): void {
    $userRole = Role::query()->create(['name' => 'User', 'slug' => 'user']);
    $this->target->roles()->sync([$userRole->id]);
    $this->target->forceFill([
        'is_active' => false,
        'restoration_review_required' => true,
        'position_title' => 'Sales Staff',
    ])->save();
    $this->target->configureModuleAccess(['sales']);

    $this->actingAs($this->actor)->get(route('settings.users.show', $this->target->fresh()))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canReactivate', false)
            ->where('restorationAccessIssues.0', 'User harus memiliki jabatan aktif pada Department aktif.'));

    $this->actingAs($this->actor)
        ->patch(route('settings.users.reactivate', $this->target->fresh()))
        ->assertSessionHasErrors('restoration_access');

    expect($this->target->fresh()->is_active)->toBeFalse()
        ->and($this->target->fresh()->restoration_review_required)->toBeTrue();
});

it('rejects access review when a User module allowlist does not cover its Department', function (): void {
    $department = Department::query()->create(['code' => 'PURCHASING', 'name' => 'Purchasing', 'is_active' => true]);
    $position = Position::query()->create([
        'department_id' => $department->id,
        'code' => 'PURCHASING-USER',
        'name' => 'Purchasing User',
        'is_active' => true,
    ]);
    $userRole = Role::query()->create(['name' => 'User', 'slug' => 'user']);
    $this->target->roles()->sync([$userRole->id]);
    $this->target->forceFill([
        'is_active' => false,
        'restoration_review_required' => true,
        'position_id' => $position->id,
    ])->save();
    $this->target->configureModuleAccess(['sales']);

    expect($this->target->fresh()->position_id)->toBe($position->id)
        ->and($position->fresh()->is_active)->toBeTrue()
        ->and($department->fresh()->is_active)->toBeTrue()
        ->and($position->fresh()->department?->is_active)->toBeTrue();

    $this->actingAs($this->actor)->get(route('settings.users.show', $this->target->fresh()))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canReactivate', false)
            ->where('restorationAccessIssues.0', 'Module access harus mencakup modul Department utama User.'));

    $this->actingAs($this->actor)
        ->patch(route('settings.users.reactivate', $this->target->fresh()))
        ->assertSessionHasErrors('restoration_access');

    expect($this->target->fresh()->is_active)->toBeFalse()
        ->and($this->target->fresh()->restoration_review_required)->toBeTrue();
});

it('handles repeated delete and restore requests without duplicating lifecycle audit events', function (): void {
    $this->actingAs($this->actor)
        ->delete(route('settings.users.delete', $this->target), accountLifecyclePayload())
        ->assertRedirect();
    $this->actingAs($this->actor)
        ->delete(route('settings.users.delete', $this->target), accountLifecyclePayload())
        ->assertNotFound();
    $this->assertDatabaseCount('audit_logs', 1);

    $this->actingAs($this->actor)
        ->post(route('settings.users.restore', $this->target->id), accountLifecyclePayload())
        ->assertRedirect();
    $this->actingAs($this->actor)
        ->post(route('settings.users.restore', $this->target->id), accountLifecyclePayload())
        ->assertForbidden();

    expect(DB::table('audit_logs')->where('action', 'user.soft_deleted')->count())->toBe(1)
        ->and(DB::table('audit_logs')->where('action', 'user.restored')->count())->toBe(1);
});

it('blocks authentication and password recovery for soft-deleted accounts', function (): void {
    $this->target->delete();
    $this->post('/login', ['email' => $this->target->email, 'password' => 'target-secret'])->assertSessionHasErrors('email');
    expect(Password::broker()->sendResetLink(['email' => $this->target->email]))->toBe(Password::INVALID_USER);
});

it('does not release a soft-deleted email for a second identity', function (): void {
    $this->target->delete();
    $validator = Validator::make(
        ['email' => $this->target->email],
        ['email' => ['required', 'email', Rule::unique('users', 'email')]],
        ['email.unique' => 'Email ini pernah digunakan. Pulihkan akun tersebut dari tab Terhapus.'],
    );
    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('email'))->toContain('Pulihkan akun tersebut');
    expect(User::withTrashed()->where('email', $this->target->email)->count())->toBe(1);
});

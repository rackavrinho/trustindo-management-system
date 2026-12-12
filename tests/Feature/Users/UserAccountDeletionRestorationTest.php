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

function userDeleteUrl(User $user): string
{
    return "/settings/users/{$user->id}";
}

it('rejects account Delete requests and leaves account credentials, roles, and audit history unchanged', function (): void {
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
        ->delete(userDeleteUrl($this->target), accountLifecyclePayload())
        ->assertMethodNotAllowed();

    $target = User::withTrashed()->findOrFail($this->target->id);
    expect($target->trashed())->toBeFalse()
        ->and($target->is_active)->toBeTrue()
        ->and((int) $target->session_version)->toBe((int) $oldVersion)
        ->and($target->remember_token)->toBe($oldRememberToken)
        ->and(Password::broker()->tokenExists($target, $resetToken))->toBeTrue()
        ->and($target->roles()->whereKey($this->adminRole->id)->exists())->toBeTrue();
    $this->assertDatabaseHas('audit_logs', ['subject_id' => $this->target->id, 'action' => 'user.updated']);
    $this->assertDatabaseMissing('audit_logs', ['subject_id' => $this->target->id, 'action' => 'user.soft_deleted']);
    expect(AuditLog::query()->where('action', 'user.updated')->firstOrFail()->actor->id)->toBe($this->target->id);

    $userAccount = User::factory()->create(['is_active' => true]);
    $userAccount->roles()->attach($this->userRole = Role::create(['name' => 'User', 'slug' => 'user'])->id);
    $this->actingAs($this->actor)->delete(userDeleteUrl($userAccount), accountLifecyclePayload())->assertMethodNotAllowed();
    expect(User::withTrashed()->findOrFail($userAccount->id)->trashed())->toBeFalse();
});

it('rejects account Delete requests for any role or permission grant', function (): void {
    $role = Role::create(['name' => 'Finance Legacy', 'slug' => 'finance_legacy']);
    $legacy = User::factory()->create();
    $legacy->roles()->attach($role->id);

    $this->actingAs($this->actor)->delete(userDeleteUrl($legacy), accountLifecyclePayload())->assertMethodNotAllowed();
    $this->assertDatabaseHas('users', ['id' => $legacy->id, 'deleted_at' => null]);

    $this->deletePermission->delete();
    $this->actingAs($this->actor)->delete(userDeleteUrl($this->target), accountLifecyclePayload())->assertMethodNotAllowed();
    $this->assertDatabaseHas('users', ['id' => $this->target->id, 'deleted_at' => null]);
});

it('rejects direct account Delete requests for guests, Super Admins, and other roles', function (): void {
    $this->delete(userDeleteUrl($this->target), accountLifecyclePayload())->assertMethodNotAllowed();
    $this->actingAs($this->actor)->delete(userDeleteUrl($this->target))->assertMethodNotAllowed();
    $this->actingAs($this->actor)->delete(userDeleteUrl($this->target), accountLifecyclePayload('wrong-password'))->assertMethodNotAllowed();
    $this->actingAs($this->actor)->delete(userDeleteUrl($this->actor), accountLifecyclePayload())->assertMethodNotAllowed();

    $protected = User::factory()->create(['is_active' => true]);
    $protected->roles()->attach($this->superRole->id);
    $this->actingAs($this->actor)->delete(userDeleteUrl($protected), accountLifecyclePayload())->assertMethodNotAllowed();

    $ordinaryRole = Role::create(['name' => 'User', 'slug' => 'user']);
    $ordinaryRole->permissions()->attach($this->deletePermission->id);
    $ordinary = User::factory()->create(['is_active' => true]);
    $ordinary->roles()->attach($ordinaryRole->id);
    $this->actingAs($ordinary)->delete(userDeleteUrl($this->target), accountLifecyclePayload())->assertMethodNotAllowed();
});

it('hides soft-deleted accounts and keeps their data while preserving separate reactivation', function (): void {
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
    $this->target->forceFill(['is_active' => false])->save();
    $this->target->delete();
    $this->actingAs($this->actor)->get(route('settings.users.index'))->assertOk()->assertInertia(fn ($page) => $page
        ->where('filters.view', 'active')
        ->where('users.data', fn ($users) => collect($users)->doesntContain(fn ($user) => $user['id'] === $this->target->id)));
    $this->actingAs($this->actor)->get(route('settings.users.index', ['view' => 'deleted']))->assertNotFound();
    $this->actingAs($this->actor)->post("/settings/users/{$this->target->id}/restore", accountLifecyclePayload())->assertNotFound();

    $deleted = User::withTrashed()->findOrFail($this->target->id);
    expect($deleted->trashed())->toBeTrue()
        ->and($deleted->is_active)->toBeFalse()
        ->and($deleted->roles()->whereKey($this->adminRole->id)->exists())->toBeTrue()
        ->and(DB::table('user_module_access')->where('user_id', $this->target->id)->pluck('module')->all())->toBe($modules)
        ->and(DB::table('user_department_access')->where('user_id', $this->target->id)->pluck('department_id')->all())->toBe($scopes)
        ->and($deleted->email_verified_at)->toBeNull()
        ->and($deleted->password)->toBe($passwordHash)
        ->and($deleted->two_factor_secret)->toBe($twoFactorSecret)
        ->and($deleted->two_factor_confirmed_at)->not->toBeNull();
    $this->assertDatabaseMissing('audit_logs', ['subject_id' => $this->target->id, 'action' => 'user.restored']);

    $inactive = User::factory()->create(['is_active' => false, 'position_title' => 'Direksi']);
    $inactive->roles()->attach($this->adminRole->id);
    $inactive->configureModuleAccess(['sales']);
    $this->actingAs($this->actor)->patch(route('settings.users.reactivate', $inactive))->assertRedirect();
    expect($inactive->fresh()->is_active)->toBeTrue()
        ->and($inactive->fresh()->trashed())->toBeFalse();
});

it('keeps the account Restore endpoint unavailable regardless of existing grants', function (): void {
    $this->target->delete();
    $restorePath = "/settings/users/{$this->target->id}/restore";
    $this->actingAs($this->actor)->post($restorePath, accountLifecyclePayload())->assertNotFound();

    $restoreRole = Role::create(['name' => 'User', 'slug' => 'user']);
    $restoreRole->permissions()->attach($this->restorePermission->id);
    $ordinary = User::factory()->create(['is_active' => true]);
    $ordinary->roles()->attach($restoreRole->id);
    $this->actingAs($ordinary)->post($restorePath, accountLifecyclePayload())->assertNotFound();
    expect(User::onlyTrashed()->whereKey($this->target->id)->exists())->toBeTrue();
});

it('prevents reactivation until a flagged inactive account passes access review', function (): void {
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

it('rejects repeated account Delete requests and keeps Restore unavailable', function (): void {
    $this->actingAs($this->actor)
        ->delete(userDeleteUrl($this->target), accountLifecyclePayload())
        ->assertMethodNotAllowed();
    $this->actingAs($this->actor)
        ->delete(userDeleteUrl($this->target), accountLifecyclePayload())
        ->assertMethodNotAllowed();
    $this->assertDatabaseMissing('audit_logs', ['subject_id' => $this->target->id, 'action' => 'user.soft_deleted']);

    $restorePath = "/settings/users/{$this->target->id}/restore";
    $this->actingAs($this->actor)->post($restorePath, accountLifecyclePayload())->assertNotFound();
    $this->actingAs($this->actor)->post($restorePath, accountLifecyclePayload())->assertNotFound();

    expect(DB::table('audit_logs')->where('action', 'user.soft_deleted')->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('action', 'user.restored')->count())->toBe(0)
        ->and(User::onlyTrashed()->whereKey($this->target->id)->exists())->toBeFalse();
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
        ['email.unique' => 'Email ini pernah digunakan. Gunakan email lain.'],
    );
    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('email'))->toContain('Gunakan email lain');
    expect(User::withTrashed()->where('email', $this->target->email)->count())->toBe(1);
});

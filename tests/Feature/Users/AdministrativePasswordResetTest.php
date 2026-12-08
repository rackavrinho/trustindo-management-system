<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

beforeEach(function (): void {
    $this->withoutVite();
    config()->set('password_recovery.mode', 'admin_assisted');
    config()->set('fortify.email_verification_enabled', false);
    $this->actorRole = Role::query()->create(['name' => 'Super Admin', 'slug' => 'super_admin', 'is_system' => true]);
    $permissions = collect(['users.view', 'users.update'])->map(fn (string $slug) => Permission::query()->create([
        'name' => $slug,
        'slug' => $slug,
        'module' => 'users',
    ]));
    $this->actorRole->permissions()->attach($permissions);
    $this->actor = User::factory()->create([
        'password' => 'ActorSecurePassword123!',
        'is_active' => true,
        'module_access_configured' => false,
    ]);
    $this->actor->roles()->attach($this->actorRole);
    $this->targetRole = Role::query()->create(['name' => 'User', 'slug' => 'user', 'is_system' => false]);
    $this->target = User::factory()->create([
        'password' => 'OldTargetPassword123!',
        'is_active' => true,
        'session_version' => 4,
        'module_access_configured' => true,
        'email_verified_at' => null,
    ]);
    $this->target->roles()->attach($this->targetRole);
    $this->target->configureModuleAccess(['sales']);
    $this->temporary = 'TemporarySecurePassword123!';
});

function administrativeResetPayload(string $temporary, string $actorPassword = 'ActorSecurePassword123!'): array
{
    return [
        'password' => $temporary,
        'password_confirmation' => $temporary,
        'current_password' => $actorPassword,
    ];
}

it('lets an authorized Super Admin reset a User password and forces a one-time change', function (): void {
    Notification::fake();
    $this->post(route('password.email'), ['email' => $this->target->email])->assertNotFound();
    $originalRememberToken = $this->target->remember_token;
    Password::broker(config('fortify.passwords'))->createToken($this->target);
    $this->assertDatabaseHas('password_reset_tokens', ['email' => $this->target->email]);
    $this->actingAs($this->actor)->get(route('settings.users.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canResetPassword', true));
    $this->post(route('settings.users.password-reset', $this->target), administrativeResetPayload($this->temporary))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $target = $this->target->fresh();
    expect(Hash::check($this->temporary, $target->password))->toBeTrue()
        ->and(Hash::check('OldTargetPassword123!', $target->password))->toBeFalse()
        ->and($target->must_change_password_at)->not->toBeNull()
        ->and($target->session_version)->toBe(5)
        ->and($target->remember_token)->not->toBe($originalRememberToken)
        ->and($target->is_active)->toBeTrue()
        ->and($target->hasRole('user'))->toBeTrue()
        ->and($target->moduleAccessModules())->toBe(['sales'])
        ->and($target->email_verified_at)->toBeNull()
        ->and($target->two_factor_secret)->toBeNull()
        ->and($target->two_factor_recovery_codes)->toBeNull()
        ->and($target->two_factor_confirmed_at)->toBeNull();

    $audit = AuditLog::query()->where('action', 'user.password_reset_by_admin')->sole();
    expect($audit->actor_id)->toBe($this->actor->id)
        ->and($audit->subject_id)->toBe($this->target->id)
        ->and($audit->new_values)->toMatchArray([
            'result' => 'success',
            'sessions_invalidated' => true,
            'password_reset_tokens_invalidated' => true,
            'initial_password_change_required' => true,
        ]);
    expect(json_encode($audit->toArray()))
        ->not->toContain($this->temporary)
        ->not->toContain('ActorSecurePassword123!')
        ->not->toContain($target->password);
    Notification::assertNothingSent();
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $target->email]);
    expect(Auth::createUserProvider(config('auth.guards.web.provider'))
        ->retrieveByToken($target->id, $originalRememberToken))->toBeNull();

    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => $target->email, 'password' => 'OldTargetPassword123!'])
        ->assertSessionHasErrors('email');
    $this->post(route('login.store'), ['email' => $target->email, 'password' => $this->temporary])
        ->assertRedirect(route('account.initial-password.edit', absolute: false));
    $this->get(route('dashboard'))->assertRedirect(route('account.initial-password.edit', absolute: false));
    $this->put(route('account.initial-password.update'), [
        'current_password' => $this->temporary,
        'password' => $this->temporary,
        'password_confirmation' => $this->temporary,
    ])->assertSessionHasErrors('password');
    $this->put(route('account.initial-password.update'), [
        'current_password' => $this->temporary,
        'password' => 'FinalSecurePassword123!',
        'password_confirmation' => 'FinalSecurePassword123!',
    ])->assertRedirect();
    expect($target->fresh()->must_change_password_at)->toBeNull();

    $this->actingAs($target->fresh())->withSession(['auth.session_version' => 4])
        ->get(route('dashboard'))->assertRedirect(route('login', absolute: false));
});

it('requires the actor current password and rejects invalid or reused temporary passwords', function (): void {
    $this->actingAs($this->actor)->post(route('settings.users.password-reset', $this->target), administrativeResetPayload($this->temporary, 'WrongActorPassword123!'))
        ->assertSessionHasErrors('current_password');
    $this->post(route('settings.users.password-reset', $this->target), [
        'password' => 'weak',
        'password_confirmation' => 'mismatch',
        'current_password' => 'ActorSecurePassword123!',
    ])->assertSessionHasErrors('password');
    expect($this->target->fresh()->session_version)->toBe(4)
        ->and(Hash::check('OldTargetPassword123!', $this->target->fresh()->password))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'user.password_reset_by_admin')->exists())->toBeFalse();
});

it('blocks guests, Admin, User, self reset and Super Admin targets', function (): void {
    $this->post(route('settings.users.password-reset', $this->target), administrativeResetPayload($this->temporary))->assertRedirect(route('login'));

    $adminRole = Role::query()->create(['name' => 'Admin', 'slug' => 'admin']);
    $admin = User::factory()->create(['module_access_configured' => false, 'is_active' => true]);
    $admin->roles()->attach($adminRole);
    $adminRole->permissions()->attach(Permission::query()->where('slug', 'users.update')->firstOrFail());
    $this->actingAs($admin)->post(route('settings.users.password-reset', $this->target), administrativeResetPayload($this->temporary))->assertForbidden();
    $userRoleActor = User::factory()->create(['module_access_configured' => false, 'is_active' => true]);
    $userRoleActor->roles()->attach($this->targetRole);
    $this->actingAs($userRoleActor)->post(route('settings.users.password-reset', $this->target), administrativeResetPayload($this->temporary))->assertForbidden();

    $this->actingAs($this->actor)->post(route('settings.users.password-reset', $this->actor), administrativeResetPayload($this->temporary))->assertForbidden();
    $superTarget = User::factory()->create();
    $superTarget->roles()->attach($this->actorRole);
    $this->actingAs($this->actor)->post(route('settings.users.password-reset', $superTarget), administrativeResetPayload($this->temporary))->assertForbidden();

    expect($this->target->fresh()->session_version)->toBe(4)
        ->and(AuditLog::query()->where('action', 'user.password_reset_by_admin')->exists())->toBeFalse();
});

it('allows a Super Admin to reset an Admin account without changing its active state', function (): void {
    $adminRole = Role::query()->create(['name' => 'Admin', 'slug' => 'admin', 'is_system' => false]);
    $adminTarget = User::factory()->create([
        'is_active' => true,
        'module_access_configured' => false,
        'session_version' => 1,
    ]);
    $adminTarget->roles()->attach($adminRole);

    $this->actingAs($this->actor)->post(route('settings.users.password-reset', $adminTarget), administrativeResetPayload($this->temporary))
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(Hash::check($this->temporary, $adminTarget->fresh()->password))->toBeTrue()
        ->and($adminTarget->fresh()->session_version)->toBe(2)
        ->and($adminTarget->fresh()->hasRole('admin'))->toBeTrue();
});

it('does not reactivate an inactive target or alter its department scope', function (): void {
    $this->target->forceFill(['is_active' => false])->save();
    $department = Department::query()->create(['code' => 'SALES', 'name' => 'Sales', 'is_active' => true]);
    $this->target->departmentAccessScopes()->attach($department);

    $this->actingAs($this->actor)->post(route('settings.users.password-reset', $this->target), administrativeResetPayload($this->temporary))
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($this->target->fresh()->is_active)->toBeFalse()
        ->and($this->target->departmentAccessScopes()->whereKey($department->id)->exists())->toBeTrue()
        ->and($this->target->fresh()->must_change_password_at)->not->toBeNull();
});

it('preserves two-factor authentication and keeps its challenge after reset', function (): void {
    $twoFactorTarget = User::factory()->withTwoFactor()->create([
        'is_active' => true,
        'module_access_configured' => false,
    ]);
    $twoFactorTarget->roles()->attach($this->targetRole);
    $secret = $twoFactorTarget->two_factor_secret;
    $recoveryCodes = $twoFactorTarget->two_factor_recovery_codes;
    $confirmedAt = $twoFactorTarget->two_factor_confirmed_at;

    $this->actingAs($this->actor)->post(route('settings.users.password-reset', $twoFactorTarget), administrativeResetPayload($this->temporary))
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($twoFactorTarget->fresh()->two_factor_secret)->toBe($secret)
        ->and($twoFactorTarget->fresh()->two_factor_recovery_codes)->toBe($recoveryCodes)
        ->and($twoFactorTarget->fresh()->two_factor_confirmed_at)->toEqual($confirmedAt);

    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => $twoFactorTarget->email, 'password' => $this->temporary])
        ->assertRedirect(route('two-factor.login', absolute: false));
});

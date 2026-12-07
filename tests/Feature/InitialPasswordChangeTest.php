<?php

use App\Models\Department;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('forces a new account to change its initial password before accessing business routes', function (): void {
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
        'password' => 'InitialPassword123!',
        'must_change_password_at' => now(),
    ]);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertRedirect(route('account.initial-password.edit'));
    $this->actingAs($user)->get(route('account.initial-password.edit'))->assertOk();

    $this->actingAs($user)->put(route('account.initial-password.update'), [
        'current_password' => 'InitialPassword123!',
        'password' => 'UpdatedPassword456!',
        'password_confirmation' => 'UpdatedPassword456!',
    ])->assertRedirect(route('dashboard'))->assertSessionHasNoErrors();

    expect(Hash::check('UpdatedPassword456!', $user->fresh()->password))->toBeTrue()
        ->and($user->fresh()->must_change_password_at)->toBeNull()
        ->and($user->fresh()->session_version)->toBe(1)
        ->and(session('auth.session_version'))->toBe(1);
});

it('requires the current password before changing the initial password', function (): void {
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
        'password' => 'InitialPassword123!',
        'must_change_password_at' => now(),
    ]);

    $this->actingAs($user)->put(route('account.initial-password.update'), [
        'current_password' => 'incorrect',
        'password' => 'UpdatedPassword456!',
        'password_confirmation' => 'UpdatedPassword456!',
    ])->assertSessionHasErrors('current_password');

    expect($user->fresh()->must_change_password_at)->not->toBeNull()
        ->and(Hash::check('InitialPassword123!', $user->fresh()->password))->toBeTrue();
});

it('redirects authenticated users whose initial password is already cleared instead of returning 403', function (): void {
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
        'password' => 'InitialPassword123!',
        'must_change_password_at' => null,
    ]);

    $this->actingAs($user)->get(route('account.initial-password.edit'))
        ->assertRedirect(route('home'));

    $this->actingAs($user)->put(route('account.initial-password.update'), [
        'current_password' => 'InitialPassword123!',
        'password' => 'UpdatedPassword456!',
        'password_confirmation' => 'UpdatedPassword456!',
    ])->assertRedirect(route('dashboard'))
        ->assertSessionHasNoErrors();

    expect(Hash::check('InitialPassword123!', $user->fresh()->password))->toBeTrue();
});

it('lands on Dashboard after initial password change even without a Dashboard allowlist entry', function (): void {
    $department = Department::query()->create(['code' => 'SALES', 'name' => 'Sales', 'is_active' => true]);
    $position = Position::query()->create(['department_id' => $department->id, 'code' => 'SALES-STAFF', 'name' => 'Sales Staff', 'is_active' => true]);
    $role = Role::query()->create(['name' => 'User', 'slug' => 'user']);
    $permission = Permission::query()->create([
        'name' => 'View Trucking',
        'slug' => 'trucking_calculations.view',
        'module' => 'trucking_calculations',
    ]);
    $role->permissions()->attach($permission);
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
        'password' => 'InitialPassword123!',
        'must_change_password_at' => now(),
        'position_id' => $position->id,
    ]);
    $user->roles()->attach($role);
    $user->configureModuleAccess(['sales']);

    $this->actingAs($user)->put(route('account.initial-password.update'), [
        'current_password' => 'InitialPassword123!',
        'password' => 'UpdatedPassword456!',
        'password_confirmation' => 'UpdatedPassword456!',
    ])->assertRedirect(route('dashboard'))
        ->assertSessionHasNoErrors();
});

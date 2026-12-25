<?php

use App\Models\Permission;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\WorkspaceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('bootstraps the initial Super Admin after a clean workspace seed without demo users or default positions', function (): void {
    $this->seed(DatabaseSeeder::class);

    expect(User::query()->count())->toBe(0);

    $this->seed(WorkspaceSeeder::class);

    expect(Position::query()->count())->toBe(0)
        ->and(Role::query()->where('slug', 'super_admin')->where('is_system', true)->exists())->toBeTrue()
        ->and(Role::query()->where('slug', 'user')->exists())->toBeTrue()
        ->and(Role::query()->where('slug', 'pic')->exists())->toBeFalse()
        ->and(Permission::query()->where('slug', 'dashboard.view_department')->exists())->toBeTrue();

    $this->artisan('trustindo:bootstrap-superadmin')
        ->expectsQuestion('Full name', 'Bootstrap Test Admin')
        ->expectsQuestion('Email address', 'bootstrap-admin@example.test')
        ->expectsQuestion('Password', 'BootstrapSecure123!')
        ->expectsQuestion('Confirm password', 'BootstrapSecure123!')
        ->expectsConfirmation('Create the initial Super Admin account?', 'yes')
        ->expectsConfirmation('Has ownership of this email address been verified independently?', 'yes')
        ->assertExitCode(0);

    $user = User::query()->where('email', 'bootstrap-admin@example.test')->firstOrFail();
    expect($user->hasRole('super_admin'))
        ->toBeTrue()
        ->and($user->position_id)->toBeNull()
        ->and(User::query()->count())->toBe(1);
});

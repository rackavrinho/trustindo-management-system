
<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();

    $this->employee = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
        'session_version' => 0,
    ]);
});

it('binds session version after a successful login', function () {
    $password = 'StrongPassword123!';

    $this->employee->forceFill([
        'password' => Hash::make($password),
        'session_version' => 3,
    ])->save();

    $this->post(route('login'), [
        'email' => $this->employee->email,
        'password' => $password,
    ])
        ->assertRedirect()
        ->assertSessionHas('auth.session_version', 3);

    $this->assertAuthenticatedAs($this->employee);
});

it('allows an authenticated session with a matching version', function () {
    $this->actingAs($this->employee)
        ->get(route('dashboard'))
        ->assertOk();
});

it('rejects an old session after an account is reactivated', function () {
    $this->actingAs($this->employee)
        ->get(route('dashboard'))
        ->assertOk();

    // Simulate deactivation and reactivation before the next request.
    $this->employee->forceFill([
        'is_active' => false,
        'session_version' => 1,
    ])->save();

    $this->employee->forceFill([
        'is_active' => true,
    ])->save();

    $this->get(route('dashboard'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

it('rejects authenticated sessions without a session version', function () {
    $this->actingAs($this->employee)
        ->withSession([
            'auth.session_version' => null,
        ])
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

it('rejects sessions belonging to inactive employees', function () {
    $this->actingAs($this->employee)
        ->get(route('dashboard'))
        ->assertOk();

    $this->employee->forceFill([
        'is_active' => false,
        'session_version' => 1,
    ])->save();

    $this->get(route('dashboard'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

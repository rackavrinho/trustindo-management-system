
<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('binds session version after a real HTTP login', function () {
    $user = User::factory()->create([
        'password' => Hash::make('TestPassword123!'),
        'is_active' => true,
        'email_verified_at' => now(),
        'session_version' => 0,
    ]);

    $response = $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'TestPassword123!',
    ]);

    $response->assertRedirect()
        ->assertSessionHas(
            'auth.session_version',
            (int) $user->session_version
        );

    $this->assertAuthenticatedAs($user);

    $this->get(route('dashboard'))->assertOk();

    $this->get(route('dashboard'))
        ->assertOk();
});

it('revokes an existing session when its version changes', function () {
    $user = User::factory()->create([
        'password' => Hash::make('TestPassword123!'),
        'is_active' => true,
        'email_verified_at' => now(),
        'session_version' => 0,
    ]);

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'TestPassword123!',
    ])->assertRedirect();

    $this->assertAuthenticatedAs($user);

    $user->increment('session_version');

    $response = $this->get(route('dashboard'));

    $response->assertRedirect(route('login'))
        ->assertSessionMissing('auth.session_version');

    $this->assertGuest();
});

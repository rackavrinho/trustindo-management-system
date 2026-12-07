<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

test('profile page is displayed', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $response = $this
        ->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('profile.edit'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.id', $user->id)
            ->where('auth.user.name', $user->name)
            ->where('auth.user.email', $user->email)
            ->where('auth.user.email_verified_at', $user->email_verified_at?->toISOString())
            ->missing('auth.user.session_version')
            ->where('auth.user.is_active', true)
            ->where('auth.roleLabel', '')
        );
});

test('profile information can be updated', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'current_password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Test User');
    expect($user->email)->toBe('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('profile hides verification guidance and does not notify or block an email change when verification is disabled', function () {
    config()->set('fortify.email_verification_enabled', false);
    Notification::fake();
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('mustVerifyEmail', false)
            ->where('auth.emailVerificationEnabled', false));

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => 'profile-change@example.test',
        'current_password' => 'password',
    ])->assertRedirect();

    expect($user->fresh()->email_verified_at)->toBeNull();
    Notification::assertNothingSent();
    $this->get(route('dashboard'))->assertOk();
});

test('changing profile email requires the current password and sends verification when enabled', function () {
    config()->set('fortify.email_verification_enabled', true);
    Notification::fake();
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => 'new-profile-email@example.test',
    ])->assertSessionHasErrors('current_password');

    expect($user->fresh()->email)->not->toBe('new-profile-email@example.test')
        ->and($user->fresh()->email_verified_at)->not->toBeNull();
    Notification::assertNothingSent();

    $this->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => 'new-profile-email@example.test',
        'current_password' => 'password',
    ])->assertSessionHasNoErrors();

    expect($user->fresh()->email)->toBe('new-profile-email@example.test')
        ->and($user->fresh()->email_verified_at)->toBeNull();
    Notification::assertSentTo($user, VerifyEmail::class);
});

test('employees cannot delete their own accounts', function () {
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->delete('/settings/profile', [
            'password' => 'password',
        ])
        ->assertStatus(405);

    $this->assertAuthenticatedAs($user);

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'is_active' => true,
    ]);
});

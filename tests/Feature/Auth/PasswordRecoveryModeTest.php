<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->withoutVite();
});

it('shows Super Admin recovery instructions and blocks email and token endpoints', function () {
    Notification::fake();
    $user = User::factory()->create(['is_active' => true]);
    $originalPassword = $user->password;
    $previouslyIssuedToken = Password::broker(config('fortify.passwords'))->createToken($user);

    expect(config('password_recovery.mode'))->toBe('admin_assisted');

    $this->get(route('password.request'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('auth/forgot-password')
            ->etc());
    $this->get(route('login'))->assertOk();

    $this->post(route('password.email'), ['email' => $user->email])->assertNotFound();
    $this->get(route('password.reset', ['token' => $previouslyIssuedToken, 'email' => $user->email]))->assertNotFound();
    $this->post(route('password.update'), [
        'token' => $previouslyIssuedToken,
        'email' => $user->email,
        'password' => 'NewSecurePassword123!',
        'password_confirmation' => 'NewSecurePassword123!',
    ])->assertNotFound();

    expect($user->fresh()->password)->toBe($originalPassword);
    Notification::assertNothingSent();
    Notification::assertNotSentTo($user, ResetPasswordNotification::class);
});

it('keeps email recovery endpoints disabled even if runtime configuration requests email mode', function () {
    config()->set('password_recovery.mode', 'email');
    Notification::fake();
    $user = User::factory()->create(['is_active' => true]);

    $this->post(route('password.email'), ['email' => $user->email])->assertNotFound();
    $this->get(route('password.reset', ['token' => 'old-token', 'email' => $user->email]))->assertNotFound();
    $this->post(route('password.update'), [
        'token' => 'old-token',
        'email' => $user->email,
        'password' => 'NewSecurePassword123!',
        'password_confirmation' => 'NewSecurePassword123!',
    ])->assertNotFound();

    Notification::assertNothingSent();
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
});

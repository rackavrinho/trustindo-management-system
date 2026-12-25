<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\RecoveryCode;
use PragmaRX\Google2FA\Google2FA;

it('keeps Email Verification disabled in the default test environment', function (): void {
    expect(config('fortify.email_verification_enabled'))->toBeFalse();
});

it('allows each business role to sign in while unverified and sends disabled verification routes to its active lifecycle step', function (string $roleSlug): void {
    config()->set('fortify.email_verification_enabled', false);
    Notification::fake();

    $role = Role::query()->create(['name' => $roleSlug, 'slug' => $roleSlug]);
    $user = User::factory()->unverified()->create([
        'is_active' => true,
        'must_change_password_at' => now(),
    ]);
    $user->roles()->attach($role);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('account.initial-password.edit', absolute: false));

    $this->assertAuthenticatedAs($user);
    $this->get(route('account.initial-password.edit'))->assertOk();
    $this->get(route('dashboard'))->assertRedirect(route('account.initial-password.edit', absolute: false));
    $this->get(route('verification.notice'))->assertRedirect(route('account.initial-password.edit', absolute: false));
    $this->post(route('verification.send'))->assertRedirect(route('account.initial-password.edit', absolute: false));

    expect($user->fresh()->email_verified_at)->toBeNull();
    Notification::assertNothingSent();
})->with(['super_admin', 'admin', 'user']);

it('redirects a direct verification notice to a safe authorized landing page when initial password is complete', function (): void {
    config()->set('fortify.email_verification_enabled', false);
    $user = User::factory()->unverified()->create(['is_active' => true]);

    $this->actingAs($user)
        ->get(route('verification.notice'))
        ->assertRedirect(route('dashboard', absolute: false));

    expect($user->fresh()->email_verified_at)->toBeNull();
});

it('does not send verification notifications for a resend request while disabled', function (): void {
    config()->set('fortify.email_verification_enabled', false);
    Notification::fake();
    $user = User::factory()->unverified()->create(['is_active' => true]);

    $this->actingAs($user)
        ->postJson(route('verification.send'))
        ->assertNoContent();

    Notification::assertNotSentTo($user, VerifyEmail::class);
    expect($user->fresh()->email_verified_at)->toBeNull();
});

it('keeps the two-factor challenge for an unverified account while verification is disabled', function (): void {
    config()->set('fortify.email_verification_enabled', false);
    $user = User::factory()->unverified()->create(['is_active' => true]);
    $secret = app(Google2FA::class)->generateSecretKey();
    $user->forceFill([
        'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
        'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(
            json_encode([RecoveryCode::generate()], JSON_THROW_ON_ERROR)
        ),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));

    $this->post(route('two-factor.login.store'), [
        'code' => app(Google2FA::class)->getCurrentOtp($secret),
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
    $this->get(route('dashboard'))->assertOk();
    expect($user->fresh()->email_verified_at)->toBeNull();
});

it('continues to show the verification prompt and send a resend notification when enabled', function (): void {
    config()->set('fortify.email_verification_enabled', true);
    Notification::fake();
    $user = User::factory()->unverified()->create(['is_active' => true]);

    $this->actingAs($user)
        ->get(route('verification.notice'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('auth/verify-email')
            ->where('emailVerificationEnabled', true));

    $this->post(route('verification.send'))->assertRedirect();

    Notification::assertSentTo($user, VerifyEmail::class);
});

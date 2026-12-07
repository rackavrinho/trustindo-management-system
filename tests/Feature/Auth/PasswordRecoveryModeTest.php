<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->withoutVite();
});

it('shows the assisted recovery information and blocks email and stale token endpoints', function (): void {
    config()->set('password_recovery.mode', 'admin_assisted');
    Notification::fake();
    $user = User::factory()->create(['is_active' => true]);

    $this->get(route('password.request'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('auth/forgot-password')
            ->where('recoveryMode', 'admin_assisted'));
    $this->get(route('login'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canResetPassword', true));

    $this->post(route('password.email'), ['email' => $user->email])->assertNotFound();
    $this->get(route('password.reset', ['token' => 'stale-token', 'email' => $user->email]))->assertNotFound();
    $this->post(route('password.update'), [
        'token' => 'stale-token',
        'email' => $user->email,
        'password' => 'NewSecurePassword123!',
        'password_confirmation' => 'NewSecurePassword123!',
    ])->assertNotFound();

    expect($user->fresh()->password)->toBe($user->password);
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    Notification::assertNothingSent();
});

it('keeps Fortify email recovery available with a generic public response', function (): void {
    config()->set('password_recovery.mode', 'email');
    Notification::fake();
    $user = User::factory()->create(['is_active' => true]);

    $this->get(route('password.request'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('auth/forgot-password')
            ->where('recoveryMode', 'email'));

    $this->from(route('password.request'))->post(route('password.email'), ['email' => 'missing@example.test'])
        ->assertRedirect(route('password.request'))
        ->assertSessionHas('status', 'Jika alamat email terdaftar, instruksi pemulihan akan dikirim.');
    $this->from(route('password.request'))->post(route('password.email'), ['email' => $user->email])
        ->assertRedirect(route('password.request'))
        ->assertSessionHas('status', 'Jika alamat email terdaftar, instruksi pemulihan akan dikirim.');

    Notification::assertSentTo($user, ResetPasswordNotification::class);
    expect(session()->has('_old_input.email'))->toBeFalse();
});

it('fails closed when the configured recovery mode is invalid', function (): void {
    config()->set('password_recovery.mode', 'invalid');
    Notification::fake();

    $this->get(route('password.request'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('recoveryMode', 'invalid'));
    $this->post(route('password.email'), ['email' => 'person@example.test'])->assertNotFound();

    Notification::assertNothingSent();
});

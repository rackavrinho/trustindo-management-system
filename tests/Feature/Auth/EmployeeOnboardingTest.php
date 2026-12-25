<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('fortify.email_verification_enabled', true);
    $this->employee = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => null,
        'password' => Str::random(64),
    ]);
});

it('does not allow email password recovery to replace the administrative reset process', function () {
    Notification::fake();
    $originalPassword = $this->employee->password;

    $this->post(route('password.email'), ['email' => $this->employee->email])->assertNotFound();
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $this->employee->email]);
    expect($this->employee->fresh()->password)->toBe($originalPassword);
    Notification::assertNothingSent();
});

it('requires email verification before accessing the dashboard', function () {
    $this->actingAs($this->employee)
        ->get(route('dashboard'))
        ->assertRedirect(route('verification.notice'));
});

it('allows email verification using a valid signed link', function () {
    Notification::fake();

    $this->actingAs($this->employee)
        ->post(route('verification.send'))
        ->assertRedirect();

    Notification::assertSentTo(
        $this->employee,
        VerifyEmail::class
    );

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        [
            'id' => $this->employee->getKey(),
            'hash' => sha1(
                $this->employee->getEmailForVerification()
            ),
        ]
    );

    $this->get($verificationUrl)
        ->assertRedirect();

    expect($this->employee->fresh()->hasVerifiedEmail())
        ->toBeTrue();

    $this->get(route('dashboard'))
        ->assertOk();
});

it('allows an active employee to log in with the correct password', function () {
    $this->employee->forceFill([
        'password' => Hash::make('SecurePass123!'),
        'email_verified_at' => now(),
    ])->save();

    $this->post(route('login'), [
        'email' => $this->employee->email,
        'password' => 'SecurePass123!',
    ])->assertRedirect();

    $this->assertAuthenticatedAs($this->employee);
});

it('denies login for an inactive employee', function () {
    $this->employee->forceFill([
        'password' => Hash::make('SecurePass123!'),
        'email_verified_at' => now(),
        'is_active' => false,
    ])->save();

    $this->post(route('login'), [
        'email' => $this->employee->email,
        'password' => 'SecurePass123!',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('logs out an employee whose account is deactivated', function () {
    $this->employee->forceFill([
        'email_verified_at' => now(),
    ])->save();

    $this->actingAs($this->employee);

    $this->employee->forceFill([
        'is_active' => false,
    ])->save();

    $this->get(route('dashboard'));

    $this->assertGuest();
});

it('rejects a tampered email verification link', function () {
    $url = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        [
            'id' => $this->employee->getKey(),
            'hash' => sha1(
                $this->employee->getEmailForVerification()
            ),
        ]
    );

    $this->actingAs($this->employee)
        ->get($url.'&tampered=1')
        ->assertForbidden();

    expect($this->employee->fresh()->hasVerifiedEmail())
        ->toBeFalse();
});

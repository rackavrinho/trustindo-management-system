<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\RecoveryCode;
use PragmaRX\Google2FA\Google2FA;

function makeTwoFactorChallengeUser(array $attributes = []): array
{
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
        ...$attributes,
    ]);

    $secret = app(Google2FA::class)->generateSecretKey();
    $user->forceFill([
        'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
        'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(
            json_encode([RecoveryCode::generate()], JSON_THROW_ON_ERROR)
        ),
        'two_factor_confirmed_at' => now(),
    ])->save();

    return [$user, $secret, $user->recoveryCodes()[0]];
}

function submitTwoFactorPassword(User $user): void
{
    test()->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.login'));
}

function invalidTwoFactorCode(string $secret): string
{
    $provider = app(Google2FA::class);

    do {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    } while ($provider->verifyKey($secret, $code));

    return $code;
}

test('two factor challenge redirects to login when not authenticated', function () {
    $this->get(route('two-factor.login'))
        ->assertRedirect(route('login'));
});

test('two factor challenge can be rendered after the password step', function () {
    [$user] = makeTwoFactorChallengeUser();

    submitTwoFactorPassword($user);

    $this->get(route('two-factor.login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/two-factor-challenge'),
        );
});

test('two factor enrollment requires password confirmation and a valid totp code', function () {
    $user = User::factory()->create(['is_active' => true]);

    $this->actingAs($user)
        ->post(route('two-factor.enable'))
        ->assertRedirect(route('password.confirm'));

    $this->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertRedirect();

    $this->post(route('two-factor.enable'))
        ->assertSessionHasNoErrors();

    $user->refresh();
    expect($user->two_factor_secret)->not->toBeNull()
        ->and($user->two_factor_confirmed_at)->toBeNull();

    $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
    $code = app(Google2FA::class)->getCurrentOtp($secret);

    $this->post(route('two-factor.confirm'), ['code' => invalidTwoFactorCode($secret)])
        ->assertSessionHasErrors(['code'], null, 'confirmTwoFactorAuthentication');

    $this->post(route('two-factor.confirm'), ['code' => $code])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->two_factor_confirmed_at)->not->toBeNull();
});

test('a valid totp completes the login challenge and binds session version', function () {
    [$user, $secret] = makeTwoFactorChallengeUser(['session_version' => 4]);

    submitTwoFactorPassword($user);

    $this->assertGuest();
    expect(session('login.id'))->toBe($user->id);
    $this->get(route('dashboard'))->assertRedirect(route('login'));

    $code = app(Google2FA::class)->getCurrentOtp($secret);
    $this->post(route('two-factor.login.store'), ['code' => $code])
        ->assertRedirect(route('dashboard', absolute: false))
        ->assertSessionHas('auth.session_version', 4);

    $this->assertAuthenticatedAs($user);
    $this->get(route('dashboard'))->assertOk();

    $user->increment('session_version');
    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('an invalid totp is rejected and does not authenticate the user', function () {
    [$user, $secret] = makeTwoFactorChallengeUser();
    submitTwoFactorPassword($user);

    $this->post(route('two-factor.login.store'), ['code' => invalidTwoFactorCode($secret)])
        ->assertSessionHasErrors('code');

    $this->assertGuest();
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('a recovery code works once and cannot be reused', function () {
    [$user, , $recoveryCode] = makeTwoFactorChallengeUser();
    submitTwoFactorPassword($user);

    $this->post(route('two-factor.login.store'), ['recovery_code' => $recoveryCode])
        ->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticatedAs($user);

    $this->post(route('logout'));
    submitTwoFactorPassword($user);

    $this->post(route('two-factor.login.store'), ['recovery_code' => $recoveryCode])
        ->assertSessionHasErrors('recovery_code');
    $this->assertGuest();
});

test('two factor challenge is limited to five attempts per minute', function () {
    [$user] = makeTwoFactorChallengeUser();
    submitTwoFactorPassword($user);

    foreach (range(1, 5) as $attempt) {
        $this->post(route('two-factor.login.store'), [
            'code' => invalidTwoFactorCode(Fortify::currentEncrypter()->decrypt($user->two_factor_secret)),
        ])
            ->assertSessionHasErrors('code');
    }

    $this->post(route('two-factor.login.store'), [
        'code' => invalidTwoFactorCode(Fortify::currentEncrypter()->decrypt($user->two_factor_secret)),
    ])
        ->assertTooManyRequests();
});

test('disabling two factor requires password confirmation and removes the next challenge', function () {
    [$user] = makeTwoFactorChallengeUser();

    $this->actingAs($user)
        ->delete(route('two-factor.disable'))
        ->assertRedirect(route('password.confirm'));

    $this->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertRedirect();

    $this->delete(route('two-factor.disable'))
        ->assertSessionHasNoErrors();

    expect($user->refresh()->two_factor_secret)->toBeNull()
        ->and($user->two_factor_recovery_codes)->toBeNull()
        ->and($user->two_factor_confirmed_at)->toBeNull();

    $this->post(route('logout'));
    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
    $this->get(route('dashboard'))->assertOk();
});

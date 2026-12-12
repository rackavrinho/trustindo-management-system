
<?php

use App\Actions\Fortify\ResetUserPassword;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('does not send a password reset email to an inactive employee', function () {
    Notification::fake();

    $employee = User::factory()->create([
        'is_active' => false,
    ]);

    $status = Password::broker(config('fortify.passwords'))
        ->sendResetLink([
            'email' => $employee->email,
        ]);

    expect($status)->toBe(Password::RESET_LINK_SENT);

    Notification::assertNothingSent();

    $this->assertDatabaseMissing('password_reset_tokens', [
        'email' => $employee->email,
    ]);
});

it('rejects password reset for inactive employees', function () {
    $employee = User::factory()->create([
        'is_active' => false,
    ]);

    $originalPassword = $employee->password;

    expect(fn () => app(ResetUserPassword::class)->reset(
        $employee,
        [
            'password' => 'NewSecurePassword123!',
            'password_confirmation' => 'NewSecurePassword123!',
        ]
    ))->toThrow(ValidationException::class);

    expect($employee->fresh()->password)->toBe($originalPassword);
});

it('rejects a password that fails the configured password policy without changing the stored hash', function () {
    PasswordRule::defaults(fn () => PasswordRule::min(12)->mixedCase()->letters()->numbers()->symbols());
    $employee = User::factory()->create(['is_active' => true]);
    $originalPassword = $employee->password;

    expect(fn () => app(ResetUserPassword::class)->reset($employee, [
        'password' => 'short',
        'password_confirmation' => 'short',
    ]))->toThrow(ValidationException::class);

    expect($employee->fresh()->password)->toBe($originalPassword);
});

it('rejects mismatched or missing password confirmation without changing the stored hash', function (array $input) {
    $employee = User::factory()->create(['is_active' => true]);
    $originalPassword = $employee->password;

    expect(fn () => app(ResetUserPassword::class)->reset($employee, $input))
        ->toThrow(ValidationException::class);

    expect($employee->fresh()->password)->toBe($originalPassword);
})->with([
    'different confirmation' => [[
        'password' => 'NewSecurePassword123!',
        'password_confirmation' => 'DifferentSecurePassword123!',
    ]],
    'empty confirmation' => [[
        'password' => 'NewSecurePassword123!',
        'password_confirmation' => '',
    ]],
    'missing confirmation' => [[
        'password' => 'NewSecurePassword123!',
    ]],
]);

it('increments session version after a successful password reset', function () {
    $employee = User::factory()->create([
        'is_active' => true,
        'session_version' => 2,
    ]);

    app(ResetUserPassword::class)->reset($employee, [
        'password' => 'NewSecurePassword123!',
        'password_confirmation' => 'NewSecurePassword123!',
    ]);

    $employee = $employee->fresh();

    expect(Hash::check('NewSecurePassword123!', $employee->password))
        ->toBeTrue()
        ->and($employee->session_version)->toBe(3)
        ->and($employee->is_active)->toBeTrue();
});

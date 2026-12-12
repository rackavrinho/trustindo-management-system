<?php

use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::resetPasswords());
});

test('the password assistance page remains available', function () {
    $this->get(route('password.request'))->assertOk();
});

test('email recovery routes cannot issue or use reset tokens', function () {
    Notification::fake();
    $user = User::factory()->create(['is_active' => true]);
    $originalPassword = $user->password;
    $oldToken = Password::broker(config('fortify.passwords'))->createToken($user);

    $this->post(route('password.email'), ['email' => $user->email])->assertNotFound();
    $this->get(route('password.reset', ['token' => $oldToken, 'email' => $user->email]))->assertNotFound();
    $this->post(route('password.update'), [
        'token' => $oldToken,
        'email' => $user->email,
        'password' => 'NewSecurePassword123!',
        'password_confirmation' => 'NewSecurePassword123!',
    ])->assertNotFound();

    expect($user->fresh()->password)->toBe($originalPassword);
    $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
    Notification::assertNothingSent();
});

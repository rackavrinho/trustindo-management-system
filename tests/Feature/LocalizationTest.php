<?php

use App\Models\User;
use Illuminate\Support\Facades\Validator;

test('authentication failures use one Indonesian message for known and unknown accounts', function () {
    app()->setLocale('id');
    $knownUser = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);
    $message = 'Email atau kata sandi yang diberikan tidak cocok.';

    $this->post(route('login.store'), [
        'email' => $knownUser->email,
        'password' => 'wrong-password',
    ])->assertSessionHasErrors(['email' => $message]);

    $this->post(route('login.store'), [
        'email' => 'unknown@example.test',
        'password' => 'wrong-password',
    ])->assertSessionHasErrors(['email' => $message]);
});

test('validation messages use readable Indonesian labels for customer and nested destination fields', function () {
    app()->setLocale('id');
    $validator = Validator::make([], [
        'responsible_user_id' => ['required'],
        'destinations.0.distance_km' => ['required'],
    ]);

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->all())->toContain('penanggung jawab internal wajib diisi.')
        ->toContain('jarak tujuan pertama (km) wajib diisi.');
});

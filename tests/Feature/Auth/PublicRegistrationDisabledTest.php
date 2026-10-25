<?php

use Illuminate\Support\Facades\Route;

test('public registration routes are disabled', function () {
    expect(Route::has('register'))->toBeFalse();

    $this->get('/register')
        ->assertNotFound();

    $this->post('/register', [
        'name' => 'Unauthorized User',
        'email' => 'unauthorized@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertNotFound();

    $this->assertDatabaseMissing('users', [
        'email' => 'unauthorized@example.com',
    ]);
});

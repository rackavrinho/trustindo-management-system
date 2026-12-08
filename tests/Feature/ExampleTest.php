<?php

use App\Models\User;

test('home redirects guests to the login screen', function () {
    $this->get(route('home'))
        ->assertRedirect(route('login'));
});

test('authenticated users reach the dashboard through the login redirect without a loop', function () {
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->get(route('home'))
        ->assertRedirect(route('login'));

    $this->get(route('login'))
        ->assertRedirect(route('dashboard', absolute: false));

    $this->get(route('dashboard'))
        ->assertOk();
});

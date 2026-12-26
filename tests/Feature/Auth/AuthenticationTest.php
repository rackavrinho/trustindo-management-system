<?php

use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertOk();
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('active business users land on Dashboard even without a Dashboard module grant', function () {
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);
    $role = Role::query()->create(['name' => 'User', 'slug' => 'user']);
    $user->roles()->attach($role);
    $user->configureModuleAccess(['sales']);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));
});

test('Admin lands on Dashboard without changing its department-scoped module access', function () {
    $department = Department::query()->create(['code' => 'SALES', 'name' => 'Sales', 'is_active' => true]);
    $role = Role::query()->create(['name' => 'Admin', 'slug' => 'admin']);
    $permission = Permission::query()->create(['name' => 'View Customers', 'slug' => 'customers.view', 'module' => 'customers']);
    $role->permissions()->attach($permission);
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $user->roles()->attach($role);
    $user->configureModuleAccess(['sales']);
    $user->departmentAccessScopes()->sync([$department->id]);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));
});

test('users with two factor enabled are redirected to two factor challenge', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $secret = app(TwoFactorAuthenticationProvider::class)
        ->generateSecretKey();

    $user->forceFill([
        'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $response = $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));
    $response->assertSessionHas('login.id', $user->id);

    $this->assertGuest();
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('login'))
        ->assertHeader('Cache-Control', 'max-age=0, no-store, private');

    $this->assertGuest();
});

test('authenticated Inertia pages are private, not stored, and encrypted in browser history', function () {
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);

    $dashboard = $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
        ->assertInertia(fn ($page) => expect($page->toArray())->toHaveKey('encryptHistory'));

    $this->get(route('dashboard'), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => Inertia::getVersion(),
    ])->assertOk()
        ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
        ->assertJsonPath('encryptHistory', true);

    $this->get(route('profile.edit'))
        ->assertOk()
        ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
        ->assertInertia(fn ($page) => expect($page->toArray())->toHaveKey('encryptHistory'));
});

test('logout clears Inertia history and a different account cannot recover the previous page', function () {
    $firstUser = User::factory()->create([
        'name' => 'First Session User',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);
    $secondUser = User::factory()->create([
        'name' => 'Second Session User',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($firstUser)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('auth.user.email', $firstUser->email));
    $csrfBeforeLogout = $this->app['session.store']->token();

    $this->post(route('logout'), [], ['X-Inertia' => 'true'])
        ->assertRedirect(route('login'))
        ->assertHeader('Cache-Control', 'max-age=0, no-store, private');

    $this->assertGuest();
    expect($this->app['session.store']->token())->not->toBe($csrfBeforeLogout);

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->get(route('login'))
        ->assertOk()
        ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
        ->assertInertia(fn ($page) => expect($page->toArray())->toHaveKey('clearHistory')
            ->and($page->where('auth.user', null)));

    $this->post(route('login.store'), ['email' => $secondUser->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));
    $this->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('auth.user.email', $secondUser->email)
            ->where('auth.user.name', 'Second Session User'));
});

test('users are rate limited', function () {
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $throttleKey = md5('login'.implode('|', [$user->email, '127.0.0.1']));
    RateLimiter::increment($throttleKey, amount: 5);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);
    $retryAfter = (int) $response->headers->get('Retry-After');

    $response->assertRedirect(route('login', absolute: false))
        ->assertSessionHasErrors([
            'email' => "Terlalu banyak percobaan login. Silakan coba lagi dalam {$retryAfter} detik.",
        ])
        ->assertSessionHas('login_throttle_seconds', $retryAfter)
        ->assertHeader('Retry-After');
    expect($retryAfter)->toBeGreaterThan(0)
        ->and($retryAfter)->toBeLessThanOrEqual(60);

    $this->get(route('login'))
        ->assertInertia(fn ($page) => $page
            ->component('auth/login')
            ->where('loginThrottleSeconds', $retryAfter));

    $this->travel($retryAfter + 1)->seconds();
    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

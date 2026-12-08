<?php

use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Cache::flush();
    config(['fortify.email_verification_enabled' => false]);
    $this->user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
        'password' => Hash::make('StrongPassword123!'),
    ]);
});

it('records login failures, successful login, and logout without credentials', function () {
    $this->post(route('login'), ['email' => $this->user->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors('email');
    $this->post(route('login'), ['email' => $this->user->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors('email');

    $this->assertDatabaseCount('audit_logs', 1);
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'authentication.failed',
        'subject_type' => $this->user->getMorphClass(),
        'subject_id' => $this->user->id,
    ]);

    $this->post(route('login'), ['email' => $this->user->email, 'password' => 'StrongPassword123!'])
        ->assertRedirect();

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'authentication.login',
        'actor_id' => $this->user->id,
        'subject_id' => $this->user->id,
    ]);

    $this->post(route('logout'))->assertRedirect();

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'authentication.logout',
        'actor_id' => $this->user->id,
        'subject_id' => $this->user->id,
    ]);

    expect(json_encode(DB::table('audit_logs')->get()->toArray()))
        ->not->toContain('StrongPassword123!')
        ->not->toContain('wrong-password');
});

it('keeps the normal failed-login response when audit recording fails', function () {
    $audit = Mockery::mock(AuditLogService::class);
    $audit->shouldReceive('recordAuthenticationEvent')->once()->andThrow(new RuntimeException('audit unavailable'));
    $this->app->instance(AuditLogService::class, $audit);

    $this->post(route('login'), ['email' => $this->user->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors('email');
});

it('records self-service password changes without logging password values', function () {
    $this->actingAs($this->user)
        ->put(route('user-password.update'), [
            'current_password' => 'StrongPassword123!',
            'password' => 'ChangedPassword456!',
            'password_confirmation' => 'ChangedPassword456!',
        ])
        ->assertRedirect();

    $audit = DB::table('audit_logs')->where('action', 'authentication.password_changed')->sole();

    expect($audit->actor_id)->toBe($this->user->id)
        ->and($audit->subject_id)->toBe($this->user->id)
        ->and($audit->new_values)->not->toContain('ChangedPassword456!')
        ->and($audit->new_values)->not->toContain('StrongPassword123!');
});

it('records an unknown-account authentication failure without recording the submitted email', function () {
    $this->post(route('login'), ['email' => 'unknown@example.test', 'password' => 'wrong-password'])
        ->assertSessionHasErrors('email');

    $audit = DB::table('audit_logs')->where('action', 'authentication.failed')->first();

    expect($audit)->not->toBeNull()
        ->and($audit->subject_type)->toBe('authentication.attempt')
        ->and($audit->subject_id)->toBe(0)
        ->and($audit->actor_id)->toBeNull()
        ->and($audit->old_values)->toBeNull()
        ->and($audit->new_values)->toContain('denied')
        ->and($audit->new_values)->not->toContain('unknown@example.test');
});

<?php

use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->service = app(AuditLogService::class);

    $this->admin = User::factory()->create([
        'is_active' => true,
    ]);

    $this->employee = User::factory()->create([
        'is_active' => true,
    ]);
});

it('records an employee update with actor and subject', function () {
    $request = Request::create('/settings/users/2', 'PUT', [], [], [], [
        'REMOTE_ADDR' => '192.0.2.10',
        'HTTP_USER_AGENT' => 'Pest Audit Test',
    ]);

    $log = $this->service->recordUserAction(
        subject: $this->employee,
        actor: $this->admin,
        action: 'user.updated',
        oldValues: ['name' => 'Old Name'],
        newValues: ['name' => 'New Name'],
        request: $request,
    );

    $log = $log->fresh();

    expect($log->actor->is($this->admin))->toBeTrue()
        ->and($log->subject->is($this->employee))->toBeTrue()
        ->and($log->action)->toBe('user.updated')
        ->and($log->old_values)->toBe(['name' => 'Old Name'])
        ->and($log->new_values)->toBe(['name' => 'New Name'])
        ->and($log->ip_address)->toBe('192.0.2.10')
        ->and($log->user_agent)->toBe('Pest Audit Test');

    $this->assertDatabaseCount('audit_logs', 1);
});

it('excludes sensitive fields from audit logs', function () {
    $log = $this->service->recordUserAction(
        subject: $this->employee,
        actor: $this->admin,
        action: 'user.updated',
        oldValues: [
            'name' => 'Old Name',
            'password' => 'secret-password',
            'remember_token' => 'secret-token',
        ],
        newValues: [
            'name' => 'New Name',
            'password' => 'new-secret-password',
            'two_factor_secret' => 'sensitive-secret',
        ],
    );

    $log = $log->fresh();

    expect($log->old_values)->toBe([
        'name' => 'Old Name',
    ])->and($log->new_values)->toBe([
        'name' => 'New Name',
    ]);
});

it('supports system actions without an authenticated actor', function () {
    $log = $this->service->recordUserAction(
        subject: $this->employee,
        actor: null,
        action: 'user.created',
        newValues: [
            'name' => $this->employee->name,
            'email' => $this->employee->email,
        ],
    );

    $log = $log->fresh();

    expect($log->actor)->toBeNull()
        ->and($log->old_values)->toBeNull()
        ->and($log->new_values['email'])->toBe($this->employee->email);
});

it('rejects unsupported audit actions', function () {
    expect(fn () => $this->service->recordUserAction(
        subject: $this->employee,
        actor: $this->admin,
        action: 'user.password_exposed',
    ))->toThrow(InvalidArgumentException::class);

    $this->assertDatabaseCount('audit_logs', 0);
});

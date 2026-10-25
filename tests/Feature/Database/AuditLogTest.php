
<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('stores an audit log with actor and subject', function () {
    $admin = User::factory()->create([
        'is_active' => true,
    ]);

    $employee = User::factory()->create([
        'is_active' => true,
    ]);

    $log = AuditLog::create([
        'actor_id' => $admin->id,
        'subject_type' => $employee->getMorphClass(),
        'subject_id' => $employee->id,
        'action' => 'user.deactivated',
        'old_values' => [
            'is_active' => true,
        ],
        'new_values' => [
            'is_active' => false,
        ],
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Pest Test',
    ]);

    $log = $log->fresh();

    expect($log->actor->is($admin))->toBeTrue()
        ->and($log->subject->is($employee))->toBeTrue()
        ->and($log->action)->toBe('user.deactivated')
        ->and($log->old_values)->toBe([
            'is_active' => true,
        ])
        ->and($log->new_values)->toBe([
            'is_active' => false,
        ])
        ->and($log->created_at)->not->toBeNull();
});

it('allows audit logs without an authenticated actor', function () {
    $employee = User::factory()->create();

    $log = AuditLog::create([
        'actor_id' => null,
        'subject_type' => $employee->getMorphClass(),
        'subject_id' => $employee->id,
        'action' => 'user.system_created',
        'old_values' => null,
        'new_values' => [
            'user_id' => $employee->id,
        ],
    ]);

    expect($log->fresh()->actor)->toBeNull()
        ->and($log->fresh()->subject->is($employee))->toBeTrue();
});

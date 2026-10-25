
<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $employee = User::factory()->create();

    $this->log = AuditLog::create([
        'actor_id' => null,
        'subject_type' => $employee->getMorphClass(),
        'subject_id' => $employee->id,
        'action' => 'user.created',
        'new_values' => [
            'name' => $employee->name,
        ],
    ]);
});

it('allows creating a new audit log', function () {
    $this->assertDatabaseHas('audit_logs', [
        'id' => $this->log->id,
        'action' => 'user.created',
    ]);
});

it('prevents updating audit logs through Eloquent', function () {
    $this->log->action = 'user.updated';

    expect(fn () => $this->log->save())
        ->toThrow(LogicException::class);

    expect($this->log->fresh()->action)->toBe('user.created');
});

it('prevents deleting audit logs through Eloquent', function () {
    expect(fn () => $this->log->delete())
        ->toThrow(LogicException::class);

    $this->assertDatabaseHas('audit_logs', [
        'id' => $this->log->id,
    ]);
});

it('prevents direct database updates', function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Requires PostgreSQL.');
    }

    expect(fn () => DB::transaction(
        fn () => DB::table('audit_logs')
            ->where('id', $this->log->id)
            ->update(['action' => 'user.updated'])
    ))->toThrow(QueryException::class);

    expect($this->log->fresh()->action)->toBe('user.created');
});

it('prevents direct database deletes', function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Requires PostgreSQL.');
    }

    expect(fn () => DB::transaction(
        fn () => DB::table('audit_logs')
            ->where('id', $this->log->id)
            ->delete()
    ))->toThrow(QueryException::class);

    $this->assertDatabaseHas('audit_logs', [
        'id' => $this->log->id,
    ]);
});

it('prevents truncating audit logs', function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Requires PostgreSQL.');
    }

    expect(fn () => DB::transaction(
        fn () => DB::statement('TRUNCATE TABLE audit_logs')
    ))->toThrow(QueryException::class);

    $this->assertDatabaseHas('audit_logs', [
        'id' => $this->log->id,
    ]);
});

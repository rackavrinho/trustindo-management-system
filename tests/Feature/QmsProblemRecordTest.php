<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\InternalAudit;
use App\Models\Permission;
use App\Models\Position;
use App\Models\ProblemRecord;
use App\Models\Role;
use App\Models\User;
use App\Services\ProblemRecordAuthorization;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function problemDepartment(string $label = 'Problem Department'): Department
{
    $suffix = strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));

    return Department::query()->create(['code' => 'PR'.$suffix, 'name' => $label.' '.$suffix, 'is_active' => true]);
}

/** @param list<string> $permissions */
function problemActor(Department $department, array $permissions = ['qms.access', 'problem_records.view', 'problem_records.create', 'problem_records.update', 'problem_records.change_status'], bool $configured = false, array $modules = ['qms']): User
{
    $suffix = bin2hex(random_bytes(4));
    $role = Role::query()->create(['name' => 'Problem Test Role', 'slug' => 'problem_test_'.$suffix]);
    $ids = collect($permissions)->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug],
        ['name' => $slug, 'module' => $slug === 'qms.access' || str_starts_with($slug, 'problem_records.') || str_starts_with($slug, 'internal_audits.') ? 'qms' : 'hr_ga'],
    )->getKey());
    $role->permissions()->sync($ids);
    $position = Position::query()->create(['department_id' => $department->getKey(), 'code' => 'PR-POS-'.$suffix, 'name' => 'Problem Tester']);
    $user = User::factory()->create(['position_id' => $position->getKey(), 'email_verified_at' => now(), 'is_active' => true, 'module_access_configured' => $configured]);
    $user->roles()->attach($role->getKey());
    if ($configured) {
        $user->configureModuleAccess($modules);
    }

    return $user;
}

function problemEmployee(Department $department, User $creator, string $status = 'active'): Employee
{
    return Employee::query()->create(['employee_number' => 'PR-'.strtoupper(substr(bin2hex(random_bytes(4)), 0, 6)), 'name' => 'Problem Responsible', 'department_id' => $department->getKey(), 'employment_status' => $status, 'created_by' => $creator->getKey()]);
}

/** @return array<string, mixed> */
function problemPayload(Department $department, array $overrides = []): array
{
    return array_merge([
        'submission_token' => (string) Str::uuid(), 'problem_number' => ' pr-2026-001 ', 'title' => 'Packaging control issue',
        'problem_type' => 'Process', 'description' => 'Description contains confidential free text.', 'department_id' => $department->getKey(),
        'responsible_employee_id' => null, 'reported_date' => '2026-12-01', 'due_date' => '2026-12-10', 'follow_up' => 'Follow-up contains private notes.',
    ], $overrides);
}

function problemRecord(User $creator, Department $department, array $overrides = []): ProblemRecord
{
    $status = $overrides['status'] ?? 'open';
    unset($overrides['status']);
    $record = ProblemRecord::query()->create(array_merge([
        'submission_token' => (string) Str::uuid(), 'problem_number' => 'PR-'.strtoupper(substr(bin2hex(random_bytes(5)), 0, 8)),
        'title' => 'Fixture problem', 'problem_type' => 'Process', 'description' => 'Fixture description', 'department_id' => $department->getKey(),
        'reported_date' => '2026-12-01', 'created_by' => $creator->getKey(),
    ], $overrides));
    $record->forceFill(['status' => $status])->save();

    return $record;
}

it('creates a standalone normalized Problem Record with safe audit data and open status', function (): void {
    $department = problemDepartment();
    $actor = problemActor($department);
    $employee = problemEmployee($department, $actor);
    $spoofedActor = User::factory()->create();
    $this->actingAs($actor)->post(route('qms.problem-records.store'), problemPayload($department, [
        'responsible_employee_id' => $employee->id,
        'status' => 'completed',
        'created_by' => $spoofedActor->id,
    ]))->assertRedirect();
    $record = ProblemRecord::query()->firstOrFail();
    $log = AuditLog::query()->where('subject_type', $record->getMorphClass())->firstOrFail();
    expect($record->problem_number)->toBe('PR-2026-001')->and($record->status)->toBe('open')->and($record->responsible_employee_id)->toBe($employee->id)
        ->and(InternalAudit::query()->count())->toBe(0)->and($log->actor_id)->toBe($actor->id)->and($log->action)->toBe('problem_record.created')
        ->and($log->new_values)->not->toHaveKey('description')->and($log->new_values)->not->toHaveKey('follow_up');
});

it('rejects duplicate problem numbers after normalization', function (): void {
    $department = problemDepartment();
    $actor = problemActor($department);
    $this->actingAs($actor)->post(route('qms.problem-records.store'), problemPayload($department))->assertRedirect();
    $this->post(route('qms.problem-records.store'), problemPayload($department, ['submission_token' => (string) Str::uuid(), 'problem_number' => ' PR-2026-001 ']))->assertSessionHasErrors('problem_number');
    expect(ProblemRecord::query()->count())->toBe(1);
});

it('validates active department and same-department responsible Employee', function (): void {
    $department = problemDepartment();
    $other = problemDepartment();
    $actor = problemActor($department);
    $employee = problemEmployee($other, $actor);
    $this->actingAs($actor)->post(route('qms.problem-records.store'), problemPayload($department, ['responsible_employee_id' => $employee->id]))->assertSessionHasErrors('responsible_employee_id');
    $department->forceFill(['is_active' => false])->save();
    $this->post(route('qms.problem-records.store'), problemPayload($department, ['submission_token' => (string) Str::uuid(), 'problem_number' => 'PR-INACTIVE-DEPT']))->assertForbidden();
});

it('rejects a new inactive responsible Employee', function (): void {
    $department = problemDepartment();
    $actor = problemActor($department);
    $employee = problemEmployee($department, $actor, 'inactive');
    $this->actingAs($actor)->post(route('qms.problem-records.store'), problemPayload($department, ['responsible_employee_id' => $employee->id]))->assertSessionHasErrors('responsible_employee_id');
});

it('preserves a historical inactive responsible Employee on update', function (): void {
    $department = problemDepartment();
    $actor = problemActor($department);
    $employee = problemEmployee($department, $actor);
    $record = problemRecord($actor, $department, ['responsible_employee_id' => $employee->id]);
    $employee->forceFill(['employment_status' => 'inactive'])->save();
    $payload = problemPayload($department, ['problem_number' => $record->problem_number, 'responsible_employee_id' => $employee->id, 'title' => 'Updated title']);
    unset($payload['submission_token']);
    $this->actingAs($actor)->put(route('qms.problem-records.update', $record), $payload)->assertRedirect();
    expect($record->fresh()->responsible_employee_id)->toBe($employee->id);
});

it('preserves the original Problem Record department when its responsible Employee transfers departments', function (): void {
    $department = problemDepartment();
    $newDepartment = problemDepartment();
    $actor = problemActor($department);
    $employee = problemEmployee($department, $actor);
    $record = problemRecord($actor, $department, ['responsible_employee_id' => $employee->id]);
    $employee->forceFill(['department_id' => $newDepartment->id])->save();

    $this->actingAs($actor)->get(route('qms.problem-records.show', $record))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('record.department.id', $department->id)
            ->where('record.department.name', $department->name)
            ->where('record.description', $record->description)
            ->where('record.responsible_employee.name', $employee->name));

    $this->get(route('qms.problem-records.edit', $record))->assertInertia(fn (Assert $page) => $page
        ->where('employees.0.historical_assignment', true));

    $payload = problemPayload($department, [
        'problem_number' => $record->problem_number,
        'responsible_employee_id' => $employee->id,
        'title' => 'Administrative update after transfer',
    ]);
    unset($payload['submission_token']);
    $this->put(route('qms.problem-records.update', $record), $payload)->assertRedirect();
    expect($record->fresh()->department_id)->toBe($department->id)
        ->and($record->fresh()->responsible_employee_id)->toBe($employee->id);
});

it('limits a selected employee reference to the record department while retaining valid historical assignments', function (): void {
    $department = problemDepartment('Scoped Problem Department');
    $otherDepartment = problemDepartment('Other Problem Department');
    $actor = problemActor($department);
    $employee = problemEmployee($otherDepartment, $actor);
    $authorization = app(ProblemRecordAuthorization::class);

    expect($authorization->employees($actor, $department->id, $employee->id)->whereKey($employee->id)->exists())->toBeFalse();

    problemRecord($actor, $department, ['responsible_employee_id' => $employee->id]);

    expect($authorization->employees($actor, $department->id, $employee->id)->whereKey($employee->id)->exists())->toBeTrue();
});

it('rejects a due date before reported date and invalid status', function (): void {
    $department = problemDepartment();
    $actor = problemActor($department);
    $this->actingAs($actor)->post(route('qms.problem-records.store'), problemPayload($department, ['due_date' => '2026-11-30']))->assertSessionHasErrors('due_date');
    $record = problemRecord($actor, $department);
    $this->patch(route('qms.problem-records.change-status', $record), ['status' => 'closed'])->assertSessionHasErrors('status');
});

it('filters search, status, report dates and overdue while summaries remain authorized-scope totals', function (): void {
    $department = problemDepartment();
    $actor = problemActor($department);
    problemRecord($actor, $department, ['title' => 'Needle open', 'status' => 'open', 'reported_date' => '2026-12-01']);
    problemRecord($actor, $department, ['title' => 'Needle underway', 'status' => 'in_progress', 'reported_date' => '2026-12-02']);
    problemRecord($actor, $department, ['title' => 'Other done', 'status' => 'completed', 'reported_date' => '2026-12-03']);
    $this->actingAs($actor)->get(route('qms.problem-records.index', ['search' => 'Needle', 'status' => 'in_progress', 'from' => '2026-12-02', 'to' => '2026-12-02']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('summary.total', 3)->where('summary.open', 1)->where('summary.in_progress', 1)->where('summary.completed', 1)->where('records.total', 1)->where('records.data.0.title', 'Needle underway')->where('records.data.0.canUpdate', true));
});

it('calculates overdue using Jakarta date boundaries and excludes completed or missing due dates', function (): void {
    $department = problemDepartment();
    $actor = problemActor($department);
    $late = problemRecord($actor, $department, ['due_date' => '2026-12-04']);
    problemRecord($actor, $department, ['due_date' => '2026-12-05']);
    problemRecord($actor, $department, ['due_date' => '2026-12-03', 'status' => 'completed']);
    problemRecord($actor, $department, ['due_date' => null]);
    Carbon::setTestNow(Carbon::parse('2026-12-05 00:01:00', 'Asia/Jakarta'));
    try {
        $this->actingAs($actor)->get(route('qms.problem-records.index', ['overdue' => 1]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('summary.overdue', 1)->where('records.total', 1)->where('records.data.0.id', $late->id)->where('records.data.0.overdue', true)->where('records.data.0.canUpdate', true));
    } finally {
        Carbon::setTestNow();
    }
});

it('does not count a due date of today as overdue', function (): void {
    $department = problemDepartment();
    $actor = problemActor($department);
    problemRecord($actor, $department, ['due_date' => '2026-12-05']);
    Carbon::setTestNow(Carbon::parse('2026-12-05 23:59:00', 'Asia/Jakarta'));
    try {
        $this->actingAs($actor)->get(route('qms.problem-records.index'))->assertInertia(fn (Assert $page) => $page->where('summary.overdue', 0));
    } finally {
        Carbon::setTestNow();
    }
});

it('supports pagination without changing authorized summary counts', function (): void {
    $department = problemDepartment();
    $actor = problemActor($department);
    foreach (range(1, 12) as $index) {
        problemRecord($actor, $department, ['problem_number' => 'PR-PAGE-'.$index]);
    }
    $this->actingAs($actor)->get(route('qms.problem-records.index', ['page' => 2]))->assertInertia(fn (Assert $page) => $page->where('summary.total', 12)->where('records.current_page', 2)->where('records.per_page', 10)->where('records.data', fn ($rows) => count($rows) === 2));
});

it('updates records without changing status and audits changed values including description', function (): void {
    $department = problemDepartment();
    $actor = problemActor($department);
    $record = problemRecord($actor, $department);
    $payload = problemPayload($department, ['problem_number' => $record->problem_number, 'title' => 'Revised title', 'description' => 'Revised problem description', 'follow_up' => 'Revised follow-up note']);
    unset($payload['submission_token']);
    $this->actingAs($actor)->put(route('qms.problem-records.update', $record), $payload)->assertRedirect();
    $log = AuditLog::query()->where('action', 'problem_record.updated')->firstOrFail();
    expect($record->fresh()->status)->toBe('open')
        ->and($log->new_values['changed_fields'])->toContain('description')
        ->and($log->old_values['description'])->toBe('Fixture description')
        ->and($log->old_values['title'])->toBe('Fixture problem')
        ->and($log->new_values['title'])->toBe('Revised title')
        ->and($log->new_values['description'])->toBe('Revised problem description')
        ->and($log->old_values['follow_up'])->toBeNull()
        ->and($log->new_values['follow_up'])->toBe('Revised follow-up note');
});

it('changes status manually, records old and new values, and makes repeat status requests idempotent', function (): void {
    $department = problemDepartment();
    $actor = problemActor($department);
    $record = problemRecord($actor, $department);
    $this->actingAs($actor)->patch(route('qms.problem-records.change-status', $record), ['status' => 'completed'])->assertRedirect();
    $count = AuditLog::query()->where('action', 'problem_record.status_changed')->count();
    $this->patch(route('qms.problem-records.change-status', $record), ['status' => 'completed'])->assertRedirect();
    $log = AuditLog::query()->where('action', 'problem_record.status_changed')->firstOrFail();
    expect($record->fresh()->status)->toBe('completed')->and($count)->toBe(1)->and($log->old_values['status'])->toBe('open')->and($log->new_values['status'])->toBe('completed')->and(AuditLog::query()->where('action', 'problem_record.status_changed')->count())->toBe(1);
});

it('denies direct route access without explicit QMS and Problem Record permissions including Super Admin by name', function (): void {
    $department = problemDepartment();
    $record = problemRecord(problemActor($department), $department);
    $user = problemActor($department, []);
    $role = $user->roles()->firstOrFail();
    $role->update(['name' => 'Super Admin', 'slug' => 'super_admin']);
    $this->actingAs($user)->get(route('qms.problem-records.index'))->assertForbidden();
    $this->get(route('qms.problem-records.show', $record))->assertForbidden();
    $this->post(route('qms.problem-records.store'), problemPayload($department))->assertForbidden();
});

it('enforces department scope on listing, summary, detail and mutations unless explicitly granted cross scope', function (): void {
    $department = problemDepartment();
    $other = problemDepartment();
    $actor = problemActor($department);
    $own = problemRecord($actor, $department);
    $outside = problemRecord($actor, $other);
    $this->actingAs($actor)->get(route('qms.problem-records.index'))->assertInertia(fn (Assert $page) => $page->where('summary.total', 1)->where('records.total', 1)->where('records.data.0.id', $own->id)->where('records.data.0.canUpdate', true));
    $this->get(route('qms.problem-records.show', $outside))->assertForbidden();
    $payload = problemPayload($other, ['problem_number' => $outside->problem_number]);
    unset($payload['submission_token']);
    $this->put(route('qms.problem-records.update', $outside), $payload)->assertForbidden();
    $cross = problemActor($department, ['qms.access', 'problem_records.view', 'problem_records.update', 'problem_records.cross_department']);
    $this->actingAs($cross)->get(route('qms.problem-records.index'))->assertInertia(fn (Assert $page) => $page->where('records.data.0.canUpdate', true));
    $this->get(route('qms.problem-records.show', $outside))->assertOk();
});

it('requires QMS in configured module allowlists and does not infer QMS access from HRGA', function (): void {
    $department = problemDepartment();
    $user = problemActor($department, ['qms.access', 'problem_records.view'], true, ['hr_ga']);
    $this->actingAs($user)->get(route('qms.problem-records.index'))->assertForbidden();
    $role = $user->roles()->firstOrFail();
    $role->permissions()->attach(Permission::query()->firstOrCreate(['slug' => 'hr_ga.access'], ['name' => 'HRGA access', 'module' => 'hr_ga'])->id);
    $user->configureModuleAccess(['hr_ga', 'qms']);
    $this->get(route('qms.problem-records.index'))->assertOk();
    $this->get(route('hr-ga.medical.index'))->assertForbidden();
});

it('isolates Problem Record permissions from Internal Audit permissions', function (): void {
    $department = problemDepartment();
    $record = problemRecord(problemActor($department), $department);
    $auditOnly = problemActor($department, ['qms.access', 'internal_audits.view']);
    $this->actingAs($auditOnly)->get(route('qms.problem-records.index'))->assertForbidden();
    $problemOnly = problemActor($department, ['qms.access', 'problem_records.view']);
    $this->actingAs($problemOnly)->get(route('qms.problem-records.index'))->assertOk();
    $this->get(route('qms.internal-audits.index'))->assertForbidden();
});

it('requires explicit status permission and does not treat QMS grants as HRGA or Medical grants', function (): void {
    $department = problemDepartment();
    $record = problemRecord(problemActor($department), $department);
    $viewer = problemActor($department, ['qms.access', 'problem_records.view']);
    $this->actingAs($viewer)->patch(route('qms.problem-records.change-status', $record), ['status' => 'completed'])->assertForbidden();
    $this->get(route('hr-ga.medical.index'))->assertForbidden();
});

it('requires qms access in addition to domain permission and does not let cross scope replace create permission', function (): void {
    $department = problemDepartment();
    $outside = problemDepartment();
    $domainOnly = problemActor($department, ['problem_records.view', 'problem_records.create']);
    $this->actingAs($domainOnly)->get(route('qms.problem-records.index'))->assertForbidden();

    $crossViewer = problemActor($department, ['qms.access', 'problem_records.view', 'problem_records.cross_department']);
    problemRecord($domainOnly, $outside);
    $this->actingAs($crossViewer)->get(route('qms.problem-records.index'))
        ->assertInertia(fn (Assert $page) => $page->where('summary.total', 1)->where('canCreate', false));
    $this->post(route('qms.problem-records.store'), problemPayload($outside))->assertForbidden();

    $noDepartment = problemActor($department);
    $noDepartment->forceFill(['position_id' => null])->save();
    $this->actingAs($noDepartment)->get(route('qms.problem-records.index'))
        ->assertInertia(fn (Assert $page) => $page->where('summary.total', 0)->where('canCreate', false));
    $this->post(route('qms.problem-records.store'), problemPayload($department))->assertForbidden();
});

it('keeps selectors limited to active employees in the selected and authorized department', function (): void {
    $department = problemDepartment();
    $other = problemDepartment();
    $actor = problemActor($department);
    $employee = problemEmployee($department, $actor);
    problemEmployee($other, $actor);
    $this->actingAs($actor)->get(route('qms.problem-records.create'))->assertInertia(fn (Assert $page) => $page->where('employees', fn ($employees) => count($employees) === 1 && $employees[0]['id'] === $employee->id));
});

it('does not create Internal Audit findings, Work Items or other records as a side effect', function (): void {
    $department = problemDepartment();
    $actor = problemActor($department);
    $auditCount = InternalAudit::query()->count();
    $workCount = DB::table('work_items')->count();
    $this->actingAs($actor)->post(route('qms.problem-records.store'), problemPayload($department))->assertRedirect();
    expect(InternalAudit::query()->count())->toBe($auditCount)->and(DB::table('work_items')->count())->toBe($workCount)->and(ProblemRecord::query()->count())->toBe(1);
});

it('enforces database status, normalized number and due date constraints', function (): void {
    $department = problemDepartment();
    $actor = problemActor($department);
    $record = problemRecord($actor, $department);
    expect(fn () => $record->newQuery()->whereKey($record->id)->update(['status' => 'closed']))->toThrow(QueryException::class);
    expect(fn () => ProblemRecord::query()->create(['submission_token' => (string) Str::uuid(), 'problem_number' => 'pr-bad', 'title' => 'x', 'problem_type' => 'x', 'description' => 'x', 'department_id' => $department->id, 'reported_date' => '2026-12-10', 'due_date' => '2026-12-09', 'created_by' => $actor->id]))->toThrow(QueryException::class);
});

it('exposes Problem Record navigation only with its independent effective view permission', function (): void {
    $department = problemDepartment();
    $viewer = problemActor($department, ['qms.access', 'problem_records.view']);
    $this->actingAs($viewer)->get(route('qms.problem-records.index'))->assertInertia(fn (Assert $page) => $page->where('auth.canViewProblemRecords', true)->where('auth.canViewInternalAudits', false));
    $auditViewer = problemActor($department, ['qms.access', 'internal_audits.view']);
    $this->actingAs($auditViewer)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('auth.canViewProblemRecords', false)->where('auth.canViewInternalAudits', true));
});

it('allows a scoped QMS Admin to change Problem Record status and keeps other departments forbidden', function (): void {
    app(RbacSeeder::class)->run();
    $qms = Department::query()->create(['code' => 'QMS', 'name' => 'QMS', 'is_active' => true]);
    $other = problemDepartment('Outside QMS');
    $creator = problemActor($qms);
    $record = problemRecord($creator, $qms);

    $adminRole = Role::query()->where('slug', 'admin')->firstOrFail();
    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->attach($adminRole);
    $admin->configureModuleAccess(['qms']);
    $admin->departmentAccessScopes()->sync([$qms->id]);

    expect($admin->hasPermission('problem_records.change_status'))->toBeTrue();
    $this->actingAs($admin)->patch(route('qms.problem-records.change-status', $record), ['status' => 'in_progress'])->assertRedirect();
    expect($record->fresh()->status)->toBe('in_progress');

    $outsideRecord = problemRecord($creator, $other);
    $this->patch(route('qms.problem-records.change-status', $outsideRecord), ['status' => 'completed'])->assertForbidden();
    expect($outsideRecord->fresh()->status)->toBe('open');
});

it('registers Problem Record permissions in the QMS module without automatic role grants', function (): void {
    app(RbacSeeder::class)->run();
    foreach (['problem_records.view', 'problem_records.create', 'problem_records.update', 'problem_records.change_status', 'problem_records.cross_department'] as $slug) {
        expect(Permission::query()->where('slug', $slug)->value('module'))->toBe('qms');
    }
    $superAdmin = Role::query()->where('slug', 'super_admin')->firstOrFail();
    expect($superAdmin->permissions()->whereIn('slug', ['problem_records.view', 'problem_records.create', 'problem_records.update', 'problem_records.change_status', 'problem_records.cross_department'])->pluck('permissions.slug')->all())->toBe(['problem_records.view']);
});

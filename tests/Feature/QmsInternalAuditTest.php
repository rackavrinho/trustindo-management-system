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
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function internalAuditDepartment(string $name = 'Audit Department'): Department
{
    $suffix = strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));

    return Department::query()->create([
        'code' => 'IA'.$suffix,
        'name' => $name.' '.$suffix,
        'is_active' => true,
    ]);
}

/** @param list<string> $permissions */
function internalAuditActor(Department $department, array $permissions = [
    'qms.access', 'internal_audits.view', 'internal_audits.create', 'internal_audits.update', 'internal_audits.change_status',
], bool $configured = false, array $modules = ['qms']): User
{
    $suffix = bin2hex(random_bytes(4));
    $role = Role::query()->create(['name' => 'Internal Audit Test Role', 'slug' => 'internal_audit_test_'.$suffix]);
    $ids = collect($permissions)->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug],
        ['name' => $slug, 'module' => str_starts_with($slug, 'internal_audits.') || $slug === 'qms.access' ? 'qms' : 'hr_ga'],
    )->getKey());
    $role->permissions()->sync($ids);

    $position = Position::query()->create([
        'department_id' => $department->getKey(),
        'code' => 'IA-POS-'.$suffix,
        'name' => 'Internal Audit Tester',
    ]);
    $user = User::factory()->create([
        'position_id' => $position->getKey(),
        'email_verified_at' => now(),
        'is_active' => true,
        'module_access_configured' => $configured,
    ]);
    $user->roles()->attach($role->getKey());
    if ($configured) {
        $user->configureModuleAccess($modules);
    }

    return $user;
}

function internalAuditEmployee(Department $department, User $creator, string $status = 'active'): Employee
{
    return Employee::query()->create([
        'employee_number' => 'EMP-'.strtoupper(substr(bin2hex(random_bytes(4)), 0, 6)),
        'name' => 'Internal Auditor',
        'department_id' => $department->getKey(),
        'employment_status' => $status,
        'created_by' => $creator->getKey(),
    ]);
}

/** @return array<string, mixed> */
function internalAuditPayload(Department $department, array $overrides = []): array
{
    return array_merge([
        'submission_token' => (string) Str::uuid(),
        'audit_number' => ' ia-2026-001 ',
        'title' => 'Operational process review',
        'audit_type' => 'Internal process review',
        'department_id' => $department->getKey(),
        'auditor_employee_id' => null,
        'scheduled_date' => '2026-12-10',
        'scope' => 'Review process controls and records.',
    ], $overrides);
}

function internalAuditRecord(User $creator, Department $department, array $overrides = []): InternalAudit
{
    $status = $overrides['status'] ?? 'scheduled';
    unset($overrides['status']);
    $record = InternalAudit::query()->create(array_merge([
        'submission_token' => (string) Str::uuid(),
        'audit_number' => 'IA-'.strtoupper(substr(bin2hex(random_bytes(5)), 0, 8)),
        'title' => 'Audit fixture',
        'audit_type' => 'Internal review',
        'department_id' => $department->getKey(),
        'scheduled_date' => '2026-12-10',
        'created_by' => $creator->getKey(),
    ], $overrides));
    $record->forceFill(['status' => $status])->save();

    return $record;
}

it('creates a normalized Internal Audit with a scheduled status and safe audit log', function (): void {
    $department = internalAuditDepartment();
    $actor = internalAuditActor($department);
    $auditor = internalAuditEmployee($department, $actor);
    $payload = internalAuditPayload($department, [
        'auditor_employee_id' => $auditor->getKey(),
        'status' => 'completed',
    ]);

    $this->actingAs($actor)->post(route('qms.internal-audits.store'), $payload)
        ->assertRedirect();

    $audit = InternalAudit::query()->firstOrFail();
    $log = AuditLog::query()->where('subject_type', $audit->getMorphClass())->firstOrFail();
    expect($audit->audit_number)->toBe('IA-2026-001')
        ->and($audit->status)->toBe('scheduled')
        ->and($audit->created_by)->toBe($actor->getKey())
        ->and($audit->auditor_employee_id)->toBe($auditor->getKey())
        ->and($log->actor_id)->toBe($actor->getKey())
        ->and($log->action)->toBe('internal_audit.created')
        ->and($log->new_values)->not->toHaveKey('scope')
        ->and(json_encode($log->new_values))->not->toContain('Review process controls');
});

it('rejects duplicate audit numbers after case and outer-space normalization', function (): void {
    $department = internalAuditDepartment();
    $actor = internalAuditActor($department);
    $this->actingAs($actor)->post(route('qms.internal-audits.store'), internalAuditPayload($department))->assertRedirect();
    $duplicate = internalAuditPayload($department, [
        'submission_token' => (string) Str::uuid(),
        'audit_number' => '  Ia-2026-001  ',
    ]);

    $this->post(route('qms.internal-audits.store'), $duplicate)->assertSessionHasErrors('audit_number');
    expect(InternalAudit::query()->count())->toBe(1);
});

it('validates active auditor assignment and permits an external department only with an explicit cross-department grant', function (): void {
    $department = internalAuditDepartment();
    $otherDepartment = internalAuditDepartment('External Department');
    $actor = internalAuditActor($department);
    $externalAuditor = internalAuditEmployee($otherDepartment, $actor);
    $payload = internalAuditPayload($department, ['auditor_employee_id' => $externalAuditor->getKey()]);

    $this->actingAs($actor)->post(route('qms.internal-audits.store'), $payload)
        ->assertSessionHasErrors('auditor_employee_id');

    $inactiveAuditor = internalAuditEmployee($department, $actor, 'inactive');
    $payload['auditor_employee_id'] = $inactiveAuditor->getKey();
    $payload['audit_number'] = 'IA-INACTIVE-1';
    $payload['submission_token'] = (string) Str::uuid();
    $this->post(route('qms.internal-audits.store'), $payload)->assertSessionHasErrors('auditor_employee_id');

    $crossActor = internalAuditActor($department, [
        'qms.access', 'internal_audits.view', 'internal_audits.create', 'internal_audits.cross_department',
    ]);
    $payload = internalAuditPayload($otherDepartment, [
        'audit_number' => 'IA-CROSS-1',
        'submission_token' => (string) Str::uuid(),
        'auditor_employee_id' => $externalAuditor->getKey(),
    ]);
    $this->actingAs($crossActor)->post(route('qms.internal-audits.store'), $payload)->assertRedirect();

    expect(InternalAudit::query()->where('audit_number', 'IA-CROSS-1')->value('department_id'))
        ->toBe($otherDepartment->getKey());
});

it('validates malformed Internal Audit departments without breaking auditor validation', function (): void {
    $department = internalAuditDepartment();
    $actor = internalAuditActor($department);
    $auditor = internalAuditEmployee($department, $actor);

    $this->actingAs($actor)->post(route('qms.internal-audits.store'), internalAuditPayload($department, [
        'department_id' => 'invalid',
        'auditor_employee_id' => $auditor->id,
    ]))->assertSessionHasErrors('department_id');
});

it('preserves and displays a historical auditor after Employee deactivation', function (): void {
    $department = internalAuditDepartment();
    $actor = internalAuditActor($department);
    $auditor = internalAuditEmployee($department, $actor);
    $audit = internalAuditRecord($actor, $department, ['auditor_employee_id' => $auditor->getKey()]);
    $auditor->forceFill(['employment_status' => 'inactive'])->save();

    $this->actingAs($actor)->get(route('qms.internal-audits.show', $audit))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('record.auditor.name', $auditor->name));

    $payload = internalAuditPayload($department, [
        'audit_number' => $audit->audit_number,
        'title' => 'Updated administrative title',
        'auditor_employee_id' => $auditor->getKey(),
        'scheduled_date' => '2026-12-11',
    ]);
    unset($payload['submission_token']);
    $this->put(route('qms.internal-audits.update', $audit), $payload)->assertRedirect();
    expect($audit->fresh()->auditor_employee_id)->toBe($auditor->getKey());
});

it('keeps an Internal Audit and its historical auditor reference in place after the Employee transfers departments', function (): void {
    $department = internalAuditDepartment();
    $newDepartment = internalAuditDepartment('Transferred Department');
    $actor = internalAuditActor($department);
    $auditor = internalAuditEmployee($department, $actor);
    $audit = internalAuditRecord($actor, $department, ['auditor_employee_id' => $auditor->id]);
    $auditor->forceFill(['department_id' => $newDepartment->id])->save();

    $this->actingAs($actor)->get(route('qms.internal-audits.show', $audit))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('record.department.id', $department->id)
            ->where('record.auditor.name', $auditor->name));

    $payload = internalAuditPayload($department, [
        'audit_number' => $audit->audit_number,
        'auditor_employee_id' => $auditor->id,
        'title' => 'Administrative update after transfer',
    ]);
    unset($payload['submission_token']);
    $this->put(route('qms.internal-audits.update', $audit), $payload)->assertRedirect();
    expect($audit->fresh()->department_id)->toBe($department->id)
        ->and($audit->fresh()->auditor_employee_id)->toBe($auditor->id);
});

it('supports scoped search, status and date filters with scope-consistent summary cards', function (): void {
    $department = internalAuditDepartment();
    $actor = internalAuditActor($department);
    internalAuditRecord($actor, $department, ['title' => 'Needle review', 'status' => 'scheduled']);
    internalAuditRecord($actor, $department, ['title' => 'Needle complete', 'status' => 'completed', 'scheduled_date' => '2026-12-11']);
    internalAuditRecord($actor, $department, ['title' => 'Other review', 'status' => 'in_progress']);

    $this->actingAs($actor)->get(route('qms.internal-audits.index', [
        'search' => 'Needle',
        'status' => 'completed',
        'from' => '2026-12-11',
        'to' => '2026-12-12',
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('summary.total', 3)
        ->where('summary.scheduled', 1)
        ->where('summary.in_progress', 1)
        ->where('summary.completed', 1)
        ->where('summary.open_findings', null)
        ->where('records.total', 1)
        ->where('records.data.0.title', 'Needle complete')
        ->where('records.data.0.canUpdate', true));
});

it('restricts list, detail, and mutation to the user department unless cross-department permission is granted', function (): void {
    $department = internalAuditDepartment();
    $otherDepartment = internalAuditDepartment();
    $actor = internalAuditActor($department);
    $own = internalAuditRecord($actor, $department);
    $outside = internalAuditRecord($actor, $otherDepartment);

    $this->actingAs($actor)->get(route('qms.internal-audits.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('records.total', 1)
            ->where('records.data.0.id', $own->getKey())
            ->where('records.data.0.canUpdate', true));
    $this->get(route('qms.internal-audits.show', $outside))->assertForbidden();
    $this->put(route('qms.internal-audits.update', $outside), [])->assertForbidden();

    $crossActor = internalAuditActor($department, [
        'qms.access', 'internal_audits.view', 'internal_audits.cross_department',
    ]);
    $this->actingAs($crossActor)->get(route('qms.internal-audits.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('records.total', 2)->where('records.data.0.canUpdate', false));
});

it('allows manual status changes, audits old and new status once, and treats repeats as no-op', function (): void {
    $department = internalAuditDepartment();
    $actor = internalAuditActor($department);
    $audit = internalAuditRecord($actor, $department);

    $this->actingAs($actor)->patch(route('qms.internal-audits.change-status', $audit), ['status' => 'completed'])->assertRedirect();
    $statusLogs = AuditLog::query()->where('subject_type', $audit->getMorphClass())->where('action', 'internal_audit.status_changed');
    expect($audit->fresh()->status)->toBe('completed')
        ->and($statusLogs->count())->toBe(1)
        ->and($statusLogs->first()->old_values)->toBe(['status' => 'scheduled'])
        ->and($statusLogs->first()->new_values['status'])->toBe('completed');

    $this->patch(route('qms.internal-audits.change-status', $audit), ['status' => 'completed'])->assertRedirect();
    $this->patch(route('qms.internal-audits.change-status', $audit), ['status' => 'unknown'])->assertSessionHasErrors('status');
    expect($statusLogs->count())->toBe(1);
});

it('does not allow unauthorized QMS, Super Admin name, or department name to bypass policy', function (): void {
    $department = Department::query()->create([
        'code' => 'QMS-'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)),
        'name' => 'QMS',
        'is_active' => true,
    ]);
    $actor = internalAuditActor($department, []);
    $audit = internalAuditRecord($actor, $department);
    $this->actingAs($actor)->get('/qms/internal-audits')->assertForbidden();
    $this->get(route('qms.internal-audits.show', $audit))->assertForbidden();

    $adminRole = Role::query()->create(['name' => 'Super Admin', 'slug' => 'super_admin', 'is_system' => true]);
    $admin = User::factory()->create(['email_verified_at' => now(), 'is_active' => true]);
    $admin->roles()->attach($adminRole);
    $this->actingAs($admin)->get('/qms/internal-audits')->assertForbidden();
});

it('requires explicit QMS module selection and does not grant HRGA or Medical access', function (): void {
    $department = internalAuditDepartment();
    $actor = internalAuditActor($department, [
        'qms.access', 'internal_audits.view',
    ], true, ['sales']);
    $this->actingAs($actor)->get('/qms/internal-audits')->assertForbidden();
    $actor->configureModuleAccess(['qms']);

    expect($actor->fresh()->hasPermission('qms.access'))->toBeTrue()
        ->and($actor->fresh()->hasPermission('hr_ga.access'))->toBeFalse()
        ->and($actor->fresh()->hasPermission('medical_records.view'))->toBeFalse();
    $this->get('/qms/internal-audits')->assertOk();
    $this->get(route('hr-ga.medical.index'))->assertForbidden();
});

it('exposes Internal Audit in navigation only to a user with effective view authorization', function (): void {
    $department = internalAuditDepartment();
    $actor = internalAuditActor($department);
    $this->actingAs($actor)->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('auth.canAccessQms', true)
        ->where('auth.canViewInternalAudits', true));

    $withoutView = internalAuditActor($department, ['qms.access']);
    $this->actingAs($withoutView)->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('auth.canAccessQms', true)
        ->where('auth.canViewInternalAudits', false));
});

it('does not create Problem Records, findings, or Work Items as an Internal Audit side effect', function (): void {
    $department = internalAuditDepartment();
    $actor = internalAuditActor($department);
    $workItemCount = Schema::hasTable('work_items') ? DB::table('work_items')->count() : null;

    $this->actingAs($actor)->post(route('qms.internal-audits.store'), internalAuditPayload($department))->assertRedirect();

    expect(Schema::hasTable('problem_records'))->toBeTrue()
        ->and(ProblemRecord::query()->count())->toBe(0)
        ->and(Schema::hasTable('internal_audit_findings'))->toBeFalse();
    if ($workItemCount !== null) {
        expect(DB::table('work_items')->count())->toBe($workItemCount);
    }
});

it('registers Internal Audit permissions without granting them automatically', function (): void {
    app(RbacSeeder::class)->run();
    $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $slugs = [
        'internal_audits.view', 'internal_audits.create', 'internal_audits.update',
        'internal_audits.change_status', 'internal_audits.cross_department',
    ];

    expect(Permission::query()->whereIn('slug', $slugs)->count())->toBe(5)
        ->and($role->permissions()->whereIn('permissions.slug', $slugs)->pluck('permissions.slug')->all())->toBe(['internal_audits.view']);
});

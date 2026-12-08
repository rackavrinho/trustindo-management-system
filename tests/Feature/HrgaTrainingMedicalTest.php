<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAttendanceRecord;
use App\Models\EmployeeLeaveRecord;
use App\Models\EmployeeTrainingRecord;
use App\Models\MedicalAdministrationRecord;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function hrgaTrainingMedicalActor(array $permissions, bool $configured = false): User
{
    $role = Role::query()->create(['name' => 'Training Medical Test Role', 'slug' => 'training_medical_'.bin2hex(random_bytes(4))]);
    $ids = collect($permissions)->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug], ['name' => $slug, 'module' => 'hr_ga'],
    )->getKey());
    $role->permissions()->sync($ids);
    $user = User::factory()->create(['email_verified_at' => now(), 'is_active' => true, 'module_access_configured' => $configured]);
    $user->roles()->attach($role);
    if ($configured) {
        $user->configureModuleAccess(['hr_ga']);
    }

    return $user;
}

function hrgaTrainingMedicalEmployee(User $creator, string $status = 'active'): Employee
{
    $code = 'TM'.strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
    $department = Department::query()->create(['code' => $code, 'name' => "Department {$code}", 'is_active' => true]);

    return Employee::query()->create(['name' => 'Training Medical Employee', 'department_id' => $department->id, 'employment_status' => $status, 'created_by' => $creator->id]);
}

function trainingPayload(Employee $employee, array $overrides = []): array
{
    return array_merge(['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'training_name' => 'Safety Orientation', 'provider' => 'Internal', 'start_date' => '2026-12-01', 'end_date' => '2026-12-02', 'notes' => 'Administrative note'], $overrides);
}

function medicalPayload(Employee $employee, array $overrides = []): array
{
    return array_merge(['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'scheduled_date' => '2026-12-10', 'completed_date' => '2026-12-10'], $overrides);
}

it('creates and updates an administrative Employee Training record without changing Employee or account state', function (): void {
    $actor = hrgaTrainingMedicalActor(['hr_ga.access', 'employee_trainings.view', 'employee_trainings.create', 'employee_trainings.update']);
    $employee = hrgaTrainingMedicalEmployee($actor);
    $account = User::factory()->create(['is_active' => true]);
    $payload = trainingPayload($employee);
    $this->actingAs($actor)->post(route('hr-ga.training.store'), $payload)->assertRedirect();
    $record = EmployeeTrainingRecord::query()->firstOrFail();
    $this->put(route('hr-ga.training.update', $record), [...$payload, 'submission_token' => null, 'employee_id' => 999, 'training_name' => 'Updated Training'])->assertRedirect();
    expect($record->fresh()->training_name)->toBe('Updated Training')
        ->and($employee->fresh()->employment_status)->toBe('active')
        ->and($account->fresh()->is_active)->toBeTrue()
        ->and(AuditLog::query()->where('subject_type', $record->getMorphClass())->count())->toBe(2);
});

it('creates and updates sparse Medical administrative dates and never exposes a clinical conclusion', function (): void {
    $actor = hrgaTrainingMedicalActor(['hr_ga.access', 'medical_records.view', 'medical_records.create', 'medical_records.update']);
    $employee = hrgaTrainingMedicalEmployee($actor);
    $this->actingAs($actor)->post(route('hr-ga.medical.store'), [...medicalPayload($employee), 'diagnosis' => 'SHOULD NOT BE STORED'])->assertRedirect();
    $record = MedicalAdministrationRecord::query()->firstOrFail();
    expect($record->getAttributes())->not->toHaveKey('diagnosis')
        ->and($record->getAttributes())->not->toHaveKey('notes');
    $this->put(route('hr-ga.medical.update', $record), ['scheduled_date' => '2026-12-11', 'completed_date' => null, 'diagnosis' => 'ignored'])->assertRedirect();
    expect($record->fresh()->scheduled_date->toDateString())->toBe('2026-12-11')
        ->and($record->fresh()->completed_date)->toBeNull();
    $this->get(route('hr-ga.medical.show', $record))->assertOk()->assertHeader('Cache-Control', 'max-age=0, no-store, private')->assertInertia(fn (Assert $page) => $page->missing('record.diagnosis')->missing('record.notes')->missing('record.result'));
    $audit = AuditLog::query()->where('subject_type', $record->getMorphClass())->firstOrFail();
    expect($audit->new_values)->not->toHaveKey('diagnosis')->and($audit->new_values)->not->toHaveKey('completed_date');
});

it('validates training and medical date order and rejects duplicate submission tokens', function (): void {
    $actor = hrgaTrainingMedicalActor(['hr_ga.access', 'employee_trainings.view', 'employee_trainings.create', 'medical_records.view', 'medical_records.create']);
    $employee = hrgaTrainingMedicalEmployee($actor);
    $this->actingAs($actor)->post(route('hr-ga.training.store'), trainingPayload($employee, ['start_date' => '2026-12-03', 'end_date' => '2026-12-02']))->assertSessionHasErrors('end_date');
    $this->post(route('hr-ga.medical.store'), medicalPayload($employee, ['scheduled_date' => '2026-12-11', 'completed_date' => '2026-12-10']))->assertSessionHasErrors('completed_date');
    $payload = trainingPayload($employee);
    $this->post(route('hr-ga.training.store'), $payload)->assertRedirect();
    $this->post(route('hr-ga.training.store'), $payload)->assertSessionHasErrors('submission_token');
    expect(EmployeeTrainingRecord::query()->count())->toBe(1);
});

it('rejects missing and inactive Employees for new records but keeps historical records readable', function (): void {
    $actor = hrgaTrainingMedicalActor(['hr_ga.access', 'employee_trainings.view', 'employee_trainings.create', 'medical_records.view', 'medical_records.create']);
    $inactive = hrgaTrainingMedicalEmployee($actor, 'inactive');
    $this->actingAs($actor)->post(route('hr-ga.training.store'), trainingPayload($inactive))->assertSessionHasErrors('employee_id');
    $this->post(route('hr-ga.medical.store'), medicalPayload($inactive))->assertSessionHasErrors('employee_id');
    $this->post(route('hr-ga.training.store'), trainingPayload($inactive, ['employee_id' => 999999]))->assertSessionHasErrors('employee_id');
    $training = EmployeeTrainingRecord::query()->create(['submission_token' => (string) Str::uuid(), 'employee_id' => $inactive->id, 'training_name' => 'Legacy', 'start_date' => '2026-11-01', 'created_by' => $actor->id]);
    $medical = MedicalAdministrationRecord::query()->create(['submission_token' => (string) Str::uuid(), 'employee_id' => $inactive->id, 'scheduled_date' => '2026-11-02', 'created_by' => $actor->id]);
    $this->get(route('hr-ga.training.show', $training))->assertOk();
    $this->get(route('hr-ga.medical.show', $medical))->assertOk();
});

it('filters, searches, paginates and counts each authorized domain without inferring mock status categories', function (): void {
    $actor = hrgaTrainingMedicalActor(['hr_ga.access', 'employee_trainings.view', 'medical_records.view']);
    $employee = hrgaTrainingMedicalEmployee($actor);
    foreach (range(1, 11) as $day) {
        EmployeeTrainingRecord::query()->create(['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'training_name' => "Session {$day}", 'start_date' => '2026-12-'.str_pad((string) $day, 2, '0', STR_PAD_LEFT), 'created_by' => $actor->id]);
        MedicalAdministrationRecord::query()->create(['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'scheduled_date' => '2026-12-'.str_pad((string) $day, 2, '0', STR_PAD_LEFT), 'created_by' => $actor->id]);
    }
    $this->actingAs($actor)->get(route('hr-ga.training.index', ['search' => 'Session 1', 'employee_id' => $employee->id, 'page' => 2]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('summary.total', 11)->where('records.total', 3));
    $this->get(route('hr-ga.medical.index', ['employee_id' => $employee->id, 'from' => '2026-12-01', 'to' => '2026-12-11', 'page' => 2]))->assertOk()->assertHeader('Cache-Control', 'max-age=0, no-store, private')->assertInertia(fn (Assert $page) => $page->where('summary.total', 11)->where('records.total', 11)->missing('summary.completed')->missing('summary.follow_up'));
});

it('keeps Medical authorization separate from Training, Employee, Attendance and Leave permissions', function (): void {
    $owner = hrgaTrainingMedicalActor(['hr_ga.access', 'employee_trainings.view', 'employee_trainings.create', 'attendance.view', 'leave.view']);
    $employee = hrgaTrainingMedicalEmployee($owner);
    $medical = MedicalAdministrationRecord::query()->create(['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'scheduled_date' => '2026-12-10', 'created_by' => $owner->id]);
    $this->actingAs($owner)->get(route('hr-ga.training.index'))->assertOk();
    $this->get(route('hr-ga.medical.index'))->assertForbidden();
    $this->get(route('hr-ga.medical.show', $medical))->assertForbidden();
    $this->get(route('hr-ga.medical.create'))->assertForbidden();
    $superAdmin = User::factory()->create(['email_verified_at' => now(), 'is_active' => true]);
    $role = Role::query()->create(['name' => 'Super Admin', 'slug' => 'super_admin', 'is_system' => true]);
    $superAdmin->roles()->attach($role);
    $this->actingAs($superAdmin)->get(route('hr-ga.medical.index'))->assertForbidden();
});

it('does not put Medical data in Employee pages, shared props, or default Super Admin grants', function (): void {
    $actor = hrgaTrainingMedicalActor(['hr_ga.access', 'employees.view', 'medical_records.view']);
    $employee = hrgaTrainingMedicalEmployee($actor);
    $medical = MedicalAdministrationRecord::query()->create(['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'scheduled_date' => '2026-12-10', 'created_by' => $actor->id]);
    $this->actingAs($actor)->get(route('hr-ga.employees.show', $employee))->assertOk()->assertInertia(fn (Assert $page) => $page->missing('employee.medical_records')->missing('medicalRecords'));
    $this->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page->missing('medicalRecords')->missing('medicalSummary'));

    app(RbacSeeder::class)->run();
    $superAdminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    expect(Permission::query()->whereIn('slug', ['medical_records.view', 'medical_records.create', 'medical_records.update'])->count())->toBe(3)
        ->and($superAdminRole->permissions()->whereIn('permissions.slug', ['medical_records.view', 'medical_records.create', 'medical_records.update'])->exists())->toBeFalse();
    expect(AuditLog::query()->where('subject_type', $medical->getMorphClass())->exists())->toBeFalse();
});

it('does not mutate attendance or leave when Medical records are added and isolates training permission updates', function (): void {
    $actor = hrgaTrainingMedicalActor(['hr_ga.access', 'medical_records.view', 'medical_records.create', 'employee_trainings.view']);
    $employee = hrgaTrainingMedicalEmployee($actor);
    $attendance = EmployeeAttendanceRecord::query()->create(['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'attendance_date' => '2026-12-01', 'created_by' => $actor->id]);
    $leave = EmployeeLeaveRecord::query()->create(['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'leave_type' => 'Administrative', 'start_date' => '2026-12-02', 'end_date' => '2026-12-02', 'created_by' => $actor->id]);
    $this->actingAs($actor)->post(route('hr-ga.medical.store'), medicalPayload($employee))->assertRedirect();
    $this->get(route('hr-ga.training.index'))->assertOk();
    $this->post(route('hr-ga.training.store'), trainingPayload($employee))->assertForbidden();
    expect(EmployeeAttendanceRecord::query()->count())->toBe(1)->and(EmployeeLeaveRecord::query()->count())->toBe(1)
        ->and($attendance->fresh()->attendance_date->toDateString())->toBe('2026-12-01')
        ->and($leave->fresh()->leave_type)->toBe('Administrative');
});

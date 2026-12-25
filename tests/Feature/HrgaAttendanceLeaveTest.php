<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAttendanceRecord;
use App\Models\EmployeeLeaveRecord;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function hrgaAttendanceLeaveActor(array $permissions = ['hr_ga.access', 'attendance.view', 'attendance.create', 'attendance.update', 'leave.view', 'leave.create', 'leave.update'], bool $configured = false, array $modules = ['hr_ga']): User
{
    $role = Role::query()->create(['name' => 'Attendance Leave Test Role', 'slug' => 'attendance_leave_test_'.bin2hex(random_bytes(4))]);
    $permissionIds = collect($permissions)->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug], ['name' => $slug, 'module' => str_starts_with($slug, 'attendance.') || str_starts_with($slug, 'leave.') || $slug === 'hr_ga.access' ? 'hr_ga' : 'other'],
    )->getKey());
    $role->permissions()->sync($permissionIds);
    $user = User::factory()->create(['email_verified_at' => now(), 'is_active' => true, 'module_access_configured' => $configured]);
    $user->roles()->attach($role);
    if ($configured) {
        $user->configureModuleAccess($modules);
    }

    return $user;
}

function hrgaAttendanceLeaveEmployee(User $creator, string $name = 'Attendance Employee', string $status = 'active', ?string $departmentCode = null): Employee
{
    $departmentCode ??= 'AT'.strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
    $department = Department::query()->create(['code' => $departmentCode, 'name' => "Department {$departmentCode}", 'is_active' => true]);

    return Employee::query()->create(['name' => $name, 'department_id' => $department->id, 'employment_status' => $status, 'created_by' => $creator->id]);
}

function attendancePayload(Employee $employee, string $token, array $overrides = []): array
{
    return array_merge([
        'submission_token' => $token,
        'employee_id' => $employee->id,
        'attendance_date' => '2026-12-01',
        'check_in_at' => '2026-12-01T08:00',
        'check_out_at' => '2026-12-02T08:00',
        'notes' => 'Catatan biasa',
    ], $overrides);
}

function leavePayload(Employee $employee, string $token, array $overrides = []): array
{
    return array_merge([
        'submission_token' => $token,
        'employee_id' => $employee->id,
        'leave_type' => 'Cuti administratif',
        'start_date' => '2026-12-04',
        'end_date' => '2026-12-05',
        'notes' => 'Catatan cuti',
    ], $overrides);
}

it('creates one manual attendance per employee date in Jakarta local time and allows overnight checkout', function (): void {
    $actor = hrgaAttendanceLeaveActor();
    $employee = hrgaAttendanceLeaveEmployee($actor, departmentCode: 'ATTIME');
    $otherEmployee = hrgaAttendanceLeaveEmployee($actor, departmentCode: 'ATTIMEOTHER');
    $usersBefore = User::query()->count();

    $this->actingAs($actor)->post(route('hr-ga.attendance.store'), attendancePayload($employee, (string) Str::uuid()))->assertRedirect();
    $connection = DB::connection();
    $connection->flushQueryLog();
    $connection->enableQueryLog();
    $this->actingAs($actor)->post(route('hr-ga.attendance.store'), attendancePayload($employee, (string) Str::uuid()))->assertSessionHasErrors('attendance_date');
    $duplicateQueries = collect($connection->getQueryLog())->pluck('query')->map(fn (string $query): string => strtolower($query));
    $connection->disableQueryLog();
    $employeeLockPosition = $duplicateQueries->search(fn (string $query): bool => str_contains($query, 'from "employees"') && str_contains($query, 'for update'));
    $duplicateCheckPosition = $duplicateQueries->search(fn (string $query): bool => str_contains($query, 'from "employee_attendance_records"') && str_contains($query, 'attendance_date'));
    $this->actingAs($actor)->post(route('hr-ga.attendance.store'), attendancePayload($employee, (string) Str::uuid(), [
        'attendance_date' => '2026-12-02',
        'check_in_at' => '2026-12-02T08:00',
        'check_out_at' => '2026-12-03T08:00',
    ]))->assertRedirect();
    $this->actingAs($actor)->post(route('hr-ga.attendance.store'), attendancePayload($otherEmployee, (string) Str::uuid()))->assertRedirect();

    expect(EmployeeAttendanceRecord::query()->count())->toBe(3)
        ->and(EmployeeAttendanceRecord::query()->first()->check_in_at->utc()->format('Y-m-d H:i'))->toBe('2026-12-01 01:00')
        ->and(EmployeeAttendanceRecord::query()->first()->check_out_at->utc()->format('Y-m-d H:i'))->toBe('2026-12-02 01:00')
        ->and(User::query()->count())->toBe($usersBefore)
        ->and($employeeLockPosition)->toBeInt()
        ->and($duplicateCheckPosition)->toBeGreaterThan($employeeLockPosition);
    $this->assertDatabaseHas('audit_logs', ['action' => 'attendance.created', 'subject_id' => EmployeeAttendanceRecord::query()->first()->id]);
});

it('rejects inactive employees for new attendance and leave but keeps historical records readable', function (): void {
    $actor = hrgaAttendanceLeaveActor();
    $employee = hrgaAttendanceLeaveEmployee($actor, 'Inactive HR Employee', 'inactive', 'ATINACT');
    $attendance = EmployeeAttendanceRecord::query()->create(['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'attendance_date' => '2026-11-30', 'created_by' => $actor->id]);
    $leave = EmployeeLeaveRecord::query()->create(['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'leave_type' => 'Administratif', 'start_date' => '2026-11-01', 'end_date' => '2026-11-01', 'created_by' => $actor->id]);

    $this->actingAs($actor)->post(route('hr-ga.attendance.store'), attendancePayload($employee, (string) Str::uuid()))->assertSessionHasErrors('employee_id');
    $this->post(route('hr-ga.leave.store'), leavePayload($employee, (string) Str::uuid()))->assertSessionHasErrors('employee_id');
    $this->get(route('hr-ga.attendance.show', $attendance))->assertOk()->assertInertia(fn (Assert $page) => $page->where('record.employee_status', 'inactive'));
    $this->get(route('hr-ga.leave.show', $leave))->assertOk()->assertInertia(fn (Assert $page) => $page->where('record.employee_status', 'inactive'));
});

it('validates attendance check-in and check-out ordering', function (): void {
    $actor = hrgaAttendanceLeaveActor();
    $employee = hrgaAttendanceLeaveEmployee($actor, departmentCode: 'ATVALID');
    $this->actingAs($actor)->post(route('hr-ga.attendance.store'), attendancePayload($employee, (string) Str::uuid(), ['check_out_at' => '2026-12-01T07:00']))->assertSessionHasErrors('check_out_at');
    $this->post(route('hr-ga.attendance.store'), attendancePayload($employee, (string) Str::uuid(), ['check_in_at' => null, 'check_out_at' => '2026-12-01T07:00']))->assertRedirect();
});

it('prevents accidental duplicate submissions by submission token', function (): void {
    $actor = hrgaAttendanceLeaveActor();
    $employee = hrgaAttendanceLeaveEmployee($actor, departmentCode: 'ATDUP');
    $token = (string) Str::uuid();
    $this->actingAs($actor)->post(route('hr-ga.attendance.store'), attendancePayload($employee, $token))->assertRedirect();
    $this->post(route('hr-ga.attendance.store'), attendancePayload($employee, $token))->assertSessionHasErrors('submission_token');
    expect(EmployeeAttendanceRecord::query()->where('employee_id', $employee->id)->count())->toBe(1);
});

it('rejects an attendance correction that collides with another record for the same employee and date', function (): void {
    $actor = hrgaAttendanceLeaveActor();
    $employee = hrgaAttendanceLeaveEmployee($actor, departmentCode: 'ATCORRDUPE');
    $first = EmployeeAttendanceRecord::query()->create([
        'submission_token' => (string) Str::uuid(),
        'employee_id' => $employee->id,
        'attendance_date' => '2026-12-01',
        'created_by' => $actor->id,
    ]);
    EmployeeAttendanceRecord::query()->create([
        'submission_token' => (string) Str::uuid(),
        'employee_id' => $employee->id,
        'attendance_date' => '2026-12-02',
        'created_by' => $actor->id,
    ]);

    $this->actingAs($actor)->put(route('hr-ga.attendance.update', $first), [
        'attendance_date' => '2026-12-02',
    ])->assertSessionHasErrors('attendance_date');
    $this->put(route('hr-ga.attendance.update', $first), [
        'attendance_date' => '2026-12-03',
    ])->assertRedirect();

    expect($first->fresh()->attendance_date->toDateString())->toBe('2026-12-03')
        ->and(EmployeeAttendanceRecord::query()->where('employee_id', $employee->id)->count())->toBe(2);
});

it('creates leave administratively, allows overlapping entries, and does not create attendance or alter account state', function (): void {
    $actor = hrgaAttendanceLeaveActor();
    $employee = hrgaAttendanceLeaveEmployee($actor, departmentCode: 'LVCREATE');
    $account = User::factory()->create(['is_active' => true]);
    $payload = leavePayload($employee, (string) Str::uuid());
    $this->actingAs($actor)->post(route('hr-ga.leave.store'), $payload)->assertRedirect();
    $this->post(route('hr-ga.leave.store'), [...$payload, 'submission_token' => (string) Str::uuid()])->assertRedirect();

    expect(EmployeeLeaveRecord::query()->count())->toBe(2)
        ->and(EmployeeAttendanceRecord::query()->count())->toBe(0)
        ->and($account->fresh()->is_active)->toBeTrue();
    $audit = AuditLog::query()->where('action', 'leave.created')->firstOrFail();
    expect($audit->new_values)->not->toHaveKey('notes')->and($audit->new_values)->not->toHaveKey('leave_type');
});

it('rejects a leave end date before its start date', function (): void {
    $actor = hrgaAttendanceLeaveActor();
    $employee = hrgaAttendanceLeaveEmployee($actor, departmentCode: 'LVDATE');
    $this->actingAs($actor)->post(route('hr-ga.leave.store'), leavePayload($employee, (string) Str::uuid(), ['start_date' => '2026-12-06', 'end_date' => '2026-12-05']))->assertSessionHasErrors('end_date');
});

it('supports authorized correction and records changed field names without notes or leave values', function (): void {
    $actor = hrgaAttendanceLeaveActor();
    $employee = hrgaAttendanceLeaveEmployee($actor, departmentCode: 'ATCORR');
    $attendance = EmployeeAttendanceRecord::query()->create(['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'attendance_date' => '2026-12-01', 'created_by' => $actor->id]);
    $leave = EmployeeLeaveRecord::query()->create(['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'leave_type' => 'Old type', 'start_date' => '2026-12-04', 'end_date' => '2026-12-05', 'created_by' => $actor->id]);
    $this->actingAs($actor)->put(route('hr-ga.attendance.update', $attendance), ['attendance_date' => '2026-12-02', 'check_in_at' => '2026-12-02T08:00', 'check_out_at' => null, 'notes' => 'New private note'])->assertRedirect();
    $this->put(route('hr-ga.leave.update', $leave), ['leave_type' => 'New type', 'start_date' => '2026-12-06', 'end_date' => '2026-12-06', 'notes' => 'Changed note'])->assertRedirect();

    expect($attendance->fresh()->attendance_date->toDateString())->toBe('2026-12-02')
        ->and($leave->fresh()->leave_type)->toBe('New type')
        ->and(AuditLog::query()->where('action', 'attendance.corrected')->firstOrFail()->new_values)->not->toHaveKey('notes')
        ->and(AuditLog::query()->where('action', 'leave.updated')->firstOrFail()->new_values)->not->toHaveKey('leave_type');
});

it('searches filters and summarizes only authorized attendance and leave records', function (): void {
    $actor = hrgaAttendanceLeaveActor();
    $employee = hrgaAttendanceLeaveEmployee($actor, 'Searchable attendance', 'active', 'ATSEARCH');
    $attendance = EmployeeAttendanceRecord::query()->create(['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'attendance_date' => '2026-12-01', 'created_by' => $actor->id]);
    $leave = EmployeeLeaveRecord::query()->create(['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'leave_type' => 'Annual label', 'start_date' => '2026-12-03', 'end_date' => '2026-12-04', 'created_by' => $actor->id]);
    $this->actingAs($actor)->get(route('hr-ga.attendance.index', ['search' => 'Searchable', 'employee_id' => $employee->id, 'from' => '2026-12-01']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('records.total', 1)->where('summary.total', 1)->where('records.data.0.id', $attendance->id));
    $this->get(route('hr-ga.leave.index', ['search' => 'Annual', 'employee_id' => $employee->id, 'from' => '2026-12-01', 'to' => '2026-12-10']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('records.total', 1)->where('summary.total', 1)->where('records.data.0.id', $leave->id));
});

it('uses server-side pagination for attendance and leave lists', function (): void {
    $actor = hrgaAttendanceLeaveActor();
    $employee = hrgaAttendanceLeaveEmployee($actor, 'Pagination employee', 'active', 'ATPAGING');
    foreach (range(1, 11) as $number) {
        EmployeeAttendanceRecord::query()->create(['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'attendance_date' => '2026-12-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT), 'created_by' => $actor->id]);
        EmployeeLeaveRecord::query()->create(['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'leave_type' => "Type {$number}", 'start_date' => '2026-12-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT), 'end_date' => '2026-12-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT), 'created_by' => $actor->id]);
    }

    $this->actingAs($actor)->get(route('hr-ga.attendance.index', ['page' => 2]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('records.current_page', 2)->where('records.total', 11));
    $this->get(route('hr-ga.leave.index', ['page' => 2]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('records.current_page', 2)->where('records.total', 11));
});

it('denies direct requests, IDOR access, Super Admin by role name alone, and missing feature permissions', function (): void {
    $creator = hrgaAttendanceLeaveActor();
    $employee = hrgaAttendanceLeaveEmployee($creator, departmentCode: 'ATDENY');
    $attendance = EmployeeAttendanceRecord::query()->create(['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'attendance_date' => '2026-12-01', 'created_by' => $creator->id]);
    $leave = EmployeeLeaveRecord::query()->create(['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'leave_type' => 'Administrative', 'start_date' => '2026-12-03', 'end_date' => '2026-12-03', 'created_by' => $creator->id]);
    $adminWithoutGrants = User::factory()->create(['email_verified_at' => now(), 'is_active' => true]);
    $role = Role::query()->create(['name' => 'Super Admin', 'slug' => 'super_admin', 'is_system' => true]);
    $adminWithoutGrants->roles()->attach($role);
    $this->actingAs($adminWithoutGrants)->get(route('hr-ga.attendance.index'))->assertForbidden();
    $this->get(route('hr-ga.attendance.show', $attendance))->assertForbidden();
    $this->get(route('hr-ga.leave.show', $leave))->assertForbidden();

    $attendanceOnly = hrgaAttendanceLeaveActor(['hr_ga.access', 'attendance.view']);
    $this->actingAs($attendanceOnly)->get(route('hr-ga.attendance.show', $attendance))->assertOk();
    $this->get(route('hr-ga.leave.index'))->assertForbidden();
    $this->put(route('hr-ga.attendance.update', $attendance), ['attendance_date' => '2026-12-02'])->assertForbidden();
});

it('applies HRGA module restriction and keeps UI categories undefined instead of fabricated counts', function (): void {
    $actor = hrgaAttendanceLeaveActor(configured: true, modules: []);
    $this->actingAs($actor)->get(route('hr-ga.attendance.index'))->assertForbidden();
    $actor->configureModuleAccess(['hr_ga']);
    $this->actingAs($actor)->get(route('hr-ga.attendance.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('summary.total', 0));
    $permissionModules = config('module_access.permission_modules');
    expect($permissionModules['attendance.view'])->toBe('hr_ga')
        ->and($permissionModules['leave.create'])->toBe('hr_ga');
});

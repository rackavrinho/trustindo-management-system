<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function hrgaEmployeeActor(array $permissions = ['hr_ga.access', 'employees.view', 'employees.create', 'employees.update', 'employees.deactivate', 'employees.reactivate'], bool $configured = false, array $modules = ['hr_ga']): User
{
    $role = Role::query()->create(['name' => 'Employee Test Role', 'slug' => 'employee_test_role']);
    $permissionIds = collect($permissions)->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug], ['name' => $slug, 'module' => str_starts_with($slug, 'hr_ga.') || str_starts_with($slug, 'employees.') ? 'hr_ga' : 'other'],
    )->getKey());
    $role->permissions()->sync($permissionIds);
    $user = User::factory()->create(['email_verified_at' => now(), 'is_active' => true, 'module_access_configured' => $configured]);
    $user->roles()->attach($role);
    if ($configured) {
        $user->configureModuleAccess($modules);
    }

    return $user;
}

function hrgaEmployeeMasters(string $suffix = 'ONE'): array
{
    $department = Department::query()->create(['code' => 'HR'.$suffix, 'name' => 'Department '.$suffix, 'is_active' => true]);
    $otherDepartment = Department::query()->create(['code' => 'OT'.$suffix, 'name' => 'Other '.$suffix, 'is_active' => true]);
    $position = Position::query()->create(['department_id' => $department->id, 'code' => 'POS'.$suffix, 'name' => 'Position '.$suffix, 'is_active' => true]);
    $otherPosition = Position::query()->create(['department_id' => $otherDepartment->id, 'code' => 'OP'.$suffix, 'name' => 'Other Position '.$suffix, 'is_active' => true]);

    return [$department, $otherDepartment, $position, $otherPosition];
}

it('creates an Employee Record without creating or changing a User Account', function (): void {
    [$department, , $position] = hrgaEmployeeMasters();
    $actor = hrgaEmployeeActor();
    $usersBefore = User::query()->count();

    $this->actingAs($actor)->post(route('hr-ga.employees.store'), [
        'employee_number' => 'EMP-100', 'name' => 'Sari Employee', 'department_id' => $department->id,
        'position_id' => $position->id, 'join_date' => '2026-01-15',
    ])->assertRedirect();

    expect(Employee::query()->count())->toBe(1)
        ->and(User::query()->count())->toBe($usersBefore)
        ->and(Employee::query()->first()->creator->is($actor))->toBeTrue();
    $this->assertDatabaseHas('audit_logs', ['action' => 'employee.created', 'subject_type' => Employee::class]);
});

it('rejects a Position belonging to a different Department', function (): void {
    [$department, , , $otherPosition] = hrgaEmployeeMasters('TWO');
    $this->actingAs(hrgaEmployeeActor())->post(route('hr-ga.employees.store'), [
        'name' => 'Mismatch', 'department_id' => $department->id, 'position_id' => $otherPosition->id,
    ])->assertSessionHasErrors('position_id');
    expect(Employee::query()->count())->toBe(0);
});

it('enforces unique non-null employee numbers while allowing multiple null values', function (): void {
    [$department] = hrgaEmployeeMasters('THR');
    $actor = hrgaEmployeeActor();
    Employee::query()->create(['name' => 'First', 'employee_number' => 'EMP-X', 'department_id' => $department->id, 'employment_status' => 'active', 'created_by' => $actor->id]);
    $this->actingAs($actor)->post(route('hr-ga.employees.store'), ['name' => 'Duplicate', 'employee_number' => 'EMP-X', 'department_id' => $department->id])->assertSessionHasErrors('employee_number');
    $this->actingAs($actor)->post(route('hr-ga.employees.store'), ['name' => 'No number A', 'department_id' => $department->id])->assertRedirect();
    $this->actingAs($actor)->post(route('hr-ga.employees.store'), ['name' => 'No number B', 'department_id' => $department->id])->assertRedirect();
    expect(Employee::query()->whereNull('employee_number')->count())->toBe(2);
});

it('searches filters paginates and calculates summary from the same authorized company-wide scope', function (): void {
    [$department, $otherDepartment] = hrgaEmployeeMasters('FOU');
    $actor = hrgaEmployeeActor();
    Employee::query()->create(['employee_number' => 'EMP-A', 'name' => 'Alpha', 'department_id' => $department->id, 'employment_status' => 'active', 'created_by' => $actor->id]);
    Employee::query()->create(['employee_number' => 'EMP-B', 'name' => 'Beta', 'department_id' => $otherDepartment->id, 'employment_status' => 'inactive', 'created_by' => $actor->id]);

    $this->actingAs($actor)->get(route('hr-ga.employees.index', ['search' => 'EMP-B', 'department_id' => $otherDepartment->id, 'status' => 'inactive']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('hrga/employees/index')
        ->where('employees.total', 1)
        ->where('employees.data.0.name', 'Beta')
        ->where('employees.data.0.canUpdate', true)
        ->where('summary.total', 2)
        ->where('summary.active', 1)
        ->where('summary.inactive', 1)
        ->missing('summary.new')
        ->missing('medicalRecords'));
});

it('updates fields and deactivates/reactivates only the Employee Record with idempotent audit', function (): void {
    [$department, $otherDepartment] = hrgaEmployeeMasters('FIV');
    $actor = hrgaEmployeeActor();
    $account = User::factory()->create(['is_active' => true]);
    $employee = Employee::query()->create(['name' => 'Before', 'department_id' => $department->id, 'employment_status' => 'active', 'created_by' => $actor->id]);
    $this->actingAs($actor)->put(route('hr-ga.employees.update', $employee), ['name' => 'After', 'department_id' => $otherDepartment->id, 'employee_number' => null, 'position_id' => null, 'join_date' => null])->assertRedirect();
    $this->patch(route('hr-ga.employees.deactivate', $employee))->assertRedirect();
    $this->patch(route('hr-ga.employees.deactivate', $employee))->assertRedirect();
    $this->patch(route('hr-ga.employees.reactivate', $employee))->assertRedirect();
    expect($employee->fresh()->name)->toBe('After')
        ->and($employee->fresh()->employment_status)->toBe('active')
        ->and($account->fresh()->is_active)->toBeTrue()
        ->and(AuditLog::query()->where('subject_id', $employee->id)->where('action', 'employee.deactivated')->count())->toBe(1)
        ->and(AuditLog::query()->where('subject_id', $employee->id)->where('action', 'employee.reactivated')->count())->toBe(1);
});

it('denies direct requests without explicit permissions including Super Admin by role name alone', function (): void {
    [$department] = hrgaEmployeeMasters('SIX');
    $record = Employee::query()->create(['name' => 'Private', 'department_id' => $department->id, 'employment_status' => 'active', 'created_by' => User::factory()->create()->id]);
    $user = User::factory()->create(['email_verified_at' => now(), 'is_active' => true]);
    $role = Role::query()->create(['name' => 'Super Admin', 'slug' => 'super_admin', 'is_system' => true]);
    $user->roles()->attach($role);
    $this->actingAs($user)->get(route('hr-ga.employees.index'))->assertForbidden();
    $this->get(route('hr-ga.employees.show', $record))->assertForbidden();
    $this->post(route('hr-ga.employees.store'), ['name' => 'Blocked', 'department_id' => $department->id])->assertForbidden();
});

it('requires HRGA module access for configured users and exposes employee navigation only with view grant', function (): void {
    $actor = hrgaEmployeeActor(configured: true, modules: ['dashboard']);
    $this->actingAs($actor)->get(route('hr-ga.employees.index'))->assertForbidden();
    $actor->configureModuleAccess(['hr_ga', 'dashboard']);
    $this->actingAs($actor)->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page->where('auth.canAccessHrga', true)->where('auth.canViewEmployees', true));
});

it('limits a User HR employee read grant to the active Position department for lists and direct record requests', function (): void {
    $department = Department::query()->firstOrCreate(['code' => 'HRGA'], ['name' => 'HR & GA', 'is_active' => true]);
    $otherDepartment = Department::query()->firstOrCreate(['code' => 'OPS'], ['name' => 'Operasional', 'is_active' => true]);
    $position = Position::query()->create(['department_id' => $department->id, 'code' => 'HRGA-USER', 'name' => 'HR Staff', 'is_active' => true]);
    $role = Role::query()->create(['name' => 'User', 'slug' => 'user']);
    $permissionIds = collect(['hr_ga.access', 'employees.view'])->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug], ['name' => $slug, 'module' => 'hr_ga'],
    )->getKey());
    $role->permissions()->sync($permissionIds);
    $actor = User::factory()->create([
        'email_verified_at' => now(), 'is_active' => true, 'position_id' => $position->id,
        'module_access_configured' => true,
    ]);
    $actor->roles()->attach($role);
    $actor->configureModuleAccess(['hr_ga', 'dashboard']);
    $ownRecord = Employee::query()->create(['name' => 'In-scope employee', 'department_id' => $department->id, 'employment_status' => 'active', 'created_by' => $actor->id]);
    $otherRecord = Employee::query()->create(['name' => 'Out-of-scope employee', 'department_id' => $otherDepartment->id, 'employment_status' => 'active', 'created_by' => $actor->id]);

    $this->actingAs($actor)->get(route('hr-ga.employees.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('employees.total', 1)
            ->where('employees.data.0.name', 'In-scope employee')
            ->where('summary.total', 1)
            ->where('departments.0.id', $department->id));
    $this->get(route('hr-ga.employees.show', $ownRecord))->assertOk();
    $this->get(route('hr-ga.employees.show', $otherRecord))->assertForbidden();
    $this->get(route('hr-ga.employees.index', ['department_id' => $otherDepartment->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('employees.total', 0)->where('summary.total', 1));
    $this->get(route('hr-ga.employees.create'))->assertForbidden();
    $this->put(route('hr-ga.employees.update', $ownRecord), ['name' => 'Changed'])->assertForbidden();
});

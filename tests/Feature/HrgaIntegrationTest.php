<?php

use App\Models\CompanyAsset;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAttendanceRecord;
use App\Models\EmployeeLeaveRecord;
use App\Models\EmployeeTrainingRecord;
use App\Models\FleetUnit;
use App\Models\MedicalAdministrationRecord;
use App\Models\OperationalSchedule;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function hrgaIntegrationActor(): User
{
    $permissions = [
        'hr_ga.access', 'employees.view', 'employees.create', 'employees.update', 'employees.deactivate', 'employees.reactivate',
        'attendance.view', 'attendance.create', 'attendance.update',
        'leave.view', 'leave.create', 'leave.update',
        'employee_trainings.view', 'employee_trainings.create', 'employee_trainings.update',
        'medical_records.view', 'medical_records.create', 'medical_records.update',
        'company_assets.view', 'company_assets.create', 'company_assets.update', 'company_assets.assign',
        'company_assets.deactivate', 'company_assets.reactivate',
    ];
    $role = Role::query()->create(['name' => 'HRGA Integration Role', 'slug' => 'hrga_integration_'.bin2hex(random_bytes(4))]);
    $permissionIds = collect($permissions)->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug], ['name' => $slug, 'module' => 'hr_ga'],
    )->getKey());
    $role->permissions()->sync($permissionIds);
    $actor = User::factory()->create(['email_verified_at' => now(), 'is_active' => true]);
    $actor->roles()->attach($role);

    return $actor;
}

function hrgaIntegrationDepartment(string $suffix): Department
{
    return Department::query()->create(['code' => 'ITG'.$suffix, 'name' => 'Integration '.$suffix, 'is_active' => true]);
}

function hrgaIntegrationEmployeePayload(Department $department, ?Position $position = null, array $override = []): array
{
    return array_merge([
        'employee_number' => 'HRGA-'.strtoupper(bin2hex(random_bytes(3))),
        'name' => 'Integration Employee',
        'department_id' => $department->id,
        'position_id' => $position?->id,
        'join_date' => '2026-01-15',
    ], $override);
}

function hrgaIntegrationAssetPayload(Department $department, ?Employee $custodian, array $override = []): array
{
    return array_merge([
        'submission_token' => (string) Str::uuid(),
        'asset_number' => 'HRGA-'.strtoupper(bin2hex(random_bytes(3))),
        'name' => 'Integration Laptop',
        'asset_type' => 'IT Equipment',
        'department_id' => $department->id,
        'custodian_employee_id' => $custodian?->id,
        'location' => 'Jakarta',
        'notes' => null,
    ], $override);
}

it('validates the Employee lifecycle across all HRGA records without mutating User access', function (): void {
    $this->withoutMiddleware(ThrottleRequests::class);
    $actor = hrgaIntegrationActor();
    $department = hrgaIntegrationDepartment('LIFE');
    $position = Position::query()->create(['department_id' => $department->id, 'code' => 'ITGLIFE-P', 'name' => 'Integration Position', 'is_active' => true]);
    $account = User::factory()->create(['email_verified_at' => now(), 'is_active' => true]);
    $accountRoleIds = $account->roles()->pluck('roles.id')->all();
    $accountStatus = $account->is_active;

    $this->actingAs($actor)->post(route('hr-ga.employees.store'), hrgaIntegrationEmployeePayload($department, $position))->assertRedirect();
    $employee = Employee::query()->where('name', 'Integration Employee')->firstOrFail();
    expect($employee->department_id)->toBe($department->id)->and($employee->position_id)->toBe($position->id);

    $attendancePayload = ['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'attendance_date' => '2026-12-01', 'check_in_at' => '2026-12-01T08:00', 'check_out_at' => '2026-12-01T17:00'];
    $leavePayload = ['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'leave_type' => 'Annual', 'start_date' => '2026-12-02', 'end_date' => '2026-12-03'];
    $trainingPayload = ['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'training_name' => 'Safety Orientation', 'provider' => 'Internal', 'start_date' => '2026-12-04', 'end_date' => '2026-12-04'];
    $medicalPayload = ['submission_token' => (string) Str::uuid(), 'employee_id' => $employee->id, 'scheduled_date' => '2026-12-05', 'completed_date' => null];

    $this->post(route('hr-ga.attendance.store'), $attendancePayload)->assertRedirect();
    $this->post(route('hr-ga.leave.store'), $leavePayload)->assertRedirect();
    $this->post(route('hr-ga.training.store'), $trainingPayload)->assertRedirect();
    $this->post(route('hr-ga.medical.store'), $medicalPayload)->assertRedirect();
    $this->post(route('hr-ga.company-assets.store'), hrgaIntegrationAssetPayload($department, $employee))->assertRedirect();

    $attendance = EmployeeAttendanceRecord::query()->firstOrFail();
    $leave = EmployeeLeaveRecord::query()->firstOrFail();
    $training = EmployeeTrainingRecord::query()->firstOrFail();
    $medical = MedicalAdministrationRecord::query()->firstOrFail();
    $asset = CompanyAsset::query()->firstOrFail();
    expect($asset->custodian_employee_id)->toBe($employee->id);

    $this->patch(route('hr-ga.employees.deactivate', $employee))->assertRedirect();
    expect($employee->fresh()->employment_status)->toBe('inactive');
    foreach ([
        route('hr-ga.employees.show', $employee),
        route('hr-ga.attendance.show', $attendance),
        route('hr-ga.leave.show', $leave),
        route('hr-ga.training.show', $training),
        route('hr-ga.medical.show', $medical),
        route('hr-ga.company-assets.show', $asset),
    ] as $url) {
        $this->get($url)->assertOk();
    }
    $this->post(route('hr-ga.attendance.store'), [...$attendancePayload, 'submission_token' => (string) Str::uuid()])->assertSessionHasErrors('employee_id');
    $this->post(route('hr-ga.leave.store'), [...$leavePayload, 'submission_token' => (string) Str::uuid()])->assertSessionHasErrors('employee_id');
    $this->post(route('hr-ga.training.store'), [...$trainingPayload, 'submission_token' => (string) Str::uuid()])->assertSessionHasErrors('employee_id');
    $this->post(route('hr-ga.medical.store'), [...$medicalPayload, 'submission_token' => (string) Str::uuid()])->assertSessionHasErrors('employee_id');
    $this->patch(route('hr-ga.company-assets.assign', $asset), ['custodian_employee_id' => $employee->id])->assertSessionHasErrors('custodian_employee_id');

    expect($employee->fresh()->employment_status)->toBe('inactive')
        ->and($account->fresh()->is_active)->toBe($accountStatus)
        ->and($account->roles()->pluck('roles.id')->all())->toBe($accountRoleIds)
        ->and(User::query()->count())->toBe(2)
        ->and(CompanyAsset::query()->count())->toBe(1);
});

it('validates Company Asset assignment and status lifecycle without creating cross-module records', function (): void {
    $this->withoutMiddleware(ThrottleRequests::class);
    $actor = hrgaIntegrationActor();
    $department = hrgaIntegrationDepartment('ASSET');
    $first = Employee::query()->create(['name' => 'First Custodian', 'department_id' => $department->id, 'employment_status' => 'active', 'created_by' => $actor->id]);
    $second = Employee::query()->create(['name' => 'Second Custodian', 'department_id' => $department->id, 'employment_status' => 'active', 'created_by' => $actor->id]);
    $fleetBefore = FleetUnit::query()->count();
    $schedulesBefore = OperationalSchedule::query()->count();
    $accountingBefore = DB::table('payment_requests')->count() + DB::table('vendor_invoices')->count() + DB::table('customer_invoices')->count();

    $this->actingAs($actor)->post(route('hr-ga.company-assets.store'), hrgaIntegrationAssetPayload($department, null))->assertRedirect();
    $asset = CompanyAsset::query()->firstOrFail();
    $this->patch(route('hr-ga.company-assets.assign', $asset), ['custodian_employee_id' => $first->id])->assertRedirect();
    $this->patch(route('hr-ga.company-assets.assign', $asset), ['custodian_employee_id' => $second->id])
        ->assertSessionHasErrors('custodian_employee_id', 'Barang masih dipinjamkan kepada karyawan lain. Kembalikan barang terlebih dahulu sebelum mengalihkannya.');
    $this->patch(route('hr-ga.company-assets.assign', $asset), ['custodian_employee_id' => null])->assertRedirect();
    $this->patch(route('hr-ga.company-assets.assign', $asset), ['custodian_employee_id' => $second->id])->assertRedirect();
    $this->patch(route('hr-ga.company-assets.deactivate', $asset))->assertRedirect();
    $this->patch(route('hr-ga.company-assets.deactivate', $asset))->assertRedirect();
    $this->patch(route('hr-ga.company-assets.reactivate', $asset))->assertRedirect();
    $this->patch(route('hr-ga.company-assets.reactivate', $asset))->assertRedirect();

    $assignmentAudits = DB::table('audit_logs')->where('action', 'company_asset.assigned')->orderBy('id')->get();
    expect($asset->fresh()->status)->toBe('active')
        ->and($asset->fresh()->custodian_employee_id)->toBe($second->id)
        ->and($assignmentAudits)->toHaveCount(3)
        ->and(json_decode($assignmentAudits[0]->new_values, true)['custodian_employee_id'])->toBe($first->id)
        ->and(json_decode($assignmentAudits[1]->old_values, true)['custodian_employee_id'])->toBe($first->id)
        ->and(json_decode($assignmentAudits[1]->new_values, true)['custodian_employee_id'])->toBeNull()
        ->and(json_decode($assignmentAudits[2]->old_values, true)['custodian_employee_id'])->toBeNull()
        ->and(json_decode($assignmentAudits[2]->new_values, true)['custodian_employee_id'])->toBe($second->id)
        ->and(DB::table('audit_logs')->whereIn('action', ['company_asset.deactivated', 'company_asset.reactivated'])->count())->toBe(2)
        ->and(FleetUnit::query()->count())->toBe($fleetBefore)
        ->and(OperationalSchedule::query()->count())->toBe($schedulesBefore)
        ->and(DB::table('payment_requests')->count() + DB::table('vendor_invoices')->count() + DB::table('customer_invoices')->count())->toBe($accountingBefore);
});

it('keeps Department and Position references when masters change and exposes the unresolved asset department mismatch', function (): void {
    $this->withoutMiddleware(ThrottleRequests::class);
    $actor = hrgaIntegrationActor();
    $department = hrgaIntegrationDepartment('OLD');
    $newDepartment = hrgaIntegrationDepartment('NEW');
    $position = Position::query()->create(['department_id' => $department->id, 'code' => 'ITGOLD-P', 'name' => 'Old Position', 'is_active' => true]);
    $newPosition = Position::query()->create(['department_id' => $newDepartment->id, 'code' => 'ITGNEW-P', 'name' => 'New Position', 'is_active' => true]);
    $this->actingAs($actor)->post(route('hr-ga.employees.store'), hrgaIntegrationEmployeePayload($department, $position, ['name' => 'Department History Employee']))->assertRedirect();
    $employee = Employee::query()->where('name', 'Department History Employee')->firstOrFail();
    $this->post(route('hr-ga.company-assets.store'), hrgaIntegrationAssetPayload($department, $employee, ['asset_number' => 'HRGA-DEPT-01']))->assertRedirect();
    $asset = CompanyAsset::query()->where('asset_number', 'HRGA-DEPT-01')->firstOrFail();

    $department->update(['name' => 'Renamed Historical Department', 'is_active' => false]);
    $position->update(['name' => 'Renamed Historical Position', 'is_active' => false]);
    $this->get(route('hr-ga.employees.edit', $employee))->assertOk()->assertInertia(fn (Assert $page) => $page->where('employee.department', 'Renamed Historical Department')->where('employee.position', 'Renamed Historical Position'));
    $this->put(route('hr-ga.employees.update', $employee), hrgaIntegrationEmployeePayload($newDepartment, $newPosition, ['name' => 'Department History Employee']))->assertRedirect();

    expect($employee->fresh()->department_id)->toBe($newDepartment->id)
        ->and($employee->fresh()->position_id)->toBe($newPosition->id)
        ->and($asset->fresh()->department_id)->toBe($department->id)
        ->and($asset->fresh()->custodian_employee_id)->toBe($employee->id)
        ->and($employee->fresh()->department_id)->not->toBe($asset->fresh()->department_id);
});

<?php

use App\Models\CompanyAsset;
use App\Models\Department;
use App\Models\Employee;
use App\Models\FleetUnit;
use App\Models\MedicalAdministrationRecord;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function companyAssetActor(array $permissions = ['hr_ga.access', 'company_assets.view', 'company_assets.create', 'company_assets.update', 'company_assets.assign', 'company_assets.deactivate', 'company_assets.reactivate']): User
{
    $role = Role::query()->create(['name' => 'Company Asset Test Role', 'slug' => 'company_asset_'.bin2hex(random_bytes(4))]);
    $ids = collect($permissions)->map(fn (string $slug) => Permission::query()->firstOrCreate(['slug' => $slug], ['name' => $slug, 'module' => 'hr_ga'])->getKey());
    $role->permissions()->sync($ids);
    $actor = User::factory()->create(['email_verified_at' => now(), 'is_active' => true]);
    $actor->roles()->attach($role);

    return $actor;
}

function companyAssetDepartment(string $suffix = ''): Department
{
    $code = 'AS'.strtoupper(substr(bin2hex(random_bytes(4)), 0, 6)).$suffix;

    return Department::query()->create(['code' => $code, 'name' => "Asset Department {$code}", 'is_active' => true]);
}

function companyAssetEmployee(User $creator, Department $department, string $status = 'active'): Employee
{
    return Employee::query()->create(['name' => 'Asset Custodian', 'department_id' => $department->id, 'employment_status' => $status, 'created_by' => $creator->id]);
}

function companyAssetPayload(Department $department, array $overrides = []): array
{
    return array_merge(['submission_token' => (string) Str::uuid(), 'asset_number' => ' ga-001 ', 'name' => 'Company Laptop', 'asset_type' => 'IT Equipment', 'department_id' => $department->id, 'custodian_employee_id' => null, 'location' => 'Jakarta Office', 'notes' => 'Administrative notes'], $overrides);
}

function storedCompanyAsset(User $actor, Department $department, array $overrides = []): CompanyAsset
{
    return CompanyAsset::query()->create(array_merge(['submission_token' => (string) Str::uuid(), 'asset_number' => 'ASSET-'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 6)), 'name' => 'Office Equipment', 'asset_type' => 'General', 'department_id' => $department->id, 'status' => 'active', 'created_by' => $actor->id], $overrides));
}

it('creates an asset without a custodian and normalizes its unique inventory number', function (): void {
    $actor = companyAssetActor();
    $department = companyAssetDepartment();
    $beforeUsers = User::query()->count();
    $payload = companyAssetPayload($department);
    $this->actingAs($actor)->post(route('hr-ga.company-assets.store'), $payload)->assertRedirect();
    $asset = CompanyAsset::query()->firstOrFail();
    expect($asset->asset_number)->toBe('GA-001')->and($asset->custodian_employee_id)->toBeNull()
        ->and($asset->status)->toBe('active')->and(User::query()->count())->toBe($beforeUsers);
    $this->post(route('hr-ga.company-assets.store'), $payload)->assertSessionHasErrors('asset_number');
    expect(CompanyAsset::query()->count())->toBe(1);
});

it('supports assignment only for active same-department Employees and audits before/after IDs', function (): void {
    $actor = companyAssetActor();
    $department = companyAssetDepartment();
    $otherDepartment = companyAssetDepartment();
    $employee = companyAssetEmployee($actor, $department);
    $inactiveEmployee = companyAssetEmployee($actor, $department, 'inactive');
    $asset = storedCompanyAsset($actor, $department);
    $this->actingAs($actor)->patch(route('hr-ga.company-assets.assign', $asset), ['custodian_employee_id' => $employee->id])->assertRedirect();
    $this->patch(route('hr-ga.company-assets.assign', $asset), ['custodian_employee_id' => $inactiveEmployee->id])
        ->assertSessionHasErrors('custodian_employee_id', 'Penanggung jawab baru harus Employee aktif.');
    $outsideDepartmentEmployee = companyAssetEmployee($actor, $otherDepartment);
    $this->patch(route('hr-ga.company-assets.assign', $asset), ['custodian_employee_id' => $outsideDepartmentEmployee->id])
        ->assertSessionHasErrors('custodian_employee_id', 'Department Employee harus sesuai dengan Department barang.');
    $audit = DB::table('audit_logs')->where('action', 'company_asset.assigned')->first();
    expect($asset->fresh()->custodian_employee_id)->toBe($employee->id)
        ->and($audit)->not->toBeNull()
        ->and(json_decode($audit->old_values, true)['custodian_employee_id'])->toBeNull()
        ->and(json_decode($audit->new_values, true)['custodian_employee_id'])->toBe($employee->id);
});

it('keeps assigned Employee history after deactivation and does not change Employee or User state', function (): void {
    $actor = companyAssetActor();
    $department = companyAssetDepartment();
    $employee = companyAssetEmployee($actor, $department);
    $account = User::factory()->create(['is_active' => true]);
    $asset = storedCompanyAsset($actor, $department, ['custodian_employee_id' => $employee->id]);
    $employee->update(['employment_status' => 'inactive']);
    $this->actingAs($actor)->get(route('hr-ga.company-assets.show', $asset))->assertOk()->assertInertia(fn (Assert $page) => $page->where('asset.custodian_status', 'inactive'));
    expect($asset->fresh()->custodian_employee_id)->toBe($employee->id)->and($account->fresh()->is_active)->toBeTrue();
});

it('validates department master state and employee department consistency', function (): void {
    $actor = companyAssetActor();
    $department = companyAssetDepartment();
    $otherDepartment = companyAssetDepartment();
    $employee = companyAssetEmployee($actor, $otherDepartment);
    $this->actingAs($actor)->post(route('hr-ga.company-assets.store'), companyAssetPayload($department, ['custodian_employee_id' => $employee->id]))->assertSessionHasErrors('custodian_employee_id');
    $inactiveDepartment = companyAssetDepartment();
    $inactiveDepartment->update(['is_active' => false]);
    $this->post(route('hr-ga.company-assets.store'), companyAssetPayload($inactiveDepartment, ['asset_number' => 'ASSET-INACTIVE-DEP']))->assertSessionHasErrors('department_id');
});

it('searches filters paginates and summarizes only the authorized asset scope', function (): void {
    $actor = companyAssetActor();
    $department = companyAssetDepartment();
    foreach (range(1, 11) as $number) {
        storedCompanyAsset($actor, $department, ['asset_number' => 'INV-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT), 'name' => "Printer {$number}", 'asset_type' => $number % 2 === 0 ? 'Office' : 'IT']);
    }
    $inactive = storedCompanyAsset($actor, $department, ['asset_number' => 'INV-INACTIVE', 'status' => 'inactive']);
    $this->actingAs($actor)->get(route('hr-ga.company-assets.index', ['search' => 'INV-0', 'department_id' => $department->id, 'status' => 'active', 'asset_type' => 'Office', 'page' => 2]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('summary.total', 12)->where('summary.active', 11)->where('summary.inactive', 1)->where('records.total', 4));
    expect($inactive->fresh()->status)->toBe('inactive');
});

it('updates general fields but ignores custodian changes without the separate assignment endpoint', function (): void {
    $actor = companyAssetActor();
    $department = companyAssetDepartment();
    $oldEmployee = companyAssetEmployee($actor, $department);
    $newEmployee = companyAssetEmployee($actor, $department);
    $asset = storedCompanyAsset($actor, $department, ['custodian_employee_id' => $oldEmployee->id]);
    $this->actingAs($actor)->put(route('hr-ga.company-assets.update', $asset), ['asset_number' => $asset->asset_number, 'name' => 'Updated name', 'asset_type' => 'Office', 'department_id' => $department->id, 'custodian_employee_id' => $newEmployee->id, 'notes' => 'No notes in audit'])->assertRedirect();
    expect($asset->fresh()->name)->toBe('Updated name')->and($asset->fresh()->custodian_employee_id)->toBe($oldEmployee->id);
    $updateAudit = DB::table('audit_logs')->where('action', 'company_asset.updated')->first();
    expect(json_decode($updateAudit->new_values, true))->not->toHaveKey('notes');
});

it('performs idempotent activation transitions with one audit per actual change', function (): void {
    $actor = companyAssetActor();
    $department = companyAssetDepartment();
    $asset = storedCompanyAsset($actor, $department);
    $this->actingAs($actor)->patch(route('hr-ga.company-assets.deactivate', $asset))->assertRedirect();
    $this->patch(route('hr-ga.company-assets.deactivate', $asset))->assertRedirect();
    expect($asset->fresh()->status)->toBe('inactive')->and(DB::table('audit_logs')->where('action', 'company_asset.deactivated')->count())->toBe(1);
    $this->patch(route('hr-ga.company-assets.reactivate', $asset))->assertRedirect();
    expect($asset->fresh()->status)->toBe('active')->and(DB::table('audit_logs')->where('action', 'company_asset.reactivated')->count())->toBe(1);
});

it('denies direct requests and IDOR without explicit view/action permissions including Super Admin role names', function (): void {
    $owner = companyAssetActor();
    $department = companyAssetDepartment();
    $asset = storedCompanyAsset($owner, $department);
    $noView = companyAssetActor(['hr_ga.access', 'company_assets.update']);
    $this->actingAs($noView)->get(route('hr-ga.company-assets.show', $asset))->assertForbidden();
    $this->put(route('hr-ga.company-assets.update', $asset), ['asset_number' => 'NO', 'name' => 'Attempt', 'asset_type' => 'Other', 'department_id' => $department->id])->assertForbidden();
    $this->patch(route('hr-ga.company-assets.assign', $asset), ['custodian_employee_id' => null])->assertForbidden();
    $admin = User::factory()->create(['email_verified_at' => now(), 'is_active' => true]);
    $role = Role::query()->create(['name' => 'Super Admin', 'slug' => 'super_admin', 'is_system' => true]);
    $admin->roles()->attach($role);
    $this->actingAs($admin)->get(route('hr-ga.company-assets.index'))->assertForbidden();
});

it('keeps Medical permissions separate and does not touch Fleet Unit records', function (): void {
    $actor = companyAssetActor();
    $department = companyAssetDepartment();
    $asset = storedCompanyAsset($actor, $department);
    $medicalActor = companyAssetActor(['hr_ga.access', 'medical_records.view']);
    $medical = MedicalAdministrationRecord::query()->create(['submission_token' => (string) Str::uuid(), 'employee_id' => companyAssetEmployee($actor, $department)->id, 'scheduled_date' => '2026-12-01', 'created_by' => $actor->id]);
    $fleetBefore = FleetUnit::query()->count();
    $this->actingAs($actor)->get(route('hr-ga.company-assets.show', $asset))->assertOk()->assertInertia(fn (Assert $page) => $page->missing('medicalRecords')->missing('asset.medical_records'));
    $this->get(route('hr-ga.medical.show', $medical))->assertForbidden();
    $this->actingAs($medicalActor)->get(route('hr-ga.company-assets.index'))->assertForbidden();
    expect(FleetUnit::query()->count())->toBe($fleetBefore);
});

it('keeps Super Admin Company Asset grants explicit and does not grant Medical permissions', function (): void {
    app(RbacSeeder::class)->run();
    $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
    expect($role->permissions()->whereIn('permissions.slug', ['company_assets.view', 'company_assets.create', 'company_assets.update', 'company_assets.assign', 'company_assets.deactivate', 'company_assets.reactivate'])->count())->toBe(6)
        ->and($role->permissions()->whereIn('permissions.slug', ['medical_records.view', 'medical_records.create', 'medical_records.update'])->exists())->toBeFalse();
});

it('allows a seeded Admin to assign an in-scope asset and denies out-of-scope and User assignments', function (): void {
    app(RbacSeeder::class)->run();
    $department = Department::query()->firstOrCreate(['code' => 'HRGA'], ['name' => 'HR & GA', 'is_active' => true]);
    $otherDepartment = Department::query()->firstOrCreate(['code' => 'OPS'], ['name' => 'Operasional', 'is_active' => true]);
    $admin = User::factory()->create(['email_verified_at' => now(), 'is_active' => true, 'module_access_configured' => true]);
    $admin->roles()->attach(Role::query()->where('slug', 'admin')->firstOrFail());
    $admin->configureModuleAccess(['hr_ga']);
    $admin->departmentAccessScopes()->attach($department->id);
    $inScopeAsset = storedCompanyAsset($admin, $department);
    $outsideAsset = storedCompanyAsset($admin, $otherDepartment);
    $employee = companyAssetEmployee($admin, $department);

    expect($admin->hasPermission('company_assets.assign'))->toBeTrue();
    $this->actingAs($admin)->patch(route('hr-ga.company-assets.assign', $inScopeAsset), ['custodian_employee_id' => $employee->id])->assertRedirect();
    $this->patch(route('hr-ga.company-assets.assign', $outsideAsset), ['custodian_employee_id' => null])->assertForbidden();

    $position = Position::query()->create(['department_id' => $department->id, 'code' => 'ASSET-USER', 'name' => 'Asset User', 'is_active' => true]);
    $user = User::factory()->create(['email_verified_at' => now(), 'is_active' => true, 'position_id' => $position->id, 'module_access_configured' => true]);
    $userRole = Role::query()->where('slug', 'user')->firstOrFail();
    $user->roles()->attach($userRole);
    $user->configureModuleAccess(['hr_ga']);
    $userRole->permissions()->syncWithoutDetaching(Permission::query()->where('slug', 'company_assets.assign')->pluck('id'));
    expect($user->fresh()->hasPermission('company_assets.assign'))->toBeTrue();
    $this->actingAs($user)->patch(route('hr-ga.company-assets.assign', $inScopeAsset), ['custodian_employee_id' => null])->assertForbidden();
    expect($inScopeAsset->fresh()->custodian_employee_id)->toBe($employee->id);
});

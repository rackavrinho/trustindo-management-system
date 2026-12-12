<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Permission;
use App\Models\PurchaseRequest;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function purchaseRequestActor(array $permissions, string $department = 'ACC'): User
{
    $dept = Department::query()->firstOrCreate(['code' => $department], ['name' => $department, 'is_active' => true]);
    $position = $dept->positions()->create(['name' => 'PR requester', 'code' => 'PR-'.Str::random(8), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'position_id' => $position->id]);
    $role = Role::query()->create(['name' => 'PR test role '.Str::random(5), 'slug' => 'pr_'.Str::lower(Str::random(12))]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function unassignedPurchaseRequestActor(array $permissions): User
{
    $user = User::factory()->create(['is_active' => true, 'position_id' => null]);
    $role = Role::query()->create(['name' => 'Unassigned PR '.Str::random(5), 'slug' => 'upr_'.Str::lower(Str::random(12))]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function purchaseRequestPayload(): array
{
    return [
        'description' => 'Pengadaan perangkat kerja',
        'items' => [
            ['description' => 'Perangkat A', 'quantity' => '2.555', 'unit' => 'unit', 'estimated_unit_price' => '100.10'],
            ['description' => 'Kabel', 'quantity' => '2', 'unit' => 'pcs', 'estimated_unit_price' => '0.10'],
        ],
    ];
}

it('creates a draft with server-calculated decimal totals and immutable audit entry', function () {
    $actor = purchaseRequestActor(['purchase_requests.view', 'purchase_requests.create']);

    $this->actingAs($actor)->post(route('accounting.purchase-requests.store'), purchaseRequestPayload())
        ->assertRedirect();

    $purchaseRequest = PurchaseRequest::query()->with('items')->firstOrFail();
    expect($purchaseRequest->status)->toBe('draft')
        ->and($purchaseRequest->requester_id)->toBe($actor->id)
        ->and($purchaseRequest->department_name_snapshot)->toBe('ACC')
        ->and($purchaseRequest->total_estimated)->toBe('255.96')
        ->and($purchaseRequest->items)->toHaveCount(2)
        ->and($purchaseRequest->items[0]->estimated_total)->toBe('255.76')
        ->and(AuditLog::query()->where('action', 'purchase_request.draft_created')->where('subject_id', $purchaseRequest->id)->count())->toBe(1);
});

it('requires explicit Accounting department assignment for an unassigned account and preserves owner scope', function () {
    $department = Department::query()->firstOrCreate(['code' => 'ACC'], ['name' => 'Accounting', 'is_active' => true]);
    $unassigned = unassignedPurchaseRequestActor(['purchase_requests.view', 'purchase_requests.create', 'purchase_requests.assign_department']);
    $payload = purchaseRequestPayload();

    $this->actingAs($unassigned)->get(route('accounting.purchase-requests.create'))
        ->assertOk()->assertInertia(fn ($page) => $page
        ->where('departmentAssignmentRequired', true)
        ->has('departments', 1)
        ->where('departments.0.id', $department->id));
    $this->actingAs($unassigned)->post(route('accounting.purchase-requests.store'), $payload + ['department_id' => $department->id])
        ->assertRedirect();
    $created = PurchaseRequest::query()->firstOrFail();
    expect($created->department_id)->toBe($department->id)
        ->and($created->department_code_snapshot)->toBe('ACC')
        ->and($created->requester_id)->toBe($unassigned->id);

    $other = unassignedPurchaseRequestActor(['purchase_requests.view', 'purchase_requests.create', 'purchase_requests.assign_department']);
    $this->actingAs($other)->get(route('accounting.purchase-requests.index'))
        ->assertOk()->assertInertia(fn ($page) => $page->where('purchaseRequests.total', 0));
    $this->actingAs($other)->get(route('accounting.purchase-requests.show', $created))->assertForbidden();

    $wrongDepartment = Department::query()->firstOrCreate(['code' => 'OPS'], ['name' => 'Operations', 'is_active' => true]);
    $this->actingAs($other)->post(route('accounting.purchase-requests.store'), $payload + ['department_id' => $wrongDepartment->id])
        ->assertSessionHasErrors('department_id');
    $wrongScopeActor = purchaseRequestActor(['purchase_requests.view', 'purchase_requests.create', 'purchase_requests.assign_department'], 'OPS');
    $this->actingAs($wrongScopeActor)->get(route('accounting.purchase-requests.create'))
        ->assertForbidden();
});

it('keeps seeded Super Admin Purchase Requests in Accounting and does not add a manual Department grant', function (): void {
    $sales = Department::query()->firstOrCreate(['code' => 'SALES'], ['name' => 'Sales & Marketing', 'is_active' => true]);
    $position = $sales->positions()->create(['name' => 'Sales Position', 'code' => 'PR-SA-'.Str::random(8), 'is_active' => true]);
    $superAdmin = User::factory()->create(['is_active' => true, 'position_id' => $position->id]);
    $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $superAdmin->roles()->attach($role);

    expect($superAdmin->hasPermission('purchase_requests.create'))->toBeTrue()
        ->and($superAdmin->hasPermission('purchase_requests.assign_department'))->toBeFalse();
    $this->actingAs($superAdmin)->get(route('accounting.purchase-requests.create'))->assertForbidden();
    $this->post(route('accounting.purchase-requests.store'), purchaseRequestPayload())->assertForbidden();
    expect(PurchaseRequest::query()->count())->toBe(0);
});

it('requires a departmentless Admin to assign documents only to an explicitly scoped Department', function (): void {
    $accounting = Department::query()->firstOrCreate(['code' => 'ACC'], ['name' => 'Accounting', 'is_active' => true]);
    $outside = Department::query()->firstOrCreate(['code' => 'OPS'], ['name' => 'Operations', 'is_active' => true]);
    $role = Role::query()->where('slug', 'admin')->firstOrFail();
    $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', [
        'purchase_requests.view', 'purchase_requests.create', 'purchase_requests.assign_department',
    ])->pluck('id'));
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => null]);
    $admin->roles()->attach($role);
    $admin->configureModuleAccess(['accounting']);
    $admin->departmentAccessScopes()->sync([$accounting->id]);

    $this->actingAs($admin)->get(route('accounting.purchase-requests.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('departmentAssignmentRequired', true)->has('departments', 1));

    $this->post(route('accounting.purchase-requests.store'), purchaseRequestPayload() + ['department_id' => $accounting->id])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect(PurchaseRequest::query()->firstOrFail()->department_id)->toBe($accounting->id);

    $this->post(route('accounting.purchase-requests.store'), purchaseRequestPayload() + ['department_id' => $outside->id])
        ->assertSessionHasErrors('department_id');
    expect(PurchaseRequest::query()->count())->toBe(1);
});

it('does not treat department assignment as create permission or grant unscoped Super Admin creation', function () {
    $assignmentOnly = unassignedPurchaseRequestActor(['purchase_requests.view', 'purchase_requests.assign_department']);
    $this->actingAs($assignmentOnly)->get(route('accounting.purchase-requests.create'))->assertForbidden();
    $this->actingAs($assignmentOnly)->post(route('accounting.purchase-requests.store'), purchaseRequestPayload() + ['department_id' => 1])->assertForbidden();

    $accounting = Department::query()->firstOrCreate(['code' => 'ACC'], ['name' => 'Accounting', 'is_active' => true]);
    $superAdminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    expect($superAdminRole->permissions()->where('slug', 'purchase_requests.assign_department')->exists())->toBeFalse()
        ->and(config('module_access.permission_modules')['purchase_requests.assign_department'])->toBe('accounting');

    $superAdmin = User::factory()->create(['is_active' => true, 'position_id' => null]);
    $superAdmin->roles()->attach($superAdminRole);
    $this->actingAs($superAdmin)->get(route('accounting.purchase-requests.create'))->assertForbidden();
});

it('validates server input and does not create partial records', function () {
    $actor = purchaseRequestActor(['purchase_requests.view', 'purchase_requests.create']);
    $payload = purchaseRequestPayload();
    $payload['items'][0]['quantity'] = '0';
    $payload['items'][1]['estimated_unit_price'] = '-1.00';

    $this->actingAs($actor)->post(route('accounting.purchase-requests.store'), $payload)
        ->assertSessionHasErrors(['items.0.quantity', 'items.1.estimated_unit_price']);

    expect(PurchaseRequest::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'purchase_request.draft_created')->count())->toBe(0);
});

it('requires granular permissions and an active department assignment', function () {
    $withoutPermission = purchaseRequestActor([]);
    $this->actingAs($withoutPermission)->get(route('accounting.purchase-requests.index'))->assertForbidden();
    $this->actingAs($withoutPermission)->post(route('accounting.purchase-requests.store'), purchaseRequestPayload())->assertForbidden();

    $admin = User::factory()->create(['is_active' => true]);
    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    expect($adminRole->permissions()->where('slug', 'purchase_requests.view')->exists())->toBeTrue()
        ->and($adminRole->permissions()->where('slug', 'purchase_requests.create')->exists())->toBeTrue();
    $admin->roles()->attach($adminRole->id);
    $adminRole->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', ['purchase_requests.view', 'purchase_requests.create'])->pluck('id'));
    $this->actingAs($admin)->get(route('accounting.purchase-requests.create'))->assertForbidden();
});

it('limits list, search, detail, and pagination to the requesting user', function () {
    $owner = purchaseRequestActor(['purchase_requests.view', 'purchase_requests.create']);
    $other = purchaseRequestActor(['purchase_requests.view', 'purchase_requests.create']);
    $this->actingAs($owner)->post(route('accounting.purchase-requests.store'), purchaseRequestPayload())->assertRedirect();
    $owned = PurchaseRequest::query()->where('requester_id', $owner->id)->firstOrFail();
    $this->actingAs($other)->post(route('accounting.purchase-requests.store'), purchaseRequestPayload())->assertRedirect();
    $others = PurchaseRequest::query()->where('requester_id', $other->id)->firstOrFail();

    $this->actingAs($owner)->get(route('accounting.purchase-requests.index', ['search' => 'perangkat']))
        ->assertOk()->assertInertia(fn ($page) => $page->component('accounting/purchase-requests/index')->has('purchaseRequests.data', 1));
    $this->actingAs($owner)->get(route('accounting.purchase-requests.show', $owned))->assertOk();
    $this->actingAs($owner)->get(route('accounting.purchase-requests.show', $others))->assertForbidden();
    $this->actingAs($owner)->get(route('accounting.purchase-requests.index', ['page' => 2]))->assertOk();
});

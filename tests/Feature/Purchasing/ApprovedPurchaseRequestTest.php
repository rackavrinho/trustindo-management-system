<?php

use App\Models\Department;
use App\Models\Permission;
use App\Models\PurchaseRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\PurchaseRequestService;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function approvedPurchaseRequestActor(array $permissions, string $department = 'PURCHASING', bool $superAdmin = false): User
{
    $dept = Department::query()->firstOrCreate(['code' => $department], ['name' => $department, 'is_active' => true]);
    $position = $dept->positions()->create(['name' => 'Approved PR viewer', 'code' => 'APR-'.Str::random(8), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => $position->id]);
    $role = $superAdmin
        ? Role::query()->where('slug', 'super_admin')->firstOrFail()
        : Role::query()->create(['name' => 'Approved PR role '.Str::random(5), 'slug' => 'apr_'.Str::lower(Str::random(12))]);
    $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function approvedPurchaseRequestDraftPayload(): array
{
    return [
        'description' => 'Kebutuhan alat kantor',
        'items' => [[
            'description' => 'Kertas A4',
            'quantity' => '2',
            'unit' => 'rim',
            'estimated_unit_price' => '50000.00',
        ]],
    ];
}

it('shows an informative empty state and never presents Accounting draft as approved', function () {
    $actor = approvedPurchaseRequestActor([
        'purchase_requests.view',
        'purchase_requests.create',
        'purchasing.approved_purchase_requests.view',
    ]);
    $draft = app(PurchaseRequestService::class)->createDraft(approvedPurchaseRequestDraftPayload(), $actor);
    expect($draft->status)->toBe('draft');
    $before = PurchaseRequest::query()->select(['id', 'status', 'updated_at'])->get()->toArray();

    $this->actingAs($actor)->get(route('purchasing.approved-purchase-requests.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('purchasing/approved-purchase-requests/index')
            ->where('approvalWorkflowAvailable', false)
            ->where('purchaseRequests.total', 0)
            ->has('purchaseRequests.data', 0));

    $after = PurchaseRequest::query()->select(['id', 'status', 'updated_at'])->get()->toArray();
    expect($after)->toBe($before)
        ->and(PurchaseRequest::query()->where('status', 'approved')->count())->toBe(0);

    $this->actingAs($actor)->get(route('accounting.purchase-requests.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('purchaseRequests.total', 1)->where('purchaseRequests.data.0.status', 'draft'));
});

it('requires the dedicated permission active account and Purchasing department', function () {
    $withoutPermission = approvedPurchaseRequestActor(['purchase_requests.view']);
    $this->actingAs($withoutPermission)->get(route('purchasing.approved-purchase-requests.index'))->assertForbidden();

    $wrongDepartment = approvedPurchaseRequestActor(['purchasing.approved_purchase_requests.view'], 'OPS');
    $this->actingAs($wrongDepartment)->get(route('purchasing.approved-purchase-requests.index'))->assertForbidden();

    $inactiveDepartment = approvedPurchaseRequestActor(['purchasing.approved_purchase_requests.view']);
    $inactiveDepartment->position->department->forceFill(['is_active' => false])->save();
    $this->actingAs($inactiveDepartment)->get(route('purchasing.approved-purchase-requests.index'))->assertForbidden();

    $inactiveUser = approvedPurchaseRequestActor(['purchasing.approved_purchase_requests.view']);
    $inactiveUser->forceFill(['is_active' => false])->save();
    $this->actingAs($inactiveUser)->get(route('purchasing.approved-purchase-requests.index'))->assertRedirect(route('login'));
});

it('assigns the Purchasing view permission to Super Admin and keeps access permission-gated', function () {
    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $permission = Permission::query()->where('slug', 'purchasing.approved_purchase_requests.view')->firstOrFail();
    expect($adminRole->permissions()->whereKey($permission->id)->exists())->toBeTrue();

    $adminWithoutPermission = approvedPurchaseRequestActor([], 'OPS', true);
    $adminRole->permissions()->detach($permission->id);
    $this->actingAs($adminWithoutPermission)->get(route('purchasing.approved-purchase-requests.index'))->assertForbidden();

    $adminRole->permissions()->attach($permission->id);
    $admin = approvedPurchaseRequestActor([], 'OPS', true);
    $this->actingAs($admin)->get(route('purchasing.approved-purchase-requests.index'))->assertOk();
});

it('cannot store an approved status under the Accounting database constraint', function () {
    $actor = approvedPurchaseRequestActor(['purchase_requests.view', 'purchase_requests.create']);
    $draft = app(PurchaseRequestService::class)->createDraft(approvedPurchaseRequestDraftPayload(), $actor);

    expect(fn () => $draft->newQuery()->whereKey($draft->id)->update(['status' => 'approved']))
        ->toThrow(QueryException::class);
});

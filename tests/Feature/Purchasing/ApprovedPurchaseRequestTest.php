<?php

use App\Models\Department;
use App\Models\Permission;
use App\Models\PurchaseRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\PurchaseRequestAuthorization;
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

function approvedWorkflowTestActor(string $departmentCode, array $permissions): User
{
    $department = Department::query()->firstOrCreate(['code' => $departmentCode], ['name' => $departmentCode, 'is_active' => true]);
    $department->forceFill(['is_active' => true])->save();
    $position = $department->positions()->create(['name' => 'Approved request test', 'code' => 'ART-'.Str::random(8), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => $position->id]);
    $role = Role::query()->create(['name' => 'Approved request test '.Str::random(5), 'slug' => 'art_'.Str::lower(Str::random(12))]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

it('shows an informative empty state and never presents Accounting draft as approved', function () {
    $actor = approvedPurchaseRequestActor([
        'purchase_requests.view',
        'purchase_requests.create',
        'purchasing.approved_purchase_requests.view',
    ], 'ACC', true);
    $draft = app(PurchaseRequestService::class)->createDraft(approvedPurchaseRequestDraftPayload(), $actor);
    expect($draft->status)->toBe('draft');
    $before = PurchaseRequest::query()->select(['id', 'status', 'updated_at'])->get()->toArray();

    $this->actingAs($actor)->get(route('purchasing.approved-purchase-requests.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('purchasing/approved-purchase-requests/index')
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
    $actor = approvedPurchaseRequestActor(['purchase_requests.view', 'purchase_requests.create'], 'ACC', true);
    $draft = app(PurchaseRequestService::class)->createDraft(approvedPurchaseRequestDraftPayload(), $actor);

    expect(fn () => $draft->newQuery()->whereKey($draft->id)->update(['status' => 'approved']))
        ->toThrow(QueryException::class);
});

it('lists and opens only approved requests with consistent approval evidence', function () {
    $owner = approvedWorkflowTestActor('ACC', ['purchase_requests.view', 'purchase_requests.create', 'purchase_requests.submit']);
    $reviewer = approvedWorkflowTestActor('ACC', ['purchase_requests.review', 'purchase_requests.approve', 'purchase_requests.reject']);
    $service = app(PurchaseRequestService::class);

    $approved = $service->createDraft([
        'description' => 'Perangkat laptop untuk operasional',
        'items' => [['description' => 'Laptop kerja', 'quantity' => '2', 'unit' => 'unit', 'estimated_unit_price' => '12500000.00']],
    ], $owner);
    $approved = $service->submit($approved, $owner);
    expect($reviewer->hasPermission('purchase_requests.review'))->toBeTrue()
        ->and($reviewer->hasPermission('purchase_requests.approve'))->toBeTrue()
        ->and($reviewer->position?->department?->code)->toBe('ACC')
        ->and(app(PurchaseRequestAuthorization::class)->canReviewAny($reviewer))->toBeTrue()
        ->and($approved->status)->toBe('submitted')
        ->and($approved->requester_id)->not->toBe($reviewer->id)
        ->and($approved->department_id)->toBe($reviewer->position?->department?->id)
        ->and($reviewer->can('approve', $approved))->toBeTrue();
    $service->approve($approved, $reviewer);

    $submitted = $service->createDraft(approvedPurchaseRequestDraftPayload(), $owner);
    $submitted = $service->submit($submitted, $owner);

    $rejected = $service->createDraft(approvedPurchaseRequestDraftPayload(), $owner);
    $rejected = $service->submit($rejected, $owner);
    $service->reject($rejected, 'Tidak sesuai kebutuhan', $reviewer);

    $purchasing = approvedWorkflowTestActor('PURCHASING', ['purchasing.approved_purchase_requests.view']);
    $this->actingAs($purchasing)->get(route('purchasing.approved-purchase-requests.index', ['search' => 'laptop', 'department' => 'ACC']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('purchasing/approved-purchase-requests/index')
            ->where('purchaseRequests.total', 1)
            ->where('purchaseRequests.data.0.id', $approved->id)
            ->where('purchaseRequests.data.0.status', 'approved')
            ->where('filters.search', 'laptop'));

    $this->actingAs($purchasing)->get(route('purchasing.approved-purchase-requests.show', $approved))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('purchasing/approved-purchase-requests/show')
            ->where('purchaseRequest.id', $approved->id)
            ->where('purchaseRequest.status', 'approved')
            ->where('purchaseRequest.approved_by', $reviewer->name)
            ->where('purchaseRequest.items.0.description', 'Laptop kerja')
            ->where('purchaseRequest.total_estimated', '25000000.00')
            ->missing('purchaseRequest.payment_requests')
            ->missing('purchaseRequest.rejection_reason'));

    $this->actingAs($purchasing)->get(route('purchasing.approved-purchase-requests.show', $submitted))->assertNotFound();
    $this->actingAs($purchasing)->get(route('purchasing.approved-purchase-requests.show', $rejected))->assertNotFound();

    // Database status constraints require approval metadata, while this query
    // also screens for a corrupted submitter/owner mismatch.
    $approved->newQuery()->whereKey($approved->id)->update(['submitted_by' => $reviewer->id]);
    $this->actingAs($purchasing)->get(route('purchasing.approved-purchase-requests.show', $approved))->assertNotFound();
});

it('does not reveal approved requests or their aggregates without the dedicated Purchasing permission', function () {
    $unauthorized = approvedWorkflowTestActor('PURCHASING', ['purchase_requests.view']);
    $this->actingAs($unauthorized)->get(route('purchasing.approved-purchase-requests.index'))->assertForbidden();
});

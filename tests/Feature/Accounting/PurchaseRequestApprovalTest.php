<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\PaymentRequest;
use App\Models\Permission;
use App\Models\PurchaseRequest;
use App\Models\Role;
use App\Models\User;
use App\Models\VendorPurchaseOrder;
use App\Services\PurchaseRequestService;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
});

function approvalActor(array $permissions, string $departmentCode = 'ACC', ?int $positionDepartmentId = null): User
{
    $department = $positionDepartmentId === null
        ? Department::query()->firstOrCreate(['code' => $departmentCode], ['name' => $departmentCode, 'is_active' => true])
        : Department::query()->findOrFail($positionDepartmentId);
    $position = $department->positions()->create(['name' => 'Approval actor', 'code' => 'PRA-'.Str::random(10), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => $position->id]);
    $role = Role::query()->create(['name' => 'PR approval '.Str::random(8), 'slug' => 'pra_'.Str::lower(Str::random(14))]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function approvalPurchaseRequest(User $owner): PurchaseRequest
{
    return app(PurchaseRequestService::class)->createDraft([
        'description' => 'Kebutuhan approval test',
        'items' => [['description' => 'Barang test', 'quantity' => '1', 'unit' => 'unit', 'estimated_unit_price' => '125.00']],
    ], $owner);
}

function submitApprovalRequest(PurchaseRequest $purchaseRequest, User $owner): void
{
    test()->actingAs($owner)->post(route('accounting.purchase-requests.submit', $purchaseRequest))->assertRedirect();
}

it('submits a draft for review and records server actor and status audit', function (): void {
    $owner = approvalActor(['purchase_requests.view', 'purchase_requests.create', 'purchase_requests.submit']);
    $request = approvalPurchaseRequest($owner);

    $this->actingAs($owner)->post(route('accounting.purchase-requests.submit', $request), ['submitted_by' => 999])
        ->assertRedirect();

    $request->refresh();
    expect($request->status)->toBe('submitted')
        ->and($request->submitted_by)->toBe($owner->id)
        ->and($request->submitted_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'purchase_request.submitted')->where('subject_id', $request->id)->where('actor_id', $owner->id)->count())->toBe(1);

    $this->actingAs($owner)->post(route('accounting.purchase-requests.submit', $request))->assertRedirect();
    expect(AuditLog::query()->where('action', 'purchase_request.submitted')->where('subject_id', $request->id)->count())->toBe(1);
});

it('passes submit eligibility to the detail page only for an authorized draft requester', function (): void {
    $owner = approvalActor(['purchase_requests.view', 'purchase_requests.create', 'purchase_requests.submit']);
    $request = approvalPurchaseRequest($owner);

    $this->actingAs($owner)->get(route('accounting.purchase-requests.show', $request))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canSubmit', true));

    $this->actingAs($owner)->post(route('accounting.purchase-requests.submit', $request))
        ->assertRedirect(route('accounting.purchase-requests.show', $request));
    expect($request->fresh()->status)->toBe('submitted');

    $this->actingAs($owner)->get(route('accounting.purchase-requests.show', $request))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canSubmit', false));
});

it('does not expose or accept submission for a requester without submit permission', function (): void {
    $owner = approvalActor(['purchase_requests.view', 'purchase_requests.create']);
    $request = approvalPurchaseRequest($owner);

    $this->actingAs($owner)->get(route('accounting.purchase-requests.show', $request))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canSubmit', false));

    $this->actingAs($owner)->post(route('accounting.purchase-requests.submit', $request))
        ->assertForbidden();
    expect($request->fresh()->status)->toBe('draft');
});

it('allows only a different active Accounting reviewer with both review and action permissions', function (): void {
    $owner = approvalActor(['purchase_requests.view', 'purchase_requests.create', 'purchase_requests.submit']);
    $request = approvalPurchaseRequest($owner);
    submitApprovalRequest($request, $owner);

    $reviewer = approvalActor(['purchase_requests.review', 'purchase_requests.approve', 'purchase_requests.reject']);
    $this->actingAs($reviewer)->get('/dashboard')
        ->assertOk()->assertInertia(fn ($page) => $page->where('auth.canReviewPurchaseRequests', true));
    $this->actingAs($reviewer)->get(route('accounting.purchase-requests.review.index'))
        ->assertOk()->assertInertia(fn ($page) => $page->where('purchaseRequests.total', 1));
    $this->actingAs($reviewer)->get(route('accounting.purchase-requests.review.show', $request))->assertOk();
    $this->actingAs($reviewer)->post(route('accounting.purchase-requests.approve', $request))->assertRedirect(route('accounting.purchase-requests.review.index'));

    $request->refresh();
    expect($request->status)->toBe('approved')
        ->and($request->approved_by)->toBe($reviewer->id)
        ->and($request->approved_at)->not->toBeNull()
        ->and($request->rejected_by)->toBeNull()
        ->and(AuditLog::query()->where('action', 'purchase_request.approved')->where('subject_id', $request->id)->where('actor_id', $reviewer->id)->count())->toBe(1);

    $this->actingAs($reviewer)->post(route('accounting.purchase-requests.approve', $request))->assertRedirect(route('accounting.purchase-requests.review.index'));
    expect(AuditLog::query()->where('action', 'purchase_request.approved')->where('subject_id', $request->id)->count())->toBe(1);
    $this->actingAs($reviewer)->post(route('accounting.purchase-requests.reject', $request), ['reason' => 'konflik'])->assertForbidden();
});

it('requires explicit review and action permission and denies cross-department or unassigned reviewers', function (): void {
    $owner = approvalActor(['purchase_requests.view', 'purchase_requests.create', 'purchase_requests.submit']);
    $request = approvalPurchaseRequest($owner);
    submitApprovalRequest($request, $owner);

    $approveOnly = approvalActor(['purchase_requests.approve']);
    $this->actingAs($approveOnly)->get('/dashboard')
        ->assertOk()->assertInertia(fn ($page) => $page->where('auth.canReviewPurchaseRequests', false));
    $this->actingAs($approveOnly)->get(route('accounting.purchase-requests.review.index'))->assertForbidden();
    $this->actingAs($approveOnly)->post(route('accounting.purchase-requests.approve', $request))->assertForbidden();

    $wrongDepartment = Department::query()->firstOrCreate(['code' => 'OPS'], ['name' => 'Operations', 'is_active' => true]);
    $crossDepartment = approvalActor(['purchase_requests.review', 'purchase_requests.approve'], positionDepartmentId: $wrongDepartment->id);
    $this->actingAs($crossDepartment)->get(route('accounting.purchase-requests.review.index'))->assertForbidden();

    $unassigned = User::factory()->create(['is_active' => true, 'position_id' => null]);
    $role = Role::query()->create(['name' => 'Unassigned approver '.Str::random(6), 'slug' => 'ua_'.Str::lower(Str::random(12))]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', ['purchase_requests.review', 'purchase_requests.approve', 'purchase_requests.assign_department'])->pluck('id'));
    $unassigned->roles()->attach($role->id);
    $this->actingAs($unassigned)->get(route('accounting.purchase-requests.review.index'))->assertForbidden();

    $this->actingAs($owner)->post(route('accounting.purchase-requests.approve', $request))->assertForbidden();

    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $adminRole->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', ['purchase_requests.review', 'purchase_requests.approve'])->pluck('id'));
    $unassignedAdmin = User::factory()->create(['is_active' => true, 'position_id' => null]);
    $unassignedAdmin->roles()->attach($adminRole->id);
    $this->actingAs($unassignedAdmin)->post(route('accounting.purchase-requests.approve', $request))->assertForbidden();

    $allowlisted = approvalActor(['purchase_requests.review', 'purchase_requests.approve']);
    $allowlisted->configureModuleAccess(['sales']);
    $this->actingAs($allowlisted)->post(route('accounting.purchase-requests.approve', $request))->assertForbidden();
});

it('seeds Purchase Request review actions for Admin while retaining Department Scope and self approval controls', function (): void {
    $accounting = Department::query()->firstOrCreate(['code' => 'ACC'], ['name' => 'Accounting', 'is_active' => true]);
    $owner = approvalActor(['purchase_requests.view', 'purchase_requests.create', 'purchase_requests.submit']);
    $approvedRequest = approvalPurchaseRequest($owner);
    $rejectedRequest = approvalPurchaseRequest($owner);
    submitApprovalRequest($approvedRequest, $owner);
    submitApprovalRequest($rejectedRequest, $owner);

    $adminRole = Role::query()->where('slug', 'admin')->firstOrFail();
    $admin = User::factory()->create(['is_active' => true, 'position_id' => null]);
    $admin->roles()->attach($adminRole);
    $admin->configureModuleAccess(['accounting']);
    $admin->departmentAccessScopes()->sync([$accounting->id]);

    expect($admin->hasPermission('purchase_requests.review'))->toBeTrue()
        ->and($admin->hasPermission('purchase_requests.approve'))->toBeTrue()
        ->and($admin->hasPermission('purchase_requests.reject'))->toBeTrue();

    $this->actingAs($admin)->get(route('accounting.purchase-requests.review.index'))->assertOk();
    $this->post(route('accounting.purchase-requests.approve', $approvedRequest))->assertRedirect();
    $this->post(route('accounting.purchase-requests.reject', $rejectedRequest), ['reason' => 'Dokumen belum lengkap'])->assertRedirect();

    expect($approvedRequest->fresh()->status)->toBe('approved')
        ->and($rejectedRequest->fresh()->status)->toBe('rejected');

    $this->actingAs($owner)->post(route('accounting.purchase-requests.approve', $approvedRequest))->assertForbidden();
    $userRole = Role::query()->where('slug', 'user')->firstOrFail();
    expect($userRole->permissions()->whereIn('slug', ['purchase_requests.review', 'purchase_requests.approve', 'purchase_requests.reject'])->exists())->toBeFalse();
});

it('does not submit requests outside the Accounting department approval scope', function (): void {
    $operations = Department::query()->firstOrCreate(['code' => 'OPS'], ['name' => 'Operasional', 'is_active' => true]);
    $accounting = Department::query()->firstOrCreate(['code' => 'ACC'], ['name' => 'Accounting', 'is_active' => true]);
    $position = $operations->positions()->create(['name' => 'Operations staff', 'code' => 'PRA-OPS-'.Str::random(8), 'is_active' => true]);
    $owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => $position->id, 'module_access_configured' => true]);
    $role = Role::query()->where('slug', 'user')->firstOrFail();
    $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', ['purchase_requests.view', 'purchase_requests.create', 'purchase_requests.submit'])->pluck('id'));
    $owner->roles()->attach($role);
    $owner->configureModuleAccess(['accounting']);
    $request = PurchaseRequest::query()->create([
        'request_uuid' => (string) Str::uuid(), 'requester_id' => $owner->id, 'department_id' => $accounting->id,
        'requester_name_snapshot' => $owner->name, 'department_name_snapshot' => $accounting->name,
        'department_code_snapshot' => 'ACC', 'description' => 'Out-of-scope fixture', 'status' => 'draft', 'total_estimated' => '125.00',
    ]);

    $this->actingAs($owner)->post(route('accounting.purchase-requests.submit', $request))->assertForbidden();

    expect($request->fresh()->status)->toBe('draft')
        ->and(AuditLog::query()->where('action', 'purchase_request.submitted')->where('subject_id', $request->id)->exists())->toBeFalse();
});

it('rejects with a required reason while keeping the reason out of general audit data', function (): void {
    $owner = approvalActor(['purchase_requests.view', 'purchase_requests.create', 'purchase_requests.submit']);
    $request = approvalPurchaseRequest($owner);
    submitApprovalRequest($request, $owner);
    $reviewer = approvalActor(['purchase_requests.review', 'purchase_requests.reject']);

    $this->actingAs($reviewer)->post(route('accounting.purchase-requests.reject', $request), ['reason' => ' '])->assertSessionHasErrors('reason');
    $this->actingAs($reviewer)->post(route('accounting.purchase-requests.reject', $request), ['reason' => 'Data pendukung belum lengkap'])->assertRedirect(route('accounting.purchase-requests.review.index'));

    $request->refresh();
    $audit = AuditLog::query()->where('action', 'purchase_request.rejected')->where('subject_id', $request->id)->firstOrFail();
    expect($request->status)->toBe('rejected')
        ->and($request->rejected_by)->toBe($reviewer->id)
        ->and($request->rejection_reason)->toBe('Data pendukung belum lengkap')
        ->and($audit->old_values)->toBe(['status' => 'submitted'])
        ->and($audit->new_values)->toBe(['status' => 'rejected', 'department_id' => $request->department_id])
        ->and(json_encode($audit->getAttributes()))->not->toContain('Data pendukung belum lengkap');
});

it('prevents draft decisions, invalid terminal transitions and any write after submission', function (): void {
    $owner = approvalActor(['purchase_requests.view', 'purchase_requests.create', 'purchase_requests.submit']);
    $request = approvalPurchaseRequest($owner);
    $reviewer = approvalActor(['purchase_requests.review', 'purchase_requests.approve', 'purchase_requests.reject']);
    $this->actingAs($reviewer)->post(route('accounting.purchase-requests.approve', $request))->assertForbidden();

    submitApprovalRequest($request, $owner);
    $snapshot = $request->fresh(['items'])->toArray();
    $this->actingAs($owner)->put(route('accounting.purchase-requests.show', $request), [
        'description' => 'Changed after submit',
    ])->assertStatus(405);
    $this->actingAs($reviewer)->post(route('accounting.purchase-requests.approve', $request))->assertRedirect();
    $this->actingAs($owner)->post(route('accounting.purchase-requests.store'), [
        'description' => 'Changed after submit',
        'items' => [['description' => 'Changed', 'quantity' => '5', 'unit' => 'unit', 'estimated_unit_price' => '1']],
    ])->assertRedirect();
    expect($request->fresh(['items'])->description)->toBe($snapshot['description'])
        ->and($request->fresh()->total_estimated)->toBe('125.00');
});

it('prevents requester self-rejection and does not create downstream documents on approval', function (): void {
    $owner = approvalActor([
        'purchase_requests.view', 'purchase_requests.create', 'purchase_requests.submit',
        'purchase_requests.review', 'purchase_requests.reject',
    ]);
    $request = approvalPurchaseRequest($owner);
    submitApprovalRequest($request, $owner);
    $this->actingAs($owner)->post(route('accounting.purchase-requests.reject', $request), ['reason' => 'Alasan tidak mengubah pemisahan tugas'])
        ->assertForbidden();

    $reviewer = approvalActor(['purchase_requests.review', 'purchase_requests.approve', 'purchase_requests.reject']);
    $this->actingAs($reviewer)->post(route('accounting.purchase-requests.approve', $request), [
        'approved_by' => $owner->id,
        'rejected_by' => $owner->id,
    ])->assertRedirect();
    expect($request->fresh()->approved_by)->toBe($reviewer->id)
        ->and(PaymentRequest::query()->count())->toBe(0)
        ->and(VendorPurchaseOrder::query()->count())->toBe(0);
});

it('does not auto-grant workflow permissions and requires QMS-independent Accounting grants', function (): void {
    $admin = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $workflowSlugs = ['purchase_requests.submit', 'purchase_requests.review', 'purchase_requests.approve', 'purchase_requests.reject'];
    expect($admin->permissions()->whereIn('slug', $workflowSlugs)->exists())->toBeFalse()
        ->and($admin->permissions()->count())->toBe(count(config('rbac.default_role_permissions.super_admin')))
        ->and($admin->permissions()->whereIn('slug', ['qms.access', 'internal_audits.view', 'problem_records.view'])->count())->toBe(3)
        ->and($admin->permissions()->whereIn('slug', ['internal_audits.create', 'internal_audits.update', 'problem_records.create', 'problem_records.update', 'problem_records.change_status', 'medical_records.view'])->exists())->toBeFalse();

    foreach ($workflowSlugs as $slug) {
        expect(Permission::query()->where('slug', $slug)->value('module'))->toBe('purchase_requests')
            ->and(config('module_access.permission_modules')[$slug] ?? null)->toBe('accounting');
    }
});

it('keeps historical Payment Request references and allows only owned draft or approved PR for new references', function (): void {
    $owner = approvalActor([
        'purchase_requests.view', 'purchase_requests.create', 'purchase_requests.submit',
        'payment_requests.view', 'payment_requests.create',
    ]);
    $request = approvalPurchaseRequest($owner);
    $paymentPayload = [
        'payment_purpose' => 'Uji referensi PR', 'recipient' => 'Pemasok Uji',
        'amount' => '100.00', 'currency' => 'IDR', 'requested_at' => '2026-12-06',
        'purchase_request_ids' => [$request->id],
    ];
    $this->actingAs($owner)->post(route('accounting.payment-requests.store'), $paymentPayload)->assertRedirect();
    $paymentRequest = PaymentRequest::query()->firstOrFail();

    submitApprovalRequest($request, $owner);
    $reviewer = approvalActor(['purchase_requests.review', 'purchase_requests.approve', 'purchase_requests.reject']);
    $this->actingAs($reviewer)->post(route('accounting.purchase-requests.approve', $request))->assertRedirect();
    $this->actingAs($owner)->get(route('accounting.payment-requests.show', $paymentRequest))
        ->assertOk()->assertInertia(fn ($page) => $page
        ->where('paymentRequest.purchase_requests.0.id', $request->id)
        ->where('paymentRequest.purchase_requests.0.status', 'approved'));

    $newlyApproved = approvalPurchaseRequest($owner);
    submitApprovalRequest($newlyApproved, $owner);
    $this->actingAs($reviewer)->post(route('accounting.purchase-requests.approve', $newlyApproved))->assertRedirect();
    $this->actingAs($owner)->post(route('accounting.payment-requests.store'), array_replace($paymentPayload, [
        'purchase_request_ids' => [$newlyApproved->id],
    ]))->assertRedirect();
    expect(PaymentRequest::query()->count())->toBe(2);

    $submitted = approvalPurchaseRequest($owner);
    submitApprovalRequest($submitted, $owner);
    $this->actingAs($owner)->post(route('accounting.payment-requests.store'), array_replace($paymentPayload, ['purchase_request_ids' => [$submitted->id]]))
        ->assertSessionHasErrors('purchase_request_ids');
    $this->actingAs($reviewer)->post(route('accounting.purchase-requests.reject', $submitted), ['reason' => 'Tidak disetujui'])->assertRedirect();
    $this->actingAs($owner)->post(route('accounting.payment-requests.store'), array_replace($paymentPayload, ['purchase_request_ids' => [$submitted->id]]))
        ->assertSessionHasErrors('purchase_request_ids');
});

it('enforces database status and actor metadata consistency', function (): void {
    $owner = approvalActor(['purchase_requests.view', 'purchase_requests.create']);
    $department = $owner->position()->firstOrFail()->department()->firstOrFail();

    expect(fn () => PurchaseRequest::query()->create([
        'request_uuid' => (string) Str::uuid(),
        'requester_id' => $owner->id,
        'department_id' => $department->id,
        'requester_name_snapshot' => $owner->name,
        'department_name_snapshot' => $department->name,
        'department_code_snapshot' => $department->code,
        'description' => 'Metadata tidak lengkap',
        'status' => 'submitted',
        'total_estimated' => '0.00',
    ]))->toThrow(QueryException::class);
});

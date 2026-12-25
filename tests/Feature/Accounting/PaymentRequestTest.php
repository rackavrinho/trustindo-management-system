<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\PaymentRequest;
use App\Models\Permission;
use App\Models\PurchaseRequest;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorInvoice;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function paymentRequestActor(array $permissions, string $department = 'ACC'): User
{
    $dept = Department::query()->firstOrCreate(['code' => $department], ['name' => $department, 'is_active' => true]);
    $position = $dept->positions()->create(['name' => 'Payment requester', 'code' => 'PAY-'.Str::random(8), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'position_id' => $position->id]);
    $role = Role::query()->create(['name' => 'Payment test role '.Str::random(5), 'slug' => 'pay_'.Str::lower(Str::random(12))]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function unassignedPaymentRequestActor(array $permissions): User
{
    $user = User::factory()->create(['is_active' => true, 'position_id' => null]);
    $role = Role::query()->create(['name' => 'Unassigned payment '.Str::random(5), 'slug' => 'upay_'.Str::lower(Str::random(12))]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function paymentRequestPayload(array $overrides = []): array
{
    return array_replace([
        'payment_purpose' => 'Pembayaran servis peralatan',
        'recipient' => 'Vendor Contoh',
        'amount' => '123456789012345.67',
        'currency' => 'USD',
        'requested_at' => '2026-11-09',
        'notes' => 'Catatan internal',
    ], $overrides);
}

function paymentRequestVendorInvoice(string $vendor, string $amount, string $currency = 'IDR', ?int $supplierId = null): VendorInvoice
{
    $department = Department::query()->firstOrCreate(['code' => 'PURCHASING'], ['name' => 'Purchasing', 'is_active' => true]);
    $owner = User::factory()->create(['is_active' => true]);
    $invoiceNumber = 'INV-PAY-'.Str::upper(Str::random(10));
    $normalizedVendor = mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', $vendor)), 'UTF-8');

    return VendorInvoice::query()->create([
        'invoice_uuid' => (string) Str::uuid(),
        'vendor_name' => $vendor,
        'vendor_name_normalized' => $normalizedVendor,
        'vendor_invoice_number' => $invoiceNumber,
        'vendor_invoice_number_normalized' => $invoiceNumber,
        'duplicate_fingerprint' => hash('sha256', (string) Str::uuid()),
        'invoice_date' => '2026-11-24',
        'amount' => $amount,
        'supplier_id' => $supplierId,
        'currency' => $currency,
        'requester_id' => $owner->id,
        'department_id' => $department->id,
        'requester_name_snapshot' => $owner->name,
        'department_name_snapshot' => $department->name,
        'department_code_snapshot' => 'PURCHASING',
        'status' => 'draft',
    ]);
}

function paymentRequestPurchaseRequest(User $owner, string $amount = '75.00'): PurchaseRequest
{
    $department = $owner->position()->firstOrFail()->department()->firstOrFail();

    return PurchaseRequest::query()->create([
        'request_uuid' => (string) Str::uuid(),
        'requester_id' => $owner->id,
        'department_id' => $department->id,
        'requester_name_snapshot' => $owner->name,
        'department_name_snapshot' => $department->name,
        'department_code_snapshot' => $department->code,
        'description' => 'Administrative reference test',
        'status' => 'draft',
        'total_estimated' => $amount,
    ]);
}

it('creates a draft with explicit currency and audit payload that omits sensitive payment details', function () {
    $actor = paymentRequestActor(['payment_requests.view', 'payment_requests.create']);

    $this->actingAs($actor)->post(route('accounting.payment-requests.store'), paymentRequestPayload())
        ->assertRedirect();

    $paymentRequest = PaymentRequest::query()->firstOrFail();
    $audit = AuditLog::query()->where('action', 'payment_request.draft_created')->firstOrFail();
    expect($paymentRequest->status)->toBe('draft')
        ->and($paymentRequest->requester_id)->toBe($actor->id)
        ->and($paymentRequest->amount)->toBe('123456789012345.67')
        ->and($paymentRequest->currency)->toBe('USD')
        ->and($paymentRequest->payment_purpose)->toBe('Pembayaran servis peralatan')
        ->and($audit->new_values)->toHaveKeys(['request_uuid', 'department_id', 'status'])
        ->and($audit->new_values)->not->toHaveKey('amount')
        ->and($audit->new_values)->not->toHaveKey('recipient')
        ->and($audit->new_values)->not->toHaveKey('payment_purpose')
        ->and($audit->new_values)->not->toHaveKey('notes');
});

it('requires explicit Accounting department assignment without broadening Payment Request ownership', function () {
    $department = Department::query()->firstOrCreate(['code' => 'ACC'], ['name' => 'Accounting', 'is_active' => true]);
    $unassigned = unassignedPaymentRequestActor(['payment_requests.view', 'payment_requests.create', 'payment_requests.assign_department']);
    $this->actingAs($unassigned)->get(route('accounting.payment-requests.create'))
        ->assertOk()->assertInertia(fn ($page) => $page
        ->where('departmentAssignmentRequired', true)
        ->has('departments', 1)
        ->where('departments.0.id', $department->id));
    $this->actingAs($unassigned)->post(route('accounting.payment-requests.store'), paymentRequestPayload(['department_id' => $department->id]))
        ->assertRedirect();
    $created = PaymentRequest::query()->firstOrFail();
    expect($created->department_id)->toBe($department->id)
        ->and($created->department_code_snapshot)->toBe('ACC')
        ->and($created->requester_id)->toBe($unassigned->id);

    $other = unassignedPaymentRequestActor(['payment_requests.view', 'payment_requests.create', 'payment_requests.assign_department']);
    $this->actingAs($other)->get(route('accounting.payment-requests.index'))
        ->assertOk()->assertInertia(fn ($page) => $page->where('paymentRequests.total', 0));
    $this->actingAs($other)->get(route('accounting.payment-requests.show', $created))->assertForbidden();

    $withoutAssignment = unassignedPaymentRequestActor(['payment_requests.view', 'payment_requests.create']);
    $this->actingAs($withoutAssignment)->get(route('accounting.payment-requests.create'))->assertForbidden();
    $this->actingAs($withoutAssignment)->post(route('accounting.payment-requests.store'), paymentRequestPayload())->assertForbidden();
    $wrongDepartment = Department::query()->firstOrCreate(['code' => 'OPS'], ['name' => 'Operations', 'is_active' => true]);
    $this->actingAs($other)->post(route('accounting.payment-requests.store'), paymentRequestPayload(['department_id' => $wrongDepartment->id]))
        ->assertSessionHasErrors('department_id');
    $wrongScopeActor = paymentRequestActor(['payment_requests.view', 'payment_requests.create', 'payment_requests.assign_department'], 'OPS');
    $this->actingAs($wrongScopeActor)->get(route('accounting.payment-requests.create'))
        ->assertForbidden();
    $this->post(route('accounting.payment-requests.store'), paymentRequestPayload())->assertForbidden();
});

it('does not let Super Admin create a Payment Request in a non-Accounting Position department', function (): void {
    $sales = Department::query()->firstOrCreate(['code' => 'SALES'], ['name' => 'Sales & Marketing', 'is_active' => true]);
    $position = $sales->positions()->create(['name' => 'Sales Position', 'code' => 'PAY-SA-'.Str::random(8), 'is_active' => true]);
    $superAdmin = User::factory()->create(['is_active' => true, 'position_id' => $position->id]);
    $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $superAdmin->roles()->attach($role);

    expect($superAdmin->hasPermission('payment_requests.create'))->toBeTrue()
        ->and($superAdmin->hasPermission('payment_requests.assign_department'))->toBeFalse();
    $this->actingAs($superAdmin)->get(route('accounting.payment-requests.create'))->assertForbidden();
    $this->post(route('accounting.payment-requests.store'), paymentRequestPayload())->assertForbidden();
    expect(PaymentRequest::query()->count())->toBe(0);
});

it('keeps Payment Request department assignment out of default grants', function () {
    $superAdmin = Role::query()->where('slug', 'super_admin')->firstOrFail();
    expect($superAdmin->permissions()->where('slug', 'payment_requests.assign_department')->exists())->toBeFalse()
        ->and(config('module_access.permission_modules')['payment_requests.assign_department'])->toBe('accounting');
});

it('accepts a full Payment Request for an authorized Purchasing invoice without changing either document', function () {
    $actor = paymentRequestActor(['payment_requests.view', 'payment_requests.create', 'vendor_invoices.payment_request_reference', 'purchase_requests.view']);
    $purchaseRequest = paymentRequestPurchaseRequest($actor, '400.00');
    $purchasing = Department::query()->firstOrCreate(['code' => 'PURCHASING'], ['name' => 'Purchasing', 'is_active' => true]);
    $owner = User::factory()->create(['is_active' => true]);
    $invoice = VendorInvoice::query()->create([
        'invoice_uuid' => (string) Str::uuid(), 'vendor_name' => 'Vendor Link', 'vendor_name_normalized' => 'VENDOR LINK',
        'vendor_invoice_number' => 'INV-LINK-1', 'vendor_invoice_number_normalized' => 'INV-LINK-1',
        'duplicate_fingerprint' => hash('sha256', 'phase-2c-link'), 'invoice_date' => '2026-11-24', 'amount' => '80.00',
        'currency' => 'USD', 'requester_id' => $owner->id, 'department_id' => $purchasing->id,
        'requester_name_snapshot' => $owner->name, 'department_name_snapshot' => $purchasing->name,
        'department_code_snapshot' => 'PURCHASING', 'status' => 'draft',
    ]);
    $this->actingAs($actor)->post(route('accounting.payment-requests.store'), paymentRequestPayload([
        'recipient' => 'Vendor Link', 'amount' => '80.00', 'currency' => 'USD',
        'vendor_invoice_ids' => [$invoice->id], 'purchase_request_ids' => [$purchaseRequest->id],
    ]))->assertRedirect();
    $request = PaymentRequest::query()->firstOrFail();
    expect($request->status)->toBe('draft')
        ->and($request->vendorInvoices()->firstOrFail()->id)->toBe($invoice->id)
        ->and($request->purchaseRequests()->firstOrFail()->id)->toBe($purchaseRequest->id)
        ->and($invoice->fresh()->status)->toBe('draft')
        ->and($invoice->fresh()->amount)->toBe('80.00')
        ->and($request->fresh()->amount)->toBe('80.00')
        ->and(AuditLog::query()->where('action', 'payment_request.vendor_invoices_referenced')->firstOrFail()->new_values)->toBe(['vendor_invoice_ids' => [$invoice->id]]);
});

it('rejects Payment Request amounts above or below the selected invoice total', function () {
    $actor = paymentRequestActor(['payment_requests.view', 'payment_requests.create', 'vendor_invoices.payment_request_reference']);
    $invoice = paymentRequestVendorInvoice('Full Payment Vendor', '500.99');

    foreach (['500.98', '501.00'] as $amount) {
        $this->actingAs($actor)->post(route('accounting.payment-requests.store'), paymentRequestPayload([
            'recipient' => 'Full Payment Vendor', 'amount' => $amount, 'currency' => 'IDR',
            'vendor_invoice_ids' => [$invoice->id],
        ]))->assertSessionHasErrors('amount');
    }

    expect(PaymentRequest::query()->count())->toBe(0);
});

it('accepts exact multi-invoice totals using decimal precision without float arithmetic', function () {
    $actor = paymentRequestActor(['payment_requests.view', 'payment_requests.create', 'vendor_invoices.payment_request_reference']);
    $first = paymentRequestVendorInvoice('Precision Vendor', '90071992547409.99');
    $second = paymentRequestVendorInvoice('Precision Vendor', '0.01');

    $this->actingAs($actor)->post(route('accounting.payment-requests.store'), paymentRequestPayload([
        'recipient' => 'precision   vendor', 'amount' => '90071992547410.00', 'currency' => 'IDR',
        'vendor_invoice_ids' => [$second->id, $first->id],
    ]))->assertRedirect();

    $paymentRequest = PaymentRequest::query()->firstOrFail();
    expect($paymentRequest->amount)->toBe('90071992547410.00')
        ->and($paymentRequest->vendorInvoices()->orderBy('vendor_invoices.id')->pluck('vendor_invoices.id')->all())->toBe([$first->id, $second->id]);
});

it('rejects invoices from different vendors or currencies', function () {
    $actor = paymentRequestActor(['payment_requests.view', 'payment_requests.create', 'vendor_invoices.payment_request_reference']);
    $vendorOne = paymentRequestVendorInvoice('Vendor One', '10.00', 'IDR');
    $vendorTwo = paymentRequestVendorInvoice('Vendor Two', '20.00', 'IDR');
    $otherCurrency = paymentRequestVendorInvoice('Vendor One', '20.00', 'USD');

    $this->actingAs($actor)->post(route('accounting.payment-requests.store'), paymentRequestPayload([
        'recipient' => 'Vendor One', 'amount' => '30.00', 'currency' => 'IDR',
        'vendor_invoice_ids' => [$vendorOne->id, $vendorTwo->id],
    ]))->assertSessionHasErrors('vendor_invoice_ids');
    $this->actingAs($actor)->post(route('accounting.payment-requests.store'), paymentRequestPayload([
        'recipient' => 'Vendor One', 'amount' => '30.00', 'currency' => 'IDR',
        'vendor_invoice_ids' => [$vendorOne->id, $otherCurrency->id],
    ]))->assertSessionHasErrors('currency');

    expect(PaymentRequest::query()->count())->toBe(0);
});

it('rejects invoices linked to different Supplier records even when their names match', function () {
    $actor = paymentRequestActor(['payment_requests.view', 'payment_requests.create', 'vendor_invoices.payment_request_reference']);
    $firstSupplier = Supplier::query()->create(['name' => 'Same Display Name', 'created_by' => $actor->id]);
    $secondSupplier = Supplier::query()->create(['name' => 'Same Display Name', 'created_by' => $actor->id]);
    $first = paymentRequestVendorInvoice('Same Display Name', '10.00', 'IDR', $firstSupplier->id);
    $second = paymentRequestVendorInvoice('Same Display Name', '20.00', 'IDR', $secondSupplier->id);

    $this->actingAs($actor)->post(route('accounting.payment-requests.store'), paymentRequestPayload([
        'recipient' => 'Same Display Name', 'amount' => '30.00', 'currency' => 'IDR',
        'vendor_invoice_ids' => [$first->id, $second->id],
    ]))->assertSessionHasErrors('vendor_invoice_ids');
    expect(PaymentRequest::query()->count())->toBe(0);
});

it('rejects a recipient that does not match the invoice vendor', function () {
    $actor = paymentRequestActor(['payment_requests.view', 'payment_requests.create', 'vendor_invoices.payment_request_reference']);
    $invoice = paymentRequestVendorInvoice('Invoice Vendor', '25.00');

    $this->actingAs($actor)->post(route('accounting.payment-requests.store'), paymentRequestPayload([
        'recipient' => 'Different Recipient', 'amount' => '25.00', 'currency' => 'IDR',
        'vendor_invoice_ids' => [$invoice->id],
    ]))->assertSessionHasErrors('recipient');
    expect(PaymentRequest::query()->count())->toBe(0);
});

it('does not allow a Vendor Invoice already used by a historical or current Payment Request to be reused', function () {
    $actor = paymentRequestActor(['payment_requests.view', 'payment_requests.create', 'vendor_invoices.payment_request_reference']);
    $invoice = paymentRequestVendorInvoice('Single Use Vendor', '70.00');
    $payload = paymentRequestPayload([
        'recipient' => 'Single Use Vendor', 'amount' => '70.00', 'currency' => 'IDR',
        'vendor_invoice_ids' => [$invoice->id],
    ]);

    $this->actingAs($actor)->post(route('accounting.payment-requests.store'), $payload)->assertRedirect();
    $this->actingAs($actor)->post(route('accounting.payment-requests.store'), $payload)->assertSessionHasErrors('vendor_invoice_ids');

    expect(PaymentRequest::query()->count())->toBe(1)
        ->and($invoice->fresh()->paymentRequests()->count())->toBe(1);
});

it('omits invoices already referenced by any Payment Request from the create form', function () {
    $actor = paymentRequestActor(['payment_requests.view', 'payment_requests.create', 'vendor_invoices.payment_request_reference']);
    $available = paymentRequestVendorInvoice('Available Vendor', '18.25');
    $used = paymentRequestVendorInvoice('Used Vendor', '90.00');
    $this->actingAs($actor)->post(route('accounting.payment-requests.store'), paymentRequestPayload([
        'recipient' => 'Used Vendor', 'amount' => '90.00', 'currency' => 'IDR',
        'vendor_invoice_ids' => [$used->id],
    ]))->assertRedirect();

    $this->actingAs($actor)->get(route('accounting.payment-requests.create'))
        ->assertOk()->assertInertia(fn ($page) => $page
        ->where('vendorInvoices.0.id', $available->id)
        ->where('vendorInvoices.0.amount', '18.25')
        ->missing('vendorInvoices.1.id'));
});

it('locks selected invoices in ascending ID order before creating a Payment Request', function () {
    $actor = paymentRequestActor(['payment_requests.view', 'payment_requests.create', 'vendor_invoices.payment_request_reference']);
    $first = paymentRequestVendorInvoice('Lock Vendor', '10.00');
    $second = paymentRequestVendorInvoice('Lock Vendor', '20.00');
    $connection = DB::connection();
    $connection->flushQueryLog();
    $connection->enableQueryLog();

    $this->actingAs($actor)->post(route('accounting.payment-requests.store'), paymentRequestPayload([
        'recipient' => 'Lock Vendor', 'amount' => '30.00', 'currency' => 'IDR',
        'vendor_invoice_ids' => [$second->id, $first->id],
    ]))->assertRedirect();

    $lockQueries = collect($connection->getQueryLog())
        ->pluck('query')
        ->map(fn (string $query): string => strtolower($query))
        ->filter(fn (string $query): bool => str_contains($query, 'from "vendor_invoices"') && str_contains($query, 'for update'))
        ->values();
    $connection->disableQueryLog();

    expect($lockQueries)->toHaveCount(1)
        ->and($lockQueries[0])->toContain('order by "id" asc for update');
});

it('lets an Accounting Admin select eligible Purchasing invoices through the seeded reference grant', function (): void {
    $accounting = Department::query()->firstOrCreate(['code' => 'ACC'], ['name' => 'Accounting', 'is_active' => true]);
    $purchasing = Department::query()->firstOrCreate(['code' => 'PURCHASING'], ['name' => 'Purchasing', 'is_active' => true]);
    $position = $accounting->positions()->create(['name' => 'Accounting Admin', 'code' => 'PAY-ADMIN-'.Str::random(8), 'is_active' => true]);
    $admin = User::factory()->create(['is_active' => true, 'position_id' => $position->id, 'module_access_configured' => true]);
    $admin->roles()->attach(Role::query()->where('slug', 'admin')->firstOrFail());
    $admin->configureModuleAccess(['accounting']);
    $admin->departmentAccessScopes()->attach($accounting->id);
    $invoiceOwner = User::factory()->create(['is_active' => true]);
    $invoice = VendorInvoice::query()->create([
        'invoice_uuid' => (string) Str::uuid(), 'vendor_name' => 'Admin Reference Vendor', 'vendor_name_normalized' => 'ADMIN REFERENCE VENDOR',
        'vendor_invoice_number' => 'INV-ADMIN-REF', 'vendor_invoice_number_normalized' => 'INV-ADMIN-REF',
        'duplicate_fingerprint' => hash('sha256', 'admin-invoice-reference'), 'invoice_date' => '2026-11-24', 'amount' => '80.00',
        'currency' => 'IDR', 'requester_id' => $invoiceOwner->id, 'department_id' => $purchasing->id,
        'requester_name_snapshot' => $invoiceOwner->name, 'department_name_snapshot' => $purchasing->name,
        'department_code_snapshot' => 'PURCHASING', 'status' => 'draft',
    ]);

    expect($admin->hasPermission('payment_requests.create'))->toBeTrue()
        ->and($admin->hasPermission('vendor_invoices.payment_request_reference'))->toBeTrue();
    $this->actingAs($admin)->get(route('accounting.payment-requests.create'))
        ->assertOk()->assertInertia(fn ($page) => $page
        ->where('vendorInvoices.0.id', $invoice->id)
        ->where('departmentAssignmentRequired', false));
});

it('optionally references one or multiple owned draft Purchase Requests and records actor audit', function () {
    $actor = paymentRequestActor(['payment_requests.view', 'payment_requests.create', 'purchase_requests.view']);
    $first = paymentRequestPurchaseRequest($actor, '75.00');
    $second = paymentRequestPurchaseRequest($actor, '125.00');

    $this->actingAs($actor)->post(route('accounting.payment-requests.store'), paymentRequestPayload([
        'purchase_request_ids' => [$first->id, $second->id],
    ]))->assertRedirect();

    $paymentRequest = PaymentRequest::query()->firstOrFail();
    $audit = AuditLog::query()->where('action', 'payment_request.purchase_requests_referenced')->firstOrFail();
    expect($paymentRequest->status)->toBe('draft')
        ->and($paymentRequest->purchaseRequests()->orderBy('purchase_requests.id')->pluck('purchase_requests.id')->all())->toBe([$first->id, $second->id])
        ->and($first->fresh()->status)->toBe('draft')
        ->and($first->fresh()->total_estimated)->toBe('75.00')
        ->and($paymentRequest->amount)->toBe('123456789012345.67')
        ->and($audit->actor_id)->toBe($actor->id)
        ->and($audit->subject_id)->toBe($paymentRequest->id)
        ->and($audit->new_values)->toBe(['purchase_request_ids' => [$first->id, $second->id]]);
});

it('allows a Purchase Request to be referenced by more than one Payment Request without allocating amounts', function () {
    $actor = paymentRequestActor(['payment_requests.view', 'payment_requests.create', 'purchase_requests.view']);
    $purchaseRequest = paymentRequestPurchaseRequest($actor, '900.00');

    foreach (['100.00', '200.00'] as $amount) {
        $this->actingAs($actor)->post(route('accounting.payment-requests.store'), paymentRequestPayload([
            'amount' => $amount,
            'purchase_request_ids' => [$purchaseRequest->id],
        ]))->assertRedirect();
    }

    expect($purchaseRequest->paymentRequests()->count())->toBe(2)
        ->and($purchaseRequest->fresh()->status)->toBe('draft')
        ->and($purchaseRequest->fresh()->total_estimated)->toBe('900.00')
        ->and(PaymentRequest::query()->pluck('amount')->all())->toBe(['100.00', '200.00']);
});

it('rejects duplicate, missing, inaccessible, and unpermitted Purchase Request references atomically', function () {
    $actor = paymentRequestActor(['payment_requests.view', 'payment_requests.create', 'purchase_requests.view']);
    $other = paymentRequestActor(['payment_requests.view', 'payment_requests.create', 'purchase_requests.view']);
    $owned = paymentRequestPurchaseRequest($actor);
    $foreign = paymentRequestPurchaseRequest($other);

    $this->actingAs($actor)->post(route('accounting.payment-requests.store'), paymentRequestPayload(['purchase_request_ids' => [$owned->id, $owned->id]]))
        ->assertSessionHasErrors('purchase_request_ids.1');
    $this->actingAs($actor)->post(route('accounting.payment-requests.store'), paymentRequestPayload(['purchase_request_ids' => [99999999]]))
        ->assertSessionHasErrors('purchase_request_ids');
    $this->actingAs($actor)->post(route('accounting.payment-requests.store'), paymentRequestPayload(['purchase_request_ids' => [$foreign->id]]))
        ->assertSessionHasErrors('purchase_request_ids');

    $withoutPurchaseRequestView = paymentRequestActor(['payment_requests.view', 'payment_requests.create']);
    $unavailable = paymentRequestPurchaseRequest($withoutPurchaseRequestView);
    $this->actingAs($withoutPurchaseRequestView)->post(route('accounting.payment-requests.store'), paymentRequestPayload(['purchase_request_ids' => [$unavailable->id]]))
        ->assertSessionHasErrors('purchase_request_ids');

    expect(PaymentRequest::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'payment_request.draft_created')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'payment_request.purchase_requests_referenced')->count())->toBe(0);
});

it('shows only authorized references on create and detail pages and hides reverse links without permissions', function () {
    $actor = paymentRequestActor(['payment_requests.view', 'payment_requests.create', 'purchase_requests.view']);
    $other = paymentRequestActor(['payment_requests.view', 'payment_requests.create', 'purchase_requests.view']);
    $owned = paymentRequestPurchaseRequest($actor);
    $foreign = paymentRequestPurchaseRequest($other);

    $this->actingAs($actor)->get(route('accounting.payment-requests.create'))
        ->assertOk()->assertInertia(fn ($page) => $page->component('accounting/payment-requests/create')
        ->has('purchaseRequests', 1)->where('purchaseRequests.0.id', $owned->id));
    $this->actingAs($actor)->post(route('accounting.payment-requests.store'), paymentRequestPayload(['purchase_request_ids' => [$owned->id]]))->assertRedirect();
    $paymentRequest = PaymentRequest::query()->firstOrFail();
    $this->actingAs($actor)->get(route('accounting.payment-requests.show', $paymentRequest))
        ->assertOk()->assertInertia(fn ($page) => $page->component('accounting/payment-requests/show')
        ->has('paymentRequest.purchase_requests', 1)->where('paymentRequest.purchase_requests.0.id', $owned->id));
    $this->actingAs($actor)->get(route('accounting.purchase-requests.show', $owned))
        ->assertOk()->assertInertia(fn ($page) => $page->component('accounting/purchase-requests/show')
        ->has('purchaseRequest.payment_requests', 1)->where('purchaseRequest.payment_requests.0.id', $paymentRequest->id));
    $this->actingAs($actor)->get(route('accounting.purchase-requests.show', $foreign))->assertForbidden();

    $withoutPurchaseRequestView = paymentRequestActor(['payment_requests.view', 'payment_requests.create']);
    $unviewableRequest = paymentRequestPurchaseRequest($withoutPurchaseRequestView);
    $this->actingAs($withoutPurchaseRequestView)->get(route('accounting.payment-requests.create'))
        ->assertOk()->assertInertia(fn ($page) => $page->where('purchaseRequests', []));
    $this->actingAs($withoutPurchaseRequestView)->post(route('accounting.payment-requests.store'), paymentRequestPayload())->assertRedirect();
    $unlinkedByAuthorization = PaymentRequest::query()->where('requester_id', $withoutPurchaseRequestView->id)->firstOrFail();
    $unlinkedByAuthorization->purchaseRequests()->attach($unviewableRequest->id);
    $this->actingAs($withoutPurchaseRequestView)->get(route('accounting.payment-requests.show', $unlinkedByAuthorization))
        ->assertOk()->assertInertia(fn ($page) => $page->where('paymentRequest.purchase_requests', []));
    $withoutPaymentView = paymentRequestActor(['purchase_requests.view']);
    $ownRequest = paymentRequestPurchaseRequest($withoutPaymentView);
    $this->actingAs($withoutPaymentView)->get(route('accounting.purchase-requests.show', $ownRequest))
        ->assertOk()->assertInertia(fn ($page) => $page->where('purchaseRequest.payment_requests', []));
});

it('enforces pivot uniqueness and restrictive foreign keys', function () {
    $actor = paymentRequestActor(['payment_requests.view', 'payment_requests.create', 'purchase_requests.view']);
    $purchaseRequest = paymentRequestPurchaseRequest($actor);
    $this->actingAs($actor)->post(route('accounting.payment-requests.store'), paymentRequestPayload(['purchase_request_ids' => [$purchaseRequest->id]]))->assertRedirect();
    $paymentRequest = PaymentRequest::query()->firstOrFail();

    expect(fn () => DB::transaction(fn () => DB::table('payment_request_purchase_request')->insert([
        'payment_request_id' => $paymentRequest->id,
        'purchase_request_id' => $purchaseRequest->id,
        'created_at' => now(), 'updated_at' => now(),
    ])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('purchase_requests')->where('id', $purchaseRequest->id)->delete()))
        ->toThrow(QueryException::class);

    $migration = require dirname(__DIR__, 3).'/database/migrations/2026_12_05_130000_create_payment_request_purchase_request_pivot.php';
    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'Cannot roll back')
        ->and(DB::getSchemaBuilder()->hasTable('payment_request_purchase_request'))->toBeTrue();
});

it('rejects unauthorized invoice references in a Payment Request', function () {
    $actor = paymentRequestActor(['payment_requests.view', 'payment_requests.create']);
    $this->actingAs($actor)->post(route('accounting.payment-requests.store'), paymentRequestPayload(['vendor_invoice_ids' => [999999]]))->assertSessionHasErrors('vendor_invoice_ids');
    expect(PaymentRequest::query()->count())->toBe(0);
});

it('validates positive decimal amount precision and explicit currency server-side', function () {
    $actor = paymentRequestActor(['payment_requests.view', 'payment_requests.create']);
    foreach ([
        ['amount' => '0.00'],
        ['amount' => '10.001'],
        ['amount' => '-10.00'],
        ['currency' => 'idr'],
        ['currency' => 'US'],
    ] as $invalid) {
        $this->actingAs($actor)->post(route('accounting.payment-requests.store'), paymentRequestPayload($invalid))->assertSessionHasErrors(array_key_first($invalid));
    }

    expect(PaymentRequest::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'payment_request.draft_created')->count())->toBe(0);
});

it('requires explicit permissions, does not auto-grant Super Admin, and scopes records to their requester', function () {
    $owner = paymentRequestActor(['payment_requests.view', 'payment_requests.create']);
    $other = paymentRequestActor(['payment_requests.view', 'payment_requests.create']);
    $this->actingAs($owner)->post(route('accounting.payment-requests.store'), paymentRequestPayload())->assertRedirect();
    $owned = PaymentRequest::query()->where('requester_id', $owner->id)->firstOrFail();
    $this->actingAs($other)->get(route('accounting.payment-requests.show', $owned))->assertForbidden();

    $unpermissioned = paymentRequestActor([]);
    $this->actingAs($unpermissioned)->get(route('accounting.payment-requests.index'))->assertForbidden();
    $this->actingAs($unpermissioned)->post(route('accounting.payment-requests.store'), paymentRequestPayload())->assertForbidden();

    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    expect($adminRole->permissions()->whereIn('slug', ['payment_requests.view', 'payment_requests.create'])->count())->toBe(2);
});

it('supports search and paginates only the current requesters records', function () {
    $actor = paymentRequestActor(['payment_requests.view', 'payment_requests.create']);
    $department = $actor->position()->firstOrFail()->department()->firstOrFail();
    for ($index = 0; $index < 16; $index++) {
        PaymentRequest::query()->create([
            'request_uuid' => (string) Str::uuid(),
            'requester_id' => $actor->id,
            'department_id' => $department->id,
            'requester_name_snapshot' => $actor->name,
            'department_name_snapshot' => $department->name,
            'department_code_snapshot' => $department->code,
            'payment_purpose' => $index === 0 ? 'Search target' : 'Other purpose',
            'recipient' => 'Vendor '.($index + 1),
            'amount' => '1.00',
            'currency' => 'IDR',
            'requested_at' => '2026-11-09',
            'status' => 'draft',
        ]);
    }

    $this->actingAs($actor)->get(route('accounting.payment-requests.index', ['search' => 'Search target']))
        ->assertOk()->assertInertia(fn ($page) => $page->component('accounting/payment-requests/index')->has('paymentRequests.data', 1));
    $this->actingAs($actor)->get(route('accounting.payment-requests.index', ['page' => 1]))
        ->assertOk()->assertInertia(fn ($page) => $page->where('paymentRequests.current_page', 1)->where('paymentRequests.last_page', 2)->has('paymentRequests.data', 15));
    $this->actingAs($actor)->get(route('accounting.payment-requests.index', ['page' => 2]))
        ->assertOk()->assertInertia(fn ($page) => $page->where('paymentRequests.current_page', 2)->where('paymentRequests.last_page', 2)->has('paymentRequests.data', 1));
});

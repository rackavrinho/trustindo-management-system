<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\PaymentRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\VendorInvoice;
use Database\Seeders\RbacSeeder;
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

it('references an authorized Purchasing invoice without changing either document status or amount', function () {
    $actor = paymentRequestActor(['payment_requests.view', 'payment_requests.create', 'vendor_invoices.payment_request_reference']);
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
    $this->actingAs($actor)->post(route('accounting.payment-requests.store'), paymentRequestPayload(['vendor_invoice_ids' => [$invoice->id]]))->assertRedirect();
    $request = PaymentRequest::query()->firstOrFail();
    expect($request->status)->toBe('draft')
        ->and($request->vendorInvoices()->firstOrFail()->id)->toBe($invoice->id)
        ->and($invoice->fresh()->status)->toBe('draft')
        ->and($invoice->fresh()->amount)->toBe('80.00')
        ->and($request->fresh()->amount)->toBe('123456789012345.67')
        ->and(AuditLog::query()->where('action', 'payment_request.vendor_invoices_referenced')->firstOrFail()->new_values)->toBe(['vendor_invoice_ids' => [$invoice->id]]);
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

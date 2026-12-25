<?php

use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPurchaseOrder;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function accountingInvoiceActor(array $permissions, string $department = 'ACC'): User
{
    $dept = Department::query()->firstOrCreate(['code' => $department], ['name' => $department, 'is_active' => true]);
    $position = $dept->positions()->create(['name' => 'Accounting reader', 'code' => 'ACR-'.Str::random(8), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'position_id' => $position->id]);
    $role = Role::query()->create(['name' => 'Accounting reader '.Str::random(5), 'slug' => 'acr_'.Str::lower(Str::random(12))]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function accountingInvoiceFixture(User $creator, string $poNumber = 'ACC-PO-100'): CustomerInvoice
{
    $customer = Customer::query()->create(['name' => 'Accounting snapshot customer']);
    $po = CustomerPurchaseOrder::query()->create([
        'customer_id' => $customer->id,
        'external_po_number' => $poNumber,
        'po_date' => '2026-10-20',
        'received_at' => '2026-10-21 10:00:00+07:00',
        'currency' => 'IDR',
        'order_amount' => '5000.00',
        'status' => 'recorded',
        'received_by' => $creator->id,
        'customer_snapshot' => ['name' => $customer->name],
        'po_snapshot' => ['external_po_number' => $poNumber],
    ]);
    $invoice = CustomerInvoice::query()->create([
        'invoice_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'created_by' => $creator->id,
        'draft_date' => '2026-11-01',
        'currency' => 'IDR',
        'total_amount' => '5000.00',
        'status' => 'draft',
        'customer_snapshot' => ['name' => $customer->name],
        'billing_snapshot' => ['reference' => 'po'],
        'invoice_snapshot' => ['billability_assessment' => 'not_assessed'],
    ]);
    $invoice->purchaseOrders()->attach($po->id, ['purchase_order_snapshot' => [
        'customer_purchase_order_id' => $po->id,
        'external_po_number' => $poNumber,
        'po_date' => '2026-10-20',
        'status_at_draft' => 'recorded',
        'currency' => 'IDR',
        'order_amount_reference' => '5000.00',
    ]]);

    return $invoice;
}

it('requires explicit Accounting permission and restricts department access', function () {
    $creator = accountingInvoiceActor(['customer_invoices.view'], 'SALES');
    $invoice = accountingInvoiceFixture($creator);
    $unpermissioned = accountingInvoiceActor([]);
    $this->actingAs($unpermissioned)->get(route('accounting.customer-invoices.index'))->assertForbidden();
    $this->actingAs($unpermissioned)->get(route('accounting.customer-invoices.show', $invoice))
        ->assertForbidden()
        ->assertDontSee('ACC-PO-100');

    $salesWithPermission = accountingInvoiceActor(['customer_invoices.accounting_view'], 'SALES');
    $this->actingAs($salesWithPermission)->get(route('accounting.customer-invoices.index'))->assertForbidden();
});

it('allows explicitly permitted Accounting to read another creator draft with immutable snapshots', function () {
    $creator = accountingInvoiceActor(['customer_invoices.view'], 'SALES');
    $invoice = accountingInvoiceFixture($creator, 'SNAPSHOT-PO');
    $accounting = accountingInvoiceActor(['customer_invoices.accounting_view']);

    $this->actingAs($accounting)->get(route('accounting.customer-invoices.index', ['search' => 'SNAPSHOT-PO']))
        ->assertOk()->assertInertia(fn ($page) => $page->component('accounting/customer-invoices/index')->has('invoices.data', 1));
    $this->actingAs($accounting)->get(route('accounting.customer-invoices.show', $invoice))
        ->assertOk()->assertInertia(fn ($page) => $page->component('accounting/customer-invoices/show')
        ->where('invoice.status', 'draft')
        ->where('invoice.total_amount', '5000.00')
        ->where('invoice.currency', 'IDR')
        ->where('invoice.customer_id', $invoice->customer_id)
        ->has('invoice.purchase_orders', 1)
        ->where('invoice.purchase_orders.0.id', $invoice->purchaseOrders->first()->id)
        ->where('invoice.purchase_orders.0.external_po_number', 'SNAPSHOT-PO')
        ->where('invoice.purchase_orders.0.snapshot.external_po_number', 'SNAPSHOT-PO')
        ->where('invoice.purchase_orders.0.snapshot.currency', 'IDR')
        ->where('invoice.purchase_orders.0.snapshot.order_amount_reference', '5000.00'));

    expect($invoice->fresh()->invoice_snapshot['billability_assessment'])->toBe('not_assessed')
        ->and($invoice->fresh()->purchaseOrders()->first()->pivot->purchase_order_snapshot['external_po_number'])->toBe('SNAPSHOT-PO');
});

it('returns the source PO snapshot to authorized Accounting without mutating invoice data', function () {
    $creator = accountingInvoiceActor(['customer_invoices.view'], 'SALES');
    $invoice = accountingInvoiceFixture($creator, 'READONLY-SNAPSHOT-PO');
    $accounting = accountingInvoiceActor(['customer_invoices.accounting_view']);
    $po = $invoice->purchaseOrders()->firstOrFail();
    $before = [
        'invoices' => CustomerInvoice::query()->count(),
        'invoice_po_links' => DB::table('customer_invoice_purchase_order')->count(),
        'audit_logs' => DB::table('audit_logs')->count(),
        'status' => $invoice->status,
        'amount' => $invoice->total_amount,
        'snapshot' => $invoice->purchaseOrders()->firstOrFail()->pivot->purchase_order_snapshot,
    ];

    $this->actingAs($accounting)->get(route('accounting.customer-invoices.show', $invoice))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('accounting/customer-invoices/show')
            ->where('invoice.status', 'draft')
            ->where('invoice.total_amount', '5000.00')
            ->where('invoice.currency', 'IDR')
            ->where('invoice.customer_id', $po->customer_id)
            ->has('invoice.purchase_orders', 1)
            ->where('invoice.purchase_orders.0.id', $po->id)
            ->where('invoice.purchase_orders.0.external_po_number', 'READONLY-SNAPSHOT-PO')
            ->where('invoice.purchase_orders.0.snapshot.customer_purchase_order_id', $po->id)
            ->where('invoice.purchase_orders.0.snapshot.external_po_number', 'READONLY-SNAPSHOT-PO')
            ->where('invoice.purchase_orders.0.snapshot.po_date', '2026-10-20')
            ->where('invoice.purchase_orders.0.snapshot.status_at_draft', 'recorded')
            ->where('invoice.purchase_orders.0.snapshot.currency', 'IDR')
            ->where('invoice.purchase_orders.0.snapshot.order_amount_reference', '5000.00'));

    expect([
        'invoices' => CustomerInvoice::query()->count(),
        'invoice_po_links' => DB::table('customer_invoice_purchase_order')->count(),
        'audit_logs' => DB::table('audit_logs')->count(),
        'status' => $invoice->fresh()->status,
        'amount' => $invoice->fresh()->total_amount,
        'snapshot' => $invoice->fresh()->purchaseOrders()->firstOrFail()->pivot->purchase_order_snapshot,
    ])->toBe($before);
});

it('grants the explicit Accounting invoice read permission to Super Admin', function () {
    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    expect($adminRole->permissions()->where('slug', 'customer_invoices.accounting_view')->exists())->toBeTrue();

    $creator = accountingInvoiceActor(['customer_invoices.view'], 'SALES');
    $invoice = accountingInvoiceFixture($creator);
    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->attach($adminRole->id);
    $this->actingAs($admin)->get(route('accounting.customer-invoices.index'))->assertOk();
    $this->actingAs($admin)->get(route('accounting.customer-invoices.show', $invoice))->assertOk();
});

it('allows an Accounting scoped Admin to read eligible Customer Invoices', function (): void {
    $creator = accountingInvoiceActor(['customer_invoices.view'], 'SALES');
    $invoice = accountingInvoiceFixture($creator, 'ADMIN-ACCOUNTING-READ');
    $accounting = Department::query()->firstOrCreate(['code' => 'ACC'], ['name' => 'Accounting', 'is_active' => true]);
    $adminRole = Role::query()->where('slug', 'admin')->firstOrFail();
    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->attach($adminRole);
    $admin->configureModuleAccess(['accounting']);
    $admin->departmentAccessScopes()->sync([$accounting->id]);

    expect($admin->hasPermission('customer_invoices.accounting_view'))->toBeTrue();
    $this->actingAs($admin)->get(route('accounting.customer-invoices.index', ['search' => 'ADMIN-ACCOUNTING-READ']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('invoices.total', 1));
});

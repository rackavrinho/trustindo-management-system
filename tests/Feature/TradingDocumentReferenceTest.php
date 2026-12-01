<?php

use App\Models\Customer;
use App\Models\CustomerPurchaseOrder;
use App\Models\Department;
use App\Models\Permission;
use App\Models\PurchaseRequest;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\TradingCalculation;
use App\Models\TruckingCalculation;
use App\Models\User;
use App\Models\VendorPurchaseOrder;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function tradingDocumentReferenceActor(array $permissions, string $department): User
{
    $dept = Department::query()->firstOrCreate(['code' => $department], ['name' => $department, 'is_active' => true]);
    $position = $dept->positions()->create(['name' => 'Trading reference user', 'code' => 'TR-'.Str::random(10), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => $position->id]);
    $role = Role::query()->create(['name' => 'Trading reference '.Str::random(6), 'slug' => 'tr_'.Str::lower(Str::random(12))]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function tradingDocumentReferenceCustomerPo(User $creator, string $source = 'trading'): CustomerPurchaseOrder
{
    $customer = Customer::query()->create(['name' => 'Trading Buyer '.Str::random(5)]);
    $quotationData = [
        'quotation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'created_by' => $creator->id,
        'status' => 'draft',
        'currency' => 'IDR',
        'title' => 'Reference test quotation',
        'customer_snapshot' => ['customer_id' => $customer->id, 'name' => $customer->name],
        'source_snapshot' => ['type' => $source],
        'price_snapshot' => ['total_amount' => '120.00'],
        'total_amount' => '120.00',
    ];
    if ($source === 'trading') {
        $calculation = TradingCalculation::query()->create([
            'calculation_uuid' => (string) Str::uuid(), 'customer_id' => $customer->id, 'created_by' => $creator->id,
            'transaction_name' => 'Goods', 'status' => 'draft', 'currency' => 'IDR', 'input_snapshot' => [],
            'items_snapshot' => [], 'costs_snapshot' => [], 'result_snapshot' => [], 'total_capital' => '100.00',
            'markup_percent' => '20.0000', 'markup_amount' => '20.00', 'selling_price' => '120.00',
        ]);
        $quotationData['trading_calculation_id'] = $calculation->id;
    } else {
        $calculation = TruckingCalculation::query()->create([
            'calculation_uuid' => (string) Str::uuid(), 'customer_id' => $customer->id, 'created_by' => $creator->id,
            'status' => 'calculated', 'currency' => 'IDR', 'vehicle_unit' => 'CDD', 'input_snapshot' => [],
            'cost_breakdown_snapshot' => [], 'result_snapshot' => [], 'total_capital' => '100.00',
            'markup_percent' => '20.0000', 'markup_amount' => '20.00', 'selling_price' => '120.00',
        ]);
        $quotationData['trucking_calculation_id'] = $calculation->id;
    }
    $quotation = Quotation::query()->create($quotationData);

    $customerPo = CustomerPurchaseOrder::query()->create([
        'customer_id' => $customer->id,
        'external_po_number' => 'CLIENT-'.Str::upper(Str::random(6)),
        'po_date' => '2026-11-10',
        'received_at' => now(),
        'currency' => 'IDR',
        'order_amount' => '150.00',
        'status' => 'recorded',
        'received_by' => $creator->id,
        'customer_snapshot' => ['customer_id' => $customer->id, 'name' => $customer->name],
        'po_snapshot' => ['order_amount' => '150.00'],
    ]);
    $customerPo->quotations()->attach($quotation->id, [
        'quotation_snapshot' => ['quotation_id' => $quotation->id, 'total_amount' => '120.00'],
        'amount_difference' => '30.00',
    ]);

    return $customerPo;
}

function tradingDocumentReferencePurchaseRequestPayload(array $customerPoIds): array
{
    return [
        'description' => 'Trading requisition',
        'customer_purchase_order_ids' => $customerPoIds,
        'items' => [['description' => 'Goods', 'quantity' => '1', 'unit' => 'unit', 'estimated_unit_price' => '100.00']],
    ];
}

function tradingDocumentReferenceVendorPurchaseOrderPayload(Supplier $supplier, array $customerPoIds): array
{
    return [
        'supplier_id' => $supplier->id, 'draft_date' => '2026-11-10', 'currency' => 'IDR',
        'customer_purchase_order_ids' => $customerPoIds,
        'items' => [['description' => 'Goods', 'quantity' => '1', 'unit' => 'unit', 'unit_price' => '100.00']],
    ];
}

it('links many Trading Customer POs to a Purchase Request without changing either source record', function () {
    $salesUser = tradingDocumentReferenceActor(['customer_pos.view', 'customer_pos.create'], 'SALES');
    $firstPo = tradingDocumentReferenceCustomerPo($salesUser);
    $secondPo = tradingDocumentReferenceCustomerPo($salesUser);
    $accounting = tradingDocumentReferenceActor([
        'purchase_requests.view', 'purchase_requests.create', 'purchase_requests.customer_po_reference',
    ], 'ACC');

    $this->actingAs($accounting)->get(route('accounting.purchase-requests.create'))
        ->assertOk()->assertInertia(fn ($page) => $page->has('customerPurchaseOrders', 2));
    $this->actingAs($accounting)->post(route('accounting.purchase-requests.store'), tradingDocumentReferencePurchaseRequestPayload([$firstPo->id, $secondPo->id]))
        ->assertRedirect();

    $request = PurchaseRequest::query()->firstOrFail()->load('customerPurchaseOrders');
    expect($request->status)->toBe('draft')
        ->and($request->customerPurchaseOrders)->toHaveCount(2)
        ->and($firstPo->fresh()->order_amount)->toBe('150.00')
        ->and($firstPo->fresh()->status)->toBe('recorded')
        ->and($request->items)->toHaveCount(1);
    $this->actingAs($accounting)->get(route('accounting.purchase-requests.show', $request))
        ->assertOk()->assertInertia(fn ($page) => $page->has('purchaseRequest.customer_purchase_orders', 2));
});

it('allows many Purchase Requests and Vendor Purchase Orders to reference the same Customer PO', function () {
    $salesUser = tradingDocumentReferenceActor(['customer_pos.view', 'customer_pos.create'], 'SALES');
    $customerPo = tradingDocumentReferenceCustomerPo($salesUser);
    expect(PurchaseRequest::query()->count())->toBe(0)
        ->and(VendorPurchaseOrder::query()->count())->toBe(0);
    $accounting = tradingDocumentReferenceActor([
        'purchase_requests.view', 'purchase_requests.create', 'purchase_requests.customer_po_reference',
    ], 'ACC');
    foreach ([1, 2] as $_) {
        $this->actingAs($accounting)->post(route('accounting.purchase-requests.store'), tradingDocumentReferencePurchaseRequestPayload([$customerPo->id]))->assertRedirect();
    }

    $purchasing = tradingDocumentReferenceActor([
        'suppliers.view', 'vendor_purchase_orders.view', 'vendor_purchase_orders.create', 'vendor_purchase_orders.customer_po_reference',
    ], 'PURCHASING');
    $this->actingAs($purchasing)->get(route('purchasing.vendor-purchase-orders.create'))
        ->assertOk()->assertInertia(fn ($page) => $page->has('customerPurchaseOrders', 1));
    $supplier = Supplier::query()->create(['name' => 'Reference Supplier', 'created_by' => $purchasing->id]);
    $secondCustomerPo = tradingDocumentReferenceCustomerPo($salesUser);
    foreach ([1, 2] as $_) {
        $this->actingAs($purchasing)->post(route('purchasing.vendor-purchase-orders.store'), tradingDocumentReferenceVendorPurchaseOrderPayload($supplier, [$customerPo->id, $secondCustomerPo->id]))->assertRedirect();
    }

    expect($customerPo->fresh()->purchaseRequests()->count())->toBe(2)
        ->and($customerPo->fresh()->vendorPurchaseOrders()->count())->toBe(2)
        ->and($secondCustomerPo->fresh()->vendorPurchaseOrders()->count())->toBe(2)
        ->and(VendorPurchaseOrder::query()->where('status', 'draft')->count())->toBe(2);
    $purchaseOrder = VendorPurchaseOrder::query()->firstOrFail();
    $this->actingAs($purchasing)->get(route('purchasing.vendor-purchase-orders.show', $purchaseOrder))
        ->assertOk()->assertInertia(fn ($page) => $page->has('purchaseOrder.customer_purchase_orders', 2));
});

it('rejects Trucking or unauthorized references and keeps legacy requests valid without a reference', function () {
    $salesUser = tradingDocumentReferenceActor(['customer_pos.view', 'customer_pos.create'], 'SALES');
    $truckingPo = tradingDocumentReferenceCustomerPo($salesUser, 'trucking');
    $accounting = tradingDocumentReferenceActor([
        'purchase_requests.view', 'purchase_requests.create', 'purchase_requests.customer_po_reference',
    ], 'ACC');
    $this->actingAs($accounting)->get(route('accounting.purchase-requests.create'))
        ->assertOk()->assertInertia(fn ($page) => $page->has('customerPurchaseOrders', 0));
    $this->actingAs($accounting)->from(route('accounting.purchase-requests.create'))
        ->post(route('accounting.purchase-requests.store'), tradingDocumentReferencePurchaseRequestPayload([$truckingPo->id]))
        ->assertSessionHasErrors('customer_purchase_order_ids');
    $this->actingAs($accounting)->post(route('accounting.purchase-requests.store'), tradingDocumentReferencePurchaseRequestPayload([]))->assertRedirect();

    $withoutReferencePermission = tradingDocumentReferenceActor(['purchase_requests.view', 'purchase_requests.create'], 'ACC');
    $this->actingAs($withoutReferencePermission)->post(route('accounting.purchase-requests.store'), tradingDocumentReferencePurchaseRequestPayload([$truckingPo->id]))
        ->assertSessionHasErrors('customer_purchase_order_ids');
    expect(PurchaseRequest::query()->count())->toBe(1)
        ->and(PurchaseRequest::query()->firstOrFail()->customerPurchaseOrders()->count())->toBe(0);

    $purchasing = tradingDocumentReferenceActor([
        'suppliers.view', 'vendor_purchase_orders.view', 'vendor_purchase_orders.create',
    ], 'PURCHASING');
    $supplier = Supplier::query()->create(['name' => 'Rejected Reference Supplier', 'created_by' => $purchasing->id]);
    $this->actingAs($purchasing)->post(route('purchasing.vendor-purchase-orders.store'), tradingDocumentReferenceVendorPurchaseOrderPayload($supplier, [$truckingPo->id]))
        ->assertSessionHasErrors('customer_purchase_order_ids');
    expect(VendorPurchaseOrder::query()->count())->toBe(0);
});

it('provides only minimal Trading PO choices to the explicitly authorized department', function () {
    $salesUser = tradingDocumentReferenceActor(['customer_pos.view', 'customer_pos.create'], 'SALES');
    $customerPo = tradingDocumentReferenceCustomerPo($salesUser);
    $accounting = tradingDocumentReferenceActor([
        'purchase_requests.view', 'purchase_requests.create', 'purchase_requests.customer_po_reference',
    ], 'ACC');

    $this->actingAs($accounting)->get(route('accounting.purchase-requests.create'))
        ->assertInertia(fn ($page) => $page->has('customerPurchaseOrders.0', fn ($po) => $po
            ->has('id')->has('external_po_number')->has('po_date')->has('customer_name')
            ->missing('order_amount')->missing('customer_snapshot')->missing('po_snapshot')));

    $wrongDepartment = tradingDocumentReferenceActor([
        'purchase_requests.view', 'purchase_requests.create', 'purchase_requests.customer_po_reference',
    ], 'OPS');
    $this->actingAs($wrongDepartment)->post(route('accounting.purchase-requests.store'), tradingDocumentReferencePurchaseRequestPayload([$customerPo->id]))
        ->assertSessionHasErrors('customer_purchase_order_ids');
});

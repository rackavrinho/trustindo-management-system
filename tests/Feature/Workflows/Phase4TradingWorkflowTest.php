<?php

use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPurchaseOrder;
use App\Models\DeliveryNote;
use App\Models\Department;
use App\Models\PaymentRequest;
use App\Models\PurchaseRequest;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\TradingCalculation;
use App\Models\User;
use App\Models\VendorGoodsReceipt;
use App\Models\VendorInvoice;
use App\Models\VendorPurchaseOrder;
use App\Models\VendorQuotation;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Str;

beforeEach(fn () => $this->seed(RbacSeeder::class));

function phase4cTradingActor(string $departmentCode, array $permissions): User
{
    $department = Department::query()->firstOrCreate(
        ['code' => $departmentCode],
        ['name' => $departmentCode, 'is_active' => true],
    );
    $position = $department->positions()->create([
        'name' => "Phase 4C {$departmentCode} staff",
        'code' => 'P4C-'.Str::upper(Str::random(8)),
        'is_active' => true,
    ]);
    $actor = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => $position->id]);
    $roleSlug = match ($departmentCode) {
        'SALES' => 'admin',
        'PURCHASING' => 'super_admin',
        default => 'user',
    };
    $businessRole = Role::query()->where('slug', $roleSlug)->firstOrFail();
    $actor->roles()->attach($businessRole->id);
    $actor->configureModuleAccess(match ($departmentCode) {
        'SALES' => ['sales'],
        'ACC' => ['accounting'],
        'PURCHASING' => ['purchasing'],
        'OPS' => ['operational'],
        default => [],
    });
    if ($roleSlug === 'admin') {
        $actor->departmentAccessScopes()->sync([$department->id]);
    }
    foreach ($permissions as $permission) {
        if (! $actor->hasPermission($permission)) {
            throw new LogicException("Seeded {$roleSlug} role is missing required {$permission} permission for the workflow fixture.");
        }
    }

    return $actor;
}

it('connects Trading Sales, Accounting, and Purchasing documents through authorized references', function () {
    $sales = phase4cTradingActor('SALES', [
        'customers.view', 'trading_calculations.view', 'trading_calculations.create', 'quotations.view', 'quotations.create', 'quotations.release',
        'customer_pos.view', 'customer_pos.create', 'delivery_notes.view', 'delivery_notes.create', 'customer_invoices.view', 'customer_invoices.create',
    ]);
    $accounting = phase4cTradingActor('ACC', [
        'purchase_requests.view', 'purchase_requests.create', 'purchase_requests.customer_po_reference',
        'payment_requests.view', 'payment_requests.create', 'vendor_invoices.payment_request_reference',
    ]);
    $purchasing = phase4cTradingActor('PURCHASING', [
        'suppliers.view', 'vendor_quotations.view', 'vendor_quotations.create',
        'vendor_purchase_orders.view', 'vendor_purchase_orders.create', 'vendor_purchase_orders.release', 'vendor_purchase_orders.customer_po_reference',
        'goods_receipts.view', 'goods_receipts.create', 'purchasing.vendor_invoices.view', 'purchasing.vendor_invoices.create',
    ]);

    $customer = Customer::query()->create(['customer_code' => 'P4CT-'.Str::upper(Str::random(6)), 'name' => 'Phase 4C Trading Customer']);
    $ownershipDepartment = config('business_data_lifecycle.quotation_department_ownership_enabled')
        ? ['department_id' => Department::query()->where('code', 'SALES')->value('id')]
        : [];
    $this->actingAs($sales)->post(route('sales.trading.store'), $ownershipDepartment + [
        'customer_id' => $customer->id,
        'transaction_name' => 'Trading document workflow goods',
        'items' => [['name' => 'Goods', 'quantity' => '2.000', 'unit' => 'box', 'capital_price' => '100.00']],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $calculation = TradingCalculation::query()->where('created_by', $sales->id)->firstOrFail();

    $this->actingAs($sales)->post(route('sales.quotations.store'), $ownershipDepartment + [
        'source_type' => 'trading', 'source_id' => $calculation->id, 'customer_id' => $customer->id, 'title' => 'Phase 4C Trading Quotation',
    ])->assertRedirect();
    $quotation = Quotation::query()->where('created_by', $sales->id)->firstOrFail();
    $this->actingAs($sales)->post(route('sales.quotations.release', $quotation))->assertRedirect();
    $quotation->refresh();

    $this->actingAs($sales)->post(route('sales.customer-pos.store'), [
        'customer_id' => $customer->id, 'external_po_number' => 'P4C-TRADING-PO', 'po_date' => '2026-12-01',
        'received_at' => '2026-12-01 09:00:00+07:00', 'currency' => 'IDR', 'order_amount' => $quotation->total_amount,
        'quotation_ids' => [$quotation->id],
    ])->assertRedirect();
    $customerPo = CustomerPurchaseOrder::query()->where('received_by', $sales->id)->firstOrFail();

    $this->actingAs($sales)->post(route('sales.delivery-notes.store'), [
        'customer_purchase_order_id' => $customerPo->id, 'customer_id' => $customer->id, 'delivery_date' => '2026-12-02',
        'origin_address' => 'Trading origin', 'destination_address' => 'Trading destination',
        'items' => [['description' => 'Goods', 'quantity' => '2.000', 'unit' => 'box']],
    ])->assertRedirect();
    $deliveryNote = DeliveryNote::query()->where('customer_purchase_order_id', $customerPo->id)->firstOrFail();
    $this->actingAs($sales)->get(route('sales.delivery-notes.print-preview', $deliveryNote))->assertOk();

    $this->actingAs($sales)->post(route('sales.customer-invoices.store'), [
        'customer_purchase_order_id' => $customerPo->id, 'customer_id' => $customer->id,
        'draft_date' => '2026-12-02', 'currency' => $customerPo->currency,
    ])->assertRedirect();
    $customerInvoice = CustomerInvoice::query()->where('created_by', $sales->id)->firstOrFail();
    $this->actingAs($sales)->get(route('sales.customer-invoices.print-preview', $customerInvoice))->assertOk();

    $this->actingAs($accounting)->post(route('accounting.purchase-requests.store'), [
        'description' => 'Phase 4C Trading PR', 'customer_purchase_order_ids' => [$customerPo->id],
        'items' => [['description' => 'Goods for Customer PO', 'quantity' => '2.000', 'unit' => 'box', 'estimated_unit_price' => '100.00']],
    ])->assertRedirect();
    $purchaseRequest = PurchaseRequest::query()->where('requester_id', $accounting->id)->firstOrFail();

    $supplier = Supplier::query()->create(['name' => 'Phase 4C Supplier', 'created_by' => $purchasing->id]);
    $this->actingAs($purchasing)->post(route('purchasing.vendor-quotations.store'), [
        'supplier_id' => $supplier->id, 'vendor_reference_number' => 'P4C-VQ-001', 'quotation_date' => '2026-12-01',
        'currency' => 'IDR', 'amount' => '200.00',
    ])->assertRedirect();
    $vendorQuotation = VendorQuotation::query()->where('created_by', $purchasing->id)->firstOrFail();

    $this->actingAs($purchasing)->post(route('purchasing.vendor-purchase-orders.store'), [
        'supplier_id' => $supplier->id, 'vendor_quotation_id' => $vendorQuotation->id,
        'draft_date' => '2026-12-02', 'currency' => 'IDR', 'customer_purchase_order_ids' => [$customerPo->id],
        'items' => [['description' => 'Goods', 'quantity' => '2.000', 'unit' => 'box', 'unit_price' => '100.00']],
    ])->assertRedirect();
    $vendorPo = VendorPurchaseOrder::query()->where('created_by', $purchasing->id)->firstOrFail();
    $this->actingAs($purchasing)->post(route('purchasing.vendor-purchase-orders.release', $vendorPo))->assertRedirect();
    $vendorPo->refresh()->load('items');

    $this->actingAs($purchasing)->post(route('purchasing.goods-receipts.store'), [
        'vendor_purchase_order_id' => $vendorPo->id, 'recorded_date' => '2026-12-03',
        'items' => [['vendor_purchase_order_item_id' => $vendorPo->items->firstOrFail()->id, 'quantity' => '1.000']],
    ])->assertRedirect();
    $firstReceipt = VendorGoodsReceipt::query()->where('vendor_purchase_order_id', $vendorPo->id)->firstOrFail();

    $this->actingAs($purchasing)->post(route('purchasing.goods-receipts.store'), [
        'vendor_purchase_order_id' => $vendorPo->id, 'recorded_date' => '2026-12-04',
        'items' => [['vendor_purchase_order_item_id' => $vendorPo->items->firstOrFail()->id, 'quantity' => '1.000']],
    ])->assertRedirect();
    $secondReceipt = VendorGoodsReceipt::query()->where('vendor_purchase_order_id', $vendorPo->id)->latest('id')->firstOrFail();

    $this->actingAs($purchasing)->from(route('purchasing.goods-receipts.create'))
        ->post(route('purchasing.goods-receipts.store'), [
            'vendor_purchase_order_id' => $vendorPo->id, 'recorded_date' => '2026-12-05',
            'items' => [['vendor_purchase_order_item_id' => $vendorPo->items->firstOrFail()->id, 'quantity' => '0.001']],
        ])->assertSessionHasErrors();

    $this->actingAs($purchasing)->post(route('purchasing.vendor-invoices.store'), [
        'supplier_id' => $supplier->id, 'vendor_invoice_number' => 'P4C-VI-001', 'invoice_date' => '2026-12-04',
        'amount' => '200.00', 'currency' => 'IDR', 'vendor_purchase_order_ids' => [$vendorPo->id], 'goods_receipt_ids' => [$firstReceipt->id, $secondReceipt->id],
    ])->assertRedirect();
    $vendorInvoice = VendorInvoice::query()->where('requester_id', $purchasing->id)->firstOrFail();

    $this->actingAs($accounting)->post(route('accounting.payment-requests.store'), [
        'payment_purpose' => 'Phase 4C linked invoice reference', 'recipient' => $supplier->name,
        'amount' => '200.00', 'currency' => 'IDR', 'requested_at' => '2026-12-05',
        'vendor_invoice_ids' => [$vendorInvoice->id], 'purchase_request_ids' => [$purchaseRequest->id],
    ])->assertRedirect();
    $paymentRequest = PaymentRequest::query()->where('requester_id', $accounting->id)->firstOrFail();

    expect($quotation->fresh()->status)->toBe('released')
        ->and($customerPo->quotations()->whereKey($quotation->id)->exists())->toBeTrue()
        ->and($deliveryNote->customer_purchase_order_id)->toBe($customerPo->id)
        ->and($customerInvoice->purchaseOrders()->whereKey($customerPo->id)->exists())->toBeTrue()
        ->and($purchaseRequest->customerPurchaseOrders()->whereKey($customerPo->id)->exists())->toBeTrue()
        ->and($vendorPo->fresh()->status)->toBe('released')
        ->and($vendorPo->vendorQuotation()->is($vendorQuotation))->toBeTrue()
        ->and($vendorPo->customerPurchaseOrders()->whereKey($customerPo->id)->exists())->toBeTrue()
        ->and($firstReceipt->vendor_purchase_order_id)->toBe($vendorPo->id)
        ->and($secondReceipt->vendor_purchase_order_id)->toBe($vendorPo->id)
        ->and($vendorInvoice->vendorPurchaseOrders()->whereKey($vendorPo->id)->exists())->toBeTrue()
        ->and($vendorInvoice->goodsReceipts()->whereKey([$firstReceipt->id, $secondReceipt->id])->count())->toBe(2)
        ->and($paymentRequest->vendorInvoices()->whereKey($vendorInvoice->id)->exists())->toBeTrue()
        ->and($paymentRequest->purchaseRequests()->whereKey($purchaseRequest->id)->exists())->toBeTrue()
        ->and($purchaseRequest->fresh()->status)->toBe('draft')
        ->and($customerInvoice->fresh()->status)->toBe('draft')
        ->and($vendorInvoice->fresh()->status)->toBe('draft')
        ->and($paymentRequest->fresh()->status)->toBe('draft');
});

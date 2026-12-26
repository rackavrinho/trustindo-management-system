<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorInvoice;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function vendorInvoiceActor(array $permissions, string $department = 'ACC'): User
{
    $dept = Department::query()->firstOrCreate(['code' => $department], ['name' => $department, 'is_active' => true]);
    $position = $dept->positions()->create(['name' => 'Invoice recorder', 'code' => 'VIR-'.Str::random(8), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'position_id' => $position->id]);
    $role = Role::query()->create(['name' => 'Invoice test role '.Str::random(5), 'slug' => 'vinv_'.Str::lower(Str::random(12))]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function vendorInvoicePayload(array $overrides = []): array
{
    return array_replace([
        'vendor_name' => 'Vendor Nusantara',
        'vendor_invoice_number' => 'INV-2026-009',
        'invoice_date' => '2026-11-09',
        'amount' => '123456789012345.67',
        'currency' => 'IDR',
        'description' => 'Jasa pemeliharaan',
    ], $overrides);
}

it('creates a draft and records only non-sensitive audit metadata', function () {
    $actor = vendorInvoiceActor(['vendor_invoices.view', 'vendor_invoices.create']);

    $this->actingAs($actor)->post(route('accounting.vendor-invoices.store'), vendorInvoicePayload())->assertRedirect();

    $invoice = VendorInvoice::query()->firstOrFail();
    $audit = AuditLog::query()->where('action', 'vendor_invoice.draft_created')->firstOrFail();
    expect($invoice->status)->toBe('draft')
        ->and($invoice->amount)->toBe('123456789012345.67')
        ->and($invoice->currency)->toBe('IDR')
        ->and($invoice->requester_id)->toBe($actor->id)
        ->and($audit->new_values)->toHaveKeys(['invoice_uuid', 'department_id', 'status'])
        ->and($audit->new_values)->not->toHaveKey('amount')
        ->and($audit->new_values)->not->toHaveKey('vendor_name')
        ->and($audit->new_values)->not->toHaveKey('vendor_invoice_number');
});

it('allows Purchasing to create a draft in the shared vendor invoice table only with its explicit permission', function () {
    $actor = vendorInvoiceActor(['purchasing.vendor_invoices.create', 'suppliers.view'], 'PURCHASING');
    $supplierOwner = User::factory()->create(['is_active' => true]);
    $supplier = Supplier::query()->create(['name' => 'Invoice Purchasing Supplier', 'created_by' => $supplierOwner->id]);
    $this->actingAs($actor)->post(route('purchasing.vendor-invoices.store'), vendorInvoicePayload(['supplier_id' => $supplier->id, 'vendor_name' => 'Client supplied wrong name']))->assertRedirect();
    $invoice = VendorInvoice::query()->firstOrFail();
    expect($invoice->status)->toBe('draft')
        ->and($invoice->department_code_snapshot)->toBe('PURCHASING')
        ->and($invoice->requester_id)->toBe($actor->id)
        ->and($invoice->vendorPurchaseOrders)->toBeEmpty()
        ->and($invoice->vendor_name)->toBe('Invoice Purchasing Supplier');
    $denied = vendorInvoiceActor([], 'PURCHASING');
    $this->actingAs($denied)->post(route('purchasing.vendor-invoices.store'), vendorInvoicePayload(['supplier_id' => $supplier->id, 'vendor_invoice_number' => 'OTHER']))->assertForbidden();
});

it('requires Super Admin to have an active Accounting Position before creating an Accounting Vendor Invoice', function () {
    $superAdminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $unassigned = User::factory()->create(['is_active' => true, 'position_id' => null]);
    $unassigned->roles()->attach($superAdminRole);

    $this->actingAs($unassigned)->get(route('accounting.vendor-invoices.index'))
        ->assertOk()->assertInertia(fn ($page) => $page
        ->where('canCreate', false)
        ->where('positionAssignmentRequired', true));
    $this->actingAs($unassigned)->get(route('accounting.vendor-invoices.create'))->assertForbidden();
    $this->actingAs($unassigned)->post(route('accounting.vendor-invoices.store'), vendorInvoicePayload())->assertForbidden();

    $sales = Department::query()->firstOrCreate(['code' => 'SALES'], ['name' => 'Sales & Marketing', 'is_active' => true]);
    $salesPosition = $sales->positions()->create(['name' => 'Sales Position', 'code' => 'KAN88-SA-'.Str::random(8), 'is_active' => true]);
    $misplaced = User::factory()->create(['is_active' => true, 'position_id' => $salesPosition->id]);
    $misplaced->roles()->attach($superAdminRole);
    $this->actingAs($misplaced)->get(route('accounting.vendor-invoices.create'))->assertForbidden();
    $this->actingAs($misplaced)->post(route('accounting.vendor-invoices.store'), vendorInvoicePayload())->assertForbidden();

    $accounting = Department::query()->firstOrCreate(['code' => 'ACC'], ['name' => 'Accounting', 'is_active' => true]);
    $accountingPosition = $accounting->positions()->create(['name' => 'Accounting Position', 'code' => 'KAN88-ACC-'.Str::random(8), 'is_active' => true]);
    $assigned = User::factory()->create(['is_active' => true, 'position_id' => $accountingPosition->id, 'module_access_configured' => true]);
    $assigned->roles()->attach($superAdminRole);
    $assigned->configureModuleAccess(['accounting']);
    $this->actingAs($assigned)->get(route('accounting.vendor-invoices.index'))
        ->assertOk()->assertInertia(fn ($page) => $page
        ->where('canCreate', true)
        ->where('positionAssignmentRequired', false));
    $this->actingAs($assigned)->get(route('accounting.vendor-invoices.create'))->assertOk();
    $this->actingAs($assigned)->post(route('accounting.vendor-invoices.store'), vendorInvoicePayload())->assertRedirect();
});

it('allows only a Super Admin assigned to Purchasing with complete effective access to create a Purchasing Vendor Invoice', function () {
    $superAdminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $superAdminRole->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', [
        'vendor_invoices.view',
        'purchasing.vendor_invoices.create',
        'suppliers.view',
    ])->pluck('id'));

    $supplierOwner = User::factory()->create(['is_active' => true]);
    $supplier = Supplier::query()->create(['name' => 'KAN-88 Purchasing Supplier', 'created_by' => $supplierOwner->id]);
    $payload = vendorInvoicePayload(['supplier_id' => $supplier->id]);
    $modules = ['accounting', 'purchasing'];

    $unassigned = User::factory()->create(['is_active' => true, 'position_id' => null, 'module_access_configured' => true]);
    $unassigned->roles()->attach($superAdminRole);
    $unassigned->configureModuleAccess($modules);

    $this->actingAs($unassigned)->get(route('purchasing.vendor-invoices.index'))
        ->assertOk()->assertInertia(fn ($page) => $page
        ->where('canCreate', false)
        ->where('departmentAssignmentRequired', true));
    $this->actingAs($unassigned)->get(route('purchasing.vendor-invoices.create'))
        ->assertRedirect(route('purchasing.vendor-invoices.index'))
        ->assertSessionHas('warning', 'Super Admin memerlukan penempatan pada departemen Purchasing untuk membuat Invoice Vendor. Hubungi pengelola akun untuk memperbarui departemen.');
    $this->actingAs($unassigned)->post(route('purchasing.vendor-invoices.store'), $payload)->assertForbidden();

    $sales = Department::query()->firstOrCreate(['code' => 'SALES'], ['name' => 'Sales & Marketing', 'is_active' => true]);
    $salesPosition = $sales->positions()->create(['name' => 'Sales Position', 'code' => 'KAN88-SA-'.Str::random(8), 'is_active' => true]);
    $misplaced = User::factory()->create(['is_active' => true, 'position_id' => $salesPosition->id, 'module_access_configured' => true]);
    $misplaced->roles()->attach($superAdminRole);
    $misplaced->configureModuleAccess($modules);
    $this->actingAs($misplaced)->get(route('purchasing.vendor-invoices.index'))
        ->assertOk()->assertInertia(fn ($page) => $page
        ->where('canCreate', false)
        ->where('departmentAssignmentRequired', true));
    $this->actingAs($misplaced)->get(route('purchasing.vendor-invoices.create'))
        ->assertRedirect(route('purchasing.vendor-invoices.index'))
        ->assertSessionHas('warning', 'Super Admin memerlukan penempatan pada departemen Purchasing untuk membuat Invoice Vendor. Hubungi pengelola akun untuk memperbarui departemen.');
    $this->actingAs($misplaced)->post(route('purchasing.vendor-invoices.store'), $payload)->assertForbidden();

    $purchasing = Department::query()->firstOrCreate(['code' => 'PURCHASING'], ['name' => 'Purchasing', 'is_active' => true]);
    $withoutPosition = User::factory()->create(['is_active' => true, 'position_id' => null, 'module_access_configured' => true]);
    $withoutPosition->roles()->attach($superAdminRole);
    $withoutPosition->departmentAccessScopes()->attach($purchasing->id);
    $withoutPosition->configureModuleAccess($modules);
    expect($withoutPosition->hasPermission('problem_records.change_status'))->toBeFalse();

    $this->actingAs($withoutPosition)->get(route('purchasing.vendor-invoices.index'))
        ->assertOk()->assertInertia(fn ($page) => $page
        ->where('canCreate', true)
        ->where('departmentAssignmentRequired', false)
        ->where('createAccessRequired', false));
    $this->actingAs($withoutPosition)->get(route('purchasing.vendor-invoices.create'))->assertOk();
    $this->actingAs($withoutPosition)->post(route('purchasing.vendor-invoices.store'), array_replace($payload, [
        'vendor_invoice_number' => 'INV-KAN88-NO-POSITION',
    ]))->assertRedirect();
    expect(VendorInvoice::query()->where('requester_id', $withoutPosition->id)->where('department_code_snapshot', 'PURCHASING')->exists())->toBeTrue();

    $purchasingPosition = $purchasing->positions()->create(['name' => 'Purchasing Position', 'code' => 'KAN88-PUR-'.Str::random(8), 'is_active' => true]);
    $missingModule = User::factory()->create(['is_active' => true, 'position_id' => $purchasingPosition->id, 'module_access_configured' => true]);
    $missingModule->roles()->attach($superAdminRole);
    $missingModule->configureModuleAccess(['accounting']);
    $this->actingAs($missingModule)->get(route('purchasing.vendor-invoices.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canCreate', false)->where('createAccessRequired', true));
    $this->actingAs($missingModule)->get(route('purchasing.vendor-invoices.create'))
        ->assertRedirect(route('purchasing.vendor-invoices.index'))
        ->assertSessionHas('warning', 'Akses modul Purchasing dan izin membuat Invoice Vendor belum tersedia untuk akun ini.');
    $this->actingAs($missingModule)->post(route('purchasing.vendor-invoices.store'), $payload)->assertForbidden();

    $missingPermission = User::factory()->create(['is_active' => true, 'position_id' => null, 'module_access_configured' => true]);
    $missingPermission->roles()->attach($superAdminRole);
    $missingPermission->departmentAccessScopes()->attach($purchasing->id);
    $missingPermission->configureModuleAccess($modules);
    $superAdminRole->permissions()->detach(Permission::query()->where('slug', 'purchasing.vendor_invoices.create')->value('id'));
    $this->actingAs($missingPermission)->get(route('purchasing.vendor-invoices.index'))
        ->assertOk()->assertInertia(fn ($page) => $page
        ->where('canCreate', false)
        ->where('departmentAssignmentRequired', false)
        ->where('createAccessRequired', true));
    $this->actingAs($missingPermission)->get(route('purchasing.vendor-invoices.create'))
        ->assertRedirect(route('purchasing.vendor-invoices.index'));
    $this->actingAs($missingPermission)->post(route('purchasing.vendor-invoices.store'), $payload)->assertForbidden();

    $superAdminRole->permissions()->syncWithoutDetaching(Permission::query()->where('slug', 'purchasing.vendor_invoices.create')->pluck('id'));

    $assigned = User::factory()->create(['is_active' => true, 'position_id' => $purchasingPosition->id, 'module_access_configured' => true]);
    $assigned->roles()->attach($superAdminRole);
    $assigned->configureModuleAccess(['accounting', 'purchasing']);
    $this->actingAs($assigned)->get(route('purchasing.vendor-invoices.index'))
        ->assertOk()->assertInertia(fn ($page) => $page
        ->where('canCreate', true)
        ->where('departmentAssignmentRequired', false)
        ->where('createAccessRequired', false));
    $this->actingAs($assigned)->get(route('purchasing.vendor-invoices.create'))->assertOk();
    $this->actingAs($assigned)->post(route('purchasing.vendor-invoices.store'), array_replace($payload, [
        'vendor_invoice_number' => 'INV-KAN88-WITH-POSITION',
    ]))->assertRedirect();
});

it('validates invoice number, date, positive precision amount, and currency', function () {
    $actor = vendorInvoiceActor(['vendor_invoices.view', 'vendor_invoices.create']);
    foreach ([
        ['vendor_invoice_number' => ''],
        ['invoice_date' => '09-11-2026'],
        ['amount' => '0.00'],
        ['amount' => '2.001'],
        ['amount' => '-2.00'],
        ['currency' => 'idr'],
        ['currency' => 'US'],
    ] as $invalid) {
        $this->actingAs($actor)->post(route('accounting.vendor-invoices.store'), vendorInvoicePayload($invalid))
            ->assertSessionHasErrors(array_key_first($invalid));
    }

    expect(VendorInvoice::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'vendor_invoice.draft_created')->count())->toBe(0);
});

it('detects vendor and invoice-number duplicates without global-number uniqueness', function () {
    $actor = vendorInvoiceActor(['vendor_invoices.view', 'vendor_invoices.create']);
    $this->actingAs($actor)->post(route('accounting.vendor-invoices.store'), vendorInvoicePayload())->assertRedirect();
    $this->actingAs($actor)->post(route('accounting.vendor-invoices.store'), vendorInvoicePayload([
        'vendor_name' => '  vendor   nusantara ',
        'vendor_invoice_number' => 'inv-2026-009',
    ]))->assertSessionHasErrors('vendor_invoice_number');
    $this->actingAs($actor)->post(route('accounting.vendor-invoices.store'), vendorInvoicePayload([
        'vendor_name' => 'Vendor Lain',
    ]))->assertRedirect();

    expect(VendorInvoice::query()->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'vendor_invoice.draft_created')->count())->toBe(2);
});

it('enforces explicit permissions, ACC scope, and requester-only document access', function () {
    $owner = vendorInvoiceActor(['vendor_invoices.view', 'vendor_invoices.create']);
    $other = vendorInvoiceActor(['vendor_invoices.view', 'vendor_invoices.create']);
    $this->actingAs($owner)->post(route('accounting.vendor-invoices.store'), vendorInvoicePayload())->assertRedirect();
    $invoice = VendorInvoice::query()->where('requester_id', $owner->id)->firstOrFail();
    $this->actingAs($other)->get(route('accounting.vendor-invoices.show', $invoice))->assertForbidden();

    $wrongDepartment = vendorInvoiceActor(['vendor_invoices.view', 'vendor_invoices.create'], 'OPS');
    $this->actingAs($wrongDepartment)->get(route('accounting.vendor-invoices.index'))->assertForbidden();
    $this->actingAs($wrongDepartment)->post(route('accounting.vendor-invoices.store'), vendorInvoicePayload())->assertForbidden();

    $unpermissioned = vendorInvoiceActor([]);
    $this->actingAs($unpermissioned)->get(route('accounting.vendor-invoices.index'))->assertForbidden();
    $admin = Role::query()->where('slug', 'super_admin')->firstOrFail();
    expect($admin->permissions()->whereIn('slug', ['vendor_invoices.view', 'vendor_invoices.create'])->count())->toBe(2);
});

it('supports search and pagination within the requester scope', function () {
    $actor = vendorInvoiceActor(['vendor_invoices.view', 'vendor_invoices.create']);
    $department = $actor->position()->firstOrFail()->department()->firstOrFail();
    for ($index = 0; $index < 16; $index++) {
        VendorInvoice::query()->create([
            'invoice_uuid' => (string) Str::uuid(),
            'vendor_name' => 'Vendor '.$index,
            'vendor_name_normalized' => 'VENDOR '.$index,
            'vendor_invoice_number' => 'NUMBER-'.$index,
            'vendor_invoice_number_normalized' => 'NUMBER-'.$index,
            'duplicate_fingerprint' => hash('sha256', 'fingerprint-'.$index),
            'invoice_date' => '2026-11-09',
            'amount' => '12.00',
            'currency' => 'IDR',
            'requester_id' => $actor->id,
            'department_id' => $department->id,
            'requester_name_snapshot' => $actor->name,
            'department_name_snapshot' => $department->name,
            'department_code_snapshot' => $department->code,
            'status' => 'draft',
        ]);
    }

    $this->actingAs($actor)->get(route('accounting.vendor-invoices.index', ['search' => 'Vendor 1']))
        ->assertOk()->assertInertia(fn ($page) => $page->component('accounting/vendor-invoices/index')->where('vendorInvoices.total', 7));
    $this->actingAs($actor)->get(route('accounting.vendor-invoices.index', ['page' => 2]))
        ->assertOk()->assertInertia(fn ($page) => $page->where('vendorInvoices.current_page', 2)->where('vendorInvoices.last_page', 2));
});

it('rejects any database status other than draft', function () {
    $actor = vendorInvoiceActor(['vendor_invoices.view', 'vendor_invoices.create']);
    $this->actingAs($actor)->post(route('accounting.vendor-invoices.store'), vendorInvoicePayload())->assertRedirect();
    $invoice = VendorInvoice::query()->firstOrFail();

    expect(fn () => $invoice->newQuery()->whereKey($invoice->id)->update(['status' => 'approved']))
        ->toThrow(QueryException::class);
});

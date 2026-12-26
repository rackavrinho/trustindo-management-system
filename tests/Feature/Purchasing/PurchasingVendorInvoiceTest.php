<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorInvoice;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function purchasingInvoiceActor(array $permissions, string $department = 'PURCHASING', bool $superAdmin = false): User
{
    $dept = Department::query()->firstOrCreate(['code' => $department], ['name' => $department, 'is_active' => true]);
    $position = $dept->positions()->create(['name' => 'Invoice reader', 'code' => 'PVI-'.Str::random(8), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => $position->id]);
    $role = $superAdmin
        ? Role::query()->where('slug', 'super_admin')->firstOrFail()
        : Role::query()->create(['name' => 'Invoice role '.Str::random(5), 'slug' => 'pvi_'.Str::lower(Str::random(12))]);
    $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function purchasingInvoiceRecord(User $requester, string $name = 'Accounting snapshot'): VendorInvoice
{
    return VendorInvoice::query()->create([
        'invoice_uuid' => (string) Str::uuid(),
        'vendor_name' => $name,
        'vendor_name_normalized' => mb_strtoupper($name),
        'vendor_invoice_number' => 'INV-'.Str::upper(Str::random(8)),
        'vendor_invoice_number_normalized' => 'INV-'.Str::upper(Str::random(8)),
        'duplicate_fingerprint' => hash('sha256', Str::random(30)),
        'invoice_date' => '2026-11-01',
        'amount' => '125.00',
        'currency' => 'IDR',
        'description' => 'Draft historis',
        'requester_id' => $requester->id,
        'department_id' => $requester->position->department_id,
        'requester_name_snapshot' => $requester->name,
        'department_name_snapshot' => $requester->position->department->name,
        'department_code_snapshot' => $requester->position->department->code,
        'status' => 'draft',
    ]);
}

it('shows only invoices authorized by the existing Accounting requester scope', function () {
    $purchasingUser = purchasingInvoiceActor(['purchasing.vendor_invoices.view']);
    $accountingUser = purchasingInvoiceActor(['vendor_invoices.view'], 'ACC');
    purchasingInvoiceRecord($accountingUser, 'Confidential Accounting vendor');
    $before = VendorInvoice::query()->firstOrFail()->only(['vendor_name', 'status', 'amount', 'vendor_invoice_number']);

    $this->actingAs($purchasingUser)->get(route('purchasing.vendor-invoices.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('purchasing/vendor-invoices/index')
            ->where('sharingPolicyAvailable', false)
            ->where('vendorInvoices.total', 0)
            ->has('vendorInvoices.data', 0));

    expect(VendorInvoice::query()->firstOrFail()->only(['vendor_name', 'status', 'amount', 'vendor_invoice_number']))->toBe($before);
});

it('requires explicit Purchasing permission active user and Purchasing department', function () {
    $noPermission = purchasingInvoiceActor([]);
    $this->actingAs($noPermission)->get(route('purchasing.vendor-invoices.index'))->assertForbidden();

    $wrongDepartment = purchasingInvoiceActor(['purchasing.vendor_invoices.view'], 'OPS');
    $this->actingAs($wrongDepartment)->get(route('purchasing.vendor-invoices.index'))->assertForbidden();

    $inactive = purchasingInvoiceActor(['purchasing.vendor_invoices.view']);
    $inactive->forceFill(['is_active' => false])->save();
    $this->actingAs($inactive)->get(route('purchasing.vendor-invoices.index'))->assertRedirect(route('login'));
});

it('requires Purchasing placement without a Position and allows an active Purchasing Position for Super Admin Vendor Invoice creation', function () {
    $department = Department::query()->firstOrCreate(
        ['code' => 'PURCHASING'],
        ['name' => 'Purchasing', 'is_active' => true],
    );
    $superAdmin = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
        'position_id' => null,
        'module_access_configured' => true,
    ]);
    $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $role->permissions()->syncWithoutDetaching(
        Permission::query()->where('slug', 'purchasing.vendor_invoices.create')->value('id'),
    );
    $role->permissions()->syncWithoutDetaching(
        Permission::query()->where('slug', 'suppliers.view')->value('id'),
    );
    $superAdmin->roles()->attach($role);
    $superAdmin->configureModuleAccess(['accounting', 'purchasing']);

    expect($superAdmin->can('createPurchasingVendorInvoice'))->toBeFalse();

    $this->actingAs($superAdmin)->get(route('purchasing.vendor-invoices.create'))
        ->assertRedirect(route('purchasing.vendor-invoices.index'))
        ->assertSessionHas('warning', 'Super Admin memerlukan penempatan pada departemen Purchasing untuk membuat Invoice Vendor. Hubungi pengelola akun untuk memperbarui departemen.');

    $position = $department->positions()->create([
        'name' => 'Purchasing Super Admin',
        'code' => 'PSA-'.Str::upper(Str::random(8)),
        'is_active' => true,
    ]);
    $superAdmin->forceFill(['position_id' => $position->id])->save();

    expect($superAdmin->fresh()->can('createPurchasingVendorInvoice'))->toBeTrue();
    $this->actingAs($superAdmin)->get(route('purchasing.vendor-invoices.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('purchasing/vendor-invoices/create'));
});

it('allows Super Admin under existing Accounting permission and requester scope only', function () {
    $admin = purchasingInvoiceActor(['vendor_invoices.view'], 'OPS', true);
    $own = purchasingInvoiceRecord($admin, 'Admin-owned invoice');
    $other = purchasingInvoiceRecord(purchasingInvoiceActor([], 'ACC'), 'Other requester invoice');

    $this->actingAs($admin)->get(route('purchasing.vendor-invoices.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('sharingPolicyAvailable', true)->where('vendorInvoices.total', 1));
    $this->actingAs($admin)->get(route('purchasing.vendor-invoices.show', $own))->assertOk();
    $this->actingAs($admin)->get(route('purchasing.vendor-invoices.show', $other))->assertForbidden();
});

it('fails closed for direct detail access outside the Accounting scope', function () {
    $purchasingUser = purchasingInvoiceActor(['purchasing.vendor_invoices.view']);
    $accountingUser = purchasingInvoiceActor(['vendor_invoices.view'], 'ACC');
    $invoice = purchasingInvoiceRecord($accountingUser);

    $this->actingAs($purchasingUser)->get(route('purchasing.vendor-invoices.show', $invoice))->assertForbidden();
});

it('grants the Purchasing integration permission explicitly to Super Admin without granting it to staff roles', function () {
    $permission = Permission::query()->where('slug', 'purchasing.vendor_invoices.view')->firstOrFail();
    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $staffRole = Role::query()->create(['name' => 'No Purchasing Invoice '.Str::random(5), 'slug' => 'npvi_'.Str::lower(Str::random(10))]);
    $purchasingPermissionSlugs = [
        'suppliers.view', 'suppliers.create', 'vendor_quotations.view', 'vendor_quotations.create',
        'purchasing.approved_purchase_requests.view', 'vendor_purchase_orders.view', 'vendor_purchase_orders.create',
        'goods_receipts.view', 'goods_receipts.create', 'purchasing.vendor_invoices.view',
    ];

    expect($adminRole->permissions()->whereKey($permission->id)->exists())->toBeTrue()
        ->and($adminRole->permissions()->whereIn('slug', $purchasingPermissionSlugs)->count())->toBe(10)
        ->and($staffRole->permissions()->whereIn('slug', $purchasingPermissionSlugs)->count())->toBe(0)
        ->and(AuditLog::query()->count())->toBe(0);
});

it('requires the Purchasing Vendor Invoice create permission for the seeded Admin workflow', function () {
    $department = Department::query()->firstOrCreate(['code' => 'PURCHASING'], ['name' => 'Purchasing', 'is_active' => true]);
    $position = $department->positions()->create(['name' => 'Purchasing Admin', 'code' => 'PVA-'.Str::upper(Str::random(8)), 'is_active' => true]);
    $admin = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
        'position_id' => $position->id,
        'module_access_configured' => true,
    ]);
    $adminRole = Role::query()->where('slug', 'admin')->firstOrFail();
    $admin->roles()->attach($adminRole);
    $admin->departmentAccessScopes()->attach($department->id);
    $admin->configureModuleAccess(['purchasing']);

    expect($admin->hasPermission('purchasing.vendor_invoices.create'))->toBeTrue();
    $this->actingAs($admin)->get(route('purchasing.vendor-invoices.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canCreate', true));
    $this->get(route('purchasing.vendor-invoices.create'))->assertOk();
    $supplierOwner = User::factory()->create(['is_active' => true]);
    $supplier = Supplier::query()->create(['name' => 'KAN-88 Admin Supplier', 'created_by' => $supplierOwner->id]);
    $this->post(route('purchasing.vendor-invoices.store'), [
        'supplier_id' => $supplier->id,
        'vendor_name' => 'Client supplied name is ignored',
        'vendor_invoice_number' => 'INV-KAN88-ADMIN',
        'invoice_date' => '2026-12-26',
        'amount' => '125.00',
        'currency' => 'IDR',
        'description' => 'Regression Admin Purchasing',
    ])->assertRedirect();

    $adminRole->permissions()->detach(Permission::query()->where('slug', 'purchasing.vendor_invoices.create')->value('id'));
    $this->get(route('purchasing.vendor-invoices.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canCreate', false));
    $this->get(route('purchasing.vendor-invoices.create'))->assertForbidden();
});

it('allows a User with the existing Purchasing permission and matching Position and Module Access to create an invoice', function () {
    $department = Department::query()->firstOrCreate(['code' => 'PURCHASING'], ['name' => 'Purchasing', 'is_active' => true]);
    $position = $department->positions()->create([
        'name' => 'Purchasing User',
        'code' => 'KAN88-USER-'.Str::upper(Str::random(8)),
        'is_active' => true,
    ]);
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
        'position_id' => $position->id,
        'module_access_configured' => true,
    ]);
    $user->roles()->attach(Role::query()->where('slug', 'user')->firstOrFail());
    $user->configureModuleAccess(['dashboard', 'purchasing']);
    $supplierOwner = User::factory()->create(['is_active' => true]);
    $supplier = Supplier::query()->create(['name' => 'KAN-88 User Supplier', 'created_by' => $supplierOwner->id]);

    expect($user->hasPermission('purchasing.vendor_invoices.create'))->toBeTrue();
    $this->actingAs($user)->get(route('purchasing.vendor-invoices.create'))->assertOk();
    $this->post(route('purchasing.vendor-invoices.store'), [
        'supplier_id' => $supplier->id,
        'vendor_name' => 'Client supplied name is ignored',
        'vendor_invoice_number' => 'INV-KAN88-USER',
        'invoice_date' => '2026-12-26',
        'amount' => '125.00',
        'currency' => 'IDR',
        'description' => 'Regression User Purchasing',
    ])->assertRedirect();
});

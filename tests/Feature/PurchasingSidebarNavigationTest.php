<?php

use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
});

function purchasingSidebarActor(array $permissions): User
{
    $department = Department::query()->firstOrCreate(['code' => 'PURCHASING'], ['name' => 'Purchasing', 'is_active' => true]);
    $position = $department->positions()->create(['name' => 'Purchasing sidebar user', 'code' => 'PSN-'.Str::random(8), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => $position->id]);
    $role = Role::query()->create(['name' => 'Purchasing sidebar role '.Str::random(5), 'slug' => 'psn_'.Str::lower(Str::random(12))]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function purchasingSidebarSuperAdmin(array $permissions): User
{
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

it('shares only the six existing Purchasing view permissions for navigation visibility', function () {
    $slugs = [
        'suppliers.view' => 'canViewSuppliers',
        'vendor_quotations.view' => 'canViewVendorQuotations',
        'purchasing.approved_purchase_requests.view' => 'canViewApprovedPurchaseRequests',
        'vendor_purchase_orders.view' => 'canViewVendorPurchaseOrders',
        'goods_receipts.view' => 'canViewGoodsReceipts',
        'purchasing.vendor_invoices.view' => 'canViewPurchasingVendorInvoices',
    ];

    foreach ($slugs as $permission => $prop) {
        $actor = purchasingSidebarActor([$permission]);
        $this->actingAs($actor)->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page->where("auth.{$prop}", true));
    }

    $noPurchasingPermission = purchasingSidebarActor([]);
    $this->actingAs($noPurchasingPermission)->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page
        ->where('auth.canViewSuppliers', false)
        ->where('auth.canViewVendorQuotations', false)
        ->where('auth.canViewApprovedPurchaseRequests', false)
        ->where('auth.canViewVendorPurchaseOrders', false)
        ->where('auth.canViewGoodsReceipts', false)
        ->where('auth.canViewPurchasingVendorInvoices', false));
});

it('shows all six Purchasing entries to Super Admin when all six permissions are explicitly assigned', function () {
    $permissions = [
        'suppliers.view',
        'suppliers.create',
        'vendor_quotations.view',
        'vendor_quotations.create',
        'purchasing.approved_purchase_requests.view',
        'vendor_purchase_orders.view',
        'vendor_purchase_orders.create',
        'goods_receipts.view',
        'goods_receipts.create',
        'purchasing.vendor_invoices.view',
    ];
    $admin = purchasingSidebarSuperAdmin($permissions);

    foreach ($permissions as $permission) {
        expect($admin->hasPermission($permission))->toBeTrue();
    }

    $this->actingAs($admin)->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page
        ->where('auth.canViewSuppliers', true)
        ->where('auth.canViewVendorQuotations', true)
        ->where('auth.canViewApprovedPurchaseRequests', true)
        ->where('auth.canViewVendorPurchaseOrders', true)
        ->where('auth.canViewGoodsReceipts', true)
        ->where('auth.canViewPurchasingVendorInvoices', true));
});

it('keeps partial Super Admin visibility restricted to authorized entries', function () {
    $admin = purchasingSidebarSuperAdmin(['suppliers.view']);
    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $purchasingPermissions = Permission::query()->whereIn('slug', [
        'suppliers.view', 'suppliers.create', 'vendor_quotations.view', 'vendor_quotations.create',
        'purchasing.approved_purchase_requests.view', 'vendor_purchase_orders.view', 'vendor_purchase_orders.create',
        'goods_receipts.view', 'goods_receipts.create', 'purchasing.vendor_invoices.view', 'vendor_invoices.view',
    ])->pluck('id');
    $adminRole->permissions()->detach($purchasingPermissions);
    $adminRole->permissions()->attach(Permission::query()->where('slug', 'suppliers.view')->value('id'));

    $this->actingAs($admin)->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page
        ->where('auth.canViewSuppliers', true)
        ->where('auth.canViewVendorQuotations', false)
        ->where('auth.canViewApprovedPurchaseRequests', false)
        ->where('auth.canViewVendorPurchaseOrders', false)
        ->where('auth.canViewGoodsReceipts', false)
        ->where('auth.canViewPurchasingVendorInvoices', false));
});

it('does not grant Purchasing permissions to staff roles when the RBAC seeder runs', function () {
    $staffRole = Role::query()->create(['name' => 'Purchasing staff role '.Str::random(5), 'slug' => 'psr_'.Str::lower(Str::random(12))]);
    $this->seed(RbacSeeder::class);

    expect($staffRole->fresh()->permissions()->whereIn('slug', [
        'suppliers.view', 'suppliers.create', 'vendor_quotations.view', 'vendor_quotations.create',
        'purchasing.approved_purchase_requests.view', 'vendor_purchase_orders.view', 'vendor_purchase_orders.create',
        'goods_receipts.view', 'goods_receipts.create', 'purchasing.vendor_invoices.view',
    ])->count())->toBe(0);
});

it('keeps all six Purchasing entries under their intended root and none under Sales', function () {
    $layout = file_get_contents(resource_path('js/layouts/app-layout.tsx'));
    expect($layout)->toBeString();

    $salesStart = strpos($layout, 'const salesNavigation:');
    $accountingStart = strpos($layout, 'const accountingNavigation:');
    $purchasingStart = strpos($layout, 'const purchasingNavigation:');
    $purchasingFilterStart = strpos($layout, 'function filterPurchasingNavigation(');

    expect($salesStart)->not->toBeFalse()
        ->and($accountingStart)->not->toBeFalse()
        ->and($purchasingStart)->not->toBeFalse()
        ->and($purchasingFilterStart)->not->toBeFalse();

    $salesMenu = substr($layout, $salesStart, $accountingStart - $salesStart);
    $purchasingMenu = substr($layout, $purchasingStart, $purchasingFilterStart - $purchasingStart);
    expect($salesMenu)->not->toContain('/purchasing/')
        ->and($purchasingMenu)->toContain("id: 'purchasing'")
        ->and($purchasingMenu)->toContain("id: 'vendor-penawaran'")
        ->and($purchasingMenu)->toContain("id: 'proses-pembelian'");

    $purchasingFilter = substr($layout, $purchasingFilterStart, strpos($layout, 'function filterAccountingNavigation(') - $purchasingFilterStart);
    expect($purchasingFilter)->toContain('return children.length ? { ...item, children } : null;');

    foreach ([
        '/purchasing/suppliers',
        '/purchasing/vendor-quotations',
        '/purchasing/approved-purchase-requests',
        '/purchasing/vendor-purchase-orders',
        '/purchasing/goods-receipts',
        '/purchasing/vendor-invoices',
    ] as $route) {
        expect($purchasingMenu)->toContain($route);
    }
});

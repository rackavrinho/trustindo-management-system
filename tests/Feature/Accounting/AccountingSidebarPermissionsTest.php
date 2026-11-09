<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
});

it('shares Accounting menu permissions with Super Admin and limits the grants to that role', function (): void {
    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $accountingSlugs = [
        'purchase_requests.view', 'purchase_requests.create',
        'payment_requests.view', 'payment_requests.create',
        'accounting_accounts.view', 'accounting_accounts.create',
        'customer_invoices.accounting_view',
        'vendor_invoices.view', 'vendor_invoices.create',
        'reconciliation.view', 'reconciliation.create',
    ];

    expect($adminRole->permissions()->whereIn('slug', $accountingSlugs)->count())->toBe(count($accountingSlugs));

    $unauthorizedRole = Role::query()->create(['name' => 'No Accounting access', 'slug' => 'no_accounting_'.str()->random(8)]);
    expect($unauthorizedRole->permissions()->whereIn('slug', $accountingSlugs)->exists())->toBeFalse();

    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->attach($adminRole->id);

    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.canViewPurchaseRequests', true)
            ->where('auth.canViewPaymentRequests', true)
            ->where('auth.canViewAccountingAccounts', true)
            ->where('auth.canViewAccountingCustomerInvoices', true)
            ->where('auth.canViewVendorInvoices', true)
            ->where('auth.canViewReconciliation', true));

    $noPermission = User::factory()->create(['is_active' => true]);
    $noPermission->roles()->attach($unauthorizedRole->id);

    $this->actingAs($noPermission)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.canViewPurchaseRequests', false)
            ->where('auth.canViewPaymentRequests', false)
            ->where('auth.canViewAccountingAccounts', false)
            ->where('auth.canViewAccountingCustomerInvoices', false)
            ->where('auth.canViewVendorInvoices', false)
            ->where('auth.canViewReconciliation', false));

    $this->get(route('accounting.purchase-requests.index'))->assertForbidden();
    $this->get(route('accounting.payment-requests.index'))->assertForbidden();
    $this->get(route('accounting.accounts.index'))->assertForbidden();
    $this->get(route('accounting.customer-invoices.index'))->assertForbidden();
    $this->get(route('accounting.vendor-invoices.index'))->assertForbidden();
    $this->get(route('accounting.reconciliation.index'))->assertForbidden();
});

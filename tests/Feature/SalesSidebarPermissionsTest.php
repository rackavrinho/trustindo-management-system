<?php

use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
});

it('grants super admin the explicit Sales menu permissions and shares them with Inertia', function (): void {
    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->attach(Role::query()->where('slug', 'super_admin')->value('id'));

    expect($admin->hasPermission('trucking_calculations.view'))->toBeTrue()
        ->and($admin->hasPermission('trading_calculations.view'))->toBeTrue()
        ->and($admin->hasPermission('quotations.view'))->toBeTrue()
        ->and($admin->hasPermission('customer_pos.view'))->toBeTrue()
        ->and($admin->hasPermission('delivery_notes.view'))->toBeTrue()
        ->and($admin->hasPermission('service_completions.view'))->toBeTrue()
        ->and($admin->hasPermission('customer_invoices.view'))->toBeTrue();

    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.canViewTrucking', true)
            ->where('auth.canViewTrading', true)
            ->where('auth.canViewQuotations', true)
            ->where('auth.canViewCustomerPos', true)
            ->where('auth.canViewDeliveryNotes', true)
            ->where('auth.canViewServiceCompletions', true)
            ->where('auth.canViewCustomerInvoices', true));
});

it('keeps Sales menus and endpoints unavailable without the matching permissions', function (): void {
    $department = Department::query()->firstOrCreate(
        ['code' => 'SALES'],
        ['name' => 'Sales & Marketing', 'is_active' => true],
    );
    $position = $department->positions()->create([
        'name' => 'Sales No Permission',
        'code' => 'SNP-'.str()->random(10),
        'is_active' => true,
    ]);
    $user = User::factory()->create(['is_active' => true, 'position_id' => $position->id]);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.canViewTrucking', false)
            ->where('auth.canViewTrading', false)
            ->where('auth.canViewQuotations', false)
            ->where('auth.canViewCustomerPos', false)
            ->where('auth.canViewDeliveryNotes', false)
            ->where('auth.canViewServiceCompletions', false)
            ->where('auth.canViewCustomerInvoices', false));

    $this->get('/sales/trucking')->assertForbidden();
    $this->get('/sales/trading')->assertForbidden();
    $this->get('/sales/quotations')->assertForbidden();
    $this->get('/sales/customer-pos')->assertForbidden();
    $this->get('/sales/delivery-notes')->assertForbidden();
    $this->get('/sales/service-completions')->assertForbidden();
    $this->get('/sales/customer-invoices')->assertForbidden();
});

it('does not grant non menu workflow permissions through the super admin menu configuration', function (): void {
    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->attach(Role::query()->where('slug', 'super_admin')->value('id'));

    expect($admin->hasPermission('customer_pos.view_for_invoicing'))->toBeFalse();
});

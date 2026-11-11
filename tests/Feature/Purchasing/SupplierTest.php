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

function supplierActor(array $permissions, string $department = 'PURCHASING', bool $active = true): User
{
    $dept = Department::query()->firstOrCreate(['code' => $department], ['name' => $department, 'is_active' => true]);
    $position = $dept->positions()->create(['name' => 'Purchasing user', 'code' => 'SUP-'.Str::random(8), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => $active, 'position_id' => $position->id]);
    $role = Role::query()->create(['name' => 'Supplier role '.Str::random(5), 'slug' => 'sup_'.Str::lower(Str::random(12))]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function supplierPayload(array $overrides = []): array
{
    return array_replace(['name' => 'PT Mitra Pengadaan', 'contact_person' => 'Budi', 'email' => 'budi@example.test', 'phone' => '0812345678', 'address' => 'Jakarta'], $overrides);
}

it('creates supplier records and audits only supplier name', function () {
    $actor = supplierActor(['suppliers.view', 'suppliers.create']);
    $this->actingAs($actor)->post(route('purchasing.suppliers.store'), supplierPayload())->assertRedirect();
    $supplier = Supplier::query()->firstOrFail();
    $audit = AuditLog::query()->where('action', 'supplier.created')->firstOrFail();
    expect($supplier->created_by)->toBe($actor->id)
        ->and($audit->actor_id)->toBe($actor->id)
        ->and($audit->new_values)->toBe(['name' => $supplier->name]);
});

it('lists searches filters paginates and shows supplier detail', function () {
    $actor = supplierActor(['suppliers.view', 'suppliers.create']);
    for ($i = 0; $i < 12; $i++) {
        Supplier::query()->create(['name' => 'Mitra '.$i, 'contact_person' => $i % 2 ? 'Kontak' : null, 'created_by' => $actor->id]);
    }
    $this->actingAs($actor)->get(route('purchasing.suppliers.index', ['search' => 'Mitra 1', 'contact' => 'with']))
        ->assertOk()->assertInertia(fn ($page) => $page->component('purchasing/suppliers/index')->where('suppliers.total', 2));
    $this->actingAs($actor)->get(route('purchasing.suppliers.index', ['page' => 2]))
        ->assertOk()->assertInertia(fn ($page) => $page->where('suppliers.current_page', 2)->where('suppliers.last_page', 2));
    $supplier = Supplier::query()->firstOrFail();
    $this->actingAs($actor)->get(route('purchasing.suppliers.show', $supplier))->assertOk()->assertInertia(fn ($page) => $page->component('purchasing/suppliers/show')->where('supplier.id', $supplier->id));
});

it('requires explicit permissions active users and Purchasing scope including for super admin', function () {
    $wrongScope = supplierActor(['suppliers.view', 'suppliers.create'], 'OPS');
    $this->actingAs($wrongScope)->get(route('purchasing.suppliers.index'))->assertForbidden();
    $noPermission = supplierActor([], 'PURCHASING');
    $this->actingAs($noPermission)->get(route('purchasing.suppliers.index'))->assertForbidden();
    $inactive = supplierActor(['suppliers.view', 'suppliers.create'], 'PURCHASING', false);
    $inactive->forceFill(['email_verified_at' => now()])->save();
    $this->actingAs($inactive)->post(route('purchasing.suppliers.store'), supplierPayload())->assertRedirect(route('login'));
    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $adminRole->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', ['suppliers.view', 'suppliers.create'])->pluck('id'));
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $admin->roles()->attach($adminRole->id);
    $this->actingAs($admin)->get(route('purchasing.suppliers.index'))->assertOk();
    $adminRole->permissions()->detach(Permission::query()->where('slug', 'suppliers.view')->firstOrFail()->id);
    $this->actingAs($admin)->get(route('purchasing.suppliers.index'))->assertForbidden();
});

it('validates required and bounded contact fields while allowing duplicate names', function () {
    $actor = supplierActor(['suppliers.view', 'suppliers.create']);
    $actor->forceFill(['email_verified_at' => now()])->save();
    $this->actingAs($actor)->from(route('purchasing.suppliers.create'))->post(route('purchasing.suppliers.store'), supplierPayload([
        'name' => '', 'email' => 'bad-email', 'phone' => str_repeat('1', 51),
    ]))->assertSessionHasErrors(['name', 'email', 'phone']);
    $this->actingAs($actor)->post(route('purchasing.suppliers.store'), supplierPayload())->assertRedirect();
    $this->actingAs($actor)->post(route('purchasing.suppliers.store'), supplierPayload())->assertRedirect();
    expect(Supplier::query()->count())->toBe(2);
});

it('keeps vendor invoices as independent historical vendor-name drafts', function () {
    $actor = supplierActor(['suppliers.view', 'suppliers.create'], 'ACC');
    $accountingRole = Role::query()->create(['name' => 'Invoice reader '.Str::random(5), 'slug' => 'invread_'.Str::lower(Str::random(10))]);
    $accountingRole->permissions()->sync(Permission::query()->where('slug', 'vendor_invoices.view')->pluck('id'));
    $actor->roles()->attach($accountingRole->id);
    $actor->forceFill(['email_verified_at' => now()])->save();
    VendorInvoice::query()->create([
        'invoice_uuid' => (string) Str::uuid(), 'vendor_name' => 'Legacy Vendor Snapshot',
        'vendor_name_normalized' => 'LEGACY VENDOR SNAPSHOT', 'vendor_invoice_number' => 'OLD-001',
        'vendor_invoice_number_normalized' => 'OLD-001', 'duplicate_fingerprint' => hash('sha256', 'legacy-invoice'),
        'invoice_date' => '2026-11-09', 'amount' => '10.00', 'currency' => 'IDR', 'requester_id' => $actor->id,
        'department_id' => $actor->position->department_id, 'requester_name_snapshot' => $actor->name,
        'department_name_snapshot' => 'Purchasing', 'department_code_snapshot' => 'PURCHASING', 'status' => 'draft',
    ]);
    $this->actingAs($actor)->get(route('accounting.vendor-invoices.index'))->assertOk()->assertInertia(fn ($page) => $page->where('vendorInvoices.data.0.vendor_name', 'Legacy Vendor Snapshot'));
    expect(Supplier::query()->count())->toBe(0)->and(VendorInvoice::query()->count())->toBe(1);
});

<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorQuotation;
use App\Services\VendorQuotationService;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function vendorQuotationActor(array $permissions, string $department = 'PURCHASING', bool $superAdmin = false): User
{
    $dept = Department::query()->firstOrCreate(['code' => $department], ['name' => $department, 'is_active' => true]);
    $position = $dept->positions()->create(['name' => 'Quotation user', 'code' => 'VQ-'.Str::random(8), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => $position->id]);
    $role = $superAdmin
        ? Role::query()->where('slug', 'super_admin')->firstOrFail()
        : Role::query()->create(['name' => 'Vendor quotation '.Str::random(5), 'slug' => 'vq_'.Str::lower(Str::random(12))]);
    $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function unassignedVendorQuotationActor(array $permissions): User
{
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => null]);
    $role = Role::query()->create(['name' => 'Unassigned VQ '.Str::random(5), 'slug' => 'uvq_'.Str::lower(Str::random(12))]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function vendorQuotationSupplier(string $name = 'PT Supplier Penawaran'): Supplier
{
    $creator = User::factory()->create(['is_active' => true]);

    return Supplier::query()->create(['name' => $name, 'created_by' => $creator->id]);
}

function vendorQuotationPayload(Supplier $supplier, array $overrides = []): array
{
    return array_replace([
        'supplier_id' => $supplier->id,
        'vendor_reference_number' => 'QTN-2026-01',
        'quotation_date' => '2026-11-10',
        'currency' => 'IDR',
        'amount' => '123456789012345678.90',
        'notes' => 'Penawaran awal',
    ], $overrides);
}

it('creates a draft with supplier name and organization snapshots and safe audit metadata', function () {
    $actor = vendorQuotationActor(['suppliers.view', 'vendor_quotations.view', 'vendor_quotations.create']);
    $supplier = vendorQuotationSupplier();
    $this->actingAs($actor)->post(route('purchasing.vendor-quotations.store'), vendorQuotationPayload($supplier))->assertRedirect();
    $quotation = VendorQuotation::query()->firstOrFail();
    $audit = AuditLog::query()->where('action', 'vendor_quotation.draft_created')->firstOrFail();
    expect($quotation->status)->toBe('draft')
        ->and($quotation->amount)->toBe('123456789012345678.90')
        ->and($quotation->supplier_id)->toBe($supplier->id)
        ->and($quotation->supplier_name_snapshot)->toBe($supplier->name)
        ->and($quotation->created_by)->toBe($actor->id)
        ->and($quotation->department_code_snapshot)->toBe('PURCHASING')
        ->and($audit->new_values)->toHaveKeys(['quotation_uuid', 'supplier_id', 'status'])
        ->and($audit->new_values)->not->toHaveKey('amount')
        ->and($audit->new_values)->not->toHaveKey('notes');
});

it('lists searches paginates and scopes quotation details to creator', function () {
    $owner = vendorQuotationActor(['suppliers.view', 'vendor_quotations.view', 'vendor_quotations.create']);
    $other = vendorQuotationActor(['suppliers.view', 'vendor_quotations.view', 'vendor_quotations.create']);
    $supplier = vendorQuotationSupplier();
    for ($index = 0; $index < 12; $index++) {
        app(VendorQuotationService::class)->create(vendorQuotationPayload($supplier, [
            'vendor_reference_number' => 'REF-'.$index,
        ]), $owner);
    }
    $this->actingAs($owner)->get(route('purchasing.vendor-quotations.index', ['search' => 'REF-1']))
        ->assertOk()->assertInertia(fn ($page) => $page->component('purchasing/vendor-quotations/index')->where('quotations.total', 3));
    $this->actingAs($owner)->get(route('purchasing.vendor-quotations.index', ['page' => 2]))
        ->assertOk()->assertInertia(fn ($page) => $page->where('quotations.current_page', 2)->where('quotations.last_page', 2));
    $quotation = VendorQuotation::query()->where('created_by', $owner->id)->firstOrFail();
    $this->actingAs($owner)->get(route('purchasing.vendor-quotations.show', $quotation))->assertOk();
    $this->actingAs($other)->get(route('purchasing.vendor-quotations.show', $quotation))->assertForbidden();
    $this->actingAs($other)->get(route('purchasing.vendor-quotations.index'))->assertInertia(fn ($page) => $page->where('quotations.total', 0));
});

it('requires explicit permissions active Purchasing scope and supplier view permission', function () {
    $supplier = vendorQuotationSupplier();
    $wrongDepartment = vendorQuotationActor(['suppliers.view', 'vendor_quotations.view', 'vendor_quotations.create'], 'OPS');
    $this->actingAs($wrongDepartment)->get(route('purchasing.vendor-quotations.index'))->assertForbidden();
    $this->actingAs($wrongDepartment)->post(route('purchasing.vendor-quotations.store'), vendorQuotationPayload($supplier))->assertForbidden();

    $inactiveUser = vendorQuotationActor(['suppliers.view', 'vendor_quotations.view', 'vendor_quotations.create']);
    $inactiveUser->forceFill(['is_active' => false])->save();
    $this->actingAs($inactiveUser)->get(route('purchasing.vendor-quotations.index'))->assertRedirect(route('login'));

    $inactiveDepartmentUser = vendorQuotationActor(['suppliers.view', 'vendor_quotations.view', 'vendor_quotations.create']);
    $inactiveDepartmentUser->position->department->forceFill(['is_active' => false])->save();
    $this->actingAs($inactiveDepartmentUser)->get(route('purchasing.vendor-quotations.index'))->assertForbidden();

    $noView = vendorQuotationActor(['vendor_quotations.view', 'vendor_quotations.create']);
    $this->actingAs($noView)->get(route('purchasing.vendor-quotations.create'))->assertForbidden();
    $this->actingAs($noView)->post(route('purchasing.vendor-quotations.store'), vendorQuotationPayload($supplier))->assertForbidden();

    $noQuotationPermission = vendorQuotationActor(['suppliers.view']);
    $this->actingAs($noQuotationPermission)->get(route('purchasing.vendor-quotations.index'))->assertForbidden();

    $admin = vendorQuotationActor(['suppliers.view', 'vendor_quotations.view', 'vendor_quotations.create'], 'OPS', true);
    $this->actingAs($admin)->get(route('purchasing.vendor-quotations.index'))->assertOk();
    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $adminRole->permissions()->detach(Permission::query()->where('slug', 'vendor_quotations.view')->firstOrFail()->id);
    $this->actingAs($admin)->get(route('purchasing.vendor-quotations.index'))->assertForbidden();
});

it('denies Vendor Quotation creation consistently when Super Admin has no active Department', function () {
    $admin = vendorQuotationActor(['suppliers.view', 'vendor_quotations.view', 'vendor_quotations.create'], 'PURCHASING', true);
    $admin->forceFill(['position_id' => null])->save();
    $supplier = vendorQuotationSupplier();

    $this->actingAs($admin)->get(route('purchasing.vendor-quotations.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canCreate', false));
    $this->actingAs($admin)->get(route('purchasing.vendor-quotations.create'))->assertForbidden();
    $this->actingAs($admin)->post(route('purchasing.vendor-quotations.store'), vendorQuotationPayload($supplier))->assertForbidden();

    expect(VendorQuotation::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'vendor_quotation.draft_created')->count())->toBe(0);
});

it('allows an explicitly assigned Purchasing department for an unassigned quotation creator without broadening record scope', function () {
    $department = Department::query()->firstOrCreate(['code' => 'PURCHASING'], ['name' => 'Purchasing', 'is_active' => true]);
    $permissions = ['suppliers.view', 'vendor_quotations.view', 'vendor_quotations.create', 'vendor_quotations.assign_department'];
    $actor = unassignedVendorQuotationActor($permissions);
    $supplier = vendorQuotationSupplier();

    $this->actingAs($actor)->get(route('purchasing.vendor-quotations.index'))
        ->assertOk()->assertInertia(fn ($page) => $page->where('canCreate', true));
    $this->actingAs($actor)->get(route('purchasing.vendor-quotations.create'))
        ->assertOk()->assertInertia(fn ($page) => $page
        ->where('departmentAssignmentRequired', true)
        ->has('departments', 1)
        ->where('departments.0.id', $department->id)
        ->has('suppliers', 1));
    $this->actingAs($actor)->post(route('purchasing.vendor-quotations.store'), vendorQuotationPayload($supplier, ['department_id' => $department->id]))
        ->assertRedirect();
    $created = VendorQuotation::query()->firstOrFail();
    expect($created->department_id)->toBe($department->id)
        ->and($created->department_code_snapshot)->toBe('PURCHASING')
        ->and($created->created_by)->toBe($actor->id);

    $other = unassignedVendorQuotationActor($permissions);
    $this->actingAs($other)->get(route('purchasing.vendor-quotations.index'))
        ->assertOk()->assertInertia(fn ($page) => $page->where('quotations.total', 0));
    $this->actingAs($other)->get(route('purchasing.vendor-quotations.show', $created))->assertForbidden();

    $accounting = Department::query()->firstOrCreate(['code' => 'ACC'], ['name' => 'Accounting', 'is_active' => true]);
    $this->actingAs($actor)->post(route('purchasing.vendor-quotations.store'), vendorQuotationPayload($supplier, ['department_id' => $accounting->id]))
        ->assertSessionHasErrors('department_id');
    $wrongScope = vendorQuotationActor([...$permissions], 'OPS');
    $this->actingAs($wrongScope)->get(route('purchasing.vendor-quotations.create'))->assertForbidden();
});

it('keeps Vendor Quotation department assignment out of default grants', function () {
    $superAdmin = Role::query()->where('slug', 'super_admin')->firstOrFail();
    expect($superAdmin->permissions()->where('slug', 'vendor_quotations.assign_department')->exists())->toBeFalse()
        ->and(config('module_access.permission_modules')['vendor_quotations.assign_department'])->toBe('purchasing');
});

it('validates supplier date currency positive amount precision and field lengths', function () {
    $actor = vendorQuotationActor(['suppliers.view', 'vendor_quotations.view', 'vendor_quotations.create']);
    $supplier = vendorQuotationSupplier();
    foreach ([
        ['supplier_id' => 999999],
        ['quotation_date' => '10-11-2026'],
        ['currency' => 'idr'],
        ['currency' => 'US'],
        ['amount' => '0'],
        ['amount' => '-1.00'],
        ['amount' => '1.001'],
        ['amount' => '1000000000000000000.00'],
        ['vendor_reference_number' => str_repeat('R', 121)],
    ] as $invalid) {
        $this->actingAs($actor)->from(route('purchasing.vendor-quotations.create'))
            ->post(route('purchasing.vendor-quotations.store'), vendorQuotationPayload($supplier, $invalid))
            ->assertSessionHasErrors(array_key_first($invalid));
    }
    expect(VendorQuotation::query()->count())->toBe(0);
});

it('keeps supplier snapshot stable and restricts supplier deletion while allowing repeated vendor reference numbers', function () {
    $actor = vendorQuotationActor(['suppliers.view', 'vendor_quotations.view', 'vendor_quotations.create']);
    $supplier = vendorQuotationSupplier('Nama Awal');
    $this->actingAs($actor)->post(route('purchasing.vendor-quotations.store'), vendorQuotationPayload($supplier))->assertRedirect();
    $this->actingAs($actor)->post(route('purchasing.vendor-quotations.store'), vendorQuotationPayload($supplier))->assertRedirect();
    $supplier->update(['name' => 'Nama Baru']);
    expect(VendorQuotation::query()->where('supplier_id', $supplier->id)->where('supplier_name_snapshot', 'Nama Awal')->count())->toBe(2);
    $administrator = vendorQuotationActor(['suppliers.view', 'suppliers.delete'], superAdmin: true);
    $this->actingAs($administrator)
        ->delete(route('business-data.destroy', ['type' => 'supplier', 'record' => $supplier->id]))
        ->assertForbidden();
    expect(Supplier::query()->find($supplier->id))->not->toBeNull();
});

it('enforces draft and positive amount database constraints', function () {
    $actor = vendorQuotationActor(['suppliers.view', 'vendor_quotations.view', 'vendor_quotations.create']);
    $supplier = vendorQuotationSupplier();
    $this->actingAs($actor)->post(route('purchasing.vendor-quotations.store'), vendorQuotationPayload($supplier))->assertRedirect();
    $quotation = VendorQuotation::query()->firstOrFail();
    expect(fn () => $quotation->newQuery()->whereKey($quotation->id)->update(['status' => 'approved']))->toThrow(QueryException::class);
    expect(fn () => $quotation->newQuery()->whereKey($quotation->id)->update(['amount' => 0]))->toThrow(QueryException::class);
});

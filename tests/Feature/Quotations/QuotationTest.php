<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\TradingCalculation;
use App\Models\TruckingCalculation;
use App\Models\User;
use App\Services\OperationalScheduleAuthorization;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function quotationCustomer(string $name = 'Customer Quotation'): Customer
{
    return Customer::query()->create(['name' => $name]);
}

function quotationDepartment(string $code): Department
{
    return Department::query()->firstOrCreate(
        ['code' => $code],
        ['name' => $code === 'SALES' ? 'Sales & Marketing' : 'Operations', 'is_active' => true],
    );
}

function quotationUser(array $permissions, ?string $departmentCode = null): User
{
    $user = User::factory()->create(['is_active' => true]);
    $role = Role::query()->create(['name' => 'Quotation Test Role', 'slug' => 'quotation_test_'.uniqid()]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    if ($departmentCode !== null) {
        $department = Department::query()->firstOrCreate(
            ['code' => $departmentCode],
            ['name' => 'Sales & Marketing', 'is_active' => true]
        );
        $position = $department->positions()->create([
            'name' => 'Sales Quotation',
            'code' => 'SALES-'.uniqid(),
            'is_active' => true,
        ]);
        $user->position_id = $position->id;
        $user->save();
    }
    $user->roles()->attach($role->id);

    return $user;
}

function quotationTradingSource(Customer $customer, User $creator): TradingCalculation
{
    $attributes = [
        'calculation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'created_by' => $creator->id,
        'transaction_name' => 'Pengadaan barang',
        'status' => 'draft',
        'currency' => 'IDR',
        'input_snapshot' => ['transaction_name' => 'Pengadaan barang'],
        'items_snapshot' => ['items' => [['name' => 'Barang A', 'quantity' => '2.0000', 'unit' => 'pcs', 'capital_price' => '100000.00', 'line_total' => '200000.00']]],
        'costs_snapshot' => ['additional_costs' => []],
        'result_snapshot' => ['selling_price' => '250000.00'],
        'total_capital' => '200000.00',
        'markup_percent' => '25.0000',
        'markup_amount' => '50000.00',
        'selling_price' => '250000.00',
    ];
    if (config('business_data_lifecycle.quotation_department_ownership_enabled')) {
        $attributes['department_id'] = $creator->position?->department_id;
    }

    return TradingCalculation::query()->create($attributes);
}

function quotationTruckingSource(Customer $customer, User $creator, array $overrides = []): TruckingCalculation
{
    $attributes = [
        'calculation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'created_by' => $creator->id,
        'status' => 'calculated',
        'currency' => 'IDR',
        'vehicle_unit' => 'CDD 6 Roda',
        'input_snapshot' => ['vehicle_unit' => 'CDD 6 Roda'],
        'cost_breakdown_snapshot' => ['items' => [['code' => 'fuel', 'line_total' => '100000.00']]],
        'result_snapshot' => ['selling_price' => '150000.00'],
        'total_capital' => '100000.00',
        'markup_percent' => '50.0000',
        'markup_amount' => '50000.00',
        'selling_price' => '150000.00',
    ];
    if (config('business_data_lifecycle.quotation_department_ownership_enabled')) {
        $attributes['department_id'] = $creator->position?->department_id;
    }

    return TruckingCalculation::query()->create(array_replace($attributes, $overrides));
}

function quotationPermissions(): array
{
    return ['quotations.view', 'quotations.create'];
}

function quotationReleasePermissions(): array
{
    return ['quotations.view', 'quotations.release'];
}

function tradingSourcePermissions(): array
{
    return ['trading_calculations.view', 'trading_calculations.create'];
}

function quotationDraft(User $creator, Customer $customer, bool $assignSourceDepartment = true): Quotation
{
    $source = quotationTruckingSource($customer, $creator);

    $attributes = [
        'quotation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'trucking_calculation_id' => $source->id,
        'created_by' => $creator->id,
        'status' => 'draft',
        'currency' => 'IDR',
        'title' => 'Shared quotation',
        'customer_snapshot' => ['name' => $customer->name],
        'source_snapshot' => ['type' => 'trucking', 'calculation_uuid' => 'internal-source-uuid', 'cost_breakdown' => ['capital' => 100]],
        'price_snapshot' => ['margin' => 50],
        'total_amount' => '150.00',
    ];
    if ($assignSourceDepartment && config('business_data_lifecycle.quotation_department_ownership_enabled')) {
        $attributes['department_id'] = $source->department_id;
    }

    return Quotation::query()->create($attributes);
}

function quotationUserWithRole(string $slug, array $permissions, ?string $departmentCode = null, array $modules = ['sales']): User
{
    $user = User::factory()->create(['is_active' => true]);
    $role = Role::query()->where('slug', $slug)->firstOrFail();
    $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);
    if (in_array($slug, ['admin', 'user'], true)) {
        $user->configureModuleAccess($modules);
    }
    if ($departmentCode !== null) {
        $department = Department::query()->firstOrCreate(
            ['code' => $departmentCode],
            ['name' => $departmentCode === 'SALES' ? 'Sales & Marketing' : 'Operations', 'is_active' => true]
        );
        if ($slug === 'admin') {
            $user->departmentAccessScopes()->sync([$department->id]);
        } else {
            $position = $department->positions()->create([
                'name' => 'Quotation '.$slug,
                'code' => strtoupper($slug).'-'.uniqid(),
                'is_active' => true,
            ]);
            $user->position_id = $position->id;
            $user->save();
        }
    }

    return $user;
}

it('assigns explicit Quotation Department for Super Admin and scoped Admin while preserving the creator identity', function () {
    config(['business_data_lifecycle.quotation_department_ownership_enabled' => true]);
    $sales = quotationDepartment('SALES');
    $creator = quotationUser(array_merge(quotationPermissions(), truckingSourcePermissions()), 'SALES');
    $customer = quotationCustomer('Owned Sales Customer');
    $source = quotationTruckingSource($customer, $creator);
    $superAdmin = quotationUserWithRole('super_admin', array_merge(quotationPermissions(), truckingSourcePermissions()));

    $this->actingAs($superAdmin)->post(route('sales.quotations.store'), [
        'source_type' => 'trucking', 'source_id' => $source->id, 'customer_id' => $customer->id,
        'department_id' => $sales->id,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $quotation = Quotation::query()->firstOrFail();
    expect((int) $quotation->department_id)->toBe((int) $sales->id)
        ->and((int) $quotation->created_by)->toBe((int) $superAdmin->id);

    $salesReader = quotationUserWithRole('user', quotationPermissions(), 'SALES');
    $this->actingAs($salesReader)->get(route('sales.quotations.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('quotations.data', 1)
            ->where('quotations.data.0.id', $quotation->id)
            ->missing('quotations.data.0.source_calculation_uuid'));
    $this->actingAs($salesReader)->get(route('sales.quotations.show', $quotation))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('quotation.sensitive_details', false)
            ->where('quotation.department', $sales->name)
            ->missing('quotation.source_snapshot')
            ->missing('quotation.price_snapshot'));

    $admin = quotationUserWithRole('admin', array_merge(quotationPermissions(), truckingSourcePermissions()), 'SALES');
    $secondSource = quotationTruckingSource($customer, $creator);
    $this->actingAs($admin)->post(route('sales.quotations.store'), [
        'source_type' => 'trucking', 'source_id' => $secondSource->id, 'customer_id' => $customer->id,
        'department_id' => $sales->id,
    ])->assertRedirect();
    expect(Quotation::query()->orderBy('id')->get()->last()->department_id)->toBe($sales->id);

    $outside = quotationDepartment('OPS');
    $thirdSource = quotationTruckingSource($customer, $creator);
    $this->actingAs($admin)->post(route('sales.quotations.store'), [
        'source_type' => 'trucking', 'source_id' => $thirdSource->id, 'customer_id' => $customer->id,
        'department_id' => $outside->id,
    ])->assertSessionHasErrors('department_id');
    expect(Quotation::query()->count())->toBe(2);
});

it('derives User Quotation Department from its own active Position and rejects request manipulation', function () {
    config(['business_data_lifecycle.quotation_department_ownership_enabled' => true]);
    $user = quotationUserWithRole('user', array_merge(quotationPermissions(), truckingSourcePermissions()), 'SALES');
    $customer = quotationCustomer('User Department Customer');
    $source = quotationTruckingSource($customer, $user);

    $this->actingAs($user)->post(route('sales.quotations.store'), [
        'source_type' => 'trucking', 'source_id' => $source->id, 'customer_id' => $customer->id,
    ])->assertRedirect();
    $quotation = Quotation::query()->firstOrFail();
    $sales = quotationDepartment('SALES');
    expect((int) $quotation->department_id)->toBe((int) $sales->id);

    $this->actingAs($user)->post(route('sales.quotations.store'), [
        'source_type' => 'trucking', 'source_id' => $source->id, 'customer_id' => $customer->id,
        'department_id' => 999999,
    ])->assertSessionHasErrors('department_id');
    expect(Quotation::query()->count())->toBe(1);
});

it('assigns Department ownership to Trading sourced Quotation without changing its price snapshot', function () {
    config(['business_data_lifecycle.quotation_department_ownership_enabled' => true]);
    $sales = quotationDepartment('SALES');
    $creator = quotationUser(array_merge(quotationPermissions(), tradingSourcePermissions()), 'SALES');
    $customer = quotationCustomer('Trading Department Customer');
    $source = quotationTradingSource($customer, $creator);
    $superAdmin = quotationUserWithRole('super_admin', array_merge(quotationPermissions(), tradingSourcePermissions()));

    $this->actingAs($superAdmin)->post(route('sales.quotations.store'), [
        'source_type' => 'trading', 'source_id' => $source->id, 'customer_id' => $customer->id,
        'department_id' => $sales->id,
    ])->assertRedirect();

    $quotation = Quotation::query()->firstOrFail();
    expect((int) $quotation->department_id)->toBe((int) $sales->id)
        ->and($quotation->trading_calculation_id)->toBe($source->id)
        ->and($quotation->trucking_calculation_id)->toBeNull()
        ->and($quotation->total_amount)->toBe('250000.00');
});

it('rejects quotation assignment when source ownership cannot be validated or conflicts with the selected Department', function () {
    config(['business_data_lifecycle.quotation_department_ownership_enabled' => true]);
    $sales = quotationDepartment('SALES');
    $operationsCreator = quotationUser(array_merge(quotationPermissions(), truckingSourcePermissions()), 'OPS');
    $customer = quotationCustomer('Mismatch Customer');
    $source = quotationTruckingSource($customer, $operationsCreator);
    $superAdmin = quotationUserWithRole('super_admin', array_merge(quotationPermissions(), truckingSourcePermissions()));

    $this->actingAs($superAdmin)->post(route('sales.quotations.store'), [
        'source_type' => 'trucking', 'source_id' => $source->id, 'customer_id' => $customer->id,
        'department_id' => $sales->id,
    ])->assertSessionHasErrors('source_id');
    expect(Quotation::query()->count())->toBe(0);
});

it('shares Quotation by stored Department after creator Department changes and keeps lifecycle capability separate', function () {
    config(['business_data_lifecycle.quotation_department_ownership_enabled' => true]);
    $creator = quotationUserWithRole('user', array_merge(quotationPermissions(), truckingSourcePermissions()), 'SALES');
    $customer = quotationCustomer('Stable Ownership Customer');
    $source = quotationTruckingSource($customer, $creator);
    $this->actingAs($creator)->post(route('sales.quotations.store'), [
        'source_type' => 'trucking', 'source_id' => $source->id, 'customer_id' => $customer->id,
    ])->assertRedirect();
    $quotation = Quotation::query()->firstOrFail();
    $sales = quotationDepartment('SALES');
    $operations = quotationDepartment('OPS');
    $newPosition = $operations->positions()->create(['name' => 'Moved User', 'code' => 'MOVED-'.uniqid(), 'is_active' => true]);
    $creator->forceFill(['position_id' => $newPosition->id])->save();

    $reader = quotationUser(array_merge(quotationPermissions(), ['quotations.delete', 'quotations.restore']), 'SALES');
    config(['business_data_lifecycle.enabled' => true]);
    $this->actingAs($reader)->get(route('sales.quotations.index'))
        ->assertOk()->assertInertia(fn ($page) => $page->has('quotations.data', 1)
        ->where('quotations.data.0.department', $sales->name));
    $this->actingAs($reader)->get(route('sales.quotations.show', $quotation))->assertOk()
        ->assertInertia(fn ($page) => $page->where('quotation.department', $sales->name)->where('quotation.sensitive_details', false));
    expect($reader->can('delete', $quotation))->toBeFalse()
        ->and($reader->can('restore', $quotation))->toBeFalse();
    expect(fn () => $quotation->forceFill(['department_id' => $operations->id])->save())
        ->toThrow(ValidationException::class);
    expect((int) $quotation->fresh()->department_id)->toBe((int) $sales->id);
});

it('denies shared read when stored Quotation Department is outside the Admin scope and does not share null legacy rows', function () {
    config(['business_data_lifecycle.quotation_department_ownership_enabled' => true]);
    $creator = quotationUser(array_merge(quotationPermissions(), truckingSourcePermissions()), 'SALES');
    $customer = quotationCustomer('Scoped Read Customer');
    $salesQuotation = quotationDraft($creator, $customer);
    $outsideCreator = quotationUser(array_merge(quotationPermissions(), truckingSourcePermissions()), 'OPS');
    $outsideQuotation = quotationDraft($outsideCreator, quotationCustomer('Outside Ownership Customer'));
    $admin = quotationUserWithRole('admin', quotationPermissions(), 'SALES');

    $this->actingAs($admin)->get(route('sales.quotations.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('quotations.data', 1)
            ->where('quotations.data.0.customer', 'Scoped Read Customer'));

    $legacyUser = quotationUser(array_merge(quotationPermissions(), ['trucking_calculations.view', 'trucking_calculations.create']), 'SALES');
    $legacy = quotationDraft($legacyUser, quotationCustomer('Historical Null Customer'), false);
    $this->actingAs($legacyUser)->get(route('sales.quotations.show', $legacy))->assertOk();
    $reader = quotationUser(quotationPermissions(), 'SALES');
    $this->actingAs($reader)->get(route('sales.quotations.show', $legacy))->assertForbidden();
    expect((int) $salesQuotation->department_id)->toBe((int) quotationDepartment('SALES')->id);
});

it('assigns historical Department only with separate permission, matching source, no dependencies, and an audit entry', function () {
    config(['business_data_lifecycle.quotation_department_ownership_enabled' => true]);
    $sales = quotationDepartment('SALES');
    $creator = quotationUser(array_merge(quotationPermissions(), truckingSourcePermissions()), 'SALES');
    $quotation = quotationDraft($creator, quotationCustomer('Historical Assignment Customer'), false);
    $superAdmin = quotationUserWithRole('super_admin', array_merge(quotationPermissions(), ['quotations.assign_historical_department']));
    config(['business_data_lifecycle.enabled' => true]);

    $this->actingAs($superAdmin)->get(route('sales.quotations.show', $quotation))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canAssignHistoricalDepartment', true)
            ->has('assignmentDepartments', 1)
            ->where('assignmentDepartments.0.code', 'SALES'));

    $this->actingAs($superAdmin)->patch(route('sales.quotations.assign-department', $quotation), [
        'department_id' => $sales->id,
        'evidence_reference' => 'FREE-TEXT-IS-NOT-PROOF',
        'evidence_type' => 'source_calculation',
        'reason' => 'Free text saja tidak membuktikan ownership.',
    ])->assertSessionHasErrors('evidence_reference');

    $this->actingAs($superAdmin)->patch(route('sales.quotations.assign-department', $quotation), [
        'department_id' => $sales->id,
        'evidence_reference' => $quotation->truckingCalculation->calculation_uuid,
        'evidence_type' => 'source_calculation',
        'reason' => 'Department tercatat pada dokumen transaksi sumber.',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect((int) $quotation->fresh()->department_id)->toBe((int) $sales->id)
        ->and(AuditLog::query()->where('action', 'quotation.department_assigned')->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'quotation.department_assigned')->firstOrFail()->new_values)->toMatchArray([
            'department_id' => $sales->id,
            'evidence_reference' => $quotation->truckingCalculation->calculation_uuid,
        ]);
});

it('does not offer historical Department assignment when the source calculation Department is unverified', function () {
    config(['business_data_lifecycle.quotation_department_ownership_enabled' => true, 'business_data_lifecycle.enabled' => true]);
    quotationDepartment('SALES');
    $creator = quotationUser(array_merge(quotationPermissions(), truckingSourcePermissions()));
    $quotation = quotationDraft($creator, quotationCustomer('Unverified Historical Source'), false);
    $superAdmin = quotationUserWithRole('super_admin', array_merge(quotationPermissions(), ['quotations.assign_historical_department']));

    $this->actingAs($superAdmin)->get(route('sales.quotations.show', $quotation))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canAssignHistoricalDepartment', false));

    $this->actingAs($superAdmin)->patch(route('sales.quotations.assign-department', $quotation), [
        'department_id' => quotationDepartment('SALES')->id,
        'evidence_reference' => 'ARCHIVE-REVIEWED-001',
        'evidence_type' => 'external_document',
        'manual_review_confirmed' => true,
        'reason' => 'Sumber kalkulasi belum memiliki Department yang tervalidasi.',
    ])->assertForbidden();

    expect($quotation->fresh()->department_id)->toBeNull();
});

it('requires explicit manual review for external historical evidence and records the evidence type', function () {
    config(['business_data_lifecycle.quotation_department_ownership_enabled' => true, 'business_data_lifecycle.enabled' => true]);
    $sales = quotationDepartment('SALES');
    $creator = quotationUser(array_merge(quotationPermissions(), truckingSourcePermissions()), 'SALES');
    $quotation = quotationDraft($creator, quotationCustomer('External Evidence Customer'), false);
    $reviewer = quotationUserWithRole('super_admin', array_merge(quotationPermissions(), ['quotations.assign_historical_department']));

    $this->actingAs($reviewer)->patch(route('sales.quotations.assign-department', $quotation), [
        'department_id' => $sales->id,
        'evidence_reference' => 'SALES-ARCHIVE-VERIFIED-01',
        'evidence_type' => 'external_document',
        'reason' => 'Referensi arsip ditinjau oleh actor yang berwenang.',
    ])->assertSessionHasErrors('manual_review_confirmed');

    $this->actingAs($reviewer)->patch(route('sales.quotations.assign-department', $quotation), [
        'department_id' => $sales->id,
        'evidence_reference' => 'SALES-ARCHIVE-VERIFIED-01',
        'evidence_type' => 'external_document',
        'manual_review_confirmed' => true,
        'reason' => 'Referensi arsip ditinjau oleh actor yang berwenang.',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect(AuditLog::query()->where('action', 'quotation.department_assigned')->firstOrFail()->new_values['evidence_type'])->toBe('external_document');
});

it('denies historical Department assignment without permission or when source Department conflicts', function () {
    config(['business_data_lifecycle.quotation_department_ownership_enabled' => true]);
    $creator = quotationUser(array_merge(quotationPermissions(), truckingSourcePermissions()), 'OPS');
    $quotation = quotationDraft($creator, quotationCustomer('Historical Mismatch Customer'), false);
    $sales = quotationDepartment('SALES');
    $superAdmin = quotationUserWithRole('super_admin', quotationPermissions());
    config(['business_data_lifecycle.enabled' => true]);

    $this->actingAs($superAdmin)->patch(route('sales.quotations.assign-department', $quotation), [
        'department_id' => $sales->id,
        'evidence_reference' => 'UNVERIFIED-REF',
        'reason' => 'Mismatch harus ditolak.',
    ])->assertForbidden();
    expect($quotation->fresh()->department_id)->toBeNull()
        ->and(AuditLog::query()->where('action', 'quotation.department_assigned')->count())->toBe(0);
});

it('rejects historical Department assignment for a released quotation', function () {
    config(['business_data_lifecycle.quotation_department_ownership_enabled' => true]);
    $creator = quotationUser(array_merge(quotationPermissions(), truckingSourcePermissions()), 'SALES');
    $quotation = quotationDraft($creator, quotationCustomer('Released Historical Customer'), false);
    $quotation->forceFill(['status' => 'released', 'released_at' => now(), 'released_by' => $creator->id])->save();
    $sales = quotationDepartment('SALES');
    $superAdmin = quotationUserWithRole('super_admin', array_merge(quotationPermissions(), ['quotations.assign_historical_department']));
    config(['business_data_lifecycle.enabled' => true]);

    $this->actingAs($superAdmin)->patch(route('sales.quotations.assign-department', $quotation), [
        'department_id' => $sales->id,
        'evidence_reference' => 'BUSINESS-DOC-2026-RELEASED',
        'reason' => 'Dokumen telah dirilis.',
    ])->assertForbidden();
    expect($quotation->fresh()->department_id)->toBeNull()
        ->and(AuditLog::query()->where('action', 'quotation.department_assigned')->count())->toBe(0);
});

it('preserves stored Department visibility after the creator is deactivated or soft-deleted', function () {
    config(['business_data_lifecycle.quotation_department_ownership_enabled' => true]);
    $sales = quotationDepartment('SALES');
    $firstCreator = quotationUserWithRole('user', array_merge(quotationPermissions(), truckingSourcePermissions()), 'SALES');
    $firstCustomer = quotationCustomer('Inactive Creator Customer');
    $firstSource = quotationTruckingSource($firstCustomer, $firstCreator);
    $this->actingAs($firstCreator)->post(route('sales.quotations.store'), [
        'source_type' => 'trucking', 'source_id' => $firstSource->id, 'customer_id' => $firstCustomer->id,
    ])->assertRedirect();
    $firstCreator->forceFill(['is_active' => false])->save();

    $secondCreator = quotationUserWithRole('user', array_merge(quotationPermissions(), truckingSourcePermissions()), 'SALES');
    $secondCustomer = quotationCustomer('Deleted Creator Customer');
    $secondSource = quotationTruckingSource($secondCustomer, $secondCreator);
    $this->actingAs($secondCreator)->post(route('sales.quotations.store'), [
        'source_type' => 'trucking', 'source_id' => $secondSource->id, 'customer_id' => $secondCustomer->id,
    ])->assertRedirect();
    $secondCreator->delete();

    $reader = quotationUser(quotationPermissions(), 'SALES');
    $this->actingAs($reader)->get(route('sales.quotations.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('quotations.data', 2));
    expect(Quotation::query()->whereIn('customer_id', [$firstCustomer->id, $secondCustomer->id])
        ->where('department_id', $sales->id)->count())->toBe(2);
});

it('limits operational Quotation reference selection to explicitly scoped Departments', function () {
    config(['business_data_lifecycle.quotation_department_ownership_enabled' => true]);
    $sales = quotationDepartment('SALES');
    $creator = quotationUser(array_merge(quotationPermissions(), truckingSourcePermissions()), 'SALES');
    $quotation = quotationDraft($creator, quotationCustomer('Operational Reference Customer'));
    $quotation->forceFill(['department_id' => $sales->id, 'status' => 'released', 'released_at' => now(), 'released_by' => $creator->id])->save();

    $operationalUser = quotationUserWithRole(
        'user',
        ['operational_schedules.create', 'operational_schedules.quotation_reference', 'fleet_units.view'],
        'OPS',
        ['operational'],
    );
    $authorization = app(OperationalScheduleAuthorization::class);

    expect($authorization->canReferenceQuotation($operationalUser))->toBeTrue()
        ->and($authorization->quotationReferenceQuery($operationalUser)->whereKey($quotation->id)->exists())->toBeTrue()
        ->and($authorization->canViewQuotationReference($operationalUser, $quotation))->toBeTrue();
});

it('shares quotation read access only within a validated Sales department and hides internal snapshots', function () {
    $creator = quotationUser(array_merge(quotationPermissions(), quotationReleasePermissions()), 'SALES');
    $quotation = quotationDraft($creator, quotationCustomer('Shared Customer'));
    $sameDepartmentReader = quotationUser(array_merge(quotationPermissions(), quotationReleasePermissions(), ['quotations.delete', 'quotations.restore']), 'SALES');
    config(['business_data_lifecycle.enabled' => true]);

    $this->actingAs($sameDepartmentReader)->get(route('sales.quotations.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('quotations.data', 1)
            ->where('quotations.data.0.customer', 'Shared Customer')
            ->missing('quotations.data.0.source_calculation_uuid')
            ->missing('quotations.data.0.created_by'));

    $this->actingAs($sameDepartmentReader)->get(route('sales.quotations.show', $quotation))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('quotation.sensitive_details', false)
            ->where('quotation.customer', 'Shared Customer')
            ->missing('quotation.source_calculation_uuid')
            ->missing('quotation.source_snapshot')
            ->missing('quotation.price_snapshot')
            ->where('canRelease', false));
    $source = TruckingCalculation::query()->where('created_by', $creator->id)->firstOrFail();
    $this->actingAs($sameDepartmentReader)->get(route('sales.trucking.show', $source))->assertForbidden();
    $this->actingAs($sameDepartmentReader)->get(route('sales.quotations.index', ['search' => 'internal-source-uuid']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('quotations.data', 0));

    $this->actingAs($sameDepartmentReader)->post(route('sales.quotations.release', $quotation))->assertForbidden();
    expect($sameDepartmentReader->can('update', $quotation))->toBeFalse()
        ->and($sameDepartmentReader->can('delete', $quotation))->toBeFalse()
        ->and($sameDepartmentReader->can('restore', $quotation))->toBeFalse();

    $outsideDepartment = quotationUser(array_merge(quotationPermissions(), quotationReleasePermissions()), 'OPS');
    $this->actingAs($outsideDepartment)->get(route('sales.quotations.index'))->assertForbidden();
    $this->actingAs($outsideDepartment)->get(route('sales.quotations.show', $quotation))->assertForbidden();
});

it('does not share a quotation when its creator has no validated active Sales department', function () {
    $unassignedCreator = quotationUser(array_merge(quotationPermissions(), quotationReleasePermissions()));
    $quotation = quotationDraft($unassignedCreator, quotationCustomer('Unassigned Customer'));
    $salesReader = quotationUser(quotationPermissions(), 'SALES');

    $this->actingAs($salesReader)->get(route('sales.quotations.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('quotations.data', 0));
    $this->actingAs($salesReader)->get(route('sales.quotations.show', $quotation))->assertForbidden();
});

it('keeps Admin quotation visibility inside validated Sales creator records', function () {
    $unassignedCreator = quotationUser(array_merge(quotationPermissions(), quotationReleasePermissions()));
    $unassigned = quotationDraft($unassignedCreator, quotationCustomer('Unassigned Admin Customer'));
    $salesCreator = quotationUser(quotationPermissions(), 'SALES');
    $salesQuotation = quotationDraft($salesCreator, quotationCustomer('Assigned Admin Customer'));

    $sales = quotationDepartment('SALES');
    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->attach(Role::query()->where('slug', 'admin')->firstOrFail()->id);
    $admin->configureModuleAccess(['sales']);
    $admin->departmentAccessScopes()->sync([$sales->id]);

    $this->actingAs($admin)->get(route('sales.quotations.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('quotations.data', 1)
            ->where('quotations.data.0.customer', 'Assigned Admin Customer'));
    $this->actingAs($admin)->get(route('sales.quotations.show', $unassigned))->assertForbidden();
    $this->actingAs($admin)->get(route('sales.quotations.show', $salesQuotation))->assertOk();
});

function truckingSourcePermissions(): array
{
    return ['trucking_calculations.view', 'trucking_calculations.create'];
}

it('hides invalid historical Trucking calculations and rejects direct Quotation requests for them', function () {
    $permissions = array_merge(quotationPermissions(), truckingSourcePermissions());
    $actor = quotationUserWithRole('super_admin', $permissions);
    $customer = quotationCustomer('Invalid Trucking Source Customer');
    $source = quotationTruckingSource($customer, $actor, [
        'total_capital' => '0.00',
        'selling_price' => '0.00',
        'result_snapshot' => ['selling_price' => '0.00'],
    ]);

    $this->actingAs($actor)->get(route('sales.quotations.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('truckingSources', []));
    $this->actingAs($actor)->post(route('sales.quotations.store'), [
        'source_type' => 'trucking', 'source_id' => $source->id, 'customer_id' => $customer->id,
        ...(config('business_data_lifecycle.quotation_department_ownership_enabled')
            ? ['department_id' => quotationDepartment('SALES')->id]
            : []),
    ])->assertSessionHasErrors('source_id');

    expect(Quotation::query()->count())->toBe(0);
});

it('creates a draft from an accessible trading snapshot without recalculating its price', function () {
    $permissions = array_merge(quotationPermissions(), tradingSourcePermissions());
    $actor = quotationUser($permissions, 'SALES');
    $customer = quotationCustomer();
    $source = quotationTradingSource($customer, $actor);

    $this->actingAs($actor)->post(route('sales.quotations.store'), [
        'source_type' => 'trading',
        'source_id' => $source->id,
        'customer_id' => $customer->id,
        'title' => 'Draft penawaran barang',
    ])->assertRedirect();

    $quotation = Quotation::query()->firstOrFail();
    expect($quotation->status)->toBe('draft')
        ->and($quotation->customer_id)->toBe($customer->id)
        ->and($quotation->trading_calculation_id)->toBe($source->id)
        ->and($quotation->total_amount)->toBe('250000.00')
        ->and($quotation->price_snapshot['markup_percent'])->toBe('25.0000')
        ->and($quotation->source_snapshot['items_snapshot']['items'][0]['line_total'])->toBe('200000.00')
        ->and(AuditLog::query()->where('action', 'quotation.created')->count())->toBe(1);
});

it('creates a draft from a trucking snapshot and preserves its price snapshot', function () {
    $actor = quotationUser(array_merge(quotationPermissions(), truckingSourcePermissions()), 'SALES');
    $customer = quotationCustomer('Customer Trucking');
    $source = quotationTruckingSource($customer, $actor);

    $this->actingAs($actor)->post(route('sales.quotations.store'), [
        'source_type' => 'trucking',
        'source_id' => $source->id,
        'customer_id' => $customer->id,
    ])->assertRedirect();

    $quotation = Quotation::query()->firstOrFail();
    expect($quotation->trucking_calculation_id)->toBe($source->id)
        ->and($quotation->trading_calculation_id)->toBeNull()
        ->and($quotation->total_amount)->toBe('150000.00')
        ->and($quotation->price_snapshot['markup_percent'])->toBe('50.0000')
        ->and($quotation->source_snapshot['cost_breakdown_snapshot']['items'][0]['line_total'])->toBe('100000.00');
});

it('releases a trading quotation once and records actor time and the exact state transition', function () {
    $actor = quotationUser(array_merge(quotationPermissions(), tradingSourcePermissions(), ['quotations.release']), 'SALES');
    $customer = quotationCustomer('Release Trading Customer');
    $source = quotationTradingSource($customer, $actor);

    $this->actingAs($actor)->post(route('sales.quotations.store'), [
        'source_type' => 'trading',
        'source_id' => $source->id,
        'customer_id' => $customer->id,
        'title' => 'Trading release draft',
    ])->assertRedirect();

    $quotation = Quotation::query()->firstOrFail();
    expect($quotation->status)->toBe('draft');

    $this->actingAs($actor)->get(route('sales.quotations.show', $quotation))
        ->assertInertia(fn ($page) => $page->where('canRelease', true)
            ->where('quotation.status', 'draft')
            ->where('quotation.released_at', null));

    $this->actingAs($actor)->post(route('sales.quotations.release', $quotation))
        ->assertRedirect(route('sales.quotations.show', $quotation));

    $quotation->refresh();
    $this->actingAs($actor)->get(route('sales.quotations.show', $quotation))
        ->assertInertia(fn ($page) => $page->where('canRelease', true)
            ->where('quotation.status', 'released')
            ->where('quotation.released_by', $actor->name));
    $audit = AuditLog::query()->where('action', 'quotation.released')->firstOrFail();
    expect($quotation->status)->toBe('released')
        ->and($quotation->released_by)->toBe($actor->id)
        ->and($quotation->released_at)->not->toBeNull()
        ->and($audit->actor_id)->toBe($actor->id)
        ->and($audit->subject_id)->toBe($quotation->id)
        ->and($audit->old_values)->toBe(['status' => 'draft'])
        ->and($audit->new_values['quotation_id'])->toBe($quotation->id)
        ->and($audit->new_values['status'])->toBe('released')
        ->and($audit->new_values['released_at'])->toBe($quotation->released_at->toISOString());

    $countsBeforeRepeat = [
        'release_audit' => AuditLog::query()->where('action', 'quotation.released')->count(),
        'customer_pos' => DB::table('customer_purchase_orders')->count(),
        'purchase_requests' => DB::table('purchase_requests')->count(),
        'vendor_purchase_orders' => DB::table('vendor_purchase_orders')->count(),
        'schedules' => DB::table('operational_schedules')->count(),
        'customer_invoices' => DB::table('customer_invoices')->count(),
    ];
    expect($countsBeforeRepeat['customer_pos'])->toBe(0)
        ->and($countsBeforeRepeat['purchase_requests'])->toBe(0)
        ->and($countsBeforeRepeat['vendor_purchase_orders'])->toBe(0)
        ->and($countsBeforeRepeat['schedules'])->toBe(0)
        ->and($countsBeforeRepeat['customer_invoices'])->toBe(0);

    $this->actingAs($actor)->post(route('sales.quotations.release', $quotation))
        ->assertRedirect(route('sales.quotations.show', $quotation));

    expect(AuditLog::query()->where('action', 'quotation.released')->count())->toBe($countsBeforeRepeat['release_audit'])
        ->and(DB::table('customer_purchase_orders')->count())->toBe($countsBeforeRepeat['customer_pos'])
        ->and(DB::table('purchase_requests')->count())->toBe($countsBeforeRepeat['purchase_requests'])
        ->and(DB::table('vendor_purchase_orders')->count())->toBe($countsBeforeRepeat['vendor_purchase_orders'])
        ->and(DB::table('operational_schedules')->count())->toBe($countsBeforeRepeat['schedules'])
        ->and(DB::table('customer_invoices')->count())->toBe($countsBeforeRepeat['customer_invoices']);
});

it('uses seeded Admin Sales release grants within Department Scope and denies User release even with an accidental grant', function (): void {
    $customer = quotationCustomer('Default Grant Release Customer');
    $owner = quotationUser(array_merge(quotationPermissions(), tradingSourcePermissions()), 'SALES');
    $source = quotationTradingSource($customer, $owner);
    $this->actingAs($owner)->post(route('sales.quotations.store'), [
        'source_type' => 'trading', 'source_id' => $source->id, 'customer_id' => $customer->id,
    ])->assertRedirect()->assertSessionHasNoErrors();
    $quotation = Quotation::query()->where('created_by', $owner->id)->firstOrFail();
    $admin = quotationUserWithRole('admin', [], 'SALES');
    expect($admin->hasPermission('quotations.release'))->toBeTrue();
    $this->actingAs($admin)->post(route('sales.quotations.release', $quotation))->assertRedirect();
    expect($quotation->fresh()->status)->toBe('released')
        ->and(AuditLog::query()->where('action', 'quotation.released')->where('actor_id', $admin->id)->exists())->toBeTrue();

    $outOfScopeAdmin = quotationUserWithRole('admin', [], 'OPS');
    $this->actingAs($outOfScopeAdmin)->post(route('sales.quotations.release', $quotation))->assertForbidden();

    $user = quotationUserWithRole('user', [], 'SALES');
    Role::query()->where('slug', 'user')->firstOrFail()->permissions()->syncWithoutDetaching(
        Permission::query()->where('slug', 'quotations.release')->pluck('id'),
    );
    $userSource = quotationTradingSource($customer, $user);
    $this->actingAs($user)->post(route('sales.quotations.store'), [
        'source_type' => 'trading', 'source_id' => $userSource->id, 'customer_id' => $customer->id,
    ])->assertRedirect();
    $userQuotation = Quotation::query()->where('created_by', $user->id)->firstOrFail();
    expect($user->fresh()->hasPermission('quotations.release'))->toBeTrue();
    $this->actingAs($user)->post(route('sales.quotations.release', $userQuotation))->assertForbidden();
    expect($userQuotation->fresh()->status)->toBe('draft')
        ->and(AuditLog::query()->where('action', 'quotation.released')->where('subject_id', $userQuotation->id)->exists())->toBeFalse();
});

it('releases a trucking quotation without changing its snapshot or creating a Customer PO', function () {
    $actor = quotationUser(array_merge(quotationPermissions(), truckingSourcePermissions(), ['quotations.release']), 'SALES');
    $customer = quotationCustomer('Release Trucking Customer');
    $source = quotationTruckingSource($customer, $actor);

    $this->actingAs($actor)->post(route('sales.quotations.store'), [
        'source_type' => 'trucking',
        'source_id' => $source->id,
        'customer_id' => $customer->id,
        'title' => 'Trucking release draft',
    ])->assertRedirect();

    $quotation = Quotation::query()->firstOrFail();
    $snapshot = $quotation->price_snapshot;
    $this->actingAs($actor)->post(route('sales.quotations.release', $quotation))->assertRedirect();

    expect($quotation->refresh()->status)->toBe('released')
        ->and($quotation->price_snapshot)->toBe($snapshot)
        ->and(DB::table('customer_purchase_orders')->count())->toBe(0)
        ->and(DB::table('customer_purchase_order_quotation')->count())->toBe(0);
});

it('denies release without the dedicated permission and outside the existing Sales ownership scope', function () {
    $owner = quotationUser(array_merge(quotationPermissions(), tradingSourcePermissions(), ['quotations.release']), 'SALES');
    $customer = quotationCustomer('Scoped Release Customer');
    $source = quotationTradingSource($customer, $owner);

    $this->actingAs($owner)->post(route('sales.quotations.store'), [
        'source_type' => 'trading', 'source_id' => $source->id, 'customer_id' => $customer->id,
    ])->assertRedirect();
    $quotation = Quotation::query()->firstOrFail();

    $withoutRelease = quotationUser(array_merge(quotationPermissions(), tradingSourcePermissions()), 'SALES');
    $withoutReleaseSource = quotationTradingSource($customer, $withoutRelease);
    $this->actingAs($withoutRelease)->post(route('sales.quotations.store'), [
        'source_type' => 'trading',
        'source_id' => $withoutReleaseSource->id,
        'customer_id' => $customer->id,
    ])->assertRedirect();
    $withoutReleaseQuotation = Quotation::query()->where('created_by', $withoutRelease->id)->firstOrFail();
    $this->actingAs($withoutRelease)->get(route('sales.quotations.show', $withoutReleaseQuotation))
        ->assertInertia(fn ($page) => $page->where('canRelease', false));
    $this->actingAs($withoutRelease)->post(route('sales.quotations.release', $withoutReleaseQuotation))->assertForbidden();

    $wrongDepartment = quotationUser(quotationReleasePermissions(), 'OPS');
    $this->actingAs($wrongDepartment)->post(route('sales.quotations.release', $quotation))->assertForbidden();

    $otherSalesUser = quotationUser(quotationReleasePermissions(), 'SALES');
    $this->actingAs($otherSalesUser)->post(route('sales.quotations.release', $quotation))->assertForbidden();

    expect($quotation->refresh()->status)->toBe('draft')
        ->and(AuditLog::query()->where('action', 'quotation.released')->count())->toBe(0);
});

it('requires an explicit release grant for Super Admin as well', function () {
    $owner = quotationUser(array_merge(quotationPermissions(), tradingSourcePermissions(), ['quotations.release']), 'SALES');
    $customer = quotationCustomer('Super Admin Release Scope');
    $source = quotationTradingSource($customer, $owner);
    $this->actingAs($owner)->post(route('sales.quotations.store'), [
        'source_type' => 'trading', 'source_id' => $source->id, 'customer_id' => $customer->id,
    ])->assertRedirect();
    $quotation = Quotation::query()->firstOrFail();

    $superAdmin = User::factory()->create(['is_active' => true]);
    $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $superAdmin->roles()->attach($role->id);
    $role->permissions()->detach(Permission::query()->where('slug', 'quotations.release')->value('id'));

    $this->actingAs($superAdmin)
        ->post(route('sales.quotations.release', $quotation))
        ->assertForbidden();

    expect($quotation->refresh()->status)->toBe('draft')
        ->and(AuditLog::query()->where('action', 'quotation.released')->count())->toBe(0);
});

it('rejects release of a quotation in a state other than draft without auditing', function () {
    $actor = quotationUser(array_merge(quotationPermissions(), ['quotations.release']), 'SALES');
    $customer = quotationCustomer('Invalid State Customer');
    $source = quotationTruckingSource($customer, $actor);
    $quotation = Quotation::query()->create([
        'quotation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'trading_calculation_id' => null,
        'trucking_calculation_id' => $source->id,
        'created_by' => $actor->id,
        'status' => 'sent',
        'currency' => 'IDR',
        'customer_snapshot' => ['customer_id' => $customer->id, 'name' => $customer->name],
        'source_snapshot' => ['type' => 'trucking', 'calculation_uuid' => (string) Str::uuid()],
        'price_snapshot' => ['total_amount' => '100.00'],
        'total_amount' => '100.00',
    ]);

    $this->actingAs($actor)
        ->from(route('sales.quotations.show', $quotation))
        ->post(route('sales.quotations.release', $quotation))
        ->assertRedirect(route('sales.quotations.show', $quotation))
        ->assertSessionHasErrors('quotation');

    expect($quotation->refresh()->status)->toBe('sent')
        ->and($quotation->released_at)->toBeNull()
        ->and(AuditLog::query()->where('action', 'quotation.released')->count())->toBe(0);
});

it('rejects a customer that differs from the source calculation customer', function () {
    $actor = quotationUser(array_merge(quotationPermissions(), tradingSourcePermissions()), 'SALES');
    $sourceCustomer = quotationCustomer('Source Customer');
    $differentCustomer = quotationCustomer('Different Customer');
    $source = quotationTradingSource($sourceCustomer, $actor);

    $this->actingAs($actor)->post(route('sales.quotations.store'), [
        'source_type' => 'trading',
        'source_id' => $source->id,
        'customer_id' => $differentCustomer->id,
    ])->assertSessionHasErrors('customer_id');

    expect(Quotation::query()->count())->toBe(0);
});

it('denies creating a quotation from another sales user source', function () {
    $permissions = array_merge(quotationPermissions(), tradingSourcePermissions());
    $owner = quotationUser($permissions, 'SALES');
    $otherSalesUser = quotationUser($permissions, 'SALES');
    $customer = quotationCustomer('Scoped Source Customer');
    $source = quotationTradingSource($customer, $owner);

    $this->actingAs($otherSalesUser)->post(route('sales.quotations.store'), [
        'source_type' => 'trading',
        'source_id' => $source->id,
        'customer_id' => $customer->id,
    ])->assertForbidden();
});

it('denies access without quotation permission and without source permission', function () {
    $noQuotationPermission = quotationUser(array_merge(tradingSourcePermissions()), 'SALES');
    $owner = quotationUser(array_merge(quotationPermissions(), tradingSourcePermissions()), 'SALES');
    $customer = quotationCustomer('Permission Customer');
    $customer = quotationCustomer('Permission Customer');
    $source = quotationTradingSource($customer, $owner);

    $this->actingAs($noQuotationPermission)->get(route('sales.quotations.index'))->assertForbidden();

    $quotationOnly = quotationUser(quotationPermissions(), 'SALES');
    $this->actingAs($quotationOnly)->post(route('sales.quotations.store'), [
        'source_type' => 'trading',
        'source_id' => $source->id,
        'customer_id' => $customer->id,
    ])->assertForbidden();
});

it('makes Quotation visible to Super Admin through its explicit role permission', function () {
    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->attach(Role::query()->where('slug', 'super_admin')->value('id'));

    $this->actingAs($admin)->get(route('sales.quotations.index'))->assertOk();
});

it('lists with search and pagination and returns quotation detail snapshot', function () {
    $permissions = array_merge(quotationPermissions(), truckingSourcePermissions());
    $actor = quotationUser($permissions, 'SALES');
    $customer = quotationCustomer('Searchable Northwind');
    $source = quotationTruckingSource($customer, $actor);
    $this->actingAs($actor)->post(route('sales.quotations.store'), [
        'source_type' => 'trucking',
        'source_id' => $source->id,
        'customer_id' => $customer->id,
    ]);
    $quotation = Quotation::query()->firstOrFail();

    $this->actingAs($actor)->get(route('sales.quotations.index', ['search' => 'Northwind']))
        ->assertOk()->assertInertia(fn ($page) => $page->has('quotations.data', 1));
    $this->actingAs($actor)->get(route('sales.quotations.show', $quotation))
        ->assertOk()->assertInertia(fn ($page) => $page->where('quotation.status', 'draft')
        ->where('quotation.price_snapshot.total_amount', '150000.00'));
});

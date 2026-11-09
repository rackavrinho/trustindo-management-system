<?php

use App\Models\AuditLog;
use App\Models\BankMovementReference;
use App\Models\CompanyBankAccount;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function movementReferenceActor(array $permissions, string $department = 'ACC'): User
{
    $dept = Department::query()->firstOrCreate(['code' => $department], ['name' => $department, 'is_active' => true]);
    $position = $dept->positions()->create(['name' => 'Movement recorder', 'code' => 'MR-'.Str::random(8), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'position_id' => $position->id]);
    $role = Role::query()->create(['name' => 'Movement test role '.Str::random(5), 'slug' => 'move_'.Str::lower(Str::random(12))]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function movementReferenceAccount(User $actor, string $currency = 'IDR'): CompanyBankAccount
{
    $department = $actor->position()->firstOrFail()->department()->firstOrFail();

    return CompanyBankAccount::query()->create([
        'account_uuid' => (string) Str::uuid(),
        'bank_name' => 'Bank Test',
        'account_holder' => 'Trustindo Test',
        'account_number_encrypted' => Crypt::encryptString('123456789012'),
        'account_number_fingerprint' => hash('sha256', (string) Str::uuid()),
        'account_number_last4' => '9012',
        'currency' => $currency,
        'status' => 'active',
        'created_by' => $actor->id,
        'created_department_id' => $department->id,
        'created_department_name_snapshot' => $department->name,
        'created_department_code_snapshot' => $department->code,
    ]);
}

function movementReferencePayload(CompanyBankAccount $account, array $overrides = []): array
{
    return array_replace([
        'company_bank_account_id' => $account->id,
        'transaction_date' => '2026-11-09',
        'direction' => 'outflow',
        'amount' => '123456789012345.67',
        'transaction_reference' => 'REF-SECRET-992',
        'source_description' => 'Pencatatan berdasarkan dokumen sumber internal',
    ], $overrides);
}

it('creates a manual reference with account currency and immutable unverified statuses', function () {
    $actor = movementReferenceActor(['reconciliation.view', 'reconciliation.create', 'accounting_accounts.view']);
    $account = movementReferenceAccount($actor, 'USD');

    $this->actingAs($actor)->post(route('accounting.reconciliation.store'), movementReferencePayload($account, ['currency' => 'IDR']))
        ->assertRedirect();

    $movement = BankMovementReference::query()->firstOrFail();
    $audit = AuditLog::query()->where('action', 'bank_movement_reference.created')->firstOrFail();
    expect($movement->currency_snapshot)->toBe('USD')
        ->and($movement->amount)->toBe('123456789012345.67')
        ->and($movement->verification_status)->toBe('unverified')
        ->and($movement->matching_status)->toBe('unmatched')
        ->and($movement->account_number_last4_snapshot)->toBe('9012')
        ->and($audit->new_values)->toHaveKeys(['movement_uuid', 'verification_status', 'matching_status'])
        ->and($audit->new_values)->not->toHaveKey('amount')
        ->and($audit->new_values)->not->toHaveKey('company_bank_account_id')
        ->and($audit->new_values)->not->toHaveKey('transaction_reference')
        ->and($audit->new_values)->not->toHaveKey('source_description');

    $this->actingAs($actor)->get(route('accounting.reconciliation.show', $movement))
        ->assertOk()->assertInertia(fn ($page) => $page
        ->component('accounting/reconciliation/show')
        ->where('movement.account_number_masked', '•••• 9012')
        ->where('movement.verification_status', 'unverified')
        ->where('movement.matching_status', 'unmatched')
        ->missing('movement.account_number_last4_snapshot'));
    $this->actingAs($actor)->get(route('accounting.reconciliation.index'))
        ->assertOk()->assertInertia(fn ($page) => $page
        ->missing('movements.data.0.transaction_reference')
        ->missing('movements.data.0.source_description')
        ->where('movements.data.0.account_number_masked', '•••• 9012'));
});

it('validates positive decimal amount, date, direction, and required source description', function () {
    $actor = movementReferenceActor(['reconciliation.view', 'reconciliation.create', 'accounting_accounts.view']);
    $account = movementReferenceAccount($actor);
    foreach ([
        ['amount' => '0.00'],
        ['amount' => '-1.00'],
        ['amount' => '1.001'],
        ['transaction_date' => '09-11-2026'],
        ['direction' => 'transfer'],
        ['source_description' => ''],
    ] as $invalid) {
        $this->actingAs($actor)->post(route('accounting.reconciliation.store'), movementReferencePayload($account, $invalid))
            ->assertSessionHasErrors(array_key_first($invalid));
    }

    expect(BankMovementReference::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'bank_movement_reference.created')->count())->toBe(0);
});

it('requires explicit reconciliation and account permissions with ACC scope and requester ownership', function () {
    $owner = movementReferenceActor(['reconciliation.view', 'reconciliation.create', 'accounting_accounts.view']);
    $account = movementReferenceAccount($owner);
    $this->actingAs($owner)->post(route('accounting.reconciliation.store'), movementReferencePayload($account))->assertRedirect();
    $movement = BankMovementReference::query()->firstOrFail();

    $other = movementReferenceActor(['reconciliation.view', 'reconciliation.create', 'accounting_accounts.view']);
    $this->actingAs($other)->get(route('accounting.reconciliation.show', $movement))->assertForbidden();

    $wrongDepartment = movementReferenceActor(['reconciliation.view', 'reconciliation.create', 'accounting_accounts.view'], 'OPS');
    $this->actingAs($wrongDepartment)->get(route('accounting.reconciliation.index'))->assertForbidden();
    $this->actingAs($wrongDepartment)->post(route('accounting.reconciliation.store'), movementReferencePayload($account))->assertForbidden();

    $missingPermissions = movementReferenceActor([]);
    $this->actingAs($missingPermissions)->get(route('accounting.reconciliation.index'))->assertForbidden();
    $admin = Role::query()->where('slug', 'super_admin')->firstOrFail();
    expect($admin->permissions()->whereIn('slug', ['reconciliation.view', 'reconciliation.create'])->count())->toBe(2);
});

it('requires explicit bank-account visibility before a movement can reference an account', function () {
    $actor = movementReferenceActor(['reconciliation.view', 'reconciliation.create']);
    $accountOwner = movementReferenceActor(['accounting_accounts.view', 'accounting_accounts.create']);
    $account = movementReferenceAccount($accountOwner);

    $this->actingAs($actor)->get(route('accounting.reconciliation.create'))
        ->assertOk()->assertInertia(fn ($page) => $page->where('accounts', []));
    $this->actingAs($actor)->post(route('accounting.reconciliation.store'), movementReferencePayload($account))
        ->assertNotFound();

    expect(BankMovementReference::query()->count())->toBe(0);
});

it('supports account and date filters, search, and pagination without adding uniqueness by date and amount', function () {
    $actor = movementReferenceActor(['reconciliation.view', 'reconciliation.create', 'accounting_accounts.view']);
    $account = movementReferenceAccount($actor);
    $department = $actor->position()->firstOrFail()->department()->firstOrFail();
    for ($index = 0; $index < 16; $index++) {
        BankMovementReference::query()->create([
            'movement_uuid' => (string) Str::uuid(),
            'company_bank_account_id' => $account->id,
            'bank_name_snapshot' => $account->bank_name,
            'account_number_last4_snapshot' => $account->account_number_last4,
            'currency_snapshot' => $account->currency,
            'transaction_date' => $index < 8 ? '2026-11-09' : '2026-11-08',
            'direction' => 'outflow',
            'amount' => '50.00',
            'transaction_reference' => 'SAME-DATE-AMOUNT-'.$index,
            'source_description' => 'Fixture '.$index,
            'created_by' => $actor->id,
            'created_department_id' => $department->id,
            'created_by_name_snapshot' => $actor->name,
            'created_department_name_snapshot' => $department->name,
            'created_department_code_snapshot' => $department->code,
            'verification_status' => 'unverified',
            'matching_status' => 'unmatched',
        ]);
    }

    $this->actingAs($actor)->get(route('accounting.reconciliation.index', ['search' => 'SAME-DATE-AMOUNT-1']))
        ->assertOk()->assertInertia(fn ($page) => $page->where('movements.total', 7));
    $this->actingAs($actor)->get(route('accounting.reconciliation.index', [
        'account_id' => $account->id, 'date_from' => '2026-11-09', 'date_to' => '2026-11-09',
    ]))->assertOk()->assertInertia(fn ($page) => $page->where('movements.total', 8));
    $this->actingAs($actor)->get(route('accounting.reconciliation.index', ['page' => 2]))
        ->assertOk()->assertInertia(fn ($page) => $page->where('movements.current_page', 2)->where('movements.last_page', 2));
    $this->actingAs($actor)->get(route('accounting.reconciliation.index', ['date_from' => '2026-11-10', 'date_to' => '2026-11-09']))
        ->assertSessionHasErrors('date_to');
});

it('does not permit a database status transition to verified or matched', function () {
    $actor = movementReferenceActor(['reconciliation.view', 'reconciliation.create', 'accounting_accounts.view']);
    $account = movementReferenceAccount($actor);
    $this->actingAs($actor)->post(route('accounting.reconciliation.store'), movementReferencePayload($account))->assertRedirect();
    $movement = BankMovementReference::query()->firstOrFail();

    expect(fn () => $movement->newQuery()->whereKey($movement->id)->update(['verification_status' => 'verified']))
        ->toThrow(QueryException::class);
    expect(fn () => $movement->newQuery()->whereKey($movement->id)->update(['matching_status' => 'matched']))
        ->toThrow(QueryException::class);
});

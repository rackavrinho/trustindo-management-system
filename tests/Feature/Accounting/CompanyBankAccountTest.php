<?php

use App\Models\AuditLog;
use App\Models\CompanyBankAccount;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function accountingAccountActor(array $permissions, string $department = 'ACC'): User
{
    $dept = Department::query()->firstOrCreate(['code' => $department], ['name' => $department, 'is_active' => true]);
    $position = $dept->positions()->create(['name' => 'Account master user', 'code' => 'ACM-'.Str::random(8), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'position_id' => $position->id]);
    $role = Role::query()->create(['name' => 'Account master role '.Str::random(5), 'slug' => 'acm_'.Str::lower(Str::random(12))]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function companyBankAccountPayload(array $overrides = []): array
{
    return array_replace([
        'bank_name' => 'Bank Contoh',
        'account_holder' => 'PT Trustindo Contoh',
        'account_number' => '0012-3456 7890',
        'currency' => 'IDR',
        'status' => 'active',
    ], $overrides);
}

it('encrypts account number, masks all reads, and omits sensitive values from audit', function () {
    $actor = accountingAccountActor(['accounting_accounts.view', 'accounting_accounts.create']);
    $plainNumber = '0012-3456 7890';

    $this->actingAs($actor)->post(route('accounting.accounts.store'), companyBankAccountPayload())
        ->assertRedirect();

    $account = CompanyBankAccount::query()->firstOrFail();
    $audit = AuditLog::query()->where('action', 'accounting_account.created')->firstOrFail();
    expect($account->account_number_encrypted)->not->toBe($plainNumber)
        ->and(Crypt::decryptString($account->account_number_encrypted))->toBe($plainNumber)
        ->and($account->account_number_fingerprint)->not->toContain($plainNumber)
        ->and($account->account_number_last4)->toBe('7890')
        ->and($account->maskedAccountNumber())->toBe('•••• 7890')
        ->and($account->toArray())->not->toHaveKey('account_number_encrypted')
        ->and($account->toArray())->not->toHaveKey('account_number_fingerprint')
        ->and($audit->new_values)->toHaveKeys(['account_uuid', 'status'])
        ->and($audit->new_values)->not->toHaveKey('account_number')
        ->and($audit->new_values)->not->toHaveKey('account_holder')
        ->and($audit->new_values)->not->toHaveKey('bank_name');

    $this->actingAs($actor)->get(route('accounting.accounts.index'))
        ->assertOk()->assertInertia(fn ($page) => $page->component('accounting/accounts/index')
        ->where('accounts.data.0.account_number_masked', '•••• 7890')
        ->missing('accounts.data.0.account_number_encrypted')
        ->missing('accounts.data.0.account_number_fingerprint')
        ->missing('accounts.data.0.account_number_last4'));
    $this->actingAs($actor)->get(route('accounting.accounts.show', $account))
        ->assertOk()->assertInertia(fn ($page) => $page->component('accounting/accounts/show')
        ->where('account.account_number_masked', '•••• 7890')
        ->missing('account.account_number_encrypted')
        ->missing('account.account_number_fingerprint'));
});

it('prevents duplicate bank and account pairs without echoing the number', function () {
    $actor = accountingAccountActor(['accounting_accounts.view', 'accounting_accounts.create']);
    $this->actingAs($actor)->post(route('accounting.accounts.store'), companyBankAccountPayload())->assertRedirect();
    $this->actingAs($actor)->post(route('accounting.accounts.store'), companyBankAccountPayload([
        'account_number' => '0012 3456-7890',
    ]))->assertSessionHasErrors('account_number');

    expect(CompanyBankAccount::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'accounting_account.created')->count())->toBe(1)
        ->and(session('errors')->first('account_number'))->not->toContain('0012');
});

it('enforces explicit permissions, Accounting department scope, and Super Admin permission', function () {
    $unpermissioned = accountingAccountActor([]);
    $this->actingAs($unpermissioned)->get(route('accounting.accounts.index'))->assertForbidden();
    $this->actingAs($unpermissioned)->post(route('accounting.accounts.store'), companyBankAccountPayload())->assertForbidden();

    $otherDepartment = accountingAccountActor(['accounting_accounts.view', 'accounting_accounts.create'], 'OPS');
    $this->actingAs($otherDepartment)->get(route('accounting.accounts.index'))->assertForbidden();
    $this->actingAs($otherDepartment)->post(route('accounting.accounts.store'), companyBankAccountPayload())->assertForbidden();

    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    expect($adminRole->permissions()->whereIn('slug', ['accounting_accounts.view', 'accounting_accounts.create'])->count())->toBe(2);
    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->attach($adminRole->id);
    $this->actingAs($admin)->get(route('accounting.accounts.index'))->assertOk();
});

it('supports search and pagination for Accounting users', function () {
    $actor = accountingAccountActor(['accounting_accounts.view', 'accounting_accounts.create']);
    $department = $actor->position()->firstOrFail()->department()->firstOrFail();
    for ($index = 0; $index < 16; $index++) {
        CompanyBankAccount::query()->create([
            'account_uuid' => (string) Str::uuid(),
            'bank_name' => $index === 0 ? 'Bank Searchable' : 'Bank '.$index,
            'account_holder' => 'Holder '.$index,
            'account_number_encrypted' => Crypt::encryptString('fixture'.$index),
            'account_number_fingerprint' => hash('sha256', 'fixture-fingerprint-'.$index),
            'account_number_last4' => str_pad((string) $index, 4, '0', STR_PAD_LEFT),
            'currency' => 'IDR',
            'status' => 'active',
            'created_by' => $actor->id,
            'created_department_id' => $department->id,
            'created_department_name_snapshot' => $department->name,
            'created_department_code_snapshot' => $department->code,
        ]);
    }

    $this->actingAs($actor)->get(route('accounting.accounts.index', ['search' => 'Searchable']))
        ->assertOk()->assertInertia(fn ($page) => $page->has('accounts.data', 1));
    $this->actingAs($actor)->get(route('accounting.accounts.index', ['page' => 1]))
        ->assertOk()->assertInertia(fn ($page) => $page->where('accounts.last_page', 2)->has('accounts.data', 15));
    $this->actingAs($actor)->get(route('accounting.accounts.index', ['page' => 2]))
        ->assertOk()->assertInertia(fn ($page) => $page->where('accounts.current_page', 2)->has('accounts.data', 1));
});

<?php

namespace App\Services;

use App\Models\BankMovementReference;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class BankMovementReferenceService
{
    public function __construct(
        private readonly AccountingAccountAuthorization $accountAuthorization,
        private readonly PurchaseRequestAuthorization $departmentAuthorization,
        private readonly AuditLogService $auditLogService,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor, ?Request $request = null): BankMovementReference
    {
        Gate::forUser($actor)->authorize('create', BankMovementReference::class);
        $account = $this->accountAuthorization->visibleQuery($actor)
            ->whereKey((int) $data['company_bank_account_id'])
            ->firstOrFail();
        Gate::forUser($actor)->authorize('view', $account);
        $department = $actor->hasRole('admin') || $actor->hasRole('super_admin')
            ? $actor->departmentByCode('ACC')
            : $this->departmentAuthorization->activeDepartment($actor);
        abort_unless($department !== null && ($actor->hasRole('super_admin') || $department->code === 'ACC'), 403);

        $amount = DB::selectOne('select cast(? as numeric(20, 2)) as amount', [(string) $data['amount']]);

        return DB::transaction(function () use ($data, $actor, $request, $account, $department, $amount): BankMovementReference {
            $movement = BankMovementReference::query()->create([
                'movement_uuid' => (string) Str::uuid(),
                'company_bank_account_id' => $account->getKey(),
                'bank_name_snapshot' => $account->bank_name,
                'account_number_last4_snapshot' => $account->account_number_last4,
                'currency_snapshot' => $account->currency,
                'transaction_date' => $data['transaction_date'],
                'direction' => $data['direction'],
                'amount' => (string) ($amount->amount ?? '0.00'),
                'transaction_reference' => isset($data['transaction_reference']) ? trim((string) $data['transaction_reference']) : null,
                'source_description' => trim((string) $data['source_description']),
                'created_by' => $actor->getKey(),
                'created_department_id' => $department->getKey(),
                'created_by_name_snapshot' => $actor->name,
                'created_department_name_snapshot' => $department->name,
                'created_department_code_snapshot' => $department->code,
                'verification_status' => 'unverified',
                'matching_status' => 'unmatched',
            ]);

            $this->auditLogService->recordBankMovementReferenceCreated($movement, $actor, $request);

            return $movement->load('account');
        });
    }
}

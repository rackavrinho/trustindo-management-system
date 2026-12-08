<?php

namespace App\Services;

use App\Models\CompanyBankAccount;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CompanyBankAccountService
{
    public function __construct(private readonly PurchaseRequestAuthorization $departmentAuthorization, private readonly AuditLogService $auditLogService) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor, ?Request $request = null): CompanyBankAccount
    {
        Gate::forUser($actor)->authorize('create', CompanyBankAccount::class);
        $department = $actor->hasRole('admin') || $actor->hasRole('super_admin')
            ? $actor->departmentByCode('ACC')
            : $this->departmentAuthorization->activeDepartment($actor);
        abort_unless($department !== null, 403);
        $accountNumber = trim((string) $data['account_number']);
        $canonicalAccountNumber = strtoupper((string) preg_replace('/[\s.-]+/u', '', $accountNumber));
        $canonicalBankName = mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', (string) $data['bank_name'])), 'UTF-8');
        $fingerprintInput = json_encode([$canonicalBankName, $canonicalAccountNumber], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $fingerprintKey = (string) config('app.key');
        $fingerprint = hash_hmac('sha256', $fingerprintInput, $fingerprintKey);

        try {
            return DB::transaction(function () use ($data, $actor, $request, $department, $accountNumber, $canonicalAccountNumber, $fingerprint): CompanyBankAccount {
                if (CompanyBankAccount::query()->where('account_number_fingerprint', $fingerprint)->exists()) {
                    throw ValidationException::withMessages([
                        'account_number' => 'Rekening bank dan nomor tersebut sudah tercatat.',
                    ]);
                }

                $account = CompanyBankAccount::query()->create([
                    'account_uuid' => (string) Str::uuid(),
                    'bank_name' => trim((string) $data['bank_name']),
                    'account_holder' => trim((string) $data['account_holder']),
                    'account_number_encrypted' => Crypt::encryptString($accountNumber),
                    'account_number_fingerprint' => $fingerprint,
                    'account_number_last4' => substr($canonicalAccountNumber, -4),
                    'currency' => $data['currency'],
                    'status' => $data['status'] ?? 'active',
                    'created_by' => $actor->getKey(),
                    'created_department_id' => $department->getKey(),
                    'created_department_name_snapshot' => $department->name,
                    'created_department_code_snapshot' => $department->code,
                ]);

                $this->auditLogService->recordCompanyBankAccountCreated($account, $actor, $request);

                return $account->load(['creator:id,name', 'createdDepartment:id,name,code']);
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505' && str_contains($exception->getMessage(), 'company_bank_accounts_fingerprint_unique')) {
                throw ValidationException::withMessages([
                    'account_number' => 'Rekening bank dan nomor tersebut sudah tercatat.',
                ]);
            }

            throw $exception;
        }
    }
}

<?php

namespace App\Services;

use App\Models\PaymentRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class PaymentRequestService
{
    public function __construct(
        private readonly PurchaseRequestAuthorization $departmentAuthorization,
        private readonly AuditLogService $auditLogService,
    ) {}

    /** @param array<string, mixed> $data */
    public function createDraft(array $data, User $actor, ?Request $request = null): PaymentRequest
    {
        Gate::forUser($actor)->authorize('create', PaymentRequest::class);
        $department = $this->departmentAuthorization->activeDepartment($actor);
        abort_unless($department !== null, 403);

        return DB::transaction(function () use ($data, $actor, $department, $request): PaymentRequest {
            $amount = DB::selectOne(
                'select cast(? as numeric(20, 2)) as amount',
                [(string) $data['amount']],
            );
            $paymentRequest = PaymentRequest::query()->create([
                'request_uuid' => (string) Str::uuid(),
                'requester_id' => $actor->getKey(),
                'department_id' => $department->getKey(),
                'requester_name_snapshot' => $actor->name,
                'department_name_snapshot' => $department->name,
                'department_code_snapshot' => $department->code,
                'payment_purpose' => trim((string) $data['payment_purpose']),
                'recipient' => trim((string) $data['recipient']),
                'amount' => (string) ($amount->amount ?? '0.00'),
                'currency' => $data['currency'],
                'requested_at' => $data['requested_at'],
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
                'status' => 'draft',
            ]);

            $this->auditLogService->recordPaymentRequestDraftCreated($paymentRequest, $actor, $request);

            return $paymentRequest->load(['requester:id,name', 'department:id,name,code']);
        });
    }
}

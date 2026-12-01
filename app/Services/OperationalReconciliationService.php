<?php

namespace App\Services;

use App\Models\OperationalReconciliation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OperationalReconciliationService
{
    public function __construct(private readonly OperationalReconciliationAuthorization $authorization, private readonly AuditLogService $auditLogService) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor, ?Request $request = null): OperationalReconciliation
    {
        Gate::forUser($actor)->authorize('create', OperationalReconciliation::class);

        return DB::transaction(function () use ($data, $actor, $request): OperationalReconciliation {
            $ids = array_values(array_unique(array_map('intval', $data['delivery_note_ids'])));
            $notes = $this->authorization->availableDeliveryNotes($actor)->whereIn('id', $ids)->with('operationalSchedule:id,customer_id')->lockForUpdate()->get();
            if ($notes->count() !== count($ids)) {
                abort(403);
            }
            $customerId = (int) $notes->first()->customer_id;
            foreach ($notes as $note) {
                if ((int) $note->customer_id !== $customerId || (int) $note->operationalSchedule?->customer_id !== $customerId) {
                    throw ValidationException::withMessages(['delivery_note_ids' => 'Semua Surat Jalan harus berasal dari Customer yang sama.']);
                }
            }
            $reconciliation = OperationalReconciliation::query()->create([
                'reconciliation_uuid' => (string) Str::uuid(), 'customer_id' => $customerId, 'created_by' => $actor->getKey(),
            ]);
            $reconciliation->deliveryNotes()->attach($ids);
            $this->auditLogService->recordOperationalReconciliationCreated($reconciliation, $actor, $ids, $request);

            return $reconciliation->load('deliveryNotes.operationalSchedule.quotation');
        });
    }
}

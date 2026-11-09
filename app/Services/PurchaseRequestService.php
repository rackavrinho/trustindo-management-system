<?php

namespace App\Services;

use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class PurchaseRequestService
{
    public function __construct(private readonly PurchaseRequestAuthorization $authorization, private readonly AuditLogService $auditLogService) {}

    /** @param array<string, mixed> $data */
    public function createDraft(array $data, User $actor, ?Request $request = null): PurchaseRequest
    {
        Gate::forUser($actor)->authorize('create', PurchaseRequest::class);
        $department = $this->authorization->activeDepartment($actor);
        abort_unless($department !== null, 403);

        return DB::transaction(function () use ($data, $actor, $department, $request): PurchaseRequest {
            $purchaseRequest = PurchaseRequest::query()->create([
                'request_uuid' => (string) Str::uuid(),
                'requester_id' => $actor->getKey(),
                'department_id' => $department->getKey(),
                'requester_name_snapshot' => $actor->name,
                'department_name_snapshot' => $department->name,
                'department_code_snapshot' => $department->code,
                'description' => trim((string) $data['description']),
                'status' => 'draft',
                'total_estimated' => '0.00',
            ]);

            foreach (array_values($data['items']) as $index => $item) {
                if (! is_array($item)) {
                    continue;
                }

                $quantity = (string) $item['quantity'];
                $unitPrice = (string) $item['estimated_unit_price'];
                $line = DB::selectOne(
                    'select round(cast(? as numeric) * cast(? as numeric), 2) as amount',
                    [$quantity, $unitPrice],
                );
                $lineAmount = (string) ($line->amount ?? '0.00');

                PurchaseRequestItem::query()->create([
                    'purchase_request_id' => $purchaseRequest->getKey(),
                    'description' => trim((string) $item['description']),
                    'quantity' => $quantity,
                    'unit' => trim((string) $item['unit']),
                    'estimated_unit_price' => $unitPrice,
                    'estimated_total' => $lineAmount,
                    'sort_order' => $index,
                ]);
            }

            $total = DB::table('purchase_request_items')
                ->where('purchase_request_id', $purchaseRequest->getKey())
                ->selectRaw('coalesce(sum(estimated_total), 0)::numeric(25, 2) as amount')
                ->value('amount');
            $purchaseRequest->forceFill(['total_estimated' => (string) $total])->save();

            $this->auditLogService->recordPurchaseRequestDraftCreated($purchaseRequest, $actor, $request);

            return $purchaseRequest->load(['items', 'requester:id,name', 'department:id,name,code']);
        });
    }
}

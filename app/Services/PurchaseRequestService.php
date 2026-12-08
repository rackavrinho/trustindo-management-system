<?php

namespace App\Services;

use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PurchaseRequestService
{
    public function __construct(
        private readonly PurchaseRequestAuthorization $authorization,
        private readonly CustomerPurchaseOrderReferenceAuthorization $customerPoAuthorization,
        private readonly AuditLogService $auditLogService,
    ) {}

    /** @param array<string, mixed> $data */
    public function createDraft(array $data, User $actor, ?Request $request = null): PurchaseRequest
    {
        Gate::forUser($actor)->authorize('create', PurchaseRequest::class);
        $departmentId = isset($data['department_id']) && $data['department_id'] !== '' ? (int) $data['department_id'] : null;
        $department = $this->authorization->resolveDepartment($actor, $departmentId);

        return DB::transaction(function () use ($data, $actor, $department, $request): PurchaseRequest {
            $customerPoIds = array_values(array_unique(array_map('intval', $data['customer_purchase_order_ids'] ?? [])));
            $customerPos = $this->customerPoAuthorization->eligibleQuery($actor, 'purchase_request')
                ->whereIn('customer_purchase_orders.id', $customerPoIds)
                ->lockForUpdate()
                ->get();
            if ($customerPos->count() !== count($customerPoIds)) {
                throw ValidationException::withMessages(['customer_purchase_order_ids' => 'Satu atau lebih Customer PO tidak tersedia untuk direferensikan.']);
            }
            foreach ($customerPos as $customerPo) {
                Gate::forUser($actor)->authorize('referenceForPurchaseRequest', $customerPo);
            }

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

            if ($customerPoIds !== []) {
                $purchaseRequest->customerPurchaseOrders()->attach($customerPoIds);
            }

            $this->auditLogService->recordPurchaseRequestDraftCreated($purchaseRequest, $actor, $request);
            if ($customerPoIds !== []) {
                $this->auditLogService->recordCustomerPurchaseOrderReferencesLinked($purchaseRequest, 'purchase_request.customer_pos_linked', $customerPoIds, $actor, $request);
            }

            return $purchaseRequest->load(['items', 'requester:id,name', 'department:id,name,code']);
        });
    }

    public function submit(PurchaseRequest $purchaseRequest, User $actor, ?Request $request = null): PurchaseRequest
    {
        Gate::forUser($actor)->authorize('submit', $purchaseRequest);

        return DB::transaction(function () use ($purchaseRequest, $actor, $request): PurchaseRequest {
            $locked = PurchaseRequest::query()->whereKey($purchaseRequest->getKey())->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('submit', $locked);
            if ($locked->status === 'submitted') {
                return $locked;
            }
            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Purchase Request tidak dapat diajukan dari status saat ini.']);
            }

            $before = $locked->status;
            $locked->forceFill([
                'status' => 'submitted',
                'submitted_at' => now(),
                'submitted_by' => $actor->getKey(),
            ])->save();
            $this->auditLogService->recordPurchaseRequestWorkflowTransition($locked, 'purchase_request.submitted', $before, 'submitted', $actor, $request);

            return $locked->load(['requester:id,name', 'department:id,name,code', 'items']);
        });
    }

    public function approve(PurchaseRequest $purchaseRequest, User $actor, ?Request $request = null): PurchaseRequest
    {
        Gate::forUser($actor)->authorize('approve', $purchaseRequest);

        return DB::transaction(function () use ($purchaseRequest, $actor, $request): PurchaseRequest {
            $locked = PurchaseRequest::query()->whereKey($purchaseRequest->getKey())->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('approve', $locked);
            if ($locked->status === 'approved') {
                return $locked;
            }
            if ($locked->status !== 'submitted') {
                throw ValidationException::withMessages(['status' => 'Hanya Purchase Request yang diajukan yang dapat disetujui.']);
            }

            $before = $locked->status;
            $locked->forceFill([
                'status' => 'approved',
                'approved_at' => now(),
                'approved_by' => $actor->getKey(),
            ])->save();
            $this->auditLogService->recordPurchaseRequestWorkflowTransition($locked, 'purchase_request.approved', $before, 'approved', $actor, $request);

            return $locked->load(['requester:id,name', 'department:id,name,code', 'items']);
        });
    }

    public function reject(PurchaseRequest $purchaseRequest, string $reason, User $actor, ?Request $request = null): PurchaseRequest
    {
        Gate::forUser($actor)->authorize('reject', $purchaseRequest);

        return DB::transaction(function () use ($purchaseRequest, $reason, $actor, $request): PurchaseRequest {
            $locked = PurchaseRequest::query()->whereKey($purchaseRequest->getKey())->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('reject', $locked);
            if ($locked->status === 'rejected') {
                return $locked;
            }
            if ($locked->status !== 'submitted') {
                throw ValidationException::withMessages(['status' => 'Hanya Purchase Request yang diajukan yang dapat ditolak.']);
            }

            $before = $locked->status;
            $locked->forceFill([
                'status' => 'rejected',
                'rejected_at' => now(),
                'rejected_by' => $actor->getKey(),
                'rejection_reason' => trim($reason),
            ])->save();
            $this->auditLogService->recordPurchaseRequestWorkflowTransition($locked, 'purchase_request.rejected', $before, 'rejected', $actor, $request);

            return $locked->load(['requester:id,name', 'department:id,name,code', 'items']);
        });
    }
}

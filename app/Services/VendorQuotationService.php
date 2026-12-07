<?php

namespace App\Services;

use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorQuotation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class VendorQuotationService
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly VendorQuotationAuthorization $authorization,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor, ?Request $request = null): VendorQuotation
    {
        $departmentId = isset($data['department_id']) && $data['department_id'] !== '' ? (int) $data['department_id'] : null;
        $department = $this->authorization->resolveDepartment($actor, $departmentId);

        return DB::transaction(function () use ($data, $actor, $request, $department): VendorQuotation {
            $supplier = Supplier::query()->whereKey((int) $data['supplier_id'])->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('createForSupplier', [VendorQuotation::class, $supplier]);

            $quotation = VendorQuotation::query()->create([
                'quotation_uuid' => (string) Str::uuid(),
                'supplier_id' => $supplier->getKey(),
                'supplier_name_snapshot' => $supplier->name,
                'vendor_reference_number' => isset($data['vendor_reference_number']) && trim((string) $data['vendor_reference_number']) !== ''
                    ? trim((string) $data['vendor_reference_number'])
                    : null,
                'quotation_date' => $data['quotation_date'],
                'currency' => $data['currency'],
                'amount' => $data['amount'],
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                'created_by' => $actor->getKey(),
                'department_id' => $department->getKey(),
                'creator_name_snapshot' => $actor->name,
                'department_name_snapshot' => $department->name,
                'department_code_snapshot' => $department->code,
                'status' => 'draft',
            ]);

            $this->auditLogService->recordVendorQuotationDraftCreated($quotation, $actor, $request);

            return $quotation;
        });
    }
}

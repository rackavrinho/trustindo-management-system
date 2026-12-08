<?php

namespace App\Services;

use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorInvoice;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VendorInvoiceService
{
    public function __construct(
        private readonly PurchaseRequestAuthorization $departmentAuthorization,
        private readonly AuditLogService $auditLogService,
        private readonly VendorPurchaseOrderAuthorization $purchaseOrderAuthorization,
        private readonly VendorGoodsReceiptAuthorization $goodsReceiptAuthorization,
        private readonly SupplierAuthorization $supplierAuthorization,
    ) {}

    /** @param array<string, mixed> $data */
    public function createDraft(array $data, User $actor, ?Request $request = null): VendorInvoice
    {
        $departmentCode = $request?->is('purchasing/vendor-invoices') ? 'PURCHASING' : 'ACC';
        $department = $actor->hasRole('admin') || $actor->hasRole('super_admin')
            ? $actor->departmentByCode($departmentCode)
            : $this->departmentAuthorization->activeDepartment($actor);
        if ($department?->code === 'PURCHASING') {
            Gate::forUser($actor)->authorize('createPurchasingVendorInvoice');
        } else {
            Gate::forUser($actor)->authorize('create', VendorInvoice::class);
        }
        abort_unless($department !== null && $department->code === $departmentCode, 403);

        $invoiceNumber = trim((string) preg_replace('/\s+/u', ' ', (string) $data['vendor_invoice_number']));
        $normalizedNumber = mb_strtoupper($invoiceNumber, 'UTF-8');

        try {
            return DB::transaction(function () use ($data, $actor, $request, $department, $invoiceNumber, $normalizedNumber): VendorInvoice {
                $supplier = null;
                if ($department->code === 'PURCHASING') {
                    $supplier = Supplier::query()->lockForUpdate()->findOrFail((int) ($data['supplier_id'] ?? 0));
                    abort_unless($this->supplierAuthorization->canView($actor, $supplier), 403);
                    $vendorName = trim((string) preg_replace('/\s+/u', ' ', $supplier->name));
                } else {
                    $vendorName = trim((string) preg_replace('/\s+/u', ' ', (string) $data['vendor_name']));
                }
                $normalizedVendor = mb_strtoupper($vendorName, 'UTF-8');
                $fingerprint = hash_hmac(
                    'sha256',
                    json_encode([$normalizedVendor, $normalizedNumber], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    (string) config('app.key'),
                );
                if (VendorInvoice::query()->where('duplicate_fingerprint', $fingerprint)->exists()) {
                    throw ValidationException::withMessages([
                        'vendor_invoice_number' => 'Invoice dengan identitas Vendor dan nomor tersebut sudah tercatat.',
                    ]);
                }

                $amount = DB::selectOne('select cast(? as numeric(20, 2)) as amount', [(string) $data['amount']]);
                $purchaseOrderIds = array_values(array_unique(array_map('intval', $data['vendor_purchase_order_ids'] ?? [])));
                $receiptIds = array_values(array_unique(array_map('intval', $data['goods_receipt_ids'] ?? [])));
                $purchaseOrders = $this->purchaseOrderAuthorization->visibleQuery($actor)
                    ->whereIn('id', $purchaseOrderIds)->where('status', 'released')->lockForUpdate()->get();
                if (count($purchaseOrderIds) !== $purchaseOrders->count()) {
                    throw ValidationException::withMessages(['vendor_purchase_order_ids' => 'Vendor PO tidak tersedia atau belum released.']);
                }
                foreach ($purchaseOrders as $purchaseOrder) {
                    if (! $this->purchaseOrderAuthorization->canView($actor, $purchaseOrder)
                        || $supplier === null
                        || (int) $purchaseOrder->supplier_id !== (int) $supplier->getKey()) {
                        throw ValidationException::withMessages(['vendor_purchase_order_ids' => 'Vendor PO harus berada dalam scope dan menggunakan Supplier yang dipilih.']);
                    }
                }
                $receipts = $this->goodsReceiptAuthorization->visibleQuery($actor)
                    ->whereIn('id', $receiptIds)->whereIn('vendor_purchase_order_id', $purchaseOrderIds)->lockForUpdate()->get();
                if (count($receiptIds) !== $receipts->count()) {
                    throw ValidationException::withMessages(['goods_receipt_ids' => 'Goods Receipt tidak tersedia atau tidak terkait dengan Vendor PO yang dipilih.']);
                }
                $invoice = VendorInvoice::query()->create([
                    'invoice_uuid' => (string) Str::uuid(),
                    'vendor_name' => $vendorName,
                    'vendor_name_normalized' => $normalizedVendor,
                    'supplier_id' => $supplier?->getKey(),
                    'vendor_invoice_number' => $invoiceNumber,
                    'vendor_invoice_number_normalized' => $normalizedNumber,
                    'duplicate_fingerprint' => $fingerprint,
                    'invoice_date' => $data['invoice_date'],
                    'amount' => (string) ($amount->amount ?? '0.00'),
                    'currency' => $data['currency'],
                    'description' => isset($data['description']) ? trim((string) $data['description']) : null,
                    'requester_id' => $actor->getKey(),
                    'department_id' => $department->getKey(),
                    'requester_name_snapshot' => $actor->name,
                    'department_name_snapshot' => $department->name,
                    'department_code_snapshot' => $department->code,
                    'status' => 'draft',
                ]);
                $invoice->vendorPurchaseOrders()->sync($purchaseOrderIds);
                $invoice->goodsReceipts()->sync($receiptIds);

                $this->auditLogService->recordVendorInvoiceDraftCreated($invoice, $actor, $request);
                if ($purchaseOrderIds !== [] || $receiptIds !== []) {
                    $this->auditLogService->recordVendorInvoiceReferences($invoice, $purchaseOrderIds, $receiptIds, $actor, $request);
                }

                return $invoice->load(['requester:id,name', 'department:id,name,code']);
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505' && str_contains($exception->getMessage(), 'vendor_invoices_duplicate_fingerprint_unique')) {
                throw ValidationException::withMessages([
                    'vendor_invoice_number' => 'Invoice dengan identitas Vendor dan nomor tersebut sudah tercatat.',
                ]);
            }

            throw $exception;
        }
    }
}

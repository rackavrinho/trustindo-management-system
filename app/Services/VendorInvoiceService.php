<?php

namespace App\Services;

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
    ) {}

    /** @param array<string, mixed> $data */
    public function createDraft(array $data, User $actor, ?Request $request = null): VendorInvoice
    {
        Gate::forUser($actor)->authorize('create', VendorInvoice::class);
        $department = $this->departmentAuthorization->activeDepartment($actor);
        abort_unless($department !== null, 403);

        $vendorName = trim((string) preg_replace('/\s+/u', ' ', (string) $data['vendor_name']));
        $invoiceNumber = trim((string) preg_replace('/\s+/u', ' ', (string) $data['vendor_invoice_number']));
        $normalizedVendor = mb_strtoupper($vendorName, 'UTF-8');
        $normalizedNumber = mb_strtoupper($invoiceNumber, 'UTF-8');
        $fingerprint = hash_hmac(
            'sha256',
            json_encode([$normalizedVendor, $normalizedNumber], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            (string) config('app.key'),
        );

        try {
            return DB::transaction(function () use ($data, $actor, $request, $department, $vendorName, $invoiceNumber, $normalizedVendor, $normalizedNumber, $fingerprint): VendorInvoice {
                if (VendorInvoice::query()->where('duplicate_fingerprint', $fingerprint)->exists()) {
                    throw ValidationException::withMessages([
                        'vendor_invoice_number' => 'Invoice dengan identitas Vendor dan nomor tersebut sudah tercatat.',
                    ]);
                }

                $amount = DB::selectOne('select cast(? as numeric(20, 2)) as amount', [(string) $data['amount']]);
                $invoice = VendorInvoice::query()->create([
                    'invoice_uuid' => (string) Str::uuid(),
                    'vendor_name' => $vendorName,
                    'vendor_name_normalized' => $normalizedVendor,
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

                $this->auditLogService->recordVendorInvoiceDraftCreated($invoice, $actor, $request);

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

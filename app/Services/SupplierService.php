<?php

namespace App\Services;

use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SupplierService
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor, ?Request $request = null): Supplier
    {
        Gate::forUser($actor)->authorize('create', Supplier::class);

        return DB::transaction(function () use ($data, $actor, $request): Supplier {
            $supplier = Supplier::create([
                'name' => trim((string) $data['name']),
                'contact_person' => $data['contact_person'] ?? null,
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'created_by' => $actor->getKey(),
            ]);

            $this->auditLogService->recordSupplierCreated($supplier, $actor, $request);

            return $supplier;
        });
    }
}

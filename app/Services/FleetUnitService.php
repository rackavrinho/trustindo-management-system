<?php

namespace App\Services;

use App\Models\FleetUnit;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class FleetUnitService
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor, ?Request $request = null): FleetUnit
    {
        Gate::forUser($actor)->authorize('create', FleetUnit::class);

        try {
            return DB::transaction(function () use ($data, $actor, $request): FleetUnit {
                $unit = FleetUnit::query()->create([
                    'unit_code' => strtoupper(trim((string) $data['unit_code'])),
                    'license_plate' => strtoupper((string) preg_replace('/\s+/', ' ', trim((string) $data['license_plate']))),
                    'unit_name' => isset($data['unit_name']) && is_string($data['unit_name']) && trim($data['unit_name']) !== ''
                        ? trim($data['unit_name'])
                        : null,
                    'created_by' => $actor->getKey(),
                ]);

                $this->auditLogService->recordFleetUnitCreated($unit, $actor, $request);

                return $unit;
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505') {
                $field = str_contains($exception->getMessage(), 'license_plate') ? 'license_plate' : 'unit_code';
                throw ValidationException::withMessages([
                    $field => $field === 'license_plate'
                        ? 'Nomor polisi sudah terdaftar.'
                        : 'Kode Unit sudah terdaftar.',
                ]);
            }

            throw $exception;
        }
    }
}

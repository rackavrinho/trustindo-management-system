<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\FleetUnit;
use App\Models\OperationalSchedule;
use App\Models\Quotation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OperationalScheduleService
{
    public function __construct(
        private readonly OperationalScheduleAuthorization $authorization,
        private readonly FleetUnitAuthorization $fleetUnitAuthorization,
        private readonly AuditLogService $auditLogService,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor, ?Request $request = null): OperationalSchedule
    {
        Gate::forUser($actor)->authorize('create', OperationalSchedule::class);

        return DB::transaction(function () use ($data, $actor, $request): OperationalSchedule {
            // Eloquent formats datetime bindings without an offset. Keep the
            // PostgreSQL interpretation explicit even when its session default
            // uses a local timezone such as Asia/Makassar.
            DB::statement("SET LOCAL TIME ZONE 'UTC'");

            $customerId = (int) $data['customer_id'];
            $customer = Customer::query()->whereKey($customerId)->lockForUpdate()->first();
            if (! $customer instanceof Customer || ! $this->authorization->customerReferenceQuery($actor)->whereKey($customerId)->exists()) {
                throw ValidationException::withMessages(['customer_id' => 'Customer tidak tersedia untuk Schedule ini.']);
            }

            $quotation = null;
            if (isset($data['quotation_id']) && $data['quotation_id'] !== '') {
                $quotation = $this->authorization->quotationReferenceQuery($actor)
                    ->whereKey((int) $data['quotation_id'])
                    ->lockForUpdate()
                    ->first();
                if (! $quotation instanceof Quotation) {
                    throw ValidationException::withMessages(['quotation_id' => 'Quotation tidak tersedia sebagai referensi Schedule.']);
                }
                if ((int) $quotation->customer_id !== $customerId) {
                    throw ValidationException::withMessages(['quotation_id' => 'Customer Schedule harus sama dengan Customer pada Quotation.']);
                }
            }

            $fleetUnit = FleetUnit::query()->whereKey((int) $data['fleet_unit_id'])->lockForUpdate()->first();
            if (! $fleetUnit instanceof FleetUnit || ! $this->fleetUnitAuthorization->canView($actor, $fleetUnit)) {
                throw ValidationException::withMessages(['fleet_unit_id' => 'Unit tidak tersedia untuk Schedule ini.']);
            }

            $scheduledAt = CarbonImmutable::parse((string) $data['scheduled_at'])->utc();
            $conflictExists = OperationalSchedule::query()
                ->where('fleet_unit_id', $fleetUnit->getKey())
                ->where('scheduled_at', $scheduledAt)
                ->exists();
            if ($conflictExists) {
                throw ValidationException::withMessages([
                    'fleet_unit_id' => 'Unit ini sudah memiliki jadwal pada waktu tersebut. Pilih unit atau waktu lain.',
                ]);
            }

            $schedule = OperationalSchedule::query()->create([
                'schedule_reference' => 'SCH-'.strtoupper((string) Str::uuid()),
                'scheduled_at' => $scheduledAt,
                'customer_id' => $customerId,
                'quotation_id' => $quotation?->getKey(),
                'fleet_unit_id' => $fleetUnit->getKey(),
                'driver_name' => trim((string) $data['driver_name']),
                'route_description' => trim((string) $data['route_description']),
                'status' => 'draft',
                'created_by' => $actor->getKey(),
            ]);

            $this->auditLogService->recordOperationalScheduleCreated($schedule, $actor, $request, $quotation?->getKey());

            return $schedule;
        });
    }
}

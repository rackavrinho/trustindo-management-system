<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Position;
use App\Models\Quotation;
use App\Models\TradingCalculation;
use App\Models\TruckingCalculation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class QuotationDepartmentOwnership
{
    public function enabled(): bool
    {
        return (bool) config('business_data_lifecycle.quotation_department_ownership_enabled');
    }

    public function schemaReady(): bool
    {
        return Schema::hasColumn('quotations', 'department_id')
            && Schema::hasColumn('quotations', 'deleted_at')
            && Schema::hasColumn('trucking_calculations', 'department_id')
            && Schema::hasColumn('trading_calculations', 'department_id');
    }

    /** @return list<array{id: int, name: string, code: string}> */
    public function calculationOptions(User $actor): array
    {
        if (! $this->enabled() || ! $this->schemaReady() || ! $actor->is_active) {
            return [];
        }

        $query = Department::query()->where('is_active', true)->where('code', 'SALES');
        if ($actor->hasRole('admin')) {
            $query->whereIn('id', $actor->departmentAccessIds() ?: [-1]);
        } elseif (! $actor->hasRole('super_admin')) {
            $query->whereKey($this->userSalesDepartment($actor)?->getKey() ?? -1);
        }

        return array_values($query->orderBy('name')->get(['id', 'name', 'code'])->map(fn (Department $department): array => [
            'id' => (int) $department->getKey(), 'name' => $department->name, 'code' => $department->code,
        ])->all());
    }

    /** @param array<string, mixed> $data */
    public function resolveCalculationForCreate(User $actor, array $data, TruckingCalculation|TradingCalculation|null $source = null): ?int
    {
        if (! $this->enabled()) {
            return null;
        }
        $this->assertSchemaReady();

        if ($source !== null) {
            $sourceDepartmentId = $source->getAttribute('department_id');
            if ($sourceDepartmentId === null) {
                throw ValidationException::withMessages(['department_id' => 'Kalkulasi historis tanpa ownership Department eksplisit tidak dapat menjadi sumber kalkulasi baru.']);
            }
            if (array_key_exists('department_id', $data) && filled($data['department_id'])
                && (int) $data['department_id'] !== (int) $sourceDepartmentId) {
                throw ValidationException::withMessages(['department_id' => 'Kalkulasi ulang harus mempertahankan Department sumber yang eksplisit.']);
            }
            if (! $actor->hasRole('super_admin') && ! $actor->hasDepartmentAccess((int) $sourceDepartmentId)) {
                throw ValidationException::withMessages(['department_id' => 'Department sumber tidak berada dalam scope akun Anda.']);
            }
            if (! $actor->hasRole('admin') && ! $actor->hasRole('super_admin')) {
                $ownDepartment = $this->userSalesDepartment($actor, true);
                if ((int) $ownDepartment?->getKey() !== (int) $sourceDepartmentId) {
                    throw ValidationException::withMessages(['department_id' => 'Department sumber tidak sesuai dengan Position aktif akun Anda.']);
                }
            }

            return (int) $sourceDepartmentId;
        }

        if (! $actor->hasRole('admin') && ! $actor->hasRole('super_admin')) {
            if (array_key_exists('department_id', $data) && filled($data['department_id'])) {
                throw ValidationException::withMessages(['department_id' => 'User tidak dapat mengubah Department pemilik kalkulasi.']);
            }
            $department = $this->userSalesDepartment($actor, true);
        } else {
            $id = filter_var($data['department_id'] ?? null, FILTER_VALIDATE_INT);
            $department = $id === false ? null : Department::query()->whereKey($id)->where('is_active', true)->where('code', 'SALES')->lockForUpdate()->first();
            if (! $department || ! $actor->hasDepartmentAccess((int) $department->getKey())) {
                throw ValidationException::withMessages(['department_id' => 'Pilih Department Sales aktif dalam scope akun Anda.']);
            }
        }

        if (! $department instanceof Department) {
            throw ValidationException::withMessages(['department_id' => 'Akun Anda tidak memiliki Department Sales aktif yang valid.']);
        }

        return (int) $department->getKey();
    }

    /** @return list<array{id: int, name: string, code: string}> */
    public function options(User $actor): array
    {
        if (! $this->enabled() || ! $this->schemaReady() || ! $actor->is_active) {
            return [];
        }

        $query = Department::query()->where('is_active', true)->where('code', 'SALES');
        if (! $actor->hasRole('super_admin') && ! $actor->hasRole('admin')) {
            $ownDepartment = $this->userSalesDepartment($actor);
            $query->whereKey($ownDepartment?->getKey() ?? -1);
        } elseif ($actor->hasRole('admin')) {
            $query->whereIn('id', $actor->departmentAccessIds() ?: [-1]);
        }

        return array_values($query->orderBy('name')->get(['id', 'name', 'code'])
            ->map(fn (Department $department): array => [
                'id' => (int) $department->getKey(),
                'name' => $department->name,
                'code' => $department->code,
            ])->all());
    }

    /** @param array<string, mixed> $data */
    public function resolveForCreate(User $actor, array $data, TruckingCalculation|TradingCalculation $source): ?int
    {
        if (! $this->enabled()) {
            return null;
        }
        $this->assertSchemaReady();

        if (! $actor->hasRole('admin') && ! $actor->hasRole('super_admin')) {
            if (array_key_exists('department_id', $data) && filled($data['department_id'])) {
                throw ValidationException::withMessages(['department_id' => 'User tidak dapat mengubah Department pemilik dokumen.']);
            }
            $department = $this->userSalesDepartment($actor, true);
        } else {
            $departmentId = filter_var($data['department_id'] ?? null, FILTER_VALIDATE_INT);
            $department = $departmentId === false ? null : Department::query()
                ->whereKey($departmentId)->where('is_active', true)->where('code', 'SALES')->first();
            if ($department === null || ! $actor->hasDepartmentAccess((int) $department->getKey())) {
                throw ValidationException::withMessages(['department_id' => 'Pilih Department Sales aktif yang berada dalam scope akun Anda.']);
            }
        }

        if (! $department instanceof Department) {
            throw ValidationException::withMessages(['department_id' => 'Akun Anda tidak memiliki Department Sales aktif yang valid.']);
        }

        $sourceDepartment = $this->sourceDepartment($source, true);
        if ($sourceDepartment === null || (int) $sourceDepartment->getKey() !== (int) $department->getKey()) {
            throw ValidationException::withMessages(['source_id' => 'Department sumber kalkulasi tidak dapat divalidasi atau berbeda dari Department Quotation.']);
        }

        return (int) $department->getKey();
    }

    public function assignHistorical(
        Quotation $quotation,
        User $actor,
        int $departmentId,
        string $evidenceReference,
        string $reason,
        string $evidenceType,
        bool $manualReviewConfirmed,
        ?string $ipAddress,
        ?string $userAgent,
        AuditLogService $auditLogService,
    ): Quotation {
        $this->assertSchemaReady();

        return DB::transaction(function () use ($quotation, $actor, $departmentId, $evidenceReference, $reason, $evidenceType, $manualReviewConfirmed, $ipAddress, $userAgent, $auditLogService): Quotation {
            $locked = Quotation::query()->whereKey($quotation->getKey())->lockForUpdate()->firstOrFail();
            abort_unless(app(QuotationAuthorization::class)->canAssignHistoricalDepartment($actor, $locked), 403);

            $department = Department::query()->whereKey($departmentId)->where('is_active', true)->where('code', 'SALES')->lockForUpdate()->first();
            if (! $department || ! $actor->hasDepartmentAccess((int) $department->getKey())) {
                throw ValidationException::withMessages(['department_id' => 'Department harus aktif, sesuai modul Sales, dan berada dalam scope akun.']);
            }
            if ($locked->status !== 'draft' || $locked->released_at !== null || $locked->trashed()
                || $locked->customer_purchase_order_id !== null
                || $locked->customerPurchaseOrders()->exists()
                || $locked->operationalSchedules()->withTrashed()->exists()) {
                throw ValidationException::withMessages(['department_id' => 'Department historis hanya dapat ditetapkan pada Quotation Draft tanpa dependency.']);
            }

            $source = $locked->trucking_calculation_id !== null
                ? TruckingCalculation::query()->whereKey($locked->trucking_calculation_id)->lockForUpdate()->first()
                : TradingCalculation::query()->whereKey($locked->trading_calculation_id)->lockForUpdate()->first();
            $sourceDepartment = $source ? $this->sourceDepartment($source, true) : null;
            if ($sourceDepartment === null || (int) $sourceDepartment->getKey() !== (int) $department->getKey()) {
                throw ValidationException::withMessages(['department_id' => 'Department historis tidak cocok dengan Department sumber yang dapat dibuktikan.']);
            }
            if (! in_array($evidenceType, ['source_calculation', 'external_document'], true)) {
                throw ValidationException::withMessages(['evidence_type' => 'Tipe bukti historical Department tidak didukung.']);
            }
            if ($evidenceType === 'source_calculation' && ! hash_equals((string) $source->calculation_uuid, $evidenceReference)) {
                throw ValidationException::withMessages(['evidence_reference' => 'Referensi harus sama dengan UUID kalkulasi sumber yang memiliki Department eksplisit.']);
            }
            if ($evidenceType === 'external_document' && ! $manualReviewConfirmed) {
                throw ValidationException::withMessages(['manual_review_confirmed' => 'Referensi dokumen eksternal harus ditinjau oleh actor yang memiliki izin assignment.']);
            }

            $locked->department_id = $department->getKey();
            $locked->save();
            $auditLogService->recordQuotationDepartmentAssigned(
                $locked,
                $actor,
                (int) $department->getKey(),
                $evidenceReference,
                $reason,
                $evidenceType,
                $ipAddress,
                $userAgent,
            );

            return $locked->refresh();
        });
    }

    public function assertSchemaReady(): void
    {
        abort_unless($this->schemaReady(), 503, 'Quotation Department ownership requires its additive database migration.');
    }

    private function userSalesDepartment(User $actor, bool $lock = false): ?Department
    {
        $actorRow = User::query()->whereKey($actor->getKey())->where('is_active', true)->whereNull('deleted_at')
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
        if (! $actorRow?->position_id) {
            return null;
        }

        $position = Position::query()->whereKey($actorRow->position_id)->where('is_active', true)
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
        if (! $position) {
            return null;
        }

        return Department::query()->whereKey($position->department_id)->where('is_active', true)->where('code', 'SALES')
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
    }

    private function sourceDepartment(TruckingCalculation|TradingCalculation $source, bool $lock = false): ?Department
    {
        $departmentId = $source->getAttribute('department_id');
        if ($departmentId === null) {
            return null;
        }

        return Department::query()->whereKey($departmentId)->where('is_active', true)->where('code', 'SALES')
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
    }
}

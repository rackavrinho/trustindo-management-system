<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Department;
use App\Models\OperationalSchedule;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class OperationalScheduleAuthorization
{
    public function __construct(
        private readonly FleetUnitAuthorization $fleetUnitAuthorization,
    ) {}

    public function canViewAny(User $user): bool
    {
        return $this->hasAccess($user, 'operational_schedules.view');
    }

    public function canCreate(User $user): bool
    {
        return $this->hasAccess($user, 'operational_schedules.create')
            && $this->fleetUnitAuthorization->canViewAny($user);
    }

    public function canReferenceQuotation(User $user): bool
    {
        return $this->canCreate($user) && $this->hasAccess($user, 'operational_schedules.quotation_reference');
    }

    public function canViewQuotationReference(User $user, ?Quotation $quotation): bool
    {
        if (! $quotation instanceof Quotation || (! $this->canViewAny($user) && ! $this->canCreate($user))
            || ! $user->hasDepartmentAccess('OPS')
            || $quotation->status !== 'released' || $quotation->trashed()
            || $quotation->trucking_calculation_id === null || $quotation->trading_calculation_id !== null) {
            return false;
        }
        $ownership = app(QuotationDepartmentOwnership::class);
        if (! $ownership->enabled()) {
            return true;
        }
        if (! $ownership->schemaReady() || $quotation->department_id === null) {
            return false;
        }

        return $quotation->truckingCalculation()->where('department_id', $quotation->department_id)->exists()
            && Department::query()->whereKey($quotation->department_id)->where('code', 'SALES')->where('is_active', true)->exists();
    }

    public function canViewOperationalDeliveryNotes(User $user): bool
    {
        return $this->hasAccess($user, 'operational_schedules.view')
            && $this->hasAccess($user, 'operational_delivery_notes.view');
    }

    public function canCreateOperationalDeliveryNotes(User $user): bool
    {
        return $this->canViewOperationalDeliveryNotes($user)
            && $this->hasAccess($user, 'operational_delivery_notes.create');
    }

    /** @return Builder<Quotation> */
    public function quotationReferenceQuery(User $user): Builder
    {
        $query = Quotation::query()
            ->select(['id', 'customer_id', 'status', 'trucking_calculation_id', 'trading_calculation_id'])
            ->where('status', 'released')
            ->whereNotNull('trucking_calculation_id')
            ->whereNull('trading_calculation_id')
            ->when(! $this->canReferenceQuotation($user), fn (Builder $query) => $query->whereRaw('1 = 0'));
        $ownership = app(QuotationDepartmentOwnership::class);
        if ($ownership->enabled()) {
            if (! $ownership->schemaReady()) {
                return $query->whereRaw('1 = 0');
            }
            $query->addSelect('department_id');
            $query->whereNotNull('department_id')
                ->whereExists(function ($subquery): void {
                    $subquery->selectRaw('1')->from('departments')
                        ->whereColumn('departments.id', 'quotations.department_id')
                        ->where('departments.code', 'SALES')->where('departments.is_active', true);
                })
                ->whereHas('truckingCalculation', fn (Builder $calculations) => $calculations->whereColumn('trucking_calculations.department_id', 'quotations.department_id'));
        }

        return $query;
    }

    public function canView(User $user, OperationalSchedule $schedule): bool
    {
        return $this->canViewAny($user);
    }

    /** @return Builder<OperationalSchedule> */
    public function visibleQuery(User $user): Builder
    {
        return OperationalSchedule::query()
            ->when(! $this->canViewAny($user), fn (Builder $query) => $query->whereRaw('1 = 0'));
    }

    /** @return Builder<Customer> */
    public function customerReferenceQuery(User $user): Builder
    {
        if (! $this->canCreate($user)) {
            return Customer::query()->whereRaw('1 = 0');
        }

        // Schedule creation grants purpose-limited access to only the Customer
        // identifier, code, and name; it does not grant Customer Master access.
        return Customer::query()->select(['id', 'customer_code', 'name']);
    }

    private function hasAccess(User $user, string $permission): bool
    {
        if (! $user->is_active || ! $user->hasPermission($permission)) {
            return false;
        }

        return $user->hasDepartmentAccess('OPS');
    }
}

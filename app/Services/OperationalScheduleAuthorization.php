<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\OperationalSchedule;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class OperationalScheduleAuthorization
{
    public function __construct(
        private readonly PurchaseRequestAuthorization $departmentAuthorization,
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
        return Quotation::query()
            ->where('status', 'released')
            ->whereNotNull('trucking_calculation_id')
            ->whereNull('trading_calculation_id')
            ->when(! $this->canReferenceQuotation($user), fn (Builder $query) => $query->whereRaw('1 = 0'));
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

        return $user->hasRole('super_admin')
            || $this->departmentAuthorization->activeDepartment($user)?->code === 'OPS';
    }
}

<?php

namespace App\Services;

use App\Models\DeliveryNote;
use App\Models\OperationalReconciliation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class OperationalReconciliationAuthorization
{
    public function canViewAny(User $user): bool
    {
        return $this->allowed($user, 'operational_reconciliations.view');
    }

    public function canCreate(User $user): bool
    {
        return $this->allowed($user, 'operational_reconciliations.create')
            && $user->hasPermission('operational_delivery_notes.view')
            && $user->hasPermission('operational_schedules.view');
    }

    public function canReferenceInInvoice(User $user): bool
    {
        return $user->is_active && $user->hasPermission('customer_invoices.operational_reconciliation_reference')
            && ($user->hasRole('super_admin') || $user->position()->where('is_active', true)->whereHas('department', fn (Builder $q) => $q->where('is_active', true)->where('code', 'SALES'))->exists());
    }

    /** @return Builder<OperationalReconciliation> */
    /** @param array<int, int|string> $customerIds
     * @return Builder<OperationalReconciliation>
     */
    public function invoiceReferenceQuery(User $user, array $customerIds): Builder
    {
        if (! $this->canReferenceInInvoice($user)) {
            return OperationalReconciliation::query()->whereRaw('1 = 0');
        }

        return $this->onlyConsistentOperationalReconciliations(OperationalReconciliation::query()->whereIn('customer_id', $customerIds));
    }

    /** @return Builder<DeliveryNote> */
    public function availableDeliveryNotes(User $user): Builder
    {
        if (! $this->canCreate($user)) {
            return DeliveryNote::query()->whereRaw('1 = 0');
        }

        return DeliveryNote::query()->whereNotNull('operational_schedule_id')->whereHas('operationalSchedule', fn (Builder $q) => $q->whereColumn('operational_schedules.customer_id', 'delivery_notes.customer_id'));
    }

    /** @return Builder<OperationalReconciliation> */
    public function visibleQuery(User $user): Builder
    {
        $query = OperationalReconciliation::query();
        if (! $this->canViewAny($user)) {
            return $query->whereRaw('1 = 0');
        }

        return $this->onlyConsistentOperationalReconciliations($query);
    }

    public function canView(User $user, OperationalReconciliation $reconciliation): bool
    {
        return $this->canViewAny($user)
            && $this->onlyConsistentOperationalReconciliations(OperationalReconciliation::query()->whereKey($reconciliation->getKey()))->exists();
    }

    private function allowed(User $user, string $permission): bool
    {
        return $user->is_active && $user->hasPermission($permission)
            && ($user->hasRole('super_admin') || $user->position()->where('is_active', true)->whereHas('department', fn (Builder $q) => $q->where('is_active', true)->where('code', 'OPS'))->exists());
    }

    /** @param Builder<OperationalReconciliation> $query
     * @return Builder<OperationalReconciliation>
     */
    private function onlyConsistentOperationalReconciliations(Builder $query): Builder
    {
        return $query->whereHas('deliveryNotes')
            ->whereDoesntHave('deliveryNotes', function (Builder $notes): void {
                $notes->whereNull('delivery_notes.operational_schedule_id')
                    ->orWhereColumn('delivery_notes.customer_id', '<>', 'operational_reconciliations.customer_id')
                    ->orWhereDoesntHave('operationalSchedule', fn (Builder $schedule) => $schedule->whereColumn('operational_schedules.customer_id', 'delivery_notes.customer_id'));
            });
    }
}

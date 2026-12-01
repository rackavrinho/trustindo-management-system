<?php

namespace App\Services;

use App\Models\OperationalReconciliation;
use App\Models\Quotation;

class OperationalReconciliationPrintData
{
    /** @return array<string, mixed>|null */
    public function resolve(OperationalReconciliation $reconciliation): ?array
    {
        $reconciliation->loadMissing([
            'customer:id,customer_code,name',
            'deliveryNotes:id,delivery_uuid,customer_id,delivery_date,operational_schedule_id,origin_address,destination_address,vehicle_details,driver_name,delivery_snapshot',
            'deliveryNotes.operationalSchedule:id,schedule_reference,customer_id,quotation_id',
            'deliveryNotes.operationalSchedule.quotation:id,quotation_uuid,customer_id,status,trucking_calculation_id,trading_calculation_id',
        ]);

        if ($reconciliation->deliveryNotes->isEmpty() || $reconciliation->customer === null) {
            return null;
        }

        $scheduleIds = [];
        $deliveryNotes = [];
        foreach ($reconciliation->deliveryNotes as $note) {
            $schedule = $note->operationalSchedule;
            if ($schedule === null
                || $note->operational_schedule_id === null
                || (int) $note->customer_id !== (int) $reconciliation->customer_id
                || (int) $schedule->customer_id !== (int) $reconciliation->customer_id) {
                return null;
            }

            $quotation = $schedule->quotation;
            if ($quotation instanceof Quotation
                && ((int) $quotation->customer_id !== (int) $reconciliation->customer_id
                    || $quotation->status !== 'released'
                    || $quotation->trucking_calculation_id === null
                    || $quotation->trading_calculation_id !== null)) {
                return null;
            }

            $snapshot = $note->delivery_snapshot ?? [];
            $scheduleIds[] = (int) $schedule->getKey();
            $deliveryNotes[] = [
                'reference' => $note->delivery_uuid,
                'date' => data_get($snapshot, 'delivery_date') ?? $note->getRawOriginal('delivery_date'),
                'scheduleReference' => $schedule->schedule_reference,
                'quotationReference' => $quotation?->quotation_uuid,
                'driver' => data_get($snapshot, 'driver_name') ?? $note->driver_name,
                'vehicle' => data_get($snapshot, 'vehicle_details') ?? $note->vehicle_details,
                'origin' => data_get($snapshot, 'origin_address') ?? $note->origin_address,
                'destination' => data_get($snapshot, 'destination_address') ?? $note->destination_address,
            ];
        }

        return [
            'reference' => $reconciliation->reconciliation_uuid,
            'customer' => $reconciliation->customer->name,
            'customerCode' => $reconciliation->customer->customer_code,
            'deliveryNoteCount' => count($deliveryNotes),
            'scheduleCount' => count(array_unique($scheduleIds)),
            'deliveryNotes' => collect($deliveryNotes)->sortBy('date')->values()->all(),
        ];
    }
}

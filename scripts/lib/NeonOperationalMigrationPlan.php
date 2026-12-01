<?php

namespace Simtrust\NeonOps;

use RuntimeException;

final class NeonOperationalMigrationPlan
{
    public const MIGRATIONS = [
        '2026_11_14_000001_create_fleet_units_table',
        '2026_11_14_000002_create_operational_schedules_table',
        '2026_12_01_000001_add_quotation_reference_to_operational_schedules',
        '2026_12_01_000002_add_operational_schedule_reference_to_delivery_notes',
        '2026_12_01_000003_create_operational_reconciliations',
        '2026_12_01_000004_create_customer_invoice_operational_reconciliation',
    ];

    /**
     * Return the pending target migrations, refusing every unrelated pending file.
     *
     * @param  list<string>  $available
     * @param  list<string>  $applied
     * @return list<string>
     */
    public static function pending(array $available, array $applied): array
    {
        sort($available, SORT_STRING);
        $uniqueAvailable = array_values(array_unique($available));
        if (count($uniqueAvailable) !== count($available)) {
            throw new RuntimeException('Duplicate migration filenames were found.');
        }

        foreach (self::MIGRATIONS as $migration) {
            if (! in_array($migration, $available, true)) {
                throw new RuntimeException("Required Operational migration is missing: {$migration}");
            }
        }

        $unknownApplied = array_values(array_diff($applied, $available));
        if ($unknownApplied !== []) {
            throw new RuntimeException('Migration history contains files missing from this release.');
        }

        $pending = array_values(array_diff($available, $applied));
        $unexpected = array_values(array_diff($pending, self::MIGRATIONS));
        if ($unexpected !== []) {
            throw new RuntimeException('Unexpected migration(s) are pending: '.implode(', ', $unexpected));
        }

        return array_values(array_intersect(self::MIGRATIONS, $pending));
    }

    /**
     * Refuse partial/manual schema states before an incremental run.
     *
     * @param  list<string>  $applied
     * @param  list<string>  $tables
     * @param  list<string>  $columns  Qualified table.column names
     */
    public static function assertSchemaState(array $applied, array $tables, array $columns = []): void
    {
        $tableStates = [
            self::MIGRATIONS[0] => 'fleet_units',
            self::MIGRATIONS[1] => 'operational_schedules',
            self::MIGRATIONS[5] => 'customer_invoice_operational_reconciliation',
        ];
        foreach ($tableStates as $migration => $table) {
            $recorded = in_array($migration, $applied, true);
            $exists = in_array($table, $tables, true);

            if ($recorded !== $exists) {
                throw new RuntimeException("Migration/schema state differs for {$migration}; manual review is required.");
            }
        }

        $reconciliationTables = ['operational_reconciliations', 'operational_reconciliation_delivery_note'];
        $reconciliationRecorded = in_array(self::MIGRATIONS[4], $applied, true);
        foreach ($reconciliationTables as $table) {
            if ($reconciliationRecorded !== in_array($table, $tables, true)) {
                throw new RuntimeException('Migration/schema state differs for operational reconciliation tables; manual review is required.');
            }
        }

        $columnStates = [
            self::MIGRATIONS[2] => ['operational_schedules.quotation_id'],
            self::MIGRATIONS[3] => ['delivery_notes.operational_schedule_id'],
            self::MIGRATIONS[4] => [
                'operational_reconciliations.reconciliation_uuid',
                'operational_reconciliations.customer_id',
                'operational_reconciliation_delivery_note.operational_reconciliation_id',
                'operational_reconciliation_delivery_note.delivery_note_id',
            ],
            self::MIGRATIONS[5] => [
                'customer_invoice_operational_reconciliation.customer_invoice_id',
                'customer_invoice_operational_reconciliation.operational_reconciliation_id',
            ],
        ];
        foreach ($columnStates as $migration => $requiredColumns) {
            $recorded = in_array($migration, $applied, true);
            foreach ($requiredColumns as $column) {
                $columnExists = in_array($column, $columns, true);
                if ($recorded !== $columnExists) {
                    throw new RuntimeException("Migration/schema state differs for {$migration}; manual review is required.");
                }
            }
        }
    }
}

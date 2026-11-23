<?php

namespace Simtrust\NeonOps;

use RuntimeException;

final class NeonOperationalMigrationPlan
{
    public const MIGRATIONS = [
        '2026_11_14_000001_create_fleet_units_table',
        '2026_11_14_000002_create_operational_schedules_table',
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
     */
    public static function assertSchemaState(array $applied, array $tables): void
    {
        $states = [
            self::MIGRATIONS[0] => 'fleet_units',
            self::MIGRATIONS[1] => 'operational_schedules',
        ];

        foreach ($states as $migration => $table) {
            $recorded = in_array($migration, $applied, true);
            $exists = in_array($table, $tables, true);

            if ($recorded !== $exists) {
                throw new RuntimeException("Migration/schema state differs for {$migration}; manual review is required.");
            }
        }
    }
}

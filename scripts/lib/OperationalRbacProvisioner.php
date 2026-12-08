<?php

namespace Simtrust\NeonOps;

use PDO;
use RuntimeException;
use Throwable;

final class OperationalRbacProvisioner
{
    /** @var list<array{name: string, slug: string, module: string, description: string}> */
    public const PERMISSIONS = [
        [
            'name' => 'View Fleet Units',
            'slug' => 'fleet_units.view',
            'module' => 'fleet_units',
            'description' => 'Melihat master Unit Armada sesuai akses Operasional',
        ],
        [
            'name' => 'Create Fleet Units',
            'slug' => 'fleet_units.create',
            'module' => 'fleet_units',
            'description' => 'Mencatat Unit Armada pada Operasional',
        ],
        [
            'name' => 'View Operational Schedules',
            'slug' => 'operational_schedules.view',
            'module' => 'operational_schedules',
            'description' => 'Melihat draft Schedule sesuai akses Operasional',
        ],
        [
            'name' => 'Create Operational Schedule Drafts',
            'slug' => 'operational_schedules.create',
            'module' => 'operational_schedules',
            'description' => 'Mencatat draft Schedule pada Operasional',
        ],
        [
            'name' => 'View Operational Fleet Monitoring',
            'slug' => 'operational_monitoring.view',
            'module' => 'operational_monitoring',
            'description' => 'Melihat ringkasan Unit dan Schedule draft pada Operasional',
        ],
        [
            'name' => 'Reference Released Trucking Quotations in Operational Schedules',
            'slug' => 'operational_schedules.quotation_reference',
            'module' => 'operational_schedules',
            'description' => 'Memilih ringkasan Quotation Trucking released sebagai referensi manual Schedule',
        ],
        [
            'name' => 'View Operational Customer Delivery Notes',
            'slug' => 'operational_delivery_notes.view',
            'module' => 'operational_delivery_notes',
            'description' => 'Melihat Surat Jalan yang terhubung dengan Schedule dalam scope Operasional',
        ],
        [
            'name' => 'Create Operational Customer Delivery Notes',
            'slug' => 'operational_delivery_notes.create',
            'module' => 'operational_delivery_notes',
            'description' => 'Mencatat Surat Jalan Customer dari Schedule yang diizinkan',
        ],
        [
            'name' => 'View Operational Reconciliations',
            'slug' => 'operational_reconciliations.view',
            'module' => 'operational_reconciliations',
            'description' => 'Melihat pencatatan Rekonsil Operational',
        ],
        [
            'name' => 'Create Operational Reconciliations',
            'slug' => 'operational_reconciliations.create',
            'module' => 'operational_reconciliations',
            'description' => 'Mencatat Rekonsil dari Surat Jalan Operational yang sesuai',
        ],
        [
            'name' => 'Reference Operational Reconciliations in Customer Invoices',
            'slug' => 'customer_invoices.operational_reconciliation_reference',
            'module' => 'customer_invoices',
            'description' => 'Memilih referensi Rekonsil Operational yang sesuai Customer pada draft Invoice',
        ],
    ];

    /**
     * Fail closed if the operational slice no longer matches the reviewed RbacSeeder.
     */
    public static function assertSeederMatches(string $path): void
    {
        $source = file_get_contents($path);
        if ($source === false
            || ! preg_match('/\$permissions\s*=\s*\[(.*?)\n\s{12}\];/s', $source, $permissionBlock)
            || ! preg_match('/\$superAdminOperationalPermissionSlugs\s*=\s*\[(.*?)\n\s{12}\];/s', $source, $grantBlock)
            || ! preg_match('/\$superAdminSalesPermissionSlugs\s*=\s*\[(.*?)\n\s{12}\];/s', $source, $salesGrantBlock)
            || ! preg_match('/!\s*in_array\(\$data\[\'module\'\],\s*\[(.*?)\],\s*true\)/s', $source, $excludedBlock)) {
            throw new RuntimeException('Could not parse the audited Operational definitions in RbacSeeder.');
        }

        preg_match_all("/\[\s*'name'\s*=>\s*'([^']*)',\s*'slug'\s*=>\s*'([^']+)',\s*'module'\s*=>\s*'([^']+)',\s*'description'\s*=>\s*'([^']*)',\s*\]/s", $permissionBlock[1], $matches, PREG_SET_ORDER);
        $operationalRows = [];
        foreach ($matches as $match) {
            if (in_array($match[2], ['fleet_units.delete', 'fleet_units.restore'], true)) {
                continue;
            }

            if (in_array($match[3], ['fleet_units', 'operational_schedules', 'operational_monitoring', 'operational_delivery_notes', 'operational_reconciliations'], true)
                || $match[2] === 'customer_invoices.operational_reconciliation_reference') {
                $operationalRows[] = [
                    'name' => $match[1],
                    'slug' => $match[2],
                    'module' => $match[3],
                    'description' => $match[4],
                ];
            }
        }

        preg_match_all("/'([^']+)'/", $grantBlock[1], $grantMatches);
        preg_match_all("/'([^']+)'/", $salesGrantBlock[1], $salesGrantMatches);
        preg_match_all("/'([^']+)'/", $excludedBlock[1], $excludedMatches);
        $expected = self::PERMISSIONS;
        $actual = $operationalRows;
        usort($expected, fn (array $a, array $b): int => $a['slug'] <=> $b['slug']);
        usort($actual, fn (array $a, array $b): int => $a['slug'] <=> $b['slug']);
        $expectedSlugs = array_column(self::PERMISSIONS, 'slug');
        $actualGrants = array_merge($grantMatches[1], ['customer_invoices.operational_reconciliation_reference']);
        if (! in_array('customer_invoices.operational_reconciliation_reference', $salesGrantMatches[1], true)) {
            $actualGrants = [];
        }
        $excludedModules = $excludedMatches[1];
        sort($expectedSlugs, SORT_STRING);
        sort($actualGrants, SORT_STRING);
        sort($excludedModules, SORT_STRING);

        if ($actual !== $expected
            || $actualGrants !== $expectedSlugs
            || array_diff(['fleet_units', 'operational_schedules', 'operational_monitoring', 'operational_delivery_notes', 'operational_reconciliations'], $excludedModules) !== []) {
            throw new RuntimeException('Operational permission definitions/grants differ from the reviewed RbacSeeder.');
        }
    }

    /**
     * Add only the Operational reconciliation and invoice-reference permissions and Super Admin grants.
     * Existing rows must match reviewed metadata; no existing row is updated or removed.
     *
     * @return array{permissions_added: int, grants_added: int}
     */
    public static function provision(PDO $pdo): array
    {
        if ($pdo->inTransaction()) {
            throw new RuntimeException('Provisioner requires ownership of its transaction.');
        }

        $pdo->beginTransaction();

        try {
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
                $pdo->exec('LOCK TABLE roles, permissions, permission_role IN SHARE ROW EXCLUSIVE MODE');
            }

            $roleQuery = $pdo->prepare('SELECT id, is_system FROM roles WHERE slug = :slug');
            $roleQuery->execute(['slug' => 'super_admin']);
            $role = $roleQuery->fetch(PDO::FETCH_ASSOC);
            if (! is_array($role) || ! in_array($role['is_system'], [true, 1, '1', 't', 'true'], true)) {
                throw new RuntimeException('Existing system Super Admin role was not found.');
            }
            $roleId = (int) $role['id'];

            $beforePermissions = self::rows($pdo, 'SELECT id, name, slug, module, description, created_at, updated_at FROM permissions ORDER BY id');
            $beforeGrants = self::rows($pdo, 'SELECT role_id, permission_id, created_at, updated_at FROM permission_role ORDER BY role_id, permission_id');
            $permissionsAdded = 0;
            $grantsAdded = 0;
            $now = gmdate('Y-m-d H:i:s');

            foreach (self::PERMISSIONS as $definition) {
                $query = $pdo->prepare('SELECT id, name, slug, module, description FROM permissions WHERE slug = :slug');
                $query->execute(['slug' => $definition['slug']]);
                $existing = $query->fetch(PDO::FETCH_ASSOC);

                if (is_array($existing)) {
                    foreach (['name', 'slug', 'module', 'description'] as $field) {
                        if ($existing[$field] !== $definition[$field]) {
                            throw new RuntimeException("Existing permission metadata conflicts for {$definition['slug']}; no changes committed.");
                        }
                    }
                    $permissionId = (int) $existing['id'];
                } else {
                    $insert = $pdo->prepare('INSERT INTO permissions (name, slug, module, description, created_at, updated_at) VALUES (:name, :slug, :module, :description, :created_at, :updated_at)');
                    $insert->execute($definition + ['created_at' => $now, 'updated_at' => $now]);
                    $permissionsAdded++;

                    $query->execute(['slug' => $definition['slug']]);
                    $inserted = $query->fetch(PDO::FETCH_ASSOC);
                    if (! is_array($inserted)) {
                        throw new RuntimeException("Inserted permission could not be read back: {$definition['slug']}");
                    }
                    $permissionId = (int) $inserted['id'];
                }

                $grantQuery = $pdo->prepare('SELECT 1 FROM permission_role WHERE role_id = :role_id AND permission_id = :permission_id');
                $grantQuery->execute(['role_id' => $roleId, 'permission_id' => $permissionId]);
                if ($grantQuery->fetchColumn() === false) {
                    $insertGrant = $pdo->prepare('INSERT INTO permission_role (role_id, permission_id, created_at, updated_at) VALUES (:role_id, :permission_id, :created_at, :updated_at)');
                    $insertGrant->execute([
                        'role_id' => $roleId,
                        'permission_id' => $permissionId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $grantsAdded++;
                }

                $verifyGrant = $pdo->prepare('SELECT 1 FROM permission_role WHERE role_id = :role_id AND permission_id = :permission_id');
                $verifyGrant->execute(['role_id' => $roleId, 'permission_id' => $permissionId]);
                if ($verifyGrant->fetchColumn() === false) {
                    throw new RuntimeException("Operational grant verification failed for {$definition['slug']}.");
                }
            }

            self::assertRowsPreserved($beforePermissions, self::rows($pdo, 'SELECT id, name, slug, module, description, created_at, updated_at FROM permissions ORDER BY id'), 'Existing permission rows changed.');
            self::assertRowsPreserved($beforeGrants, self::rows($pdo, 'SELECT role_id, permission_id, created_at, updated_at FROM permission_role ORDER BY role_id, permission_id'), 'Existing permission grants changed.');

            $pdo->commit();

            return ['permissions_added' => $permissionsAdded, 'grants_added' => $grantsAdded];
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $exception;
        }
    }

    /** @return list<array<string, mixed>> */
    private static function rows(PDO $pdo, string $sql): array
    {
        return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @param list<array<string, mixed>> $before @param list<array<string, mixed>> $after */
    private static function assertRowsPreserved(array $before, array $after, string $message): void
    {
        $afterById = [];
        foreach ($after as $row) {
            $key = isset($row['id'])
                ? (string) $row['id']
                : (string) $row['role_id'].':'.(string) $row['permission_id'];
            $afterById[$key] = $row;
        }

        foreach ($before as $row) {
            $key = isset($row['id'])
                ? (string) $row['id']
                : (string) $row['role_id'].':'.(string) $row['permission_id'];
            if (! isset($afterById[$key]) || $afterById[$key] !== $row) {
                throw new RuntimeException($message);
            }
        }
    }
}

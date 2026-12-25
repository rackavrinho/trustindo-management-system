<?php

use Simtrust\NeonOps\NeonOperationalMigrationPlan;
use Simtrust\NeonOps\OperationalRbacProvisioner;

require_once dirname(__DIR__, 2).'/scripts/lib/NeonOperationalMigrationPlan.php';
require_once dirname(__DIR__, 2).'/scripts/lib/OperationalRbacProvisioner.php';
function operationalMigrationFiles(): array
{
    return [
        '2026_11_13_150000_create_suppliers_table',
        ...NeonOperationalMigrationPlan::MIGRATIONS,
    ];
}

function operationalRbacPdo(): PDO
{
    $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('CREATE TABLE roles (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, slug TEXT UNIQUE, description TEXT, is_system INTEGER, created_at TEXT, updated_at TEXT)');
    $pdo->exec('CREATE TABLE permissions (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, slug TEXT UNIQUE, module TEXT, description TEXT, created_at TEXT, updated_at TEXT)');
    $pdo->exec('CREATE TABLE permission_role (role_id INTEGER, permission_id INTEGER, created_at TEXT, updated_at TEXT, PRIMARY KEY (role_id, permission_id))');
    $pdo->exec('CREATE TABLE role_user (user_id INTEGER, role_id INTEGER, PRIMARY KEY (user_id, role_id))');
    $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT UNIQUE)');
    $pdo->exec("INSERT INTO roles (name, slug, description, is_system, created_at, updated_at) VALUES ('Super Admin', 'super_admin', 'existing role', 1, 'old', 'old'), ('Staff', 'staff', 'staff role', 0, 'old', 'old')");
    $pdo->exec("INSERT INTO permissions (name, slug, module, description, created_at, updated_at) VALUES ('Existing permission', 'users.view', 'users', 'unchanged', 'old', 'old')");
    $pdo->exec("INSERT INTO permission_role (role_id, permission_id, created_at, updated_at) VALUES (1, 1, 'old', 'old')");
    $pdo->exec('INSERT INTO role_user (user_id, role_id) VALUES (7, 1)');
    $pdo->exec("INSERT INTO users (id, name, email) VALUES (7, 'Existing Demo Admin', 'demo@example.com')");

    return $pdo;
}

function operationalTableSnapshot(PDO $pdo, string $table, string $orderBy): array
{
    return $pdo->query("SELECT * FROM {$table} ORDER BY {$orderBy}")->fetchAll(PDO::FETCH_ASSOC);
}

it('allows only the planned Operational migrations and rejects any other pending migration', function () {
    $pending = NeonOperationalMigrationPlan::pending(
        operationalMigrationFiles(),
        ['2026_11_13_150000_create_suppliers_table'],
    );

    expect($pending)->toBe(NeonOperationalMigrationPlan::MIGRATIONS);
    expect(fn () => NeonOperationalMigrationPlan::pending(
        operationalMigrationFiles(),
        [],
    ))->toThrow(RuntimeException::class, 'Unexpected migration(s) are pending');

    $referenceMigration = '2026_12_05_130000_create_payment_request_purchase_request_pivot';
    $available = [...operationalMigrationFiles(), $referenceMigration];
    expect(NeonOperationalMigrationPlan::pending(
        $available,
        ['2026_11_13_150000_create_suppliers_table', $referenceMigration],
    ))->toBe(NeonOperationalMigrationPlan::MIGRATIONS);
    expect(fn () => NeonOperationalMigrationPlan::pending(
        $available,
        ['2026_11_13_150000_create_suppliers_table'],
    ))->toThrow(RuntimeException::class, 'Unexpected migration(s) are pending');
});

it('rejects migration history and table states that could indicate partial manual changes', function () {
    expect(fn () => NeonOperationalMigrationPlan::assertSchemaState(
        [NeonOperationalMigrationPlan::MIGRATIONS[0]],
        [],
    ))->toThrow(RuntimeException::class, 'Migration/schema state differs');

    expect(fn () => NeonOperationalMigrationPlan::assertSchemaState(
        [],
        ['fleet_units'],
    ))->toThrow(RuntimeException::class, 'Migration/schema state differs');

    $migration = NeonOperationalMigrationPlan::MIGRATIONS[2];
    expect(fn () => NeonOperationalMigrationPlan::assertSchemaState(
        [$migration],
        ['fleet_units', 'operational_schedules'],
        [],
    ))->toThrow(RuntimeException::class, 'Migration/schema state differs');
    $deliveryMigration = NeonOperationalMigrationPlan::MIGRATIONS[3];
    expect(fn () => NeonOperationalMigrationPlan::assertSchemaState(
        [$deliveryMigration],
        ['fleet_units', 'operational_schedules'],
        [],
    ))->toThrow(RuntimeException::class, 'Migration/schema state differs');
    expect(fn () => NeonOperationalMigrationPlan::assertSchemaState(
        [],
        ['fleet_units', 'operational_schedules'],
        ['operational_schedules.quotation_id'],
    ))->toThrow(RuntimeException::class, 'Migration/schema state differs');

    $reconciliationTables = ['operational_reconciliations', 'operational_reconciliation_delivery_note'];
    $reconciliationMigration = NeonOperationalMigrationPlan::MIGRATIONS[4];
    expect(fn () => NeonOperationalMigrationPlan::assertSchemaState(
        [$reconciliationMigration],
        [...$reconciliationTables],
    ))->toThrow(RuntimeException::class, 'Migration/schema state differs');

    $invoicePivotMigration = NeonOperationalMigrationPlan::MIGRATIONS[5];
    expect(fn () => NeonOperationalMigrationPlan::assertSchemaState(
        [$invoicePivotMigration],
        ['customer_invoice_operational_reconciliation'],
    ))->toThrow(RuntimeException::class, 'Migration/schema state differs');

    NeonOperationalMigrationPlan::assertSchemaState(
        NeonOperationalMigrationPlan::MIGRATIONS,
        ['fleet_units', 'operational_schedules', ...$reconciliationTables, 'customer_invoice_operational_reconciliation'],
        [
            'operational_schedules.quotation_id', 'delivery_notes.operational_schedule_id',
            'operational_reconciliations.reconciliation_uuid', 'operational_reconciliations.customer_id',
            'operational_reconciliation_delivery_note.operational_reconciliation_id', 'operational_reconciliation_delivery_note.delivery_note_id',
            'customer_invoice_operational_reconciliation.customer_invoice_id', 'customer_invoice_operational_reconciliation.operational_reconciliation_id',
        ],
    );
});

it('keeps the audited Operational allowlist unchanged and marks the local lifecycle migration as excluded', function () {
    $root = dirname(__DIR__, 2);
    $manifest = file($root.'/scripts/neon-demo-migrations.sha256', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $hashes = [];
    foreach ($manifest as $line) {
        preg_match('/^([a-f0-9]{64})  (.+)$/', $line, $matches);
        $hashes[$matches[2]] = $matches[1];
    }

    foreach (NeonOperationalMigrationPlan::MIGRATIONS as $migration) {
        $filename = $migration.'.php';
        expect($hashes[$filename] ?? null)->toBe(hash_file('sha256', $root.'/database/migrations/'.$filename));
    }

    $sourceFiles = array_map('basename', glob($root.'/database/migrations/*.php') ?: []);
    $unapprovedLocalMigrations = array_values(array_diff($sourceFiles, array_keys($hashes)));
    sort($unapprovedLocalMigrations, SORT_STRING);
    expect($unapprovedLocalMigrations)->toBe([
        '2026_12_08_090000_add_business_draft_soft_deletes.php',
        '2026_12_08_100000_add_purchasing_draft_soft_deletes.php',
        '2026_12_08_170000_add_company_app_icon_and_favicon_paths.php',
        '2026_12_09_090000_add_quotation_department_ownership.php',
        '2026_12_09_100000_add_calculation_department_ownership.php',
        '2026_12_10_090000_add_controlled_business_record_soft_deletes.php',
    ]);
});

it('adds only the operational permissions and grants while preserving existing rows and accounts', function () {
    $pdo = operationalRbacPdo();
    $beforeRoles = operationalTableSnapshot($pdo, 'roles', 'id');
    $beforePermissions = operationalTableSnapshot($pdo, 'permissions', 'id');
    $beforeGrants = operationalTableSnapshot($pdo, 'permission_role', 'role_id, permission_id');
    $beforeRoleUsers = operationalTableSnapshot($pdo, 'role_user', 'user_id, role_id');
    $beforeUsers = operationalTableSnapshot($pdo, 'users', 'id');

    $result = OperationalRbacProvisioner::provision($pdo);

    expect($result)->toBe(['permissions_added' => 11, 'grants_added' => 11])
        ->and(operationalTableSnapshot($pdo, 'roles', 'id'))->toBe($beforeRoles)
        ->and(operationalTableSnapshot($pdo, 'role_user', 'user_id, role_id'))->toBe($beforeRoleUsers)
        ->and(operationalTableSnapshot($pdo, 'users', 'id'))->toBe($beforeUsers)
        ->and(array_slice(operationalTableSnapshot($pdo, 'permissions', 'id'), 0, count($beforePermissions)))->toBe($beforePermissions)
        ->and(array_slice(operationalTableSnapshot($pdo, 'permission_role', 'role_id, permission_id'), 0, count($beforeGrants)))->toBe($beforeGrants)
        ->and((int) $pdo->query('SELECT COUNT(*) FROM permissions')->fetchColumn())->toBe(12)
        ->and((int) $pdo->query('SELECT COUNT(*) FROM permission_role')->fetchColumn())->toBe(12);

    expect(OperationalRbacProvisioner::provision($pdo))->toBe(['permissions_added' => 0, 'grants_added' => 0]);
});

it('rolls back all operational inserts if existing permission metadata conflicts', function () {
    $pdo = operationalRbacPdo();
    $lastPermission = OperationalRbacProvisioner::PERMISSIONS[7];
    $insert = $pdo->prepare('INSERT INTO permissions (name, slug, module, description, created_at, updated_at) VALUES (:name, :slug, :module, :description, :created_at, :updated_at)');
    $insert->execute(array_replace($lastPermission, ['description' => 'conflicting existing metadata', 'created_at' => 'old', 'updated_at' => 'old']));
    $beforePermissions = operationalTableSnapshot($pdo, 'permissions', 'id');
    $beforeGrants = operationalTableSnapshot($pdo, 'permission_role', 'role_id, permission_id');

    expect(fn () => OperationalRbacProvisioner::provision($pdo))
        ->toThrow(RuntimeException::class, 'Existing permission metadata conflicts');
    expect(operationalTableSnapshot($pdo, 'permissions', 'id'))->toBe($beforePermissions)
        ->and(operationalTableSnapshot($pdo, 'permission_role', 'role_id, permission_id'))->toBe($beforeGrants)
        ->and($pdo->inTransaction())->toBeFalse();
});

it('fails closed if the provisioner definitions drift from RbacSeeder', function () {
    OperationalRbacProvisioner::assertSeederMatches(dirname(__DIR__, 2));

    expect(array_column(OperationalRbacProvisioner::PERMISSIONS, 'slug'))->toBe([
        'fleet_units.view',
        'fleet_units.create',
        'operational_schedules.view',
        'operational_schedules.create',
        'operational_monitoring.view',
        'operational_schedules.quotation_reference',
        'operational_delivery_notes.view',
        'operational_delivery_notes.create',
        'operational_reconciliations.view',
        'operational_reconciliations.create',
        'customer_invoices.operational_reconciliation_reference',
    ]);
});

it('keeps department-assignment permissions mapped but outside automatic grants and the Operational allowlist', function () {
    $root = dirname(__DIR__, 2);
    $permissions = require $root.'/config/permissions.php';
    $moduleAccess = require $root.'/config/module_access.php';
    $rbac = require $root.'/config/rbac.php';
    $permissionModules = array_column($permissions, 'module', 'slug');
    $automaticGrantSlugs = $rbac['default_role_permissions']['super_admin'];

    $assignmentModules = [
        'vendor_purchase_orders.assign_department' => ['vendor_purchase_orders', 'purchasing'],
        'goods_receipts.assign_department' => ['goods_receipts', 'purchasing'],
        'vendor_quotations.assign_department' => ['vendor_quotations', 'purchasing'],
        'purchase_requests.assign_department' => ['purchase_requests', 'accounting'],
        'payment_requests.assign_department' => ['payment_requests', 'accounting'],
    ];
    foreach ($assignmentModules as $slug => [$module, $accessModule]) {
        expect($permissionModules[$slug] ?? null)->toBe($module)
            ->and($moduleAccess['permission_modules'][$slug] ?? null)->toBe($accessModule)
            ->and(in_array($slug, $automaticGrantSlugs, true))->toBeFalse()
            ->and(in_array($slug, array_column(OperationalRbacProvisioner::PERMISSIONS, 'slug'), true))->toBeFalse();
    }

    foreach (['purchase_requests.submit', 'purchase_requests.review', 'purchase_requests.approve', 'purchase_requests.reject'] as $slug) {
        expect($permissionModules[$slug] ?? null)->toBe('purchase_requests')
            ->and($moduleAccess['permission_modules'][$slug] ?? null)->toBe('accounting')
            ->and(in_array($slug, $automaticGrantSlugs, true))->toBeFalse()
            ->and(in_array($slug, array_column(OperationalRbacProvisioner::PERMISSIONS, 'slug'), true))->toBeFalse();
    }

    expect(array_values(array_intersect($automaticGrantSlugs, ['qms.access', 'internal_audits.view', 'problem_records.view'])))
        ->toBe(['qms.access', 'internal_audits.view', 'problem_records.view'])
        ->and(array_filter($automaticGrantSlugs, fn (string $slug): bool => preg_match('/^(internal_audits\.|problem_records\.|medical_records\.)/', $slug) === 1
            && ! in_array($slug, ['internal_audits.view', 'problem_records.view'], true)))
        ->toBe([]);
});

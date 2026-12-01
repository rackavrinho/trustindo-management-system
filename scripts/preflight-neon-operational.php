<?php

declare(strict_types=1);

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Migrations\DatabaseMigrationRepository;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Simtrust\NeonOps\NeonOperationalMigrationPlan;
use Symfony\Component\Console\Output\ConsoleOutput;

$autoload = dirname(__DIR__).'/vendor/autoload.php';
$migrationPlan = __DIR__.'/lib/NeonOperationalMigrationPlan.php';
if (! is_file($autoload) || ! is_readable($autoload)) {
    fwrite(STDERR, "ABORT: Composer autoloader is missing; install project dependencies first.\n");
    exit(1);
}
if (! is_file($migrationPlan) || ! is_readable($migrationPlan)) {
    fwrite(STDERR, "ABORT: Operational migration plan class file is missing.\n");
    exit(1);
}

require $autoload;
require $migrationPlan;

$requiredClasses = [
    NeonOperationalMigrationPlan::class,
    DatabaseMigrationRepository::class,
    Migrator::class,
    Capsule::class,
    Filesystem::class,
    Facade::class,
    ConsoleOutput::class,
];
foreach ($requiredClasses as $class) {
    if (! class_exists($class)) {
        fwrite(STDERR, "ABORT: Required class is unavailable: {$class}\n");
        exit(1);
    }
}
if (! extension_loaded('pdo_pgsql')) {
    fwrite(STDERR, "ABORT: Required PHP extension pdo_pgsql is unavailable.\n");
    exit(1);
}

$root = dirname(__DIR__);
$apply = ($argv[1] ?? '') === '--apply';
if (($argv[1] ?? '') !== '' && ! $apply) {
    fwrite(STDERR, "Usage: php scripts/preflight-neon-operational.php [--apply]\n");
    exit(2);
}

$abort = static function (string $message): never {
    fwrite(STDERR, "ABORT: {$message}\n");
    exit(1);
};

$prompt = static function (string $label): string {
    fwrite(STDOUT, $label);
    $value = fgets(STDIN);

    return $value === false ? '' : trim($value);
};

$secret = static function (string $label) use ($abort): string {
    if (PHP_OS_FAMILY === 'Windows') {
        $abort('Hidden password input is not configured for Windows; use a supported interactive Unix terminal.');
    }
    if (! function_exists('shell_exec') || ! stream_isatty(STDIN)) {
        $abort('Use an interactive terminal to read the database password without echo.');
    }

    fwrite(STDOUT, $label);
    if (PHP_OS_FAMILY !== 'Windows') {
        $output = shell_exec('stty -echo 2>&1');
        if ($output !== null && trim($output) !== '') {
            $abort('Could not disable terminal echo.');
        }
    }

    try {
        $value = fgets(STDIN);
    } finally {
        if (PHP_OS_FAMILY !== 'Windows') {
            shell_exec('stty echo');
            fwrite(STDOUT, "\n");
        }
    }

    return $value === false ? '' : rtrim($value, "\r\n");
};

$host = strtolower($prompt('Neon Production direct hostname (without port): '));
if ($host === '' || str_contains($host, '://') || str_contains($host, '/') || str_contains($host, '@') || str_contains($host, ':')
    || ! preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)*\.neon\.tech$/', $host)
    || str_contains($host, 'pooler')) {
    $abort('Enter a direct *.neon.tech hostname only; pooler hosts are not allowed.');
}

$password = $secret('Neon database password (input hidden): ');
if ($password === '') {
    $abort('Database password is required.');
}

$manifestPath = __DIR__.'/neon-demo-migrations.sha256';
$manifest = is_file($manifestPath) ? file($manifestPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : false;
if ($manifest === false) {
    $abort('Audited migration hash manifest is missing.');
}
$manifestHashes = [];
foreach ($manifest as $line) {
    if (! preg_match('/^([a-f0-9]{64})  ([0-9]{4}_[0-9]{2}_[0-9]{2}_[0-9]{6}_[a-z0-9_]+\.php)$/', $line, $matches)) {
        $abort('Audited migration hash manifest is malformed.');
    }
    $manifestHashes[$matches[2]] = $matches[1];
}
foreach (NeonOperationalMigrationPlan::MIGRATIONS as $migration) {
    $filename = $migration.'.php';
    $actualHash = hash_file('sha256', $root.'/database/migrations/'.$filename);
    if (! isset($manifestHashes[$filename]) || ! is_string($actualHash) || ! hash_equals($manifestHashes[$filename], $actualHash)) {
        $abort("Operational migration hash differs from the audited manifest: {$filename}");
    }
}

$confirmation = $prompt($apply
    ? "Type APPLY OPERATIONAL MIGRATIONS {$host} neondb: "
    : "Type READONLY PREFLIGHT {$host} neondb: ");
$expectedConfirmation = ($apply ? 'APPLY OPERATIONAL MIGRATIONS ' : 'READONLY PREFLIGHT ').$host.' neondb';
if (! hash_equals($expectedConfirmation, $confirmation)) {
    $abort('Confirmation did not match.');
}

$port = 5432;
$database = 'neondb';
$username = $apply ? 'neondb_owner' : 'neondb_readonly';
try {
    $pdo = new PDO(
        "pgsql:host={$host};port={$port};dbname={$database};sslmode=verify-full",
        $username,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
    );
} catch (Throwable) {
    unset($password);
    $abort('Direct TLS connection failed. Credentials and details are withheld.');
}
if (! $apply) {
    unset($password);
}

try {
    // Use the intended application schema for every unqualified metadata query.
    $pdo->exec('SET search_path TO public');
    // Enforce read-only behavior at PostgreSQL session level, even if future
    // preflight code accidentally attempts DML or DDL.
    if (! $apply) {
        $pdo->exec('SET default_transaction_read_only = on');
        if ($pdo->query('SHOW default_transaction_read_only')->fetchColumn() !== 'on') {
            $abort('Could not enforce a read-only PostgreSQL session.');
        }
    }
} catch (Throwable) {
    $abort('Could not configure the PostgreSQL session safely.');
}

$identity = $pdo->query('SELECT current_database() AS db, current_user AS role')->fetch(PDO::FETCH_ASSOC);
if (($identity['db'] ?? null) !== 'neondb' || ($identity['role'] ?? null) !== $username) {
    $abort("Database identity must be neondb / {$username}.");
}

$files = array_map('basename', glob($root.'/database/migrations/*.php') ?: []);
$available = array_map(static fn (string $file): string => substr($file, 0, -4), $files);
$tables = $pdo->query('SELECT tablename FROM pg_catalog.pg_tables WHERE schemaname = current_schema()')->fetchAll(PDO::FETCH_COLUMN);
$columnRows = $pdo->query('SELECT c.relname AS table_name, a.attname AS column_name FROM pg_catalog.pg_attribute a JOIN pg_catalog.pg_class c ON c.oid = a.attrelid JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace WHERE n.nspname = current_schema() AND a.attnum > 0 AND NOT a.attisdropped')->fetchAll(PDO::FETCH_ASSOC);
$columns = array_map(static fn (array $row): string => $row['table_name'].'.'.$row['column_name'], $columnRows);
if (! in_array('migrations', $tables, true)) {
    $abort('Laravel migrations repository is missing; this is not an incremental target.');
}
$applied = $pdo->query('SELECT migration FROM migrations ORDER BY migration')->fetchAll(PDO::FETCH_COLUMN);

try {
    $pending = NeonOperationalMigrationPlan::pending($available, $applied);
    NeonOperationalMigrationPlan::assertSchemaState($applied, $tables, $columns);
} catch (Throwable $exception) {
    $abort($exception->getMessage());
}

fwrite(STDOUT, 'Database identity PASS: neondb / role '.($identity['role'] ?? 'unknown')."; host is a direct Neon endpoint.\n");
fwrite(STDOUT, 'Applied target migrations: '.count(array_intersect(NeonOperationalMigrationPlan::MIGRATIONS, $applied)).'/'.count(NeonOperationalMigrationPlan::MIGRATIONS)."\n");
fwrite(STDOUT, 'Pending migrations: '.($pending === [] ? 'none' : implode(', ', $pending))."\n");
if (! $apply) {
    fwrite(STDOUT, "READ-ONLY PREFLIGHT PASS; no database writes were performed.\n");
    exit(0);
}
if ($pending === []) {
    fwrite(STDOUT, "Nothing to migrate.\n");
    exit(0);
}

// Keep a session-level lock for this procedure and recheck identity/plan immediately before DDL.
$pdo->query("SELECT pg_advisory_lock(hashtext('simtrust-neon-operational-migrations'))");
try {
    $identity = $pdo->query('SELECT current_database() AS db, current_user AS role')->fetch(PDO::FETCH_ASSOC);
    if (($identity['db'] ?? null) !== 'neondb' || ($identity['role'] ?? null) !== 'neondb_owner') {
        throw new RuntimeException('Apply requires database neondb and role neondb_owner.');
    }

    $applied = $pdo->query('SELECT migration FROM migrations ORDER BY migration')->fetchAll(PDO::FETCH_COLUMN);
    $tables = $pdo->query('SELECT tablename FROM pg_catalog.pg_tables WHERE schemaname = current_schema()')->fetchAll(PDO::FETCH_COLUMN);
    $columnRows = $pdo->query('SELECT c.relname AS table_name, a.attname AS column_name FROM pg_catalog.pg_attribute a JOIN pg_catalog.pg_class c ON c.oid = a.attrelid JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace WHERE n.nspname = current_schema() AND a.attnum > 0 AND NOT a.attisdropped')->fetchAll(PDO::FETCH_ASSOC);
    $columns = array_map(static fn (array $row): string => $row['table_name'].'.'.$row['column_name'], $columnRows);
    $pending = NeonOperationalMigrationPlan::pending($available, $applied);
    NeonOperationalMigrationPlan::assertSchemaState($applied, $tables, $columns);

    if ($pending === []) {
        fwrite(STDOUT, "Nothing to migrate after locked recheck.\n");
        exit(0);
    }

    $capsule = new Capsule;
    $capsule->addConnection([
        'driver' => 'pgsql',
        'host' => $host,
        'port' => $port,
        'database' => $database,
        'username' => $username,
        'password' => $password,
        'charset' => 'utf8',
        'prefix' => '',
        'prefix_indexes' => true,
        'search_path' => 'public',
        'sslmode' => 'verify-full',
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
    ], 'pgsql');

    unset($password);
    $manager = $capsule->getDatabaseManager();
    $manager->setDefaultConnection('pgsql');
    $capsule->setAsGlobal();
    $capsule->bootEloquent();
    $capsule->getContainer()->instance('db', $manager);
    $capsule->getContainer()->instance('db.schema', $manager->connection('pgsql')->getSchemaBuilder());
    Facade::setFacadeApplication($capsule->getContainer());
    if (! class_exists('DB', false)) {
        class_alias(DB::class, 'DB');
    }

    $laravelIdentity = $manager->connection('pgsql')->selectOne('select current_database() as db, current_user as role');
    if ($laravelIdentity->db !== 'neondb' || $laravelIdentity->role !== 'neondb_owner') {
        throw new RuntimeException('Laravel migration connection identity check failed.');
    }

    $repository = new DatabaseMigrationRepository($manager, 'migrations');
    $repository->setSource('pgsql');
    if (! $repository->repositoryExists()) {
        throw new RuntimeException('Migration repository disappeared before migration.');
    }

    $migrator = new class($repository, $manager, new Filesystem) extends Migrator
    {
        public function runExactFiles(array $files, array $options = []): array
        {
            return $this->run($files, $options);
        }
    };
    $migrator->setConnection('pgsql')->setOutput(new ConsoleOutput);
    $targetPaths = array_map(static fn (string $name): string => $root.'/database/migrations/'.$name.'.php', $pending);
    $migrator->runExactFiles($targetPaths, ['pretend' => false, 'step' => true]);

    $appliedAfter = $pdo->query('SELECT migration FROM migrations ORDER BY migration')->fetchAll(PDO::FETCH_COLUMN);
    $tablesAfter = $pdo->query('SELECT tablename FROM pg_catalog.pg_tables WHERE schemaname = current_schema()')->fetchAll(PDO::FETCH_COLUMN);
    $columnRowsAfter = $pdo->query('SELECT c.relname AS table_name, a.attname AS column_name FROM pg_catalog.pg_attribute a JOIN pg_catalog.pg_class c ON c.oid = a.attrelid JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace WHERE n.nspname = current_schema() AND a.attnum > 0 AND NOT a.attisdropped')->fetchAll(PDO::FETCH_ASSOC);
    $columnsAfter = array_map(static fn (array $row): string => $row['table_name'].'.'.$row['column_name'], $columnRowsAfter);
    $stillPending = NeonOperationalMigrationPlan::pending($available, $appliedAfter);
    NeonOperationalMigrationPlan::assertSchemaState($appliedAfter, $tablesAfter, $columnsAfter);
    if ($stillPending !== []) {
        throw new RuntimeException('Post-migration verification found target migrations still pending.');
    }

    fwrite(STDOUT, "Operational migration PASS: only the approved target files were run and verified.\n");
} finally {
    $pdo->query("SELECT pg_advisory_unlock(hashtext('simtrust-neon-operational-migrations'))");
}

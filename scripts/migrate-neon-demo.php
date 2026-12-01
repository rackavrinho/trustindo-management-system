<?php

declare(strict_types=1);

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Migrations\DatabaseMigrationRepository;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;

require dirname(__DIR__).'/vendor/autoload.php';

$root = dirname(__DIR__);
$manifestPath = $root.'/scripts/neon-demo-migrations.sha256';
$migrationDirectory = $root.'/database/migrations';

$abort = static function (string $message): never {
    fwrite(STDERR, "ABORT: {$message}\n");
    exit(1);
};

if (PHP_SAPI !== 'cli' || ! extension_loaded('pdo_pgsql')) {
    $abort('Run this script with PHP CLI and pdo_pgsql enabled.');
}

if (! is_file($manifestPath)) {
    $abort('Audited migration manifest is missing.');
}

$expectedHashes = [];
foreach (file($manifestPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    if (! preg_match('/^([a-f0-9]{64})  ([0-9]{4}_[0-9]{2}_[0-9]{2}_[0-9]{6}_[a-z0-9_]+\.php)$/', $line, $matches)) {
        $abort('Migration manifest contains an invalid entry.');
    }
    $expectedHashes[$matches[2]] = $matches[1];
}

$actualFiles = array_map('basename', glob($migrationDirectory.'/*.php') ?: []);
sort($actualFiles, SORT_STRING);
$manifestFiles = array_keys($expectedHashes);
sort($manifestFiles, SORT_STRING);
if ($actualFiles !== $manifestFiles) {
    $abort('Migration file set changed since audit; review and regenerate the manifest.');
}

foreach ($expectedHashes as $file => $hash) {
    if (! hash_equals($hash, (string) hash_file('sha256', $migrationDirectory.'/'.$file))) {
        $abort("Migration changed since audit: {$file}");
    }
}

$readLine = static function (string $prompt): string {
    fwrite(STDOUT, $prompt);
    $line = fgets(STDIN);

    return $line === false ? '' : trim($line);
};

$host = strtolower($readLine('Direct Neon hostname (without port): '));
if ($host === '' || str_contains($host, '://') || str_contains($host, '/') || str_contains($host, '@') || str_contains($host, ':')) {
    $abort('Enter only a hostname, without URL, credentials, path, or port.');
}
if (! preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)*\.neon\.tech$/', $host)) {
    $abort('Host must be under *.neon.tech.');
}
if (str_contains($host, '-pooler.') || str_contains($host, 'pooler')) {
    $abort('Pooler hosts are not allowed for migrations; use the Neon direct endpoint.');
}

fwrite(STDOUT, 'Neon PostgreSQL password (input hidden): ');
if (PHP_OS_FAMILY !== 'Windows' && (! function_exists('shell_exec') || ! stream_isatty(STDIN))) {
    $abort('A real interactive terminal is required to read the password without echo.');
}
if (PHP_OS_FAMILY !== 'Windows') {
    $sttyOutput = shell_exec('stty -echo 2>&1');
    if ($sttyOutput !== null && trim($sttyOutput) !== '') {
        $abort('Could not disable terminal echo for password input.');
    }
}
$password = fgets(STDIN);
if (PHP_OS_FAMILY !== 'Windows') {
    shell_exec('stty echo');
    fwrite(STDOUT, "\n");
}
$password = $password === false ? '' : rtrim($password, "\r\n");
if ($password === '') {
    $abort('Password is required.');
}

$confirm = $readLine('Type MIGRATE neondb to continue: ');
if (! hash_equals('MIGRATE neondb', $confirm)) {
    $abort('Confirmation did not match.');
}

// Build a clean process-local environment. Never load .env or configuration cache.
foreach (['DB_URL', 'DATABASE_URL', 'DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'DB_SSLMODE', 'APP_CONFIG_CACHE'] as $key) {
    putenv($key);
    unset($_ENV[$key], $_SERVER[$key]);
}
foreach (['APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'DB_CONNECTION' => 'pgsql'] as $key => $value) {
    putenv("{$key}={$value}");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

$port = 5432;
$database = 'neondb';
$username = 'neondb_owner';

try {
    $pdo = new PDO(
        "pgsql:host={$host};port={$port};dbname={$database};sslmode=verify-full",
        $username,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
} catch (Throwable $exception) {
    $abort('Direct TLS connection failed. Check hostname, Neon password, network access, and CA configuration. Details withheld.');
}

$identity = $pdo->query('SELECT current_database() AS db, current_user AS role, inet_server_addr()::text AS server_addr')->fetch(PDO::FETCH_ASSOC);
if (($identity['db'] ?? null) !== 'neondb' || ($identity['role'] ?? null) !== 'neondb_owner') {
    $abort('Connected database identity does not match the approved Neon demo target.');
}

$tables = (int) $pdo->query("SELECT count(*) FROM information_schema.tables WHERE table_schema = current_schema() AND table_type = 'BASE TABLE'")->fetchColumn();
if ($tables !== 0) {
    $abort("Expected an empty schema before first migration; found {$tables} base tables.");
}

fwrite(STDOUT, "Verified target: database=neondb role=neondb_owner host={$host} schema_tables=0\n");
fwrite(STDOUT, 'Migration count: '.count($manifestFiles)." (audited SHA-256 manifest matched)\n");

// Configure Laravel's migration runner without booting the app, reading .env, or cache.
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
    'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
], 'pgsql');
$capsule->getDatabaseManager()->setDefaultConnection('pgsql');
unset($password);
$capsule->setAsGlobal();
$capsule->bootEloquent();
$capsule->getContainer()->instance('db', $db = $capsule->getDatabaseManager());
$capsule->getContainer()->instance('db.schema', $db->connection('pgsql')->getSchemaBuilder());
Facade::setFacadeApplication($capsule->getContainer());

// A few migration files use Laravel's configured DB facade alias.
if (! class_exists('DB', false)) {
    class_alias(DB::class, 'DB');
}

$pdoIdentity = $db->connection('pgsql')->selectOne('select current_database() as db, current_user as role');
if ($pdoIdentity->db !== 'neondb' || $pdoIdentity->role !== 'neondb_owner') {
    $abort('Laravel migration connection identity check failed.');
}
if ($db->connection('pgsql')->getSchemaBuilder()->getTables()) {
    $abort('Laravel connection reports existing tables; refusing migration.');
}

$repository = new DatabaseMigrationRepository($db, 'migrations');
$repository->setSource('pgsql');
if (! $repository->repositoryExists()) {
    $repository->createRepository();
}
$migrator = new Migrator($repository, $db, new Filesystem);
$migrator->setConnection('pgsql');
$migrator->run([$migrationDirectory], ['pretend' => false, 'step' => true]);

fwrite(STDOUT, "Migration run completed against verified Neon demo database neondb.\n");

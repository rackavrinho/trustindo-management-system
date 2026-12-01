<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';
require __DIR__.'/lib/OperationalRbacProvisioner.php';

$abort = static function (string $message): never {
    fwrite(STDERR, "ABORT: {$message}\n");
    exit(1);
};

if (PHP_SAPI !== 'cli' || ! extension_loaded('pdo_pgsql')) {
    $abort('Run with PHP CLI and pdo_pgsql enabled.');
}

try {
    OperationalRbacProvisioner::assertSeederMatches(dirname(__DIR__).'/database/seeders/RbacSeeder.php');
} catch (Throwable $exception) {
    $abort($exception->getMessage());
}

$prompt = static function (string $label): string {
    fwrite(STDOUT, $label);
    $value = fgets(STDIN);

    return $value === false ? '' : trim($value);
};

$secret = static function (string $label) use ($abort): string {
    if (PHP_OS_FAMILY !== 'Windows' && (! function_exists('shell_exec') || ! stream_isatty(STDIN))) {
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

try {
    $pdo = new PDO(
        "pgsql:host={$host};port=5432;dbname=neondb;sslmode=verify-full",
        'neondb_owner',
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
    );
} catch (Throwable) {
    $abort('Direct TLS connection failed. Credentials and details are withheld.');
}
unset($password);

$identity = $pdo->query('SELECT current_database() AS db, current_user AS role')->fetch(PDO::FETCH_ASSOC);
if (($identity['db'] ?? null) !== 'neondb' || ($identity['role'] ?? null) !== 'neondb_owner') {
    $abort('Database identity is not neondb / neondb_owner.');
}

fwrite(STDOUT, "Read-only preflight PASS: database=neondb, role=neondb_owner, Operational definitions match RbacSeeder.\n");
$confirmation = $prompt("Type PROVISION OPERATIONAL RBAC {$host} neondb: ");
if (! hash_equals("PROVISION OPERATIONAL RBAC {$host} neondb", $confirmation)) {
    $abort('Confirmation did not match; no changes made.');
}

try {
    $result = OperationalRbacProvisioner::provision($pdo);
} catch (Throwable $exception) {
    $abort('RBAC transaction failed and was rolled back. Details withheld.');
}

fwrite(STDOUT, 'Operational RBAC PASS: permissions_added='.$result['permissions_added'].', super_admin_grants_added='.$result['grants_added'].". Existing permissions and grants were preserved.\n");

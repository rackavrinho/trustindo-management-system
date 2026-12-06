<?php

declare(strict_types=1);

use App\Models\Role;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Hashing\HashManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;

require dirname(__DIR__).'/vendor/autoload.php';

$root = dirname(__DIR__);
$abort = static function (string $message): never {
    fwrite(STDERR, "ABORT: {$message}\n");
    exit(1);
};

if (PHP_SAPI !== 'cli' || ! extension_loaded('pdo_pgsql')) {
    $abort('Run with PHP CLI and pdo_pgsql enabled.');
}

// Fail closed if public registration or Fortify 2FA configuration has drifted.
$fortifyPath = $root.'/config/fortify.php';
$fortifySource = file_get_contents($fortifyPath);
if ($fortifySource === false
    || ! preg_match('/^[ \t]*Features::twoFactorAuthentication\(/m', $fortifySource)
    || preg_match('/^[ \t]*Features::registration\(/m', $fortifySource)) {
    $abort('Fortify 2FA or public-registration policy differs from the reviewed configuration.');
}

$rbacSource = file_get_contents($root.'/database/seeders/RbacSeeder.php');
if ($rbacSource === false
    || ! preg_match('/\$permissions\s*=\s*\[(.*?)\n\s{12}\];/s', $rbacSource, $permissionBlock)
    || ! preg_match('/in_array\(\$data\[\'module\'\],\s*\[(.*?)\],\s*true\)/s', $rbacSource, $excludedBlock)) {
    $abort('Could not parse the reviewed RbacSeeder rule set.');
}
$permissionRows = [];
preg_match_all("/\[\s*'name'\s*=>\s*'([^']*)',\s*'slug'\s*=>\s*'([^']+)',\s*'module'\s*=>\s*'([^']+)',\s*'description'\s*=>\s*'[^']*',\s*\]/s", $permissionBlock[1], $permissionMatches, PREG_SET_ORDER);
foreach ($permissionMatches as $permissionMatch) {
    $permissionRows[$permissionMatch[2]] = $permissionMatch[3];
}
if (count($permissionRows) < 1) {
    $abort('No permission definitions were found in RbacSeeder.');
}
if (count($permissionMatches) !== 109 || count($permissionRows) !== 109) {
    $abort('Expected exactly 109 unique RbacSeeder permission definitions; audit the seeder before provisioning.');
}
$departmentAssignmentPermissions = [
    'vendor_purchase_orders.assign_department' => 'vendor_purchase_orders',
    'goods_receipts.assign_department' => 'goods_receipts',
    'vendor_quotations.assign_department' => 'vendor_quotations',
    'purchase_requests.assign_department' => 'purchase_requests',
    'payment_requests.assign_department' => 'payment_requests',
];
foreach ($departmentAssignmentPermissions as $slug => $module) {
    if (($permissionRows[$slug] ?? null) !== $module) {
        $abort('A required department-assignment permission is missing or has changed module.');
    }
}
$purchaseRequestWorkflowPermissions = [
    'purchase_requests.submit',
    'purchase_requests.review',
    'purchase_requests.approve',
    'purchase_requests.reject',
];
foreach ($purchaseRequestWorkflowPermissions as $slug) {
    if (($permissionRows[$slug] ?? null) !== 'purchase_requests') {
        $abort('A required Purchase Request workflow permission is missing or has changed module.');
    }
}
$moduleAccessSource = file_get_contents($root.'/config/module_access.php');
if ($moduleAccessSource === false) {
    $abort('Could not read the permission-to-module configuration.');
}
foreach ($departmentAssignmentPermissions as $slug => $module) {
    $expectedAccessModule = in_array($module, ['purchase_requests', 'payment_requests'], true) ? 'accounting' : 'purchasing';
    if (! preg_match("/'".preg_quote($slug, '/')."'\\s*=>\\s*'".preg_quote($expectedAccessModule, '/')."'/", $moduleAccessSource)) {
        $abort('A department-assignment permission is not mapped to its owning module.');
    }
}
foreach ($purchaseRequestWorkflowPermissions as $slug) {
    if (! preg_match("/'".preg_quote($slug, '/')."'\\s*=>\\s*'accounting'/", $moduleAccessSource)) {
        $abort('A Purchase Request workflow permission is not mapped to Accounting.');
    }
}
$excludedModules = [];
preg_match_all("/'([^']+)'/", $excludedBlock[1], $excludedMatches);
$excludedModules = $excludedMatches[1];
$explicitGrantSlugs = [];
foreach (['superAdminSalesPermissionSlugs', 'superAdminAccountingPermissionSlugs', 'superAdminPurchasingPermissionSlugs', 'superAdminOperationalPermissionSlugs', 'superAdminHrgaPermissionSlugs'] as $grantList) {
    if (! preg_match('/\$'.preg_quote($grantList, '/').'\s*=\s*\[(.*?)\n\s{12}\];/s', $rbacSource, $grantBlock)) {
        $abort('Could not parse an explicit Super Admin permission list.');
    }
    preg_match_all("/'([^']+)'/", $grantBlock[1], $grantMatches);
    $explicitGrantSlugs = [...$explicitGrantSlugs, ...$grantMatches[1]];
}
$expectedPermissionSlugs = [];
foreach ($permissionRows as $slug => $module) {
    if (! in_array($module, $excludedModules, true) || in_array($slug, $explicitGrantSlugs, true)) {
        $expectedPermissionSlugs[] = $slug;
    }
}
if (array_diff($explicitGrantSlugs, array_keys($permissionRows)) !== []) {
    $abort('RbacSeeder references a Super Admin grant without a permission definition.');
}
if (array_intersect($purchaseRequestWorkflowPermissions, $explicitGrantSlugs) !== []) {
    $abort('Purchase Request workflow permissions must not be granted automatically.');
}
if (array_intersect(array_keys($departmentAssignmentPermissions), $explicitGrantSlugs) !== []) {
    $abort('Department-assignment permissions must remain explicitly granted, not default-granted.');
}
foreach ($explicitGrantSlugs as $slug) {
    if (preg_match('/^(qms\\.|internal_audits\\.|problem_records\\.|medical_records\\.)/', $slug)) {
        $abort('QMS and Medical permissions must not be added to automatic Super Admin grants.');
    }
}
$requiredExcludedModules = ['vendor_purchase_orders', 'goods_receipts', 'hr_ga', 'qms'];
if (array_diff($requiredExcludedModules, $excludedModules) !== []) {
    $abort('A restricted module is no longer excluded from broad automatic Super Admin grants.');
}
if (count(array_unique($explicitGrantSlugs)) !== count($explicitGrantSlugs) || count($expectedPermissionSlugs) !== 85) {
    $abort('Expected exactly 85 unique default Super Admin grants; audit the seeder before provisioning.');
}

// This repository has no config/hashing.php, so Laravel HashManager defaults to bcrypt.
// Refuse to proceed if a deployment-specific hashing config is introduced without review.
if (is_file($root.'/config/hashing.php')) {
    $abort('A hashing config now exists; re-audit the provisioning hash policy before continuing.');
}

$prompt = static function (string $label): string {
    fwrite(STDOUT, $label);
    $value = fgets(STDIN);

    return $value === false ? '' : trim($value);
};

$secret = static function (string $label) use ($abort): string {
    if (PHP_OS_FAMILY !== 'Windows' && (! function_exists('shell_exec') || ! stream_isatty(STDIN))) {
        $abort('A real interactive terminal is required to read passwords without echo.');
    }
    fwrite(STDOUT, $label);
    if (PHP_OS_FAMILY !== 'Windows') {
        $sttyOutput = shell_exec('stty -echo 2>&1');
        if ($sttyOutput !== null && trim($sttyOutput) !== '') {
            $abort('Could not disable terminal echo for password input.');
        }
    }
    $value = fgets(STDIN);
    if (PHP_OS_FAMILY !== 'Windows') {
        shell_exec('stty echo');
        fwrite(STDOUT, "\n");
    }

    return $value === false ? '' : rtrim($value, "\r\n");
};

$makePdoArgs = static function (string $host, int $port, string $database, string $username, string $dbPassword): array {
    return [
        'dsn' => "pgsql:host={$host};port={$port};dbname={$database};sslmode=verify-full",
        'username' => $username,
        'password' => $dbPassword,
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
    ];
};
$makeCapsuleConfig = static function (string $host, int $port, string $database, string $username, string $dbPassword): array {
    return [
        'driver' => 'pgsql', 'host' => $host, 'port' => $port, 'database' => $database,
        'username' => $username, 'password' => $dbPassword, 'charset' => 'utf8', 'prefix' => '',
        'prefix_indexes' => true, 'search_path' => 'public', 'sslmode' => 'verify-full',
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    ];
};

if (($argv[1] ?? null) === '--self-test-credential-isolation') {
    $mockDbPassword = 'MOCK_DATABASE_CREDENTIAL_ONLY_9!';
    $mockAdminPassword = 'MOCK_ADMIN_CREDENTIAL_ONLY_8!';
    $pdoArgs = $makePdoArgs('ep-mock.ap-southeast-1.aws.neon.tech', 5432, 'neondb', 'neondb_owner', $mockDbPassword);
    $capsuleConfig = $makeCapsuleConfig('ep-mock.ap-southeast-1.aws.neon.tech', 5432, 'neondb', 'neondb_owner', $mockDbPassword);
    $mockCapsule = new Capsule;
    $mockHashManager = new HashManager($mockCapsule->getContainer());
    $mockAdminHash = $mockHashManager->make($mockAdminPassword);

    if ($pdoArgs['password'] !== $mockDbPassword
        || $capsuleConfig['password'] !== $mockDbPassword
        || $pdoArgs['password'] === $mockAdminPassword
        || $capsuleConfig['password'] === $mockAdminPassword
        || ! $mockHashManager->check($mockAdminPassword, $mockAdminHash)
        || password_verify($mockDbPassword, $mockAdminHash)) {
        $abort('Mock credential-isolation self-test failed.');
    }

    fwrite(STDOUT, "Credential isolation self-test PASS (mock values only; no database connection).\n");
    exit(0);
}

$host = strtolower($prompt('Neon PRODUCTION direct hostname (without port): '));
if ($host === '' || str_contains($host, '://') || str_contains($host, '/') || str_contains($host, '@') || str_contains($host, ':')) {
    $abort('Enter a hostname only, without URL, credentials, path, or port.');
}
if (! preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)*\.neon\.tech$/', $host)) {
    $abort('Host must be under *.neon.tech.');
}
if (str_contains($host, 'pooler')) {
    $abort('Pooler endpoints are not allowed for provisioning; use the direct production endpoint.');
}

$email = strtolower($prompt('Synthetic admin email (use @example.com, @example.org, or @example.net): '));
$dbPassword = $secret('Neon PostgreSQL password (input hidden): ');
if ($dbPassword === '') {
    $abort('Neon database password is required.');
}

$confirmation = $prompt("Type PRODUCTION {$host} neondb to authorize provisioning: ");
if (! hash_equals("PRODUCTION {$host} neondb", $confirmation)) {
    $abort('Production host confirmation did not match.');
}

// Isolate this process from local Laravel env/config and any URL overrides.
foreach ([
    'DB_URL', 'DATABASE_URL', 'DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME',
    'DB_PASSWORD', 'DB_SSLMODE', 'APP_CONFIG_CACHE', 'NEON_MIGRATION_PASSWORD',
] as $key) {
    putenv($key);
    unset($_ENV[$key], $_SERVER[$key]);
}
foreach (['APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'DB_CONNECTION' => 'pgsql'] as $key => $value) {
    putenv("{$key}={$value}");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

$database = 'neondb';
$username = 'neondb_owner';
$port = 5432;
try {
    $pdoArgs = $makePdoArgs($host, $port, $database, $username, $dbPassword);
    $pdo = new PDO($pdoArgs['dsn'], $pdoArgs['username'], $pdoArgs['password'], $pdoArgs['options']);
} catch (Throwable) {
    $abort('Direct TLS connection failed. Check production endpoint, Neon database password, network, and CA trust. Details withheld.');
}

$identity = $pdo->query('SELECT current_database() AS db, current_user AS role')->fetch(PDO::FETCH_ASSOC);
if (($identity['db'] ?? null) !== 'neondb' || ($identity['role'] ?? null) !== 'neondb_owner') {
    $abort('Database identity does not match production neondb / neondb_owner.');
}

$requiredTables = ['users', 'roles', 'permissions', 'role_user', 'permission_role', 'sessions', 'cache', 'cache_locks'];
$presentTables = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema = current_schema() AND table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
$missingTables = array_values(array_diff($requiredTables, $presentTables));
if ($missingTables !== []) {
    $abort('Required migrated tables are missing: '.implode(', ', $missingTables));
}

$userColumns = $pdo->query("SELECT column_name FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = 'users'")->fetchAll(PDO::FETCH_COLUMN);
$requiredUserColumns = ['id', 'name', 'email', 'password', 'email_verified_at', 'is_active', 'session_version', 'module_access_configured', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'];
$missingColumns = array_values(array_diff($requiredUserColumns, $userColumns));
if ($missingColumns !== []) {
    $abort('Required users columns are missing: '.implode(', ', $missingColumns));
}
unset($pdo);

$capsule = new Capsule;
$capsule->addConnection($makeCapsuleConfig($host, $port, $database, $username, $dbPassword), 'pgsql');
$manager = $capsule->getDatabaseManager();
$manager->setDefaultConnection('pgsql');
$capsule->setAsGlobal();
$capsule->bootEloquent();
$capsule->getContainer()->instance('db', $manager);
Facade::setFacadeApplication($capsule->getContainer());
if (! class_exists('DB', false)) {
    class_alias(DB::class, 'DB');
}

$connection = $manager->connection('pgsql');
$laravelIdentity = $connection->selectOne('select current_database() as db, current_user as role');
if ($laravelIdentity->db !== 'neondb' || $laravelIdentity->role !== 'neondb_owner') {
    $abort('Laravel pgsql connection identity check failed.');
}

$hashManager = new HashManager($capsule->getContainer());
if ($hashManager->getDefaultDriver() !== 'bcrypt') {
    $abort('Laravel HashManager is not using bcrypt; provisioning hash policy check failed.');
}
$email = strtolower($prompt('Synthetic admin email (use @example.com, @example.org, or @example.net): '));
if (! filter_var($email, FILTER_VALIDATE_EMAIL)
    || ! preg_match('/@(example\.com|example\.org|example\.net)$/', $email)) {
    $abort('Admin email must use a reserved example.com, example.org, or example.net address.');
}

$adminPassword = $secret('New demo admin password (input hidden): ');
$adminPasswordConfirmation = $secret('Confirm admin password (input hidden): ');
if ($adminPassword === '' || ! hash_equals($adminPassword, $adminPasswordConfirmation)) {
    $abort('Admin password is empty or confirmation does not match.');
}
unset($adminPasswordConfirmation);
if (hash_equals($adminPassword, $dbPassword)) {
    $abort('Admin and Neon database passwords must be different.');
}
unset($dbPassword);
if (strlen($adminPassword) < 12
    || ! preg_match('/[a-z]/', $adminPassword)
    || ! preg_match('/[A-Z]/', $adminPassword)
    || ! preg_match('/[0-9]/', $adminPassword)
    || ! preg_match('/[^A-Za-z0-9]/', $adminPassword)) {
    $abort('Admin password must be at least 12 characters and include upper/lowercase, number, and symbol.');
}

$newPasswordHash = $hashManager->make($adminPassword);
if (! $hashManager->check($adminPassword, $newPasswordHash)
    || password_get_info($newPasswordHash)['algoName'] !== 'bcrypt') {
    $abort('Password hash self-check failed.');
}
// Check for the known unsafe default seeder account and any factory-default password,
// without displaying account data or hashes.
$unsafeUsers = $connection->table('users')->select(['email', 'password'])->get();
foreach ($unsafeUsers as $user) {
    if ($user->email === 'test@example.com' || password_verify('password', $user->password)) {
        $abort('An unsafe default/test account exists; no changes made. Review it separately.');
    }
}

$existing = $connection->table('users')->where('email', $email)->first();
if ($existing !== null) {
    $hasAdminRole = $connection->table('role_user')
        ->join('roles', 'roles.id', '=', 'role_user.role_id')
        ->where('role_user.user_id', $existing->id)
        ->where('roles.slug', 'super_admin')
        ->where('roles.is_system', true)
        ->exists();
    $existingAdminRole = $connection->table('role_user')
        ->join('roles', 'roles.id', '=', 'role_user.role_id')
        ->where('role_user.user_id', $existing->id)
        ->where('roles.slug', 'super_admin')
        ->value('roles.id');
    $expectedIds = $connection->table('permissions')->whereIn('slug', $expectedPermissionSlugs)->pluck('id')->all();
    $existingGrantIds = $existingAdminRole === null
        ? []
        : $connection->table('permission_role')->where('role_id', $existingAdminRole)->pluck('permission_id')->all();
    if (! $existing->is_active || ! $hasAdminRole || password_get_info($existing->password)['algoName'] !== 'bcrypt'
        || count($expectedIds) !== count($expectedPermissionSlugs)
        || array_diff($expectedIds, $existingGrantIds) !== []) {
        $abort('Email already exists but is not a fully provisioned active Super Admin; no changes made.');
    }
    if (! $hashManager->check($adminPassword, $existing->password)) {
        $abort('Email is already provisioned, but the entered password does not match; no changes made.');
    }
    unset($adminPassword);
    fwrite(STDOUT, "Already provisioned: active Super Admin and password verified; no records changed.\n");
    exit(0);
}
unset($adminPassword);

// Do not expand grants for any pre-existing Super Admin account.
$roleHasUsers = $connection->table('role_user')
    ->join('roles', 'roles.id', '=', 'role_user.role_id')
    ->where('roles.slug', 'super_admin')
    ->exists();
if ($roleHasUsers) {
    $abort('Existing users already hold Super Admin; refusing to alter their effective permissions.');
}

fwrite(STDOUT, "Preflight PASS: host={$host}; database=neondb; role=neondb_owner; required tables present.\n");
fwrite(STDOUT, "The RBAC seeder may add/update its declared permissions and additive Super Admin grants.\n");
if (! hash_equals('PROVISION SYNTHETIC SUPER ADMIN', $prompt('Final confirmation: type PROVISION SYNTHETIC SUPER ADMIN: '))) {
    $abort('Provisioning cancelled.');
}

try {
    $connection->transaction(function () use ($connection, $email, $newPasswordHash, $permissionRows, $expectedPermissionSlugs): void {
        $connection->selectOne("select pg_advisory_xact_lock(hashtext('simtrust-neon-demo-admin-provisioning'))");
        $connection->statement('LOCK TABLE users, roles, permissions, role_user, permission_role IN SHARE ROW EXCLUSIVE MODE');
        if (DB::connection('pgsql') !== $connection
            || $connection->transactionLevel() !== 1
            || Role::query()->getConnection() !== $connection) {
            throw new RuntimeException('Capsule, Eloquent, and facade do not share the same pgsql transaction.');
        }
        $identity = $connection->selectOne('select current_database() as db, current_user as role');
        if ($identity->db !== 'neondb' || $identity->role !== 'neondb_owner') {
            throw new RuntimeException('Identity changed before write.');
        }
        if ($connection->table('users')->where('email', $email)->exists()) {
            throw new RuntimeException('Email was provisioned concurrently.');
        }
        if ($connection->table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')->where('roles.slug', 'super_admin')->exists()) {
            throw new RuntimeException('Super Admin assignment appeared before write.');
        }
        foreach ($connection->table('users')->select(['email', 'password'])->get() as $existingUser) {
            if ($existingUser->email === 'test@example.com' || password_verify('password', $existingUser->password)) {
                throw new RuntimeException('Unsafe default/test account appeared before write.');
            }
        }

        $permissionsBefore = $connection->table('permissions')
            ->select(['slug', 'name', 'module', 'description'])
            ->get()
            ->keyBy('slug');
        $roleBefore = $connection->table('roles')->where('slug', 'super_admin')->first();
        $grantsBefore = $roleBefore === null
            ? []
            : $connection->table('permission_role')->where('role_id', $roleBefore->id)->pluck('permission_id')->all();

        (new RbacSeeder)->run();
        if ($connection->transactionLevel() !== 1) {
            throw new RuntimeException('RbacSeeder left the outer PostgreSQL transaction.');
        }
        $role = $connection->table('roles')->where('slug', 'super_admin')->first();
        if ($role === null || ! $role->is_system) {
            throw new RuntimeException('RbacSeeder did not produce the expected system role.');
        }
        if ($roleBefore !== null
            && ($role->name !== $roleBefore->name || $role->description !== $roleBefore->description || ! $roleBefore->is_system)) {
            throw new RuntimeException('Existing Super Admin role metadata would change; refusing the update.');
        }
        foreach ($permissionsBefore as $slug => $before) {
            $after = $connection->table('permissions')->where('slug', $slug)->first();
            if ($after === null || $after->name !== $before->name || $after->module !== $before->module || $after->description !== $before->description) {
                throw new RuntimeException('Existing permission metadata would change; refusing the update.');
            }
        }
        $grantsAfter = $connection->table('permission_role')->where('role_id', $role->id)->pluck('permission_id')->all();
        if (array_diff($grantsBefore, $grantsAfter) !== []) {
            throw new RuntimeException('Existing Super Admin permission grants would be removed.');
        }
        $expectedPermissions = $connection->table('permissions')->whereIn('slug', array_keys($permissionRows))->pluck('id', 'slug');
        if ($expectedPermissions->count() !== count($permissionRows)) {
            throw new RuntimeException('RbacSeeder did not create every declared permission.');
        }
        $expectedGrantIds = $expectedPermissions->only($expectedPermissionSlugs)->values()->all();
        if (array_diff($expectedGrantIds, $grantsAfter) !== []) {
            throw new RuntimeException('Super Admin is missing grants declared by RbacSeeder.');
        }

        $now = now();
        $userId = $connection->table('users')->insertGetId([
            'name' => 'SIMTRUST Demo Super Admin',
            'email' => $email,
            'email_verified_at' => $now,
            'password' => $newPasswordHash,
            'is_active' => true,
            'session_version' => 0,
            'module_access_configured' => false,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $connection->table('role_user')->insert([
            'user_id' => $userId,
            'role_id' => $role->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $checks = $connection->table('users')
            ->join('role_user', 'role_user.user_id', '=', 'users.id')
            ->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->where('users.id', $userId)
            ->where('roles.slug', 'super_admin')
            ->where('users.is_active', true)
            ->select(['users.email', 'users.email_verified_at', 'users.password', 'users.is_active', 'users.session_version', 'users.two_factor_secret', 'users.two_factor_recovery_codes', 'users.two_factor_confirmed_at'])
            ->first();
        if ($checks === null
            || $checks->email !== $email
            || $checks->email_verified_at === null
            || ! $checks->is_active
            || (int) $checks->session_version !== 0
            || ! hash_equals($newPasswordHash, $checks->password)
            || ! password_get_info($checks->password)['algo']) {
            throw new RuntimeException('Provisioned user verification failed.');
        }
        if ($checks->two_factor_secret !== null || $checks->two_factor_recovery_codes !== null || $checks->two_factor_confirmed_at !== null) {
            throw new RuntimeException('New account unexpectedly has 2FA material.');
        }
        if ((int) $connection->table('permission_role')->where('role_id', $role->id)->count() < count($expectedGrantIds)) {
            throw new RuntimeException('RbacSeeder permissions or Super Admin grants are missing.');
        }
    });
} catch (Throwable $exception) {
    $abort('Provisioning transaction failed and was rolled back. Details withheld.');
}

fwrite(STDOUT, "Provisioning PASS: synthetic active Super Admin created; password hashed; session_version=0; Fortify 2FA remains enabled.\n");

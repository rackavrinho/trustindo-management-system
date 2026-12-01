# SIMTRUST DEP.5 — Neon demo RBAC provisioning

## Seeder audit

`RbacSeeder` creates/updates one system role (`super_admin`), defines 53 permission records, and adds the seeder's declared default grants to that role with `syncWithoutDetaching`. It does not create users, passwords, staff, departments, or company records. It does not detach existing grants. Existing permission rows are updated by slug to match the seeder metadata, so the provisioning script snapshots existing role/permission metadata and pivot grants inside the write transaction and rolls back if an existing value would change.

`DatabaseSeeder` is not safe for this task: it creates `test@example.com` via `UserFactory`, whose default password is the literal `password`. `UserFactory` also uses that password for its generated users. Neither `DatabaseSeeder` nor `WorkspaceSeeder` is invoked by the provisioning script. Before writing, the script scans for the known test account and hashes matching the factory default and stops if found.

The existing `trustindo:bootstrap-superadmin` command is not used: it requires the entire users table to be empty and is not scoped to Neon. The new procedure creates one reserved synthetic email only. A conflicting email causes a no-op/abort; it never resets or updates an existing account.

## Protections

- Direct `*.neon.tech` hostname only; poolers and URL-formatted input are rejected.
- Database and role are fixed to `neondb` and `neondb_owner`; direct TLS uses `verify-full`.
- User must confirm the exact production host and then separately type `PROVISION SYNTHETIC SUPER ADMIN`.
- Script does not bootstrap the Laravel app, read `.env`, use config cache, or set database credentials in environment variables or files. Password input is interactive and hidden, validated, bcrypt-hashed with Laravel's `BcryptHasher`, and never printed.
- `DB_URL`/`DATABASE_URL` and database env overrides are cleared in this process; no local configuration is modified.
- Required migrated tables and user columns are checked before writes. Fortify config is checked to ensure 2FA remains enabled and public registration disabled.
- A transaction-scoped advisory lock and table locks serialize provisioning. The target identity is rechecked inside the transaction. Existing Super Admin assignments stop provisioning so a permission update cannot expand grants for an existing admin.
- The seeded permissions and declared default grants are checked before commit. Existing permission metadata and old grants must remain unchanged or the transaction rolls back.
- The synthetic account is active, email-verified for demo access, starts with `session_version=0`, leaves module restrictions unconfigured, and has no pre-enrolled 2FA secrets. Fortify 2FA remains available; enroll it after first login. No schema changes occur.

Neon branch identity is not exposed through a portable PostgreSQL `current_database()` check. Select the direct endpoint from Neon branch `production`, inspect the hostname in the Neon dashboard, and confirm that exact hostname when prompted. The script independently verifies the Neon hostname suffix and SQL database/role identity.

## Run

From the repository root in a real interactive terminal:

```bash
php scripts/provision-neon-demo-admin.php
```

Provide the direct endpoint hostname (not a connection URL), a reserved synthetic address such as `simtrust-admin@example.com`, and a strong password at the hidden prompts. Confirm the exact production hostname and the final write phrase. The script is idempotent for the same email/password: a correctly provisioned active Super Admin is verified and causes no writes. A conflicting/incomplete existing account causes a safe abort; no password, role, or account is repaired or overwritten.

## Read-only checks after success

Use a read-only SQL console connected to the same Neon production branch. Replace the email literal with the synthetic address entered above:

```sql
SELECT current_database() AS database_name, current_user AS role_name;

SELECT id, email, is_active, email_verified_at, session_version,
       (password ~ '^\$2[aby]\$') AS password_is_bcrypt,
       (two_factor_secret IS NULL AND two_factor_recovery_codes IS NULL
        AND two_factor_confirmed_at IS NULL) AS two_factor_not_pre_enrolled
FROM users
WHERE email = 'simtrust-admin@example.com';

SELECT r.slug AS role_slug, r.is_system,
       count(DISTINCT p.id) AS assigned_permission_count
FROM users u
JOIN role_user ur ON ur.user_id = u.id
JOIN roles r ON r.id = ur.role_id
LEFT JOIN permission_role pr ON pr.role_id = r.id
LEFT JOIN permissions p ON p.id = pr.permission_id
WHERE u.email = 'simtrust-admin@example.com'
GROUP BY r.slug, r.is_system;

SELECT count(*) AS seeded_permission_count FROM permissions;
```

Expected: `neondb` / `neondb_owner`; exactly one active synthetic account, bcrypt hash true, `session_version=0`, and one `super_admin` system role with its permission grants. The current seeder declares 53 permissions and 52 default Super Admin grants; existing extra permission records/grants are preserved.

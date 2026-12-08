# SIMTRUST Neon Operational Release Procedure

This procedure prepares the six additive Operational migrations and the eleven Operational RBAC permissions for an already-migrated Neon Production database. It does not run automatically during a Vercel build or container startup.

This procedure remains restricted to its reviewed Operational allowlist and RBAC slice. It does not provision HR & GA or QMS permissions or apply the Phase 5D/5E/5F/5G Employee, Attendance, Leave, Training, Medical, Company Asset, module-access, or Phase 6C/6D QMS domain migrations; it must not be used as deployment authorization for HR & GA or QMS. QMS migrations remain outside the six-migration Operational allowlist and require a separately reviewed deployment path.

## Guarded tools

- `php scripts/preflight-neon-operational.php` performs a read-only preflight. It connects as `neondb_readonly`, asks for the direct Neon hostname and hidden password, verifies `current_database() = neondb` and `current_user = neondb_readonly`, enforces a read-only PostgreSQL session, and reports migration history and pending migrations. It exits if any migration outside the six allowlisted Operational migrations is pending, or if the recorded migration/table/reference-column state is inconsistent.
- `php scripts/preflight-neon-operational.php --apply` repeats the checks under a PostgreSQL advisory lock and runs only the allowlisted pending files, in filename order. It never runs seeds or any other migration. Each PostgreSQL migration uses Laravel's normal schema transaction support.
- `php scripts/provision-neon-operational-rbac.php` verifies its eleven permission definitions and grant list against `RbacSeeder.php`, verifies the Neon database identity, and prompts for an explicit write confirmation. In one transaction it inserts only missing reviewed Operational and Customer Invoice reference permission rows and missing Super Admin pivots. It rejects conflicting existing permission metadata. It does not run `RbacSeeder`, update role metadata, touch `role_user`, or read/write user account fields.

Both tools use direct TLS (`sslmode=verify-full`), fixed database/role names, interactive hidden password input, and do not read `.env`, configuration cache, or write credentials to disk. The read-only account must be provisioned and checked using [NEON-READONLY-PREFLIGHT.md](./NEON-READONLY-PREFLIGHT.md) before the first preflight. Run the tools in a trusted interactive terminal from this reviewed release source. Never run them against a pooler endpoint.

## Release source checklist

Before running any Production procedure or Vercel CLI deployment:

- Prepare a clean, reviewed source snapshot containing only the intended release changes. Do not deploy from the current workspace while it contains unrelated modified or untracked files.
- Confirm the Vercel source includes `vercel.json`, `.vercelignore`, `.dockerignore`, `Dockerfile.vercel`, `Caddyfile.vercel`, `docker-entrypoint.vercel.sh`, `composer.json`, `composer.lock`, `package.json`, and `package-lock.json`.
- Include the Laravel bootstrap/configuration, intended routes and Operational controllers, requests, models, policies, services, frontend pages/assets source, and all six migration files:
    - `database/migrations/2026_11_14_000001_create_fleet_units_table.php`
    - `database/migrations/2026_11_14_000002_create_operational_schedules_table.php`
    - `database/migrations/2026_12_01_000001_add_quotation_reference_to_operational_schedules.php`
    - `database/migrations/2026_12_01_000002_add_operational_schedule_reference_to_delivery_notes.php`
    - `database/migrations/2026_12_01_000003_create_operational_reconciliations.php`
    - `database/migrations/2026_12_01_000004_create_customer_invoice_operational_reconciliation.php`
- Confirm the built image contains production application files and `public/build/manifest.json`, and that `.env*`, credentials, local database dumps, and `public/hot` remain excluded.
- `database/seeders/`, `scripts/`, docs, design files, and tests are intentionally excluded from the Vercel context/image. The RBAC script is an operations-only tool run from the reviewed source snapshot; do not expect to invoke it inside the deployed image.
- Inspect `git status` and the exact diff before creating the Vercel source snapshot. `vercel deploy --prod` from a local directory can upload uncommitted, non-ignored files. A Git-backed deployment uses the selected Git revision instead.

## Execution order

1. Schedule a short release window and prevent concurrent Vercel deployments or database migration jobs.
2. Build and validate the exact clean release source locally. Run `php artisan test tests/Unit/NeonOperationalDeploymentTest.php` and the production Docker build before touching Neon.
3. Run the read-only migration preflight:

    ```bash
    php scripts/preflight-neon-operational.php
    ```

    Stop if identity is wrong, migration history is incomplete, a target table exists without its migration record, a recorded target migration is missing its table, or any non-target migration is pending.

4. After reviewing the reported plan, run the explicitly confirmed incremental migration procedure:

    ```bash
    php scripts/preflight-neon-operational.php --apply
    ```

    The runner can apply zero to six allowlisted migrations depending on verified history. It refuses any other pending migration. It does not invoke `migrate:fresh`, `migrate:refresh`, rollback, or a seeder.

5. Run the read-only preflight again. It should report all six Operational migrations applied and no pending migration.
6. Add the Operational permissions and Super Admin grants:

    ```bash
    php scripts/provision-neon-operational-rbac.php
    ```

    The first run may add up to eleven permission rows and eleven role grants. A repeat with the same database state adds zero. A metadata conflict aborts the transaction.

7. Verify in a read-only Neon SQL session that all six migration names are recorded, the Fleet/Schedule and Operational Reconciliation tables and both reconciliation pivots exist, `operational_schedules.quotation_id` and `delivery_notes.operational_schedule_id` exist, all eleven permission slugs exist, all eleven are granted to the system `super_admin` role, and existing roles, permissions, grants, and users remain present. Then deploy the clean Vercel release source.

## Recovery

- **Preflight aborts:** make no database changes. Resolve identity/schema drift or audit the unexpected pending migration separately; do not expand the allowlist to make the check pass.
- **Migration command fails:** the currently running PostgreSQL migration is transactional. A previously completed migration may remain applied if a later one fails. Re-run read-only preflight to establish exact state. If a target table exists without its migration row or vice versa, stop for forward-only manual repair review. Do not drop tables or use rollback/refresh/fresh.
- **RBAC provisioning fails:** the transaction rolls back all inserts from that attempt. Read the conflict without writing; resolve the metadata discrepancy through a separately reviewed change. Do not fall back to the full `RbacSeeder` or `WorkspaceSeeder` on Production.
- **Vercel deployment fails after schema/RBAC preparation:** keep the additive tables and grants. Revert or correct application code through a clean source release; do not roll back schema migrations or remove permission grants as an automatic recovery action.

## Local validation only

The focused test suite uses an in-memory SQLite database and synthetic records. It checks migration allowlisting, inconsistent schema rejection, preservation of existing permission/grant/account rows, idempotency, rollback on a metadata conflict, and exact alignment with the Operational section of `RbacSeeder.php`. It does not open any Neon connection.

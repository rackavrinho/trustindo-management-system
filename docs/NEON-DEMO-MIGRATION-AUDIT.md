# SIMTRUST DEP.3 — Neon demo migration audit

## Scope and result

Audited the 42 PHP files currently in `database/migrations/`. The migration `up()` set is approved for a first install into an empty PostgreSQL 18 `neondb` schema, subject to the runtime identity and empty-schema guards in `scripts/migrate-neon-demo.php`. No migration was executed as part of this audit.

## Findings

- All `dropIfExists`, `DROP INDEX`, `DROP CONSTRAINT`, and `dropColumn` operations found are in `down()` methods, except `2026_10_24_141632_remove_user_approval_fields_from_users_table.php`, whose PostgreSQL `up()` intentionally drops approval workflow fields created by the immediately preceding migration. This is safe on an empty initial install but would discard data on a database that already had these fields; the script's empty-schema requirement prevents that case.
- Other `up()` methods create tables/indexes/constraints or add columns. No data backfill, `INSERT`, `UPDATE`, `DELETE`, `TRUNCATE`, `CREATE EXTENSION`, or external seeder dependency was found.
- PostgreSQL-specific behavior includes PL/pgSQL trigger/function creation for append-only audit and immutable calculation snapshots; PostgreSQL `CHECK` constraints and regex/`btrim`/`regexp_replace`; `jsonb`; and explicit composite unique indexes/foreign keys. Neon PostgreSQL 18 provides these built-ins without a separately installed extension. Owner privileges must permit creating functions and triggers in `public`.
- The core migration creates `users`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, and `failed_jobs`. Role/RBAC tables are created as schema only; assigning roles and initial permissions requires a separately reviewed seeder. No seeder is invoked by the migration script.
- Business modules have ordered foreign-key dependencies (users, departments/positions, roles/permissions, workspace/customers, calculations/quotations/orders, vendor tables, fleet units, then operational schedules). The migration runner preserves Laravel's filename order and refuses any unreviewed/modified migration through SHA-256 manifest verification.
- Unit migration definitions use Laravel-supported PostgreSQL types (`bigint` identities, `varchar`/text, `jsonb`, timestamps, decimal, UUID, indexes, foreign keys). `after()` hints used by the two-factor migration are MySQL ordering hints and do not affect PostgreSQL schema correctness.

## Runtime data stores

Laravel migrations include database-backed sessions/cache/queue tables. For the Vercel demo, set `SESSION_DRIVER=database`, `CACHE_STORE=database`, and `QUEUE_CONNECTION=sync`; the queue tables remain available but no persistent worker is assumed. Local/test configuration in `.env` and `phpunit.xml` is not loaded by the standalone script.

## Safe invocation

From the repository root, run `php scripts/migrate-neon-demo.php`. The script asks for a direct Neon hostname and hidden password. It does not read `.env`, does not use cached Laravel app config, clears process-local `DB_URL` and `DATABASE_URL` overrides, rejects non-Neon and pooler hosts, requires explicit confirmation, verifies TLS connection identity (`neondb` / `neondb_owner`) twice, and requires zero existing base tables before creating the Laravel migration repository or schema. It then runs only the exact 42 audited files on the explicit `pgsql` connection. Never substitute another endpoint or relax the identity checks.

The migration target is hardcoded as `neondb` and role as `neondb_owner`; development/test/UAT names (`trustindo_ai`, `trustindo_ai_test`, `trustindo_ai_uat`) are not valid targets. The script does not read or change Vercel configuration, `.env`, source module files, or seeders.

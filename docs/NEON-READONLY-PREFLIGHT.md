# Neon read-only preflight account

This procedure configures and verifies the narrowly scoped `neondb_readonly` login used by `scripts/preflight-neon-operational.php`. It does not connect to Neon or execute SQL automatically. Run the SQL manually with `psql` only after confirming the selected Neon branch and database are the intended Production target.

## Privileges required by the current script

The default (no-argument) mode uses these operations:

- Session settings: `SET search_path TO public`, `SET default_transaction_read_only = on`, and `SHOW default_transaction_read_only`.
- Read-only identity check: `SELECT current_database(), current_user`.
- Catalog inspection: `SELECT ... FROM pg_catalog.pg_tables WHERE schemaname = current_schema()`.
- Migration history: `SELECT migration FROM public.migrations ORDER BY migration`.
- Local filesystem reads for the migration hash manifest and migration filenames. These do not access PostgreSQL.

It does not boot Laravel, invoke the migrator, seeder, or RBAC provisioner in default mode. The pure `NeonOperationalMigrationPlan` class only compares PHP arrays. Required database grants are therefore `CONNECT` on `neondb`, `USAGE` on schema `public`, and `SELECT` on `public.migrations`. It needs no sequence, table-write, function, schema-create, database-create, or temporary-object grant. The role receives no memberships and is configured `NOINHERIT`.

The script also pins the connection to `public` and enables `default_transaction_read_only`; the role-level default makes that protection apply to other sessions too. PostgreSQL has no per-role `DENY` privilege: current effective grants through `PUBLIC`, membership, or object ownership can exceed direct grants. Default ACLs are different: they apply to objects created later by a specific creator and do not change the access rights on existing objects. The administrator setup SQL has a transaction guard and will roll back if it detects current effective write/DDL privileges or risky ownership/function execution. In particular, `TEMPORARY` on a database is often granted to `PUBLIC`; if present, the setup will stop. Do not revoke that database-wide grant without assessing the effect on all other roles and workloads.

## Administrator provisioning

Before provisioning, run the diagnostic-only [neon-readonly-audit-public.sql](../scripts/sql/neon-readonly-audit-public.sql) as an administrator. It uses `SELECT` statements over `pg_catalog` only. Review current `PUBLIC` grants on the database, `public` schema, existing tables/sequences, and routines, plus the separate future-object default ACL report. Its routine report includes PUBLIC `EXECUTE`, routine owner, and `SECURITY DEFINER`; `EXECUTE` alone is not proof of a write path, so inspect each exposed security-definer routine and its definition before drawing a conclusion.

Privilege changes can have application-wide impact. Revoking `TEMPORARY` from `PUBLIC` affects every role that creates temporary tables; revoking schema `CREATE` can block application migrations or object creation; revoking table/sequence privileges can break the corresponding application flows; and revoking `EXECUTE` on a security-definer function can break every caller relying on PUBLIC execution while reducing its exposed authority. A creator-specific default-privilege change affects only future objects created by that role (and schema scope), not existing objects. `pg_default_acl` stores customized defaults only: no row means PostgreSQL built-in defaults apply, including PUBLIC `EXECUTE` on newly created routines. Do not apply global or creator-specific revokes from this audit automatically. Have application owners approve the precise change, then re-run the audit and effective privilege checks.

The psql script [neon-readonly-role.sql](../scripts/sql/neon-readonly-role.sql) is idempotent for role attributes and grants. It:

- creates or normalizes `neondb_readonly` as LOGIN, `NOINHERIT`, and without elevated role attributes;
- revokes memberships and direct grants from the role;
- grants only database CONNECT, schema USAGE, and SELECT on `public.migrations`;
- sets role defaults to read-only transactions and the `public` search path;
- aborts and rolls back if current effective database/schema/table/sequence privileges, object ownership, executable `SECURITY DEFINER` functions, or row-level security on `public.migrations` could exceed or distort the intended preflight.

It intentionally does not change `PUBLIC` grants or take ownership away from any existing role. Those actions can affect the application. The SQL file contains no password. After successful execution, open a separate trusted interactive `psql` session and set the role password:

```text
\password neondb_readonly
```

Use a strong unique password accepted by Neon. Do not pass it in a connection URI, command argument, environment variable, SQL file, or shell history.

Connect as an authorized administrator directly to database `neondb`, run the public ACL audit first, then run the role file. For libpq 18 or newer, `PGSSLROOTCERT=system` selects the system trust roots; otherwise pass the path to a trusted CA bundle through `PGSSLROOTCERT`.

```bash
read -r -p 'Neon direct hostname: ' NEON_DIRECT_HOST
PGSSLROOTCERT=system psql -h "$NEON_DIRECT_HOST" -p 5432 -U neondb_owner -d neondb -W -X -v ON_ERROR_STOP=1 -f scripts/sql/neon-readonly-audit-public.sql
PGSSLROOTCERT=system psql -h "$NEON_DIRECT_HOST" -p 5432 -U neondb_owner -d neondb -W -X -v ON_ERROR_STOP=1 -f scripts/sql/neon-readonly-role.sql
```

`-W` prompts for the administrator password. Do not put that password in the command. Confirm the direct hostname ends in `.neon.tech` and is not a pooler endpoint. The provisioning command does not change application tables or migration history.

Use the same `psql` connection options with `-X` and no `-f` to set the login password in a separate interactive session. At the `psql` prompt, run `\password neondb_readonly`, then `\q`.

## Verification gates

After provisioning and setting the password, run [neon-readonly-verify-admin.sql](../scripts/sql/neon-readonly-verify-admin.sql) as an administrator:

```bash
PGSSLROOTCERT=system psql -h "$NEON_DIRECT_HOST" -p 5432 -U neondb_owner -d neondb -W -X -v ON_ERROR_STOP=1 -f scripts/sql/neon-readonly-verify-admin.sql
```

Expected results:

- role exists; `rolcanlogin=true`; `rolsuper`, `rolcreatedb`, `rolcreaterole`, `rolreplication`, `rolbypassrls`, and `rolinherit` are false;
- no membership rows;
- `CONNECT`, `USAGE`, and migration `SELECT` are true;
- database `CREATE` and `TEMPORARY`, schema `CREATE`, migration writes, table writes, and sequence privileges are false;
- row-level security is disabled on `public.migrations`, so the account can see complete migration history;
- no public database/schema/relation/function is owned by this login;
- inspect default ACL rows and SECURITY DEFINER functions. Resolve any unexpected write-capable default grant or function exposure before continuing.

The effective privilege checks include privileges inherited from `PUBLIC`, not just grants made directly to `neondb_readonly`. The default ACL query lists grants to the role and `PUBLIC` for objects created later; treat these as future-access findings, not current rights on existing objects. If a current-privilege gate fails, do not use this role yet. Review the specific source and coordinate any change with application owners; never apply a blanket revoke simply to make the verification output pass. A future default-ACL finding alone does not mean the current preflight can write existing data, but it should be addressed if the role is expected to remain least-privileged as new objects are created.

Then connect as `neondb_readonly` and run [neon-readonly-verify-role.sql](../scripts/sql/neon-readonly-verify-role.sql):

```bash
PGSSLROOTCERT=system psql -h "$NEON_DIRECT_HOST" -p 5432 -U neondb_readonly -d neondb -W -X -v ON_ERROR_STOP=1 -f scripts/sql/neon-readonly-verify-role.sql
```

Confirm the identity, schema, role default, and effective privileges. The only application-table read should be the migration history query.

## TLS and running the read-only preflight

The script fixes `sslmode=verify-full` in its PDO connection string. This verifies both that TLS is used and that the server certificate matches the direct hostname. Libpq needs a trusted CA root: its default is `~/.postgresql/root.crt`; libpq 18 supports `sslrootcert=system` / `PGSSLROOTCERT=system`. The local PHP runtime inspected for this repository reports libpq 18.6. Check the same on the machine that will run the preflight with `php --ri pdo_pgsql`; do not assume the Vercel image's libpq version applies to a local operations shell. If `system` is unsupported, use a trusted CA bundle path instead. Never downgrade to `require`, `prefer`, or disable hostname verification to work around a CA error.

After all administrator and role verification gates pass, run from a reviewed local release snapshot in an interactive Unix terminal:

```bash
PGSSLROOTCERT=system php scripts/preflight-neon-operational.php
```

The script requests the direct Neon hostname and hidden `neondb_readonly` password, then requires the exact `READONLY PREFLIGHT <host> neondb` confirmation. It reports identity and migration state only. Stop on any identity mismatch, pending migration outside the six allowlisted Operational files, or inconsistent table/migration/reference-column state. Do not add `--apply` during this read-only step.

No Neon connection, role SQL, migration, or provisioning was performed while preparing this procedure.

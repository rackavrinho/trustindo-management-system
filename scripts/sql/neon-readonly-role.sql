-- Run with psql connected to neondb as an authorized database administrator.
-- This script contains no password. Set it interactively with `\password neondb_readonly`.
\set ON_ERROR_STOP on
BEGIN;

DO $role_setup$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_catalog.pg_roles WHERE rolname = 'neondb_readonly') THEN
        EXECUTE 'CREATE ROLE neondb_readonly LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS NOINHERIT';
    END IF;
END;
$role_setup$;

ALTER ROLE neondb_readonly
    LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS NOINHERIT;
ALTER ROLE neondb_readonly SET default_transaction_read_only = on;
ALTER ROLE neondb_readonly SET search_path = public;

-- Remove all role memberships so this login cannot inherit or SET ROLE into
-- another role. This is a psql script because it uses \gexec.
SELECT pg_catalog.format('REVOKE %I FROM %I;', granted.rolname, member.rolname)
FROM pg_catalog.pg_auth_members AS membership
JOIN pg_catalog.pg_roles AS granted ON granted.oid = membership.roleid
JOIN pg_catalog.pg_roles AS member ON member.oid = membership.member
WHERE member.rolname = 'neondb_readonly'
\gexec

REVOKE ALL PRIVILEGES ON DATABASE neondb FROM neondb_readonly;
GRANT CONNECT ON DATABASE neondb TO neondb_readonly;

REVOKE ALL PRIVILEGES ON SCHEMA public FROM neondb_readonly;
GRANT USAGE ON SCHEMA public TO neondb_readonly;

REVOKE ALL PRIVILEGES ON ALL TABLES IN SCHEMA public FROM neondb_readonly;
REVOKE ALL PRIVILEGES ON ALL SEQUENCES IN SCHEMA public FROM neondb_readonly;
REVOKE ALL PRIVILEGES ON ALL FUNCTIONS IN SCHEMA public FROM neondb_readonly;
GRANT SELECT ON TABLE public.migrations TO neondb_readonly;

-- Fail closed if PUBLIC grants or ownership still give this login write/DDL
-- capabilities. This guard prevents committing a deceptively read-only role.
-- Default ACLs are intentionally reported by the verification query instead
-- of blocking this setup: they apply to objects created later, not existing
-- objects. Review them as future-access risk without treating them as current
-- effective grants or changing global defaults automatically.
DO $privilege_guard$
BEGIN
    IF pg_catalog.has_database_privilege('neondb_readonly', current_database(), 'CREATE')
       OR pg_catalog.has_database_privilege('neondb_readonly', current_database(), 'TEMPORARY')
       OR pg_catalog.has_schema_privilege('neondb_readonly', 'public', 'CREATE')
       OR EXISTS (
            SELECT 1
            FROM pg_catalog.pg_class AS relation
            JOIN pg_catalog.pg_namespace AS namespace ON namespace.oid = relation.relnamespace
            CROSS JOIN (VALUES ('INSERT'), ('UPDATE'), ('DELETE'), ('TRUNCATE'), ('REFERENCES'), ('TRIGGER'))
                AS privilege(privilege_name)
            WHERE namespace.nspname = 'public'
              AND relation.relkind IN ('r', 'p', 'v', 'm', 'f')
              AND pg_catalog.has_table_privilege('neondb_readonly', relation.oid, privilege.privilege_name)
       )
       OR EXISTS (
            SELECT 1
            FROM pg_catalog.pg_class AS sequence
            JOIN pg_catalog.pg_namespace AS namespace ON namespace.oid = sequence.relnamespace
            CROSS JOIN (VALUES ('USAGE'), ('UPDATE')) AS privilege(privilege_name)
            WHERE namespace.nspname = 'public'
              AND sequence.relkind = 'S'
              AND pg_catalog.has_sequence_privilege('neondb_readonly', sequence.oid, privilege.privilege_name)
       )
       OR EXISTS (
            SELECT 1 FROM pg_catalog.pg_database
            WHERE datname = current_database()
              AND datdba = (SELECT oid FROM pg_catalog.pg_roles WHERE rolname = 'neondb_readonly')
       )
       OR EXISTS (
            SELECT 1 FROM pg_catalog.pg_namespace
            WHERE nspname = 'public'
              AND nspowner = (SELECT oid FROM pg_catalog.pg_roles WHERE rolname = 'neondb_readonly')
       )
       OR EXISTS (
            SELECT 1
            FROM pg_catalog.pg_class AS relation
            JOIN pg_catalog.pg_namespace AS namespace ON namespace.oid = relation.relnamespace
            WHERE namespace.nspname = 'public'
              AND relation.relowner = (SELECT oid FROM pg_catalog.pg_roles WHERE rolname = 'neondb_readonly')
       )
       OR EXISTS (
            SELECT 1
            FROM pg_catalog.pg_proc AS procedure
            JOIN pg_catalog.pg_namespace AS namespace ON namespace.oid = procedure.pronamespace
            WHERE namespace.nspname = 'public'
              AND procedure.proowner = (SELECT oid FROM pg_catalog.pg_roles WHERE rolname = 'neondb_readonly')
       )
       OR EXISTS (
            SELECT 1
            FROM pg_catalog.pg_proc AS procedure
            JOIN pg_catalog.pg_namespace AS namespace ON namespace.oid = procedure.pronamespace
            WHERE namespace.nspname = 'public'
              AND procedure.prosecdef
              AND pg_catalog.has_function_privilege('neondb_readonly', procedure.oid, 'EXECUTE')
       )
       OR EXISTS (
            SELECT 1
            FROM pg_catalog.pg_class AS relation
            JOIN pg_catalog.pg_namespace AS namespace ON namespace.oid = relation.relnamespace
            WHERE namespace.nspname = 'public'
              AND relation.relname = 'migrations'
              AND (relation.relrowsecurity OR relation.relforcerowsecurity)
       ) THEN
        RAISE EXCEPTION 'neondb_readonly still has effective write/DDL privileges, object ownership, or executable SECURITY DEFINER functions; review current PUBLIC ACLs before committing';
    END IF;
END;
$privilege_guard$;

COMMIT;

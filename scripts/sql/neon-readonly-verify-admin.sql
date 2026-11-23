-- Run connected to neondb as an authorized administrator.
-- Expected: role attributes are false except LOGIN; membership query is empty.
SELECT rolname, rolcanlogin, rolsuper, rolcreatedb, rolcreaterole,
       rolreplication, rolbypassrls, rolinherit, rolconfig
FROM pg_catalog.pg_roles
WHERE rolname = 'neondb_readonly';

SELECT granted.rolname AS granted_role, membership.admin_option,
       membership.inherit_option, membership.set_option
FROM pg_catalog.pg_auth_members AS membership
JOIN pg_catalog.pg_roles AS granted ON granted.oid = membership.roleid
JOIN pg_catalog.pg_roles AS member ON member.oid = membership.member
WHERE member.rolname = 'neondb_readonly';

-- Expected: CONNECT=true; CREATE=false; TEMPORARY=false for strict least privilege.
SELECT pg_catalog.has_database_privilege('neondb_readonly', current_database(), 'CONNECT') AS can_connect,
       pg_catalog.has_database_privilege('neondb_readonly', current_database(), 'CREATE') AS can_create_schema,
       pg_catalog.has_database_privilege('neondb_readonly', current_database(), 'TEMPORARY') AS can_create_temp_objects;

-- Expected: USAGE=true and CREATE=false.
SELECT pg_catalog.has_schema_privilege('neondb_readonly', 'public', 'USAGE') AS can_use_public,
       pg_catalog.has_schema_privilege('neondb_readonly', 'public', 'CREATE') AS can_create_in_public;

-- Expected: migrations SELECT=true and every write privilege=false.
SELECT pg_catalog.has_table_privilege('neondb_readonly', 'public.migrations', 'SELECT') AS can_read_migrations,
       pg_catalog.has_table_privilege('neondb_readonly', 'public.migrations', 'INSERT') AS can_insert_migrations,
       pg_catalog.has_table_privilege('neondb_readonly', 'public.migrations', 'UPDATE') AS can_update_migrations,
       pg_catalog.has_table_privilege('neondb_readonly', 'public.migrations', 'DELETE') AS can_delete_migrations,
       pg_catalog.has_table_privilege('neondb_readonly', 'public.migrations', 'TRUNCATE') AS can_truncate_migrations;

-- Expected: row-level security is disabled on Laravel's migration repository.
SELECT relation.relrowsecurity AS row_security_enabled,
       relation.relforcerowsecurity AS row_security_forced
FROM pg_catalog.pg_class AS relation
JOIN pg_catalog.pg_namespace AS namespace ON namespace.oid = relation.relnamespace
WHERE namespace.nspname = 'public' AND relation.relname = 'migrations';

-- Expected: no rows. Includes privileges acquired via PUBLIC as well as direct grants.
SELECT namespace.nspname AS schema_name, relation.relname AS object_name,
       privilege.privilege_name
FROM pg_catalog.pg_class AS relation
JOIN pg_catalog.pg_namespace AS namespace ON namespace.oid = relation.relnamespace
CROSS JOIN (VALUES ('INSERT'), ('UPDATE'), ('DELETE'), ('TRUNCATE'), ('REFERENCES'), ('TRIGGER'))
    AS privilege(privilege_name)
WHERE namespace.nspname = 'public'
  AND relation.relkind IN ('r', 'p', 'v', 'm', 'f')
  AND pg_catalog.has_table_privilege('neondb_readonly', relation.oid, privilege.privilege_name)
ORDER BY relation.relname, privilege.privilege_name;

-- Expected: no rows. Sequences are not needed by preflight.
SELECT sequence.relname AS sequence_name, privilege.privilege_name
FROM pg_catalog.pg_class AS sequence
JOIN pg_catalog.pg_namespace AS namespace ON namespace.oid = sequence.relnamespace
CROSS JOIN (VALUES ('USAGE'), ('SELECT'), ('UPDATE')) AS privilege(privilege_name)
WHERE namespace.nspname = 'public'
  AND sequence.relkind = 'S'
  AND pg_catalog.has_sequence_privilege('neondb_readonly', sequence.oid, privilege.privilege_name)
ORDER BY sequence.relname, privilege.privilege_name;

-- Expected: no rows. A role that owns these objects has implicit authority.
SELECT 'database' AS object_type, database.datname AS object_name
FROM pg_catalog.pg_database AS database
JOIN pg_catalog.pg_roles AS owner ON owner.oid = database.datdba
WHERE database.datname = current_database() AND owner.rolname = 'neondb_readonly'
UNION ALL
SELECT 'schema', namespace.nspname
FROM pg_catalog.pg_namespace AS namespace
JOIN pg_catalog.pg_roles AS owner ON owner.oid = namespace.nspowner
WHERE namespace.nspname = 'public' AND owner.rolname = 'neondb_readonly'
UNION ALL
SELECT 'relation', namespace.nspname || '.' || relation.relname
FROM pg_catalog.pg_class AS relation
JOIN pg_catalog.pg_namespace AS namespace ON namespace.oid = relation.relnamespace
JOIN pg_catalog.pg_roles AS owner ON owner.oid = relation.relowner
WHERE namespace.nspname = 'public' AND owner.rolname = 'neondb_readonly'
UNION ALL
SELECT 'function', namespace.nspname || '.' || procedure.proname
FROM pg_catalog.pg_proc AS procedure
JOIN pg_catalog.pg_namespace AS namespace ON namespace.oid = procedure.pronamespace
JOIN pg_catalog.pg_roles AS owner ON owner.oid = procedure.proowner
WHERE namespace.nspname = 'public' AND owner.rolname = 'neondb_readonly';

-- Diagnostic only: these default ACLs apply to objects created later by the
-- named creator; they do not describe privileges on existing objects above.
-- Review future-access risk separately from current effective permissions.
SELECT creator.rolname AS object_creator,
       CASE acl.grantee WHEN 0 THEN 'PUBLIC' ELSE grantee.rolname END AS grantee,
       defaults.defaclobjtype AS object_type,
       acl.privilege_type,
       acl.is_grantable
FROM pg_catalog.pg_default_acl AS defaults
JOIN pg_catalog.pg_roles AS creator ON creator.oid = defaults.defaclrole
LEFT JOIN pg_catalog.pg_namespace AS namespace ON namespace.oid = defaults.defaclnamespace
CROSS JOIN LATERAL pg_catalog.aclexplode(defaults.defaclacl) AS acl
LEFT JOIN pg_catalog.pg_roles AS grantee ON grantee.oid = acl.grantee
WHERE (defaults.defaclnamespace = 0 OR namespace.nspname = 'public')
  AND (acl.grantee = 0 OR grantee.rolname = 'neondb_readonly')
ORDER BY object_creator, object_type, grantee, privilege_type;

-- Expected: no rows. An executable SECURITY DEFINER function can run with its
-- owner's authority. Review its definition and caller impact before changing
-- PUBLIC execution grants; preflight does not call application functions.
SELECT namespace.nspname AS schema_name, procedure.proname,
       pg_catalog.pg_get_function_identity_arguments(procedure.oid) AS arguments
FROM pg_catalog.pg_proc AS procedure
JOIN pg_catalog.pg_namespace AS namespace ON namespace.oid = procedure.pronamespace
WHERE namespace.nspname = 'public'
  AND procedure.prosecdef
  AND pg_catalog.has_function_privilege('neondb_readonly', procedure.oid, 'EXECUTE')
ORDER BY procedure.proname;

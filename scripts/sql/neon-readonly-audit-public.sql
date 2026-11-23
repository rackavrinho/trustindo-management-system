-- Run as an authorized administrator before provisioning neondb_readonly.
-- This is diagnostic only; it does not modify database privileges.

-- Database-wide PUBLIC privileges. TEMPORARY is a write-capable privilege;
-- CONNECT is expected. Resolve unexpected rows before strict role provisioning.
SELECT database.datname,
       acl.privilege_type,
       acl.is_grantable
FROM pg_catalog.pg_database AS database
CROSS JOIN LATERAL pg_catalog.aclexplode(
    COALESCE(database.datacl, pg_catalog.acldefault('d', database.datdba))
) AS acl
WHERE database.datname = current_database()
  AND acl.grantee = 0
ORDER BY acl.privilege_type;

-- PUBLIC access on schema public. USAGE is expected; CREATE is write-capable.
SELECT namespace.nspname,
       acl.privilege_type,
       acl.is_grantable
FROM pg_catalog.pg_namespace AS namespace
CROSS JOIN LATERAL pg_catalog.aclexplode(
    COALESCE(namespace.nspacl, pg_catalog.acldefault('n', namespace.nspowner))
) AS acl
WHERE namespace.nspname = 'public'
  AND acl.grantee = 0
ORDER BY acl.privilege_type;

-- Existing PUBLIC table and sequence grants that can write or alter data.
SELECT namespace.nspname AS schema_name, relation.relname AS object_name,
       'table' AS object_type, acl.privilege_type, acl.is_grantable
FROM pg_catalog.pg_class AS relation
JOIN pg_catalog.pg_namespace AS namespace ON namespace.oid = relation.relnamespace
CROSS JOIN LATERAL pg_catalog.aclexplode(
    COALESCE(relation.relacl, pg_catalog.acldefault('r', relation.relowner))
) AS acl
WHERE namespace.nspname = 'public'
  AND relation.relkind IN ('r', 'p', 'v', 'm', 'f')
  AND acl.grantee = 0
  AND acl.privilege_type IN ('INSERT', 'UPDATE', 'DELETE', 'TRUNCATE', 'REFERENCES', 'TRIGGER')
UNION ALL
SELECT namespace.nspname, sequence.relname, 'sequence', acl.privilege_type, acl.is_grantable
FROM pg_catalog.pg_class AS sequence
JOIN pg_catalog.pg_namespace AS namespace ON namespace.oid = sequence.relnamespace
CROSS JOIN LATERAL pg_catalog.aclexplode(
    COALESCE(sequence.relacl, pg_catalog.acldefault('S', sequence.relowner))
) AS acl
WHERE namespace.nspname = 'public'
  AND sequence.relkind = 'S'
  AND acl.grantee = 0
  AND acl.privilege_type IN ('USAGE', 'UPDATE')
ORDER BY schema_name, object_name, privilege_type;

-- Existing PUBLIC EXECUTE grants on public-schema routines. EXECUTE alone is
-- not a write privilege; review SECURITY DEFINER routines especially because
-- they run with their owner's authority. acldefault() resolves the effective
-- default ACL for existing routines whose proacl is NULL.
SELECT namespace.nspname AS schema_name,
       procedure.proname AS routine_name,
       pg_catalog.pg_get_function_identity_arguments(procedure.oid) AS arguments,
       CASE procedure.prokind
           WHEN 'p' THEN 'procedure'
           WHEN 'a' THEN 'aggregate'
           WHEN 'w' THEN 'window function'
           ELSE 'function'
       END AS routine_type,
       procedure.prosecdef AS security_definer,
       owner.rolname AS routine_owner,
       acl.privilege_type,
       acl.is_grantable
FROM pg_catalog.pg_proc AS procedure
JOIN pg_catalog.pg_namespace AS namespace ON namespace.oid = procedure.pronamespace
JOIN pg_catalog.pg_roles AS owner ON owner.oid = procedure.proowner
CROSS JOIN LATERAL pg_catalog.aclexplode(
    COALESCE(procedure.proacl, pg_catalog.acldefault('f', procedure.proowner))
) AS acl
WHERE namespace.nspname = 'public'
  AND acl.grantee = 0
  AND acl.privilege_type = 'EXECUTE'
ORDER BY procedure.prosecdef DESC, procedure.proname, arguments;

-- PUBLIC default ACL overrides apply only to objects created later by the
-- named role; they do not grant rights on existing objects above. PostgreSQL
-- stores customized defaults here, so no row means built-in defaults apply
-- (notably PUBLIC EXECUTE for newly created routines).
SELECT creator.rolname AS object_creator,
       defaults.defaclobjtype AS object_type,
       acl.privilege_type,
       acl.is_grantable
FROM pg_catalog.pg_default_acl AS defaults
JOIN pg_catalog.pg_roles AS creator ON creator.oid = defaults.defaclrole
LEFT JOIN pg_catalog.pg_namespace AS namespace ON namespace.oid = defaults.defaclnamespace
CROSS JOIN LATERAL pg_catalog.aclexplode(defaults.defaclacl) AS acl
WHERE (defaults.defaclnamespace = 0 OR namespace.nspname = 'public')
  AND acl.grantee = 0
ORDER BY object_creator, object_type, privilege_type;

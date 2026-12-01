-- Run as neondb_readonly after connecting directly to neondb.
-- Expected: role=neondb_readonly, schema=public, transaction read-only=on.
SELECT current_database() AS database_name,
       current_user AS role_name,
       current_schema() AS schema_name,
       current_setting('default_transaction_read_only') AS default_transaction_read_only;

-- Expected: can connect/use public/read migrations; cannot create in database/schema
-- or perform writes on the migration table.
SELECT pg_catalog.has_database_privilege(current_user, current_database(), 'CONNECT') AS can_connect,
       pg_catalog.has_database_privilege(current_user, current_database(), 'CREATE') AS can_create_schema,
       pg_catalog.has_database_privilege(current_user, current_database(), 'TEMPORARY') AS can_create_temp_objects,
       pg_catalog.has_schema_privilege(current_user, 'public', 'USAGE') AS can_use_public,
       pg_catalog.has_schema_privilege(current_user, 'public', 'CREATE') AS can_create_in_public,
       pg_catalog.has_table_privilege(current_user, 'public.migrations', 'SELECT') AS can_read_migrations,
       pg_catalog.has_table_privilege(current_user, 'public.migrations', 'INSERT') AS can_insert_migrations,
       pg_catalog.has_table_privilege(current_user, 'public.migrations', 'UPDATE') AS can_update_migrations,
       pg_catalog.has_table_privilege(current_user, 'public.migrations', 'DELETE') AS can_delete_migrations;

-- Expected: rows of migration names only; this is the exact application data read.
SELECT migration FROM public.migrations ORDER BY migration;

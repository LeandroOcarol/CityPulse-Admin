-- UI.3.6C.2B.12 HOSTED READ-ONLY SECURITY AUDIT
-- Execute manually in the existing Supabase project's SQL Editor only.
-- This file contains metadata/ACL checks and must not be run by the agent.
-- Do not add row-data queries, credentials, tokens, or service keys.

-- ============================================================================
-- BATCH 1: role attributes, memberships, ownership, schemas, and ACLs
-- ============================================================================
BEGIN;
SET TRANSACTION READ ONLY;

SELECT rolname, rolsuper, rolbypassrls, rolcreaterole, rolcreatedb,
       rolreplication, rolinherit, rolcanlogin
FROM pg_roles
WHERE rolname IN ('citypulse_laravel_runtime', 'citypulse_incident_v2_writer');

SELECT member.rolname AS member_role,
       parent.rolname AS granted_role,
       m.admin_option
FROM pg_auth_members m
JOIN pg_roles member ON member.oid = m.member
JOIN pg_roles parent ON parent.oid = m.roleid
WHERE member.rolname IN ('citypulse_laravel_runtime', 'citypulse_incident_v2_writer')
   OR parent.rolname IN ('citypulse_laravel_runtime', 'citypulse_incident_v2_writer')
ORDER BY 1, 2;

SELECT n.nspname AS schema_name,
       c.relname AS relation_name,
       c.relkind,
       owner.rolname AS owner_name
FROM pg_class c
JOIN pg_namespace n ON n.oid = c.relnamespace
JOIN pg_roles owner ON owner.oid = c.relowner
WHERE (n.nspname, c.relname) IN (
    ('public', 'incidents'),
    ('public', 'incident_location_revisions'),
    ('public', 'profiles'),
    ('public', 'tourist_spots'),
    ('public', 'admin_notification_watchers'),
    ('public', 'admin_notifications'),
    ('incident_contract', 'laravel_tourist_directory'),
    ('incident_contract', 'write_control')
)
ORDER BY 1, 2;

SELECT n.nspname AS schema_name,
       has_schema_privilege('citypulse_laravel_runtime', n.oid, 'USAGE') AS runtime_usage,
       has_schema_privilege('citypulse_laravel_runtime', n.oid, 'CREATE') AS runtime_create
FROM pg_namespace n
WHERE n.nspname IN ('public', 'auth', 'storage', 'incident_contract')
ORDER BY 1;

SELECT grantee, table_schema, table_name, privilege_type
FROM information_schema.role_table_grants
WHERE grantee = 'citypulse_laravel_runtime'
  AND table_schema IN ('public', 'auth', 'storage', 'incident_contract')
ORDER BY 2, 3, 4;

COMMIT;

-- ============================================================================
-- BATCH 2: Incident V2 gate, direct mutation denial, column grants, RLS
-- ============================================================================
BEGIN;
SET TRANSACTION READ ONLY;

SELECT n.nspname AS schema_name, c.relname AS relation_name,
       c.relrowsecurity AS row_security,
       c.relforcerowsecurity AS force_row_security
FROM pg_class c
JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE (n.nspname, c.relname) IN (
    ('public', 'incidents'),
    ('public', 'incident_location_revisions'),
    ('incident_contract', 'write_control')
)
ORDER BY 1, 2;

SELECT schemaname, tablename, policyname, permissive, roles,
       cmd, qual, with_check
FROM pg_policies
WHERE (schemaname, tablename) IN (
    ('public', 'incidents'),
    ('public', 'incident_location_revisions'),
    ('incident_contract', 'write_control')
)
ORDER BY 1, 2, 3;

SELECT has_table_privilege('citypulse_laravel_runtime', 'public.incidents', 'SELECT') AS incidents_select,
       has_table_privilege('citypulse_laravel_runtime', 'public.incidents', 'INSERT') AS incidents_insert,
       has_table_privilege('citypulse_laravel_runtime', 'public.incidents', 'UPDATE') AS incidents_update,
       has_table_privilege('citypulse_laravel_runtime', 'public.incidents', 'DELETE') AS incidents_delete,
       has_table_privilege('citypulse_laravel_runtime', 'public.incident_location_revisions', 'SELECT') AS revisions_select,
       has_table_privilege('citypulse_laravel_runtime', 'public.incident_location_revisions', 'INSERT') AS revisions_insert,
       has_table_privilege('citypulse_laravel_runtime', 'public.incident_location_revisions', 'UPDATE') AS revisions_update,
       has_table_privilege('citypulse_laravel_runtime', 'public.incident_location_revisions', 'DELETE') AS revisions_delete;

SELECT table_schema, table_name, column_name,
       has_column_privilege('citypulse_laravel_runtime',
                            format('%I.%I', table_schema, table_name),
                            column_name, 'SELECT') AS can_select,
       has_column_privilege('citypulse_laravel_runtime',
                            format('%I.%I', table_schema, table_name),
                            column_name, 'INSERT') AS can_insert,
       has_column_privilege('citypulse_laravel_runtime',
                            format('%I.%I', table_schema, table_name),
                            column_name, 'UPDATE') AS can_update
FROM information_schema.columns
WHERE (table_schema, table_name) IN (
    ('public', 'incidents'),
    ('public', 'incident_location_revisions'),
    ('public', 'profiles'),
    ('public', 'admin_notification_watchers'),
    ('public', 'admin_notifications'),
    ('incident_contract', 'laravel_tourist_directory')
)
ORDER BY 1, 2, ordinal_position;

SELECT n.nspname AS schema_name, p.oid::regprocedure AS function_name,
       p.prosecdef AS security_definer,
       r.rolname AS owner_name,
       has_function_privilege('citypulse_laravel_runtime', p.oid, 'EXECUTE') AS runtime_execute,
       pg_get_functiondef(p.oid) LIKE '%search_path%' AS mentions_search_path
FROM pg_proc p
JOIN pg_namespace n ON n.oid = p.pronamespace
JOIN pg_roles r ON r.oid = p.proowner
WHERE n.nspname NOT IN ('pg_catalog', 'information_schema')
  AND (p.prosecdef OR has_function_privilege('citypulse_laravel_runtime', p.oid, 'EXECUTE'))
ORDER BY 1, 2;

COMMIT;

-- ============================================================================
-- BATCH 3: triggers, notification/storage policy shape, sequences, constraints
-- ============================================================================
BEGIN;
SET TRANSACTION READ ONLY;

SELECT n.nspname AS schema_name, c.relname AS table_name,
       t.tgname, t.tgenabled, t.tgconstraint::regclass AS constraint_name,
       p.oid::regprocedure AS trigger_function
FROM pg_trigger t
JOIN pg_class c ON c.oid = t.tgrelid
JOIN pg_namespace n ON n.oid = c.relnamespace
JOIN pg_proc p ON p.oid = t.tgfoid
WHERE NOT t.tgisinternal
  AND n.nspname IN ('public', 'auth', 'storage', 'incident_contract')
ORDER BY 1, 2, 3;

SELECT schemaname, tablename, policyname, permissive, roles, cmd,
       qual, with_check
FROM pg_policies
WHERE (schemaname, tablename) IN (
    ('public', 'admin_notification_watchers'),
    ('public', 'admin_notifications'),
    ('storage', 'objects'),
    ('storage', 'buckets')
)
ORDER BY 1, 2, 3;

SELECT table_schema, table_name, column_name, data_type, is_nullable
FROM information_schema.columns
WHERE (table_schema, table_name) IN (
    ('public', 'admin_notification_watchers'),
    ('public', 'admin_notifications')
)
ORDER BY 1, 2, ordinal_position;

SELECT n.nspname AS schema_name, c.relname AS sequence_name,
       has_sequence_privilege('citypulse_laravel_runtime', c.oid, 'USAGE') AS can_use,
       has_sequence_privilege('citypulse_laravel_runtime', c.oid, 'SELECT') AS can_select,
       has_sequence_privilege('citypulse_laravel_runtime', c.oid, 'UPDATE') AS can_update
FROM pg_class c
JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE c.relkind = 'S'
  AND n.nspname IN ('public', 'auth', 'storage', 'incident_contract')
ORDER BY 1, 2;

SELECT conrelid::regclass AS child_table,
       conname,
       confrelid::regclass AS parent_table,
       confdeltype,
       convalidated
FROM pg_constraint
WHERE conrelid::regclass::text IN (
    'public.incidents',
    'public.incident_location_revisions',
    'public.geofence_zones',
    'public.admin_notifications',
    'public.admin_notification_watchers'
)
ORDER BY 1, 2;

COMMIT;

-- ============================================================================
-- BATCH 4: migration compatibility inventory, no row data
-- ============================================================================
BEGIN;
SET TRANSACTION READ ONLY;

SELECT table_schema, table_name
FROM information_schema.tables
WHERE table_schema IN ('public', 'auth', 'storage', 'incident_contract')
  AND table_name IN (
      'incidents', 'incident_location_revisions', 'incident_types',
      'profiles', 'tourist_spots', 'geofence_zones', 'safety_alerts',
      'crime_data', 'trip_history', 'user_locations', 'reviews',
      'admin_notification_watchers', 'admin_notifications',
      'laravel_tourist_directory', 'write_control', 'objects', 'buckets'
  )
ORDER BY 1, 2;

SELECT table_schema, table_name, column_name
FROM information_schema.columns
WHERE (table_schema, table_name) IN (
    ('public', 'incidents'),
    ('public', 'incident_location_revisions'),
    ('public', 'profiles'),
    ('public', 'tourist_spots'),
    ('public', 'geofence_zones'),
    ('public', 'admin_notification_watchers'),
    ('public', 'admin_notifications'),
    ('incident_contract', 'laravel_tourist_directory')
)
ORDER BY 1, 2, ordinal_position;

SELECT schemaname, tablename, indexname, indexdef
FROM pg_indexes
WHERE (schemaname, tablename) IN (
    ('public', 'admin_notification_watchers'),
    ('public', 'admin_notifications'),
    ('public', 'incidents'),
    ('public', 'incident_location_revisions')
)
ORDER BY 1, 2, 3;

COMMIT;

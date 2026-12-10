-- READ-ONLY verification. Run under the proposed runtime role in rehearsal.
SELECT current_user, session_user,
       rolsuper, rolbypassrls, rolcreaterole, rolreplication, rolinherit
FROM pg_roles WHERE rolname = 'citypulse_laravel_runtime';

SELECT pg_has_role('citypulse_laravel_runtime', 'citypulse_incident_v2_writer', 'MEMBER') AS can_assume_v2_writer;

SELECT c.oid::regclass AS relation_name, r.rolname AS owner
FROM pg_class c
JOIN pg_roles r ON r.oid = c.relowner
WHERE c.oid IN ('public.incidents'::regclass,
                'public.incident_location_revisions'::regclass,
                'incident_contract.write_control'::regclass);

SELECT n.nspname AS schemaname, c.relname AS tablename,
       c.relrowsecurity AS rowsecurity,
       c.relforcerowsecurity AS forcerowsecurity
FROM pg_class c
JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE (n.nspname, c.relname) IN (('public','incidents'), ('public','incident_location_revisions'));

SELECT n.nspname AS schema_name, c.relname AS relation_name,
       has_table_privilege('citypulse_laravel_runtime', c.oid, 'SELECT') AS can_select,
       has_table_privilege('citypulse_laravel_runtime', c.oid, 'INSERT') AS can_insert,
       has_table_privilege('citypulse_laravel_runtime', c.oid, 'UPDATE') AS can_update,
       has_table_privilege('citypulse_laravel_runtime', c.oid, 'DELETE') AS can_delete
FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname IN ('public','auth','incident_contract')
  AND c.relkind IN ('r','v','m')
ORDER BY 1,2;

SELECT has_table_privilege('citypulse_laravel_runtime', 'public.incidents'::regclass, 'INSERT,UPDATE,DELETE') AS direct_incident_write,
       has_table_privilege('citypulse_laravel_runtime', 'incident_contract.laravel_tourist_directory'::regclass, 'SELECT') AS directory_select;

SELECT p.oid::regprocedure AS reachable_security_definer
FROM pg_proc p
JOIN pg_namespace n ON n.oid = p.pronamespace
WHERE p.prosecdef
  AND n.nspname NOT IN ('pg_catalog', 'information_schema')
  AND has_schema_privilege('citypulse_laravel_runtime', n.oid, 'USAGE')
  AND has_function_privilege('citypulse_laravel_runtime', p.oid, 'EXECUTE')
ORDER BY 1;

SELECT conrelid::regclass AS child_table, confrelid::regclass AS parent_table,
       confdeltype
FROM pg_constraint
WHERE conrelid = 'public.incidents'::regclass
  AND contype = 'f';

SELECT tgname, tgenabled
FROM pg_trigger
WHERE tgrelid IN ('public.incidents'::regclass,
                  'public.incident_location_revisions'::regclass)
  AND NOT tgisinternal;

DO $$
DECLARE role_oid oid := 'citypulse_laravel_runtime'::regrole;
BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE oid = role_oid
        AND (rolsuper OR rolbypassrls OR rolcreaterole OR rolcreatedb OR rolreplication OR rolinherit OR NOT rolcanlogin)) THEN
        RAISE EXCEPTION 'Runtime role attributes are unsafe';
    END IF;
    IF pg_has_role('citypulse_laravel_runtime',  'citypulse_incident_v2_writer', 'MEMBER') THEN
        RAISE EXCEPTION 'Runtime role can assume Incident V2 writer';
    END IF;
    IF NOT has_table_privilege('citypulse_laravel_runtime',  'public.incidents', 'SELECT')
       OR has_table_privilege('citypulse_laravel_runtime',  'public.incidents', 'INSERT,UPDATE,DELETE')
       OR NOT has_table_privilege('citypulse_laravel_runtime',  'public.incident_location_revisions', 'SELECT')
       OR has_table_privilege('citypulse_laravel_runtime',  'public.incident_location_revisions', 'INSERT,UPDATE,DELETE') THEN
        RAISE EXCEPTION 'Incident or revision privileges are incorrect';
    END IF;
    IF NOT has_table_privilege('citypulse_laravel_runtime',  'incident_contract.laravel_tourist_directory', 'SELECT')
       OR has_table_privilege('citypulse_laravel_runtime',  'auth.users', 'SELECT') THEN
        RAISE EXCEPTION 'Directory/Auth privileges are incorrect';
    END IF;
    IF NOT has_column_privilege('citypulse_laravel_runtime',  'public.profiles', 'is_active', 'UPDATE')
       OR has_column_privilege('citypulse_laravel_runtime',  'public.profiles', 'role', 'UPDATE') THEN
        RAISE EXCEPTION 'Profile column privileges are incorrect';
    END IF;
    IF has_table_privilege('citypulse_laravel_runtime',  'public.tourist_spots', 'DELETE')
       OR has_table_privilege('citypulse_laravel_runtime',  'public.admin_notifications', 'DELETE') THEN
        RAISE EXCEPTION 'Unnecessary delete privilege remains';
    END IF;
    IF NOT has_column_privilege('citypulse_laravel_runtime',  'public.admin_notification_watchers', 'admin_id', 'INSERT')
       OR NOT has_column_privilege('citypulse_laravel_runtime',  'public.admin_notification_watchers', 'started_at', 'INSERT')
       OR NOT has_column_privilege('citypulse_laravel_runtime',  'public.admin_notifications', 'source_id', 'INSERT')
       OR NOT has_column_privilege('citypulse_laravel_runtime',  'public.admin_notifications', 'read_at', 'UPDATE')
       OR has_column_privilege('citypulse_laravel_runtime',  'public.admin_notifications', 'title', 'UPDATE') THEN
        RAISE EXCEPTION 'Notification column privileges are incorrect';
    END IF;
END
$$;

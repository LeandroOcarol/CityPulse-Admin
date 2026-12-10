-- UI.3.8D.1 hosted preflight. READ-ONLY: do not add DML to this file.
-- Run with an administrative/read-only inspection role before prepare.sql.

SELECT current_database() AS database_name,
       current_user AS executing_role,
       current_setting('server_version') AS server_version;

SELECT to_regclass('public.tourist_spots') AS tourist_spots_table,
       to_regclass('public.tourist_spot_operating_hours') AS schedule_table;

SELECT column_name, data_type, is_nullable, column_default
FROM information_schema.columns
WHERE table_schema = 'public'
  AND table_name IN ('tourist_spots', 'tourist_spot_operating_hours')
ORDER BY table_name, ordinal_position;

SELECT c.conname, c.contype, pg_get_constraintdef(c.oid) AS definition
FROM pg_constraint c
WHERE c.conrelid = to_regclass('public.tourist_spot_operating_hours')
ORDER BY c.conname;

SELECT c.relname AS table_name, c.relrowsecurity, c.relforcerowsecurity
FROM pg_class c
WHERE c.oid IN (to_regclass('public.tourist_spots'),
                to_regclass('public.tourist_spot_operating_hours'));

SELECT grantee, privilege_type
FROM information_schema.role_table_grants
WHERE table_schema = 'public'
  AND table_name = 'tourist_spot_operating_hours'
  AND grantee IN ('PUBLIC', 'anon', 'authenticated', 'citypulse_laravel_runtime')
ORDER BY grantee, privilege_type;

SELECT r.rolname, r.rolcanlogin, r.rolsuper, r.rolbypassrls,
       r.rolcreaterole, r.rolcreatedb, r.rolreplication, r.rolinherit
FROM pg_roles r
WHERE r.rolname IN ('anon', 'authenticated', 'citypulse_laravel_runtime');

SELECT d.defaclrole::regrole AS owner_role,
       COALESCE(n.nspname, '*') AS schema_name,
       d.defaclnamespace,
       d.defaclobjtype,
       d.defaclacl
FROM pg_default_acl d
LEFT JOIN pg_namespace n ON n.oid = d.defaclnamespace
WHERE d.defaclacl::text LIKE '%authenticated%'
   OR d.defaclacl::text LIKE '%citypulse_laravel_runtime%'
ORDER BY 1, 2, 4;

-- Baseline fingerprint only; prepare.sql does not update tourist_spots.
SELECT count(*) AS tourist_spot_count,
       count(opening_hours) AS nonnull_legacy_opening_hours,
       md5(COALESCE(string_agg(
           tourist_id::text || ':' || COALESCE(opening_hours, '<NULL>'),
           '|' ORDER BY tourist_id), '')) AS legacy_opening_hours_fingerprint
FROM public.tourist_spots;

SELECT EXISTS (
    SELECT 1 FROM information_schema.tables
    WHERE table_schema = 'incident_contract' AND table_name = 'write_control'
) AS incident_v2_control_exists,
       (SELECT enabled FROM incident_contract.write_control WHERE singleton)
       AS incident_v2_enabled;

-- Step 16D.6 — read-only verification for the managed PostGIS correction

SELECT p.oid::regprocedure AS function_name,
       r.rolname AS owner_name,
       p.prosecdef AS security_definer,
       has_function_privilege('citypulse_laravel_runtime', p.oid, 'EXECUTE')
           AS runtime_execute
FROM pg_proc p
JOIN pg_namespace n ON n.oid = p.pronamespace
JOIN pg_roles r ON r.oid = p.proowner
WHERE n.nspname = 'extensions'
  AND p.oid IN (
      'extensions.st_estimatedextent(text,text)'::regprocedure,
      'extensions.st_estimatedextent(text,text,text)'::regprocedure,
      'extensions.st_estimatedextent(text,text,text,boolean)'::regprocedure
  )
ORDER BY 1;

SELECT has_schema_privilege('citypulse_laravel_runtime', 'extensions', 'USAGE')
           AS runtime_extensions_usage,
       has_type_privilege('citypulse_laravel_runtime', 'extensions.geometry', 'USAGE')
           AS runtime_geometry_usage,
       has_type_privilege('citypulse_laravel_runtime', 'extensions.geography', 'USAGE')
           AS runtime_geography_usage,
       has_function_privilege('citypulse_laravel_runtime',
           'extensions.st_x(extensions.geometry)'::regprocedure, 'EXECUTE')
           AS can_st_x,
       has_function_privilege('citypulse_laravel_runtime',
           'extensions.st_y(extensions.geometry)'::regprocedure, 'EXECUTE')
           AS can_st_y,
       has_function_privilege('citypulse_laravel_runtime',
           'extensions.st_setsrid(extensions.geometry,integer)'::regprocedure, 'EXECUTE')
           AS can_st_setsrid,
       has_function_privilege('citypulse_laravel_runtime',
           'extensions.st_makepoint(double precision,double precision)'::regprocedure, 'EXECUTE')
           AS can_st_makepoint,
       has_function_privilege('citypulse_laravel_runtime',
           'extensions.st_dwithin(extensions.geography,extensions.geography,double precision)'::regprocedure,
           'EXECUTE') AS can_st_dwithin;

SELECT has_table_privilege('citypulse_laravel_runtime', 'public.incidents', 'SELECT')
           AS incidents_select,
       has_table_privilege('citypulse_laravel_runtime', 'public.incidents', 'INSERT')
           AS incidents_insert,
       has_table_privilege('citypulse_laravel_runtime', 'public.incidents', 'UPDATE')
           AS incidents_update,
       has_table_privilege('citypulse_laravel_runtime', 'public.incidents', 'DELETE')
           AS incidents_delete,
       has_table_privilege('citypulse_laravel_runtime',
           'public.incident_location_revisions', 'INSERT') AS revisions_insert,
       has_table_privilege('citypulse_laravel_runtime',
           'public.incident_location_revisions', 'UPDATE') AS revisions_update,
       has_table_privilege('citypulse_laravel_runtime',
           'public.incident_location_revisions', 'DELETE') AS revisions_delete;

DO $$
BEGIN
    IF has_function_privilege('citypulse_laravel_runtime',
        'extensions.st_estimatedextent(text,text)'::regprocedure, 'EXECUTE')
       OR has_function_privilege('citypulse_laravel_runtime',
        'extensions.st_estimatedextent(text,text,text)'::regprocedure, 'EXECUTE')
       OR has_function_privilege('citypulse_laravel_runtime',
        'extensions.st_estimatedextent(text,text,text,boolean)'::regprocedure, 'EXECUTE') THEN
        RAISE EXCEPTION 'Runtime can still execute a restricted PostGIS metadata helper';
    END IF;

    IF NOT has_schema_privilege('citypulse_laravel_runtime', 'extensions', 'USAGE')
       OR NOT has_type_privilege('citypulse_laravel_runtime', 'extensions.geometry', 'USAGE')
       OR NOT has_type_privilege('citypulse_laravel_runtime', 'extensions.geography', 'USAGE') THEN
        RAISE EXCEPTION 'Required spatial schema/type access was removed';
    END IF;

    IF has_table_privilege('citypulse_laravel_runtime', 'public.incidents', 'INSERT,UPDATE,DELETE')
       OR has_table_privilege('citypulse_laravel_runtime',
           'public.incident_location_revisions', 'INSERT,UPDATE,DELETE') THEN
        RAISE EXCEPTION 'Direct Incident V2 table mutation remains available';
    END IF;
END
$$;

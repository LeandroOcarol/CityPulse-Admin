-- Incident V2 Step 16D.9
-- Read-only verification. Execute only after reviewing the correction SQL.

-- 1. Confirm the Android-owned registry table contract before applying the
-- correction. This is intentionally explicit because its DDL is not local.
SELECT column_name, ordinal_position, data_type, udt_name, is_nullable, column_default
FROM information_schema.columns
WHERE table_schema = 'incident_contract'
  AND table_name = 'laravel_reviewed_definers'
ORDER BY ordinal_position;

-- 2. Confirm the six reviewed functions, owners, SECURITY DEFINER state, and
-- the runtime's effective EXECUTE privilege.
SELECT
    n.nspname AS function_schema,
    p.proname,
    p.oid::regprocedure AS identity,
    owner_role.rolname AS owner,
    p.prosecdef AS security_definer,
    has_function_privilege(
        'citypulse_laravel_runtime', p.oid, 'EXECUTE'
    ) AS runtime_can_execute
FROM pg_proc p
JOIN pg_namespace n ON n.oid = p.pronamespace
JOIN pg_roles owner_role ON owner_role.oid = p.proowner
WHERE p.oid IN (
    'public.handle_new_user()'::regprocedure,
    'public.is_admin()'::regprocedure,
    'public.prevent_role_change()'::regprocedure,
    'extensions.st_estimatedextent(text,text)'::regprocedure,
    'extensions.st_estimatedextent(text,text,text)'::regprocedure,
    'extensions.st_estimatedextent(text,text,text,boolean)'::regprocedure
)
ORDER BY 1, 2, 3;

-- 3. The following block fails if the registry shape is ambiguous, if any of
-- the six reviewed functions is absent from the registry, or if any other
-- SECURITY DEFINER function is executable by the Laravel runtime.
DO $verify$
DECLARE
    registry regclass := to_regclass('incident_contract.laravel_reviewed_definers');
    signature_column text;
    signature_type text;
    registry_value_expression text;
    unreviewed_count integer;
    missing_count integer;
BEGIN
    IF registry IS NULL THEN
        RAISE EXCEPTION 'reviewed-definer registry is missing';
    END IF;

    SELECT c.column_name, c.udt_name
      INTO signature_column, signature_type
      FROM information_schema.columns c
     WHERE c.table_schema = 'incident_contract'
       AND c.table_name = 'laravel_reviewed_definers'
       AND lower(c.column_name) IN (
           'function_signature', 'function_identity', 'signature',
           'routine_signature', 'function_name', 'routine_name'
       )
       AND c.udt_name IN ('text', 'varchar', 'name', 'regprocedure');

    IF signature_column IS NULL OR
       (SELECT count(*) FROM information_schema.columns c
         WHERE c.table_schema = 'incident_contract'
           AND c.table_name = 'laravel_reviewed_definers'
           AND lower(c.column_name) IN (
               'function_signature', 'function_identity', 'signature',
               'routine_signature', 'function_name', 'routine_name'
           )
           AND c.udt_name IN ('text', 'varchar', 'name', 'regprocedure')) <> 1 THEN
        RAISE EXCEPTION 'registry signature column is absent or ambiguous';
    END IF;

    IF signature_type = 'regprocedure' THEN
        registry_value_expression := format('%I::oid', signature_column);
    ELSE
        registry_value_expression := format('to_regprocedure(%I::text)::oid', signature_column);
    END IF;

    EXECUTE format(
        'SELECT count(*)
           FROM pg_proc p
           JOIN pg_namespace n ON n.oid = p.pronamespace
          WHERE p.prosecdef
            AND n.nspname NOT IN (''pg_catalog'', ''information_schema'')
            AND has_function_privilege(''citypulse_laravel_runtime'', p.oid, ''EXECUTE'')
            AND NOT EXISTS (
                SELECT 1 FROM %s r
                 WHERE %s = p.oid
            )',
        registry, registry_value_expression
    ) INTO unreviewed_count;

    IF unreviewed_count <> 0 THEN
        RAISE EXCEPTION '% SECURITY DEFINER function(s) executable by citypulse_laravel_runtime are not reviewed', unreviewed_count;
    END IF;

    EXECUTE format(
        'SELECT count(*)
           FROM (VALUES
             (''public.handle_new_user()''::regprocedure),
             (''public.is_admin()''::regprocedure),
             (''public.prevent_role_change()''::regprocedure),
             (''extensions.st_estimatedextent(text,text)''::regprocedure),
             (''extensions.st_estimatedextent(text,text,text)''::regprocedure),
             (''extensions.st_estimatedextent(text,text,text,boolean)''::regprocedure)
           ) AS expected(oid)
          WHERE NOT EXISTS (
              SELECT 1 FROM %s r
               WHERE %s = expected.oid
          )',
        registry, registry_value_expression
    ) INTO missing_count;

    IF missing_count <> 0 THEN
        RAISE EXCEPTION '% reviewed function(s) are missing from the registry', missing_count;
    END IF;

    RAISE NOTICE 'Reviewed-definer registry is complete; no other runtime-reachable SECURITY DEFINER functions found';
END
$verify$;

-- 4. Direct Incident V2 RPC execution must remain denied to the Laravel role.
SELECT routine_identity, has_function_privilege(
    'citypulse_laravel_runtime', routine_identity::regprocedure, 'EXECUTE'
) AS runtime_can_execute
FROM (VALUES
    ('public.submit_incident_v2(bigint,text,double precision,double precision,timestamptz,text,uuid)'),
    ('public.review_incident_v2(bigint,bigint,text,double precision,double precision,text)'),
    ('public.correct_incident_location_v2(bigint,bigint,double precision,double precision,text)')
) AS rpc(routine_identity);

-- 5. Preserve direct table-mutation denial, RLS, and the runtime's read path.
SELECT
    c.oid::regclass AS table_name,
    c.relrowsecurity AS rls_enabled,
    has_table_privilege('citypulse_laravel_runtime', c.oid, 'SELECT') AS runtime_select,
    has_table_privilege('citypulse_laravel_runtime', c.oid, 'INSERT') AS runtime_insert,
    has_table_privilege('citypulse_laravel_runtime', c.oid, 'UPDATE') AS runtime_update,
    has_table_privilege('citypulse_laravel_runtime', c.oid, 'DELETE') AS runtime_delete
FROM pg_class c
JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname = 'public'
  AND c.relname IN ('incidents', 'incident_location_revisions');

SELECT pg_has_role(
    'citypulse_laravel_runtime', 'citypulse_incident_v2_writer', 'member'
) AS runtime_is_incident_writer;

-- Expected: the three RPC rows are false, direct incident/revision mutations
-- are false, RLS is true, and runtime_is_incident_writer is false.

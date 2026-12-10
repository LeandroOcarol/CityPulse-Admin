-- Incident V2 Step 16D.9
-- Narrow, review-only correction for the six already inspected SECURITY DEFINER
-- functions.  This script does not grant privileges, change ownership, or
-- change the activation gate.
--
-- IMPORTANT: the registry table is owned by the Android runtime-preparation
-- migration and its DDL is not duplicated in this repository.  The block below
-- therefore fails closed unless it can unambiguously identify the registry's
-- signature column and its optional review-note column.

BEGIN;

DO $do$
DECLARE
    registry regclass := to_regclass('incident_contract.laravel_reviewed_definers');
    signature_column text;
    signature_type text;
    rationale_column text;
    mandatory_columns text;
    insert_sql text;
    signature_expression text;
    function_signature text;
    function_reason text;
    signatures text[] := ARRAY[
        'public.handle_new_user()',
        'public.is_admin()',
        'public.prevent_role_change()',
        'extensions.st_estimatedextent(text,text)',
        'extensions.st_estimatedextent(text,text,text)',
        'extensions.st_estimatedextent(text,text,text,boolean)'
    ];
    reasons text[] := ARRAY[
        'Inspected application-owned trigger/authorization function required by the Laravel runtime reachability guard.',
        'Inspected application-owned authorization function required by existing administrative authorization behavior.',
        'Inspected application-owned role-protection trigger function required to preserve profile role-change protection.',
        'Managed PostGIS metadata helper. Direct Laravel spatial queries do not call this function; accepted spatial metadata confidentiality exception for controlled internal capstone testing.',
        'Managed PostGIS metadata helper. Direct Laravel spatial queries do not call this function; accepted spatial metadata confidentiality exception for controlled internal capstone testing.',
        'Managed PostGIS metadata helper. Direct Laravel spatial queries do not call this function; accepted spatial metadata confidentiality exception for controlled internal capstone testing.'
    ];
    i integer;
BEGIN
    IF registry IS NULL THEN
        RAISE EXCEPTION 'incident_contract.laravel_reviewed_definers is missing; obtain the Android-owned registry migration before applying this correction';
    END IF;

    IF (SELECT count(*)
          FROM pg_proc p
         WHERE p.oid IN (
             'public.handle_new_user()'::regprocedure,
             'public.is_admin()'::regprocedure,
             'public.prevent_role_change()'::regprocedure,
             'extensions.st_estimatedextent(text,text)'::regprocedure,
             'extensions.st_estimatedextent(text,text,text)'::regprocedure,
             'extensions.st_estimatedextent(text,text,text,boolean)'::regprocedure
         )
           AND p.prosecdef) <> 6 THEN
        RAISE EXCEPTION 'one or more of the six inspected SECURITY DEFINER functions is absent or no longer SECURITY DEFINER';
    END IF;

    SELECT string_agg(format('%I', c.column_name), ', ' ORDER BY c.ordinal_position)
      INTO mandatory_columns
      FROM information_schema.columns c
     WHERE c.table_schema = 'incident_contract'
       AND c.table_name = 'laravel_reviewed_definers'
       AND c.is_nullable = 'NO'
       AND c.column_default IS NULL
       AND lower(c.column_name) NOT IN (
           'function_signature', 'function_identity', 'signature', 'routine_signature',
           'function_name', 'routine_name', 'review_reason', 'rationale',
           'justification', 'notes', 'reason'
       );

    IF mandatory_columns IS NOT NULL THEN
        RAISE EXCEPTION 'registry has additional mandatory columns without defaults: %', mandatory_columns;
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

    IF signature_column IS NULL THEN
        RAISE EXCEPTION 'could not identify a supported registry signature column; run the preflight query and use the Android-owned DDL';
    END IF;

    IF (SELECT count(*)
          FROM information_schema.columns c
         WHERE c.table_schema = 'incident_contract'
           AND c.table_name = 'laravel_reviewed_definers'
           AND lower(c.column_name) IN (
               'function_signature', 'function_identity', 'signature',
               'routine_signature', 'function_name', 'routine_name'
           )
           AND c.udt_name IN ('text', 'varchar', 'name', 'regprocedure')) <> 1 THEN
        RAISE EXCEPTION 'registry has zero or multiple supported signature columns; refusing to guess';
    END IF;

    SELECT c.column_name
      INTO rationale_column
      FROM information_schema.columns c
     WHERE c.table_schema = 'incident_contract'
       AND c.table_name = 'laravel_reviewed_definers'
       AND lower(c.column_name) IN ('review_reason', 'rationale', 'justification', 'notes', 'reason')
       AND c.udt_name IN ('text', 'varchar', 'name');

    IF (SELECT count(*)
          FROM information_schema.columns c
         WHERE c.table_schema = 'incident_contract'
           AND c.table_name = 'laravel_reviewed_definers'
           AND lower(c.column_name) IN ('review_reason', 'rationale', 'justification', 'notes', 'reason')
           AND c.udt_name IN ('text', 'varchar', 'name')) > 1 THEN
        RAISE EXCEPTION 'registry has multiple supported rationale columns; refusing to guess';
    END IF;

    IF signature_type = 'regprocedure' THEN
        signature_expression := '$1::regprocedure';
    ELSE
        signature_expression := '$1';
    END IF;

    FOR i IN 1..array_length(signatures, 1) LOOP
        function_signature := signatures[i];
        function_reason := reasons[i];
        IF rationale_column IS NULL THEN
            insert_sql := format(
                'INSERT INTO %s (%I) VALUES (%s) ON CONFLICT DO NOTHING',
                registry, signature_column, signature_expression
            );
            EXECUTE insert_sql USING function_signature;
        ELSE
            insert_sql := format(
                'INSERT INTO %s (%I, %I) VALUES (%s, $2) ON CONFLICT DO NOTHING',
                registry, signature_column, rationale_column, signature_expression
            );
            EXECUTE insert_sql USING function_signature, function_reason;
        END IF;
    END LOOP;
END
$do$;

COMMIT;

-- No GRANT/REVOKE, ALTER OWNER, RLS, RPC, or activation-gate change is made.

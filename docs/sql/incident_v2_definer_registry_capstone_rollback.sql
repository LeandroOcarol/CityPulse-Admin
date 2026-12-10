-- Incident V2 Step 16D.9
-- Review-only rollback for the six rows added by the capstone correction.
-- It removes registry entries only; it does not revoke permissions or alter
-- managed PostGIS ownership. Execute only if the correction is being reverted.

BEGIN;

DO $rollback$
DECLARE
    registry regclass := to_regclass('incident_contract.laravel_reviewed_definers');
    signature_column text;
    signature_type text;
    delete_sql text;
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
        RAISE EXCEPTION 'registry signature column is absent or ambiguous; refusing to guess';
    END IF;

    IF signature_type = 'regprocedure' THEN
        delete_sql := format(
            'DELETE FROM %s WHERE %I::oid = ANY($1::oid[])',
            registry, signature_column
        );
    ELSE
        delete_sql := format(
            'DELETE FROM %s WHERE to_regprocedure(%I::text)::oid = ANY($1::oid[])',
            registry, signature_column
        );
    END IF;

    EXECUTE delete_sql USING ARRAY[
        'public.handle_new_user()'::regprocedure,
        'public.is_admin()'::regprocedure,
        'public.prevent_role_change()'::regprocedure,
        'extensions.st_estimatedextent(text,text)'::regprocedure,
        'extensions.st_estimatedextent(text,text,text)'::regprocedure,
        'extensions.st_estimatedextent(text,text,text,boolean)'::regprocedure
    ];
END
$rollback$;

COMMIT;

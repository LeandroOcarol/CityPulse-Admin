-- Step 16D.6 — managed PostGIS SECURITY DEFINER compatibility correction
-- REVIEW ONLY. Do not execute from Laravel or the runtime role.
-- Run only as the managed function owner/superuser or an explicitly delegated
-- grantor. This does not alter extension ownership, schemas, tables, RLS, or
-- the Incident V2 activation gate.

BEGIN;

DO $$
DECLARE
    target regprocedure;
    expected_owner oid := 'supabase_admin'::regrole;
BEGIN
    FOREACH target IN ARRAY ARRAY[
        'extensions.st_estimatedextent(text,text)'::regprocedure,
        'extensions.st_estimatedextent(text,text,text)'::regprocedure,
        'extensions.st_estimatedextent(text,text,text,boolean)'::regprocedure
    ] LOOP
        IF NOT EXISTS (
            SELECT 1
            FROM pg_proc p
            WHERE p.oid = target
              AND p.proowner = expected_owner
              AND p.prosecdef
        ) THEN
            RAISE EXCEPTION 'Unexpected or missing managed function: %', target;
        END IF;

        IF NOT has_function_privilege(current_user, target, 'EXECUTE WITH GRANT OPTION') THEN
            RAISE EXCEPTION 'Current role cannot safely revoke EXECUTE on %', target;
        END IF;
    END LOOP;
END
$$;

-- These metadata helpers are not used by Laravel. CASCADE is intentional: it
-- removes dependent EXECUTE grants that would otherwise preserve reachability
-- through PUBLIC. It does not remove schema USAGE or spatial type privileges.
REVOKE EXECUTE ON FUNCTION extensions.st_estimatedextent(text,text)
    FROM PUBLIC CASCADE;
REVOKE EXECUTE ON FUNCTION extensions.st_estimatedextent(text,text,text)
    FROM PUBLIC CASCADE;
REVOKE EXECUTE ON FUNCTION extensions.st_estimatedextent(text,text,text,boolean)
    FROM PUBLIC CASCADE;

COMMIT;

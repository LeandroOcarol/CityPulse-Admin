-- Step 16D.6 — rollback only if the managed PostGIS ACL correction must be undone
-- REVIEW ONLY. Run only as the managed function owner/superuser or delegated
-- grantor. This restores the broad default EXECUTE exposure for these helpers;
-- re-run the verification SQL and keep Incident V2 disabled until reviewed.

BEGIN;

GRANT EXECUTE ON FUNCTION extensions.st_estimatedextent(text,text) TO PUBLIC;
GRANT EXECUTE ON FUNCTION extensions.st_estimatedextent(text,text,text) TO PUBLIC;
GRANT EXECUTE ON FUNCTION extensions.st_estimatedextent(text,text,text,boolean) TO PUBLIC;

COMMIT;

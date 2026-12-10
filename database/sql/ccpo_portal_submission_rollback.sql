-- SAFE ROLLBACK PROCEDURE. This file intentionally performs no destructive SQL.
-- Never drop a submission table or delete original objects after institutional
-- data exists. First snapshot grants, policies, constraints, row counts, and
-- storage object references; then obtain explicit operator approval.
--
-- Safe rollback means disabling the CCPO route/deployment mode, revoking any
-- newly approved client grants, and preserving the table and uploaded files.
-- Role support must remain while any profiles.role='ccpo' row exists.
-- Destructive teardown, if ever required, is a separately approved archival
-- operation with an offline backup and a reviewed object-retention plan.
BEGIN;
DO $$
BEGIN
    RAISE EXCEPTION 'No automatic rollback: preserve submissions and originals; follow the documented safe rollback procedure';
END
$$;
ROLLBACK;

-- CityPulse Tourist Location Consent Verification
-- PREPARED ONLY: run in a new local PostgreSQL/PostGIS database.
-- Load tourist_location_consent_local_fixture.sql, then the migration, then
-- this file. The transaction rolls back all verification changes.

BEGIN;

-- Default disabled and existing pre-migration location is not eligible.
SET LOCAL ROLE authenticated;
SELECT set_config('request.jwt.claim.sub', '00000000-0000-4000-8000-000000000001', false);
DO $$
BEGIN
    IF public.get_my_location_consent() IS DISTINCT FROM '{"is_enabled":false,"revision":"0"}'::jsonb THEN
        RAISE EXCEPTION 'default consent is not disabled';
    END IF;
END
$$;

DO $$
BEGIN
    BEGIN
        PERFORM public.update_my_location(10.3001, 123.9001, 1);
        RAISE EXCEPTION 'upload without consent was accepted';
    EXCEPTION WHEN insufficient_privilege THEN NULL;
    END;
END
$$;

RESET ROLE;
SET LOCAL ROLE citypulse_laravel_runtime;
DO $$
DECLARE visible_count integer;
BEGIN
    IF has_table_privilege(current_user, 'public.tourist_location_consent', 'SELECT') THEN
        RAISE EXCEPTION 'runtime received direct consent-table SELECT privilege';
    END IF;
    IF NOT has_table_privilege(current_user, 'public.user_locations', 'SELECT') THEN
        RAISE EXCEPTION 'runtime lost user_locations SELECT privilege';
    END IF;
    SELECT count(*) INTO visible_count FROM public.user_locations;
    IF visible_count <> 0 THEN
        RAISE EXCEPTION 'runtime can see a non-consenting pre-migration location';
    END IF;
END
$$;

-- First opt-in must invalidate the old location before a fresh upload.
RESET ROLE;
SET LOCAL ROLE authenticated;
SELECT set_config('request.jwt.claim.sub', '00000000-0000-4000-8000-000000000001', false);
SELECT public.set_my_location_consent(true, 0);
RESET ROLE;
DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM public.user_locations
        WHERE user_id = '00000000-0000-4000-8000-000000000001'
    ) THEN
        RAISE EXCEPTION 'first opt-in restored a pre-migration location';
    END IF;
END
$$;

-- Fresh upload succeeds, is visible to Laravel, and enabled-to-enabled
-- consent preserves the valid current location.
SET LOCAL ROLE authenticated;
SELECT set_config('request.jwt.claim.sub', '00000000-0000-4000-8000-000000000001', false);
SELECT public.update_my_location(10.3001, 123.9001, 1);
RESET ROLE;
CREATE TEMP TABLE verification_state(before_location text) ON COMMIT DROP;
DO $$
BEGIN
    INSERT INTO verification_state(before_location)
    SELECT extensions.ST_AsText(location::extensions.geometry)
    FROM public.user_locations
    WHERE user_id = '00000000-0000-4000-8000-000000000001';
    IF NOT EXISTS (SELECT 1 FROM verification_state) THEN
        RAISE EXCEPTION 'fresh upload was not stored';
    END IF;
END
$$;

SET LOCAL ROLE authenticated;
SELECT set_config('request.jwt.claim.sub', '00000000-0000-4000-8000-000000000001', false);
SELECT public.set_my_location_consent(true, 1);
RESET ROLE;
DO $$
BEGIN
    IF (SELECT before_location FROM verification_state) IS DISTINCT FROM (
            SELECT extensions.ST_AsText(location::extensions.geometry)
            FROM public.user_locations
            WHERE user_id = '00000000-0000-4000-8000-000000000001'
        ) THEN
        RAISE EXCEPTION 'enabled-to-enabled consent changed the location';
    END IF;
END
$$;

SET LOCAL ROLE citypulse_laravel_runtime;
DO $$
BEGIN
    IF (SELECT count(*) FROM public.user_locations) <> 1 THEN
        RAISE EXCEPTION 'runtime cannot see the consenting tourist location';
    END IF;
END
$$;

-- Withdrawal deletes the location; re-enabling does not restore it.
RESET ROLE;
SET LOCAL ROLE authenticated;
SELECT set_config('request.jwt.claim.sub', '00000000-0000-4000-8000-000000000001', false);
SELECT public.set_my_location_consent(false, 2);
DO $$
BEGIN
    BEGIN
        PERFORM public.set_my_location_consent(true, 2);
        RAISE EXCEPTION 'delayed opt-in restored withdrawn consent';
    EXCEPTION WHEN SQLSTATE 'PT409' THEN NULL;
    END;
    IF (public.get_my_location_consent()->>'revision') <> '3' THEN
        RAISE EXCEPTION 'stale mutation advanced the revision';
    END IF;
END $$;
SELECT public.set_my_location_consent(true, 3);
DO $$
BEGIN
    BEGIN
        PERFORM public.update_my_location(10.3, 123.9, 2);
        RAISE EXCEPTION 'outdated enabled revision accepted after re-enable';
    EXCEPTION WHEN SQLSTATE 'PT409' THEN NULL;
    END;
    BEGIN
        PERFORM public.update_my_location(10.3, 123.9, NULL);
        RAISE EXCEPTION 'missing revision accepted';
    EXCEPTION WHEN invalid_parameter_value THEN NULL;
    END;
    IF to_regprocedure('public.update_my_location(double precision,double precision)') IS NOT NULL
       OR to_regprocedure('public.set_my_location_consent(boolean)') IS NOT NULL THEN
        RAISE EXCEPTION 'legacy consent or upload overload remains';
    END IF;
END $$;
RESET ROLE;
DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM public.user_locations
        WHERE user_id = '00000000-0000-4000-8000-000000000001'
    ) THEN
        RAISE EXCEPTION 're-enable restored a withdrawn location';
    END IF;
END
$$;

-- An OFF-to-OFF withdrawal fences an earlier unprocessed OFF-to-ON mutation.
SET LOCAL ROLE authenticated;
SELECT set_config('request.jwt.claim.sub', '00000000-0000-4000-8000-000000000010', false);
SELECT public.set_my_location_consent(false, 0);
DO $$
BEGIN
    BEGIN
        PERFORM public.set_my_location_consent(true, 0);
        RAISE EXCEPTION 'OFF-to-OFF failed to fence delayed enable';
    EXCEPTION WHEN SQLSTATE 'PT409' THEN NULL;
    END;
END $$;
RESET ROLE;
DELETE FROM public.tourist_location_consent WHERE user_id = '00000000-0000-4000-8000-000000000010';

-- Create four eligible tourists in zone 1 and five in zone 2.
SET LOCAL ROLE authenticated;
DO $$
DECLARE account_id uuid;
BEGIN
    FOREACH account_id IN ARRAY ARRAY[
        '00000000-0000-4000-8000-000000000010'::uuid,
        '00000000-0000-4000-8000-000000000011'::uuid,
        '00000000-0000-4000-8000-000000000012'::uuid,
        '00000000-0000-4000-8000-000000000013'::uuid
    ] LOOP
        PERFORM set_config('request.jwt.claim.sub', account_id::text, false);
        PERFORM public.set_my_location_consent(true, 0);
        PERFORM public.update_my_location(10.3001, 123.9001, 1);
    END LOOP;

    FOREACH account_id IN ARRAY ARRAY[
        '00000000-0000-4000-8000-000000000014'::uuid,
        '00000000-0000-4000-8000-000000000015'::uuid,
        '00000000-0000-4000-8000-000000000016'::uuid,
        '00000000-0000-4000-8000-000000000017'::uuid,
        '00000000-0000-4000-8000-000000000018'::uuid
    ] LOOP
        PERFORM set_config('request.jwt.claim.sub', account_id::text, false);
        PERFORM public.set_my_location_consent(true, 0);
        PERFORM public.update_my_location(10.3501, 123.9501, 1);
    END LOOP;
END
$$;

-- Density RPC keeps its verified contract, five-minute freshness window, and
-- admin authorization while suppressing groups below five.
RESET ROLE;
SET LOCAL ROLE authenticated;
SELECT set_config('request.jwt.claim.sub', '00000000-0000-4000-8000-000000000003', false);
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM public.get_tourist_density_by_zone() WHERE zone_id = 1) THEN
        RAISE EXCEPTION 'four-person density group was exposed';
    END IF;
    IF (SELECT active_tourists FROM public.get_tourist_density_by_zone() WHERE zone_id = 2) IS DISTINCT FROM 5 THEN
        RAISE EXCEPTION 'five-person density group was not returned as five';
    END IF;
END
$$;

-- A stale member removes the group from the five-minute density window.
RESET ROLE;
UPDATE public.user_locations
SET updated_at = now() - interval '6 minutes'
WHERE user_id = '00000000-0000-4000-8000-000000000018';
SET LOCAL ROLE authenticated;
SELECT set_config('request.jwt.claim.sub', '00000000-0000-4000-8000-000000000003', false);
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM public.get_tourist_density_by_zone() WHERE zone_id = 2) THEN
        RAISE EXCEPTION 'stale location remained in the density result';
    END IF;
END
$$;

-- Cross-account isolation uses an existing enabled consent record.
RESET ROLE;
SET LOCAL ROLE authenticated;
SELECT set_config('request.jwt.claim.sub', '00000000-0000-4000-8000-000000000001', false);
DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM public.tourist_location_consent
        WHERE user_id = '00000000-0000-4000-8000-000000000010'
    ) THEN
        RAISE EXCEPTION 'cross-account consent row was visible';
    END IF;
END
$$;

-- Inactive tourist with previously enabled consent is rejected.
RESET ROLE;
INSERT INTO public.tourist_location_consent(user_id, is_enabled)
VALUES ('00000000-0000-4000-8000-000000000002', true);
SET LOCAL ROLE authenticated;
SELECT set_config('request.jwt.claim.sub', '00000000-0000-4000-8000-000000000002', false);
DO $$
BEGIN
    BEGIN PERFORM public.get_my_location_consent(); RAISE EXCEPTION 'inactive tourist get accepted'; EXCEPTION WHEN insufficient_privilege THEN NULL; END;
    BEGIN PERFORM public.set_my_location_consent(false, 0); RAISE EXCEPTION 'inactive tourist set accepted'; EXCEPTION WHEN insufficient_privilege THEN NULL; END;
    BEGIN PERFORM public.update_my_location(10.3, 123.9, 1); RAISE EXCEPTION 'inactive tourist upload accepted'; EXCEPTION WHEN insufficient_privilege THEN NULL; END;
END
$$;

-- Anonymous execution is denied for every relevant RPC.
RESET ROLE;
SET LOCAL ROLE anon;
SELECT set_config('request.jwt.claim.sub', '', false);
DO $$
BEGIN
    BEGIN PERFORM public.get_my_location_consent(); RAISE EXCEPTION 'anonymous get accepted'; EXCEPTION WHEN insufficient_privilege THEN NULL; END;
    BEGIN PERFORM public.set_my_location_consent(true, 0); RAISE EXCEPTION 'anonymous set accepted'; EXCEPTION WHEN insufficient_privilege THEN NULL; END;
    BEGIN PERFORM public.update_my_location(10.3, 123.9, 1); RAISE EXCEPTION 'anonymous upload accepted'; EXCEPTION WHEN insufficient_privilege THEN NULL; END;
    BEGIN PERFORM public.get_tourist_density_by_zone(); RAISE EXCEPTION 'anonymous density accepted'; EXCEPTION WHEN insufficient_privilege THEN NULL; END;
END
$$;

-- Direct INSERT, UPDATE, DELETE, TRUNCATE, and consent-table writes are not
-- granted to authenticated. These assertions cannot pass due to absent rows.
RESET ROLE;
SET LOCAL ROLE authenticated;
DO $$
BEGIN
    IF has_table_privilege(current_user, 'public.user_locations', 'INSERT')
       OR has_any_column_privilege(current_user, 'public.user_locations', 'INSERT')
       OR has_any_column_privilege(current_user, 'public.user_locations', 'UPDATE')
       OR has_table_privilege(current_user, 'public.user_locations', 'UPDATE')
       OR has_table_privilege(current_user, 'public.user_locations', 'DELETE')
       OR has_table_privilege(current_user, 'public.user_locations', 'TRUNCATE') THEN
        RAISE EXCEPTION 'authenticated direct location write privilege remains';
    END IF;
    IF has_table_privilege(current_user, 'public.tourist_location_consent', 'INSERT')
       OR has_table_privilege(current_user, 'public.tourist_location_consent', 'UPDATE')
       OR has_table_privilege(current_user, 'public.tourist_location_consent', 'DELETE')
       OR has_table_privilege(current_user, 'public.tourist_location_consent', 'TRUNCATE') THEN
        RAISE EXCEPTION 'authenticated direct consent write privilege remains';
    END IF;
    IF has_table_privilege(current_user, 'public.profiles', 'TRUNCATE')
       OR has_table_privilege(current_user, 'public.user_locations', 'TRUNCATE') THEN
        RAISE EXCEPTION 'targeted TRUNCATE privilege remains';
    END IF;
END
$$;

-- Concurrent upload/withdrawal requires two local sessions. Run both orders:
-- A acquires the per-account advisory lock first, then B calls either RPC and
-- verifies it waits; repeat with B acquiring the lock first. After each order,
-- assert withdrawal leaves no location and re-enable creates none. These
-- two-session cases cannot be executed by this single-connection script.

ROLLBACK;

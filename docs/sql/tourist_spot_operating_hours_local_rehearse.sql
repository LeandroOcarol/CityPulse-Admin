\set ON_ERROR_STOP on
\echo 'schedule table and policy checks'
SELECT to_regclass('public.tourist_spot_operating_hours') IS NOT NULL AS table_present;
SELECT relrowsecurity FROM pg_class WHERE oid = 'public.tourist_spot_operating_hours'::regclass;
SELECT has_table_privilege(current_user, 'public.tourist_spot_operating_hours', 'SELECT,INSERT,UPDATE') AS runtime_schedule_management,
       has_table_privilege(current_user, 'public.tourist_spot_operating_hours', 'DELETE') AS runtime_delete;
\echo 'upsert seven rows'
INSERT INTO public.tourist_spot_operating_hours
    (tourist_id, day_of_week, schedule_status, opens_at, closes_at, is_24_hours)
VALUES
    (1, 1, 'closed', NULL, NULL, false),
    (1, 2, 'open', '09:00', '16:00', false),
    (1, 3, 'open', '09:00', '16:00', false),
    (1, 4, 'open', '09:00', '16:00', false),
    (1, 5, 'open', '09:00', '16:00', false),
    (1, 6, 'open', '09:00', '16:00', false),
    (1, 7, 'closed', NULL, NULL, false)
ON CONFLICT (tourist_id, day_of_week) DO UPDATE SET
    schedule_status = EXCLUDED.schedule_status,
    opens_at = EXCLUDED.opens_at,
    closes_at = EXCLUDED.closes_at,
    is_24_hours = EXCLUDED.is_24_hours;
SELECT count(*) = 7 AS seven_rows FROM public.tourist_spot_operating_hours WHERE tourist_id = 1;
\echo '24-hour and overnight checks'
INSERT INTO public.tourist_spot_operating_hours
    VALUES (1, 1, 'open', NULL, NULL, true)
ON CONFLICT (tourist_id, day_of_week) DO UPDATE SET
    schedule_status = EXCLUDED.schedule_status, opens_at = EXCLUDED.opens_at,
    closes_at = EXCLUDED.closes_at, is_24_hours = EXCLUDED.is_24_hours;
INSERT INTO public.tourist_spot_operating_hours
    VALUES (1, 7, 'open', '22:00', '02:00', false)
ON CONFLICT (tourist_id, day_of_week) DO UPDATE SET
    schedule_status = EXCLUDED.schedule_status, opens_at = EXCLUDED.opens_at,
    closes_at = EXCLUDED.closes_at, is_24_hours = EXCLUDED.is_24_hours;
\echo 'expected constraint rejection: equal times'
INSERT INTO public.tourist_spot_operating_hours
    VALUES (1, 2, 'open', '09:00', '09:00', false);

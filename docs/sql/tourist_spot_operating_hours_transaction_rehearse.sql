\set ON_ERROR_STOP on
BEGIN;
UPDATE public.tourist_spots SET name = 'Transient name' WHERE tourist_id = 1;
INSERT INTO public.tourist_spot_operating_hours
    (tourist_id, day_of_week, schedule_status, opens_at, closes_at, is_24_hours)
VALUES (1, 2, 'open', '09:00', '09:00', false);
COMMIT;

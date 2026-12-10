-- UI.3.8B reviewed migration. Execute through the approved database migration channel.
BEGIN;

CREATE TABLE IF NOT EXISTS public.tourist_spot_operating_hours (
    tourist_id bigint NOT NULL REFERENCES public.tourist_spots(tourist_id) ON DELETE CASCADE,
    day_of_week smallint NOT NULL CHECK (day_of_week BETWEEN 1 AND 7),
    schedule_status text NOT NULL CHECK (schedule_status IN ('open', 'closed', 'unknown')),
    opens_at time without time zone,
    closes_at time without time zone,
    is_24_hours boolean NOT NULL DEFAULT false,
    PRIMARY KEY (tourist_id, day_of_week),
    CHECK (
        (schedule_status IN ('closed', 'unknown') AND opens_at IS NULL AND closes_at IS NULL AND is_24_hours = false)
        OR (schedule_status = 'open' AND is_24_hours = true AND opens_at IS NULL AND closes_at IS NULL)
        OR (schedule_status = 'open' AND is_24_hours = false AND opens_at IS NOT NULL AND closes_at IS NOT NULL AND opens_at <> closes_at)
    )
);

ALTER TABLE public.tourist_spot_operating_hours ENABLE ROW LEVEL SECURITY;
-- Supabase may supply broad default privileges through inherited roles. Reset
-- this table's ACL explicitly so authenticated is SELECT-only regardless of
-- those defaults; default-privilege changes are intentionally not made here.
REVOKE ALL ON public.tourist_spot_operating_hours FROM PUBLIC, anon, authenticated;
GRANT SELECT ON public.tourist_spot_operating_hours TO authenticated;
REVOKE DELETE ON public.tourist_spot_operating_hours FROM citypulse_laravel_runtime;
GRANT SELECT, INSERT, UPDATE ON public.tourist_spot_operating_hours TO citypulse_laravel_runtime;

DROP POLICY IF EXISTS tourist_spot_hours_authenticated_select ON public.tourist_spot_operating_hours;
CREATE POLICY tourist_spot_hours_authenticated_select
    ON public.tourist_spot_operating_hours FOR SELECT TO authenticated
    USING (EXISTS (
        SELECT 1 FROM public.tourist_spots ts
        WHERE ts.tourist_id = tourist_spot_operating_hours.tourist_id
          AND ts.is_active = true
    ));

DROP POLICY IF EXISTS tourist_spot_hours_runtime_select ON public.tourist_spot_operating_hours;
DROP POLICY IF EXISTS tourist_spot_hours_runtime_insert ON public.tourist_spot_operating_hours;
DROP POLICY IF EXISTS tourist_spot_hours_runtime_update ON public.tourist_spot_operating_hours;
DROP POLICY IF EXISTS tourist_spot_hours_runtime_delete ON public.tourist_spot_operating_hours;

CREATE POLICY tourist_spot_hours_runtime_select ON public.tourist_spot_operating_hours FOR SELECT TO citypulse_laravel_runtime USING (true);
CREATE POLICY tourist_spot_hours_runtime_insert ON public.tourist_spot_operating_hours FOR INSERT TO citypulse_laravel_runtime WITH CHECK (true);
CREATE POLICY tourist_spot_hours_runtime_update ON public.tourist_spot_operating_hours FOR UPDATE TO citypulse_laravel_runtime USING (true) WITH CHECK (true);

COMMIT;

-- Synthetic local-only fixture for the schedule rehearsal. No PostGIS or
-- hosted Supabase objects are required.
CREATE ROLE anon NOLOGIN;
CREATE ROLE authenticated NOLOGIN;
CREATE TABLE public.tourist_spots (
    tourist_id bigint PRIMARY KEY,
    name text NOT NULL,
    is_active boolean NOT NULL DEFAULT true
);
INSERT INTO public.tourist_spots (tourist_id, name, is_active)
VALUES (1, 'Synthetic attraction', true), (2, 'Inactive attraction', false);
ALTER TABLE public.tourist_spots ENABLE ROW LEVEL SECURITY;
CREATE POLICY local_tourist_spots_read ON public.tourist_spots
    FOR SELECT TO authenticated USING (is_active = true);
GRANT SELECT ON public.tourist_spots TO authenticated;

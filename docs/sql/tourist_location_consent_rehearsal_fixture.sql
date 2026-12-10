-- Local-only fixture for tourist_location_consent_migration.sql.
-- This intentionally models the verified hosted location contract.
-- Never run against a hosted or existing database.

CREATE SCHEMA auth;
CREATE SCHEMA extensions;
CREATE EXTENSION postgis WITH SCHEMA extensions;
CREATE EXTENSION pgcrypto WITH SCHEMA extensions;

CREATE ROLE anon NOLOGIN;
CREATE ROLE authenticated NOLOGIN;
CREATE ROLE service_role NOLOGIN;
CREATE ROLE citypulse_laravel_runtime NOLOGIN;

CREATE FUNCTION auth.uid() RETURNS uuid
LANGUAGE sql STABLE
AS $$ SELECT nullif(current_setting('request.jwt.claim.sub', true), '')::uuid $$;

CREATE TABLE auth.users (
    id uuid PRIMARY KEY,
    email text NOT NULL
);

CREATE TABLE public.profiles (
    id uuid PRIMARY KEY REFERENCES auth.users(id) ON DELETE CASCADE,
    first_name text NOT NULL,
    last_name text NOT NULL,
    phone_number text,
    profile_picture text,
    role text NOT NULL DEFAULT 'tourist' CHECK (role IN ('tourist', 'admin')),
    created_at timestamptz NOT NULL DEFAULT now(),
    profile_image_url text,
    is_active boolean NOT NULL DEFAULT true
);

CREATE TABLE public.user_locations (
    user_id uuid PRIMARY KEY REFERENCES public.profiles(id) ON DELETE CASCADE,
    location extensions.geography(Point, 4326) NOT NULL,
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX idx_user_locations_location ON public.user_locations USING gist (location);
CREATE INDEX idx_user_locations_updated_at ON public.user_locations (updated_at);

CREATE TABLE public.geofence_zones (
    zone_id bigint PRIMARY KEY,
    zone_name text NOT NULL,
    zone_type text NOT NULL DEFAULT 'Safe',
    center extensions.geography(Point, 4326) NOT NULL,
    radius_meters integer NOT NULL CHECK (radius_meters > 0),
    alert_message text NOT NULL DEFAULT '',
    created_at timestamptz NOT NULL DEFAULT now()
);

ALTER TABLE public.profiles ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.user_locations ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.geofence_zones ENABLE ROW LEVEL SECURITY;

CREATE POLICY profiles_own_select ON public.profiles
FOR SELECT TO authenticated USING (id = auth.uid());

CREATE POLICY profiles_runtime_select ON public.profiles
FOR SELECT TO citypulse_laravel_runtime USING (true);

CREATE POLICY locations_admin_select ON public.user_locations
FOR SELECT TO authenticated USING (
    EXISTS (SELECT 1 FROM public.profiles p
            WHERE p.id = auth.uid() AND p.role = 'admin')
);

CREATE POLICY locations_own_select ON public.user_locations
FOR SELECT TO authenticated USING (user_id = auth.uid());

CREATE POLICY locations_own_insert ON public.user_locations
FOR INSERT TO authenticated WITH CHECK (user_id = auth.uid());

CREATE POLICY locations_own_update ON public.user_locations
FOR UPDATE TO authenticated
USING (user_id = auth.uid()) WITH CHECK (user_id = auth.uid());

CREATE POLICY citypulse_laravel_runtime_select_user_locations ON public.user_locations
FOR SELECT TO citypulse_laravel_runtime USING (true);

CREATE POLICY zones_authenticated_select ON public.geofence_zones
FOR SELECT TO authenticated USING (true);

CREATE POLICY zones_runtime_select ON public.geofence_zones
FOR SELECT TO citypulse_laravel_runtime USING (true);

GRANT USAGE ON SCHEMA public, auth, extensions TO anon, authenticated, service_role, citypulse_laravel_runtime;
GRANT SELECT, INSERT, UPDATE ON public.user_locations TO authenticated;
GRANT SELECT ON public.profiles, public.geofence_zones TO authenticated;
GRANT SELECT ON public.profiles, public.user_locations, public.geofence_zones TO citypulse_laravel_runtime;

CREATE OR REPLACE FUNCTION public.update_my_location(
    p_latitude double precision,
    p_longitude double precision
) RETURNS void
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, extensions
AS $$
BEGIN
    IF auth.uid() IS NULL OR NOT EXISTS (
        SELECT 1 FROM public.profiles
        WHERE id = auth.uid() AND role = 'tourist' AND is_active IS TRUE
    ) THEN
        RAISE EXCEPTION 'Active tourist account required' USING ERRCODE = '42501';
    END IF;
    INSERT INTO public.user_locations(user_id, location, updated_at)
    VALUES (auth.uid(), extensions.ST_SetSRID(
        extensions.ST_MakePoint(p_longitude, p_latitude), 4326
    )::extensions.geography, now())
    ON CONFLICT (user_id) DO UPDATE
    SET location = EXCLUDED.location, updated_at = now();
END;
$$;

CREATE OR REPLACE FUNCTION public.get_tourist_density_by_zone()
RETURNS TABLE(zone_id bigint, zone_name text, longitude double precision,
              latitude double precision, radius_meters integer, active_tourists bigint)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, extensions
AS $$
BEGIN
    RETURN QUERY
    SELECT gz.zone_id, gz.zone_name,
           extensions.ST_X(gz.center::extensions.geometry),
           extensions.ST_Y(gz.center::extensions.geometry),
           gz.radius_meters, COUNT(p.id)::bigint
    FROM public.geofence_zones gz
    LEFT JOIN public.user_locations ul
      ON ul.updated_at >= now() - interval '5 minutes'
     AND extensions.ST_DWithin(ul.location, gz.center, gz.radius_meters)
    LEFT JOIN public.profiles p
      ON p.id = ul.user_id AND p.role = 'tourist' AND p.is_active IS TRUE
    GROUP BY gz.zone_id, gz.zone_name, gz.center, gz.radius_meters;
END;
$$;

ALTER FUNCTION public.update_my_location(double precision, double precision) OWNER TO postgres;
ALTER FUNCTION public.get_tourist_density_by_zone() OWNER TO postgres;
GRANT EXECUTE ON FUNCTION public.update_my_location(double precision, double precision) TO authenticated;
GRANT EXECUTE ON FUNCTION public.get_tourist_density_by_zone() TO authenticated;

INSERT INTO auth.users(id, email)
SELECT ('00000000-0000-4000-8000-' || lpad(n::text, 12, '0'))::uuid, 'synthetic-' || n
FROM generate_series(1, 18) AS g(n);

INSERT INTO public.profiles(id, first_name, last_name, role, is_active)
SELECT id, 'Synthetic', 'User', CASE WHEN id::text LIKE '%0003' THEN 'admin' ELSE 'tourist' END,
       id::text NOT LIKE '%0002'
FROM auth.users;

INSERT INTO public.geofence_zones(zone_id, zone_name, center, radius_meters)
VALUES
    (1, 'Synthetic four-person zone', extensions.ST_SetSRID(extensions.ST_MakePoint(123.90, 10.30), 4326)::extensions.geography, 1000),
    (2, 'Synthetic five-person zone', extensions.ST_SetSRID(extensions.ST_MakePoint(123.95, 10.35), 4326)::extensions.geography, 1000);

INSERT INTO public.user_locations(user_id, location)
VALUES (
    '00000000-0000-4000-8000-000000000001',
    extensions.ST_SetSRID(extensions.ST_MakePoint(123.90, 10.30), 4326)::extensions.geography
);

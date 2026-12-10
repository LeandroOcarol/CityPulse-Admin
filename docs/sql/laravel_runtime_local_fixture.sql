-- Synthetic local-only fixture for the Laravel runtime-role rehearsal.
-- Never run this file against a hosted or existing database.
CREATE SCHEMA auth;
CREATE SCHEMA extensions;
CREATE SCHEMA storage;
CREATE ROLE anon NOLOGIN;
CREATE ROLE authenticated NOLOGIN;
CREATE ROLE service_role NOLOGIN;
CREATE ROLE authenticator NOLOGIN;
CREATE EXTENSION postgis WITH SCHEMA extensions;

CREATE FUNCTION auth.uid() RETURNS uuid
LANGUAGE sql STABLE
AS $$ SELECT nullif(current_setting('request.jwt.claim.sub', true), '')::uuid $$;

CREATE TABLE auth.users (
    id uuid PRIMARY KEY,
    email text NOT NULL,
    last_sign_in_at timestamptz
);
CREATE TABLE public.profiles (
    id uuid PRIMARY KEY,
    first_name text,
    last_name text,
    phone_number text,
    role text NOT NULL,
    profile_image_url text,
    is_active boolean NOT NULL DEFAULT true,
    created_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE public.incident_types (type_id bigserial PRIMARY KEY, incident_name text, report_category text, requires_photo boolean DEFAULT false, is_active boolean NOT NULL DEFAULT true);
CREATE TABLE public.tourist_spots (tourist_id bigserial PRIMARY KEY, name text, category text, address text, is_active boolean DEFAULT true, created_at timestamptz DEFAULT now(), location text);
CREATE TABLE public.geofence_zones (zone_id bigserial PRIMARY KEY, zone_name text, zone_type text, description text, is_active boolean DEFAULT true, created_at timestamptz DEFAULT now(), geometry text);
CREATE TABLE public.incidents (incident_id bigserial PRIMARY KEY, user_id uuid, type_id bigint, zone_id bigint, other_type text, title text, description text, status text DEFAULT 'Pending', reviewed_at timestamptz, reviewed_by uuid, created_at timestamptz DEFAULT now(), image_url text, location extensions.geography(Point,4326));
ALTER TABLE public.incidents ADD CONSTRAINT incidents_zone_id_foreign FOREIGN KEY (zone_id) REFERENCES public.geofence_zones(zone_id) ON DELETE SET NULL;
CREATE TABLE public.crime_data (crime_id bigserial PRIMARY KEY, type_id bigint, zone_id bigint, crime_date date, severity text, crime_count integer, source text, location text, created_at timestamptz DEFAULT now());
CREATE TABLE public.safety_alerts (alert_id bigserial PRIMARY KEY, zone_id bigint, title text, description text, alert_level text, is_active boolean DEFAULT true, starts_at timestamptz, ends_at timestamptz, created_at timestamptz DEFAULT now());
CREATE TABLE public.trip_history (trip_id bigserial PRIMARY KEY, user_id uuid, started_at timestamptz, completed_at timestamptz, status text, distance_meters numeric, duration_seconds numeric);
CREATE TABLE public.reviews (review_id bigserial PRIMARY KEY, user_id uuid, tourist_id bigint, rating integer, comment text, created_at timestamptz DEFAULT now());
CREATE TABLE public.user_locations (location_id bigserial PRIMARY KEY, user_id uuid, latitude numeric, longitude numeric, recorded_at timestamptz DEFAULT now());
CREATE TABLE public.admin_notification_watchers (admin_id uuid PRIMARY KEY, started_at timestamptz NOT NULL);
CREATE TABLE public.admin_notifications (id bigserial PRIMARY KEY, admin_id uuid, source_type text, source_id text, title text, message text, target_url text, read_at timestamptz, created_at timestamptz DEFAULT now(), UNIQUE (admin_id, source_type, source_id));

CREATE FUNCTION public.get_incident_history_by_zone(bigint)
RETURNS SETOF public.incidents
LANGUAGE sql STABLE
AS $$ SELECT * FROM public.incidents WHERE zone_id = $1 $$;

INSERT INTO auth.users (id, email) VALUES
    ('11111111-1111-4111-8111-111111111111', 'tourist@example.test'),
    ('22222222-2222-4222-8222-222222222222', 'admin@example.test');
INSERT INTO public.profiles (id, first_name, last_name, role) VALUES
    ('11111111-1111-4111-8111-111111111111', 'Synthetic', 'Tourist', 'tourist'),
    ('22222222-2222-4222-8222-222222222222', 'Synthetic', 'Admin', 'admin');
INSERT INTO public.incident_types (incident_name, report_category, requires_photo)
VALUES ('Synthetic incident', 'Safety', false);
INSERT INTO public.tourist_spots (name, category, address)
VALUES ('Synthetic attraction', 'test', 'Synthetic address');
INSERT INTO public.geofence_zones (zone_name, zone_type, description)
VALUES ('Synthetic protected zone', 'system', 'Referenced by synthetic incident');
INSERT INTO public.incidents
    (user_id, type_id, zone_id, title, description, status, image_url, location)
VALUES
    ('11111111-1111-4111-8111-111111111111', 1, 1, 'Synthetic incident',
     'Synthetic incident details', 'Pending',
     '11111111-1111-4111-8111-111111111111/00000000-0000-4000-8000-000000000001.jpg',
     extensions.ST_SetSRID(extensions.ST_MakePoint(123.9, 10.3), 4326)::extensions.geography);
INSERT INTO public.reviews (user_id, tourist_id, rating, comment)
VALUES ('11111111-1111-4111-8111-111111111111', 1, 5, 'Synthetic review');
INSERT INTO public.admin_notifications (admin_id, source_type, source_id, title, message, target_url)
VALUES ('22222222-2222-4222-8222-222222222222', 'synthetic', 'fixture-1', 'Synthetic notification', 'Synthetic message', '/admin/dashboard');

ALTER TABLE public.profiles ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.tourist_spots ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.geofence_zones ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.incidents ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.crime_data ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.safety_alerts ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.trip_history ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.reviews ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.user_locations ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.admin_notifications ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.incident_types ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.admin_notification_watchers ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.admin_notifications ENABLE ROW LEVEL SECURITY;

CREATE TABLE storage.buckets (id text PRIMARY KEY, public boolean NOT NULL DEFAULT false);
CREATE TABLE storage.objects (id bigserial PRIMARY KEY, bucket_id text NOT NULL, name text NOT NULL, owner_id uuid);
ALTER TABLE storage.buckets ENABLE ROW LEVEL SECURITY;
ALTER TABLE storage.objects ENABLE ROW LEVEL SECURITY;
INSERT INTO storage.buckets (id, public) VALUES ('incident-images', false);

-- Focused synthetic fixture for UI.3.6C.2B.14B.
CREATE ROLE anon NOLOGIN;
CREATE ROLE authenticated NOLOGIN;
CREATE ROLE service_role NOLOGIN;
CREATE ROLE citypulse_laravel_runtime NOLOGIN;
CREATE SCHEMA auth;
CREATE SCHEMA storage;
CREATE SCHEMA extensions;
CREATE SCHEMA incident_contract;
CREATE EXTENSION postgis WITH SCHEMA extensions;

CREATE TABLE auth.users (id uuid PRIMARY KEY, email text);
CREATE FUNCTION auth.uid() RETURNS uuid LANGUAGE sql STABLE AS $$
  SELECT nullif(current_setting('request.jwt.claim.sub', true), '')::uuid
$$;
CREATE TABLE public.profiles (
  id uuid PRIMARY KEY REFERENCES auth.users,
  role text NOT NULL,
  is_active boolean NOT NULL
);
CREATE TABLE public.user_locations (
  user_id uuid PRIMARY KEY REFERENCES public.profiles,
  location extensions.geography(Point,4326) NOT NULL,
  updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE public.geofence_zones (
  zone_id bigint PRIMARY KEY,
  zone_name text NOT NULL,
  center extensions.geography(Point,4326) NOT NULL,
  radius_meters integer NOT NULL
);
CREATE TABLE public.incident_types (
  type_id bigint PRIMARY KEY,
  incident_name text NOT NULL
);
CREATE TABLE public.incidents (
  incident_id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  user_id uuid NOT NULL,
  type_id bigint NOT NULL,
  title text,
  description text,
  zone_id bigint,
  status text NOT NULL,
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE public.incident_location_revisions (revision_id bigint PRIMARY KEY);
CREATE TABLE public.admin_notifications (id bigint PRIMARY KEY, read_at timestamptz);
CREATE TABLE public.admin_notification_watchers (admin_id uuid PRIMARY KEY, started_at timestamptz);
CREATE TABLE storage.buckets (id text PRIMARY KEY, public boolean NOT NULL);
CREATE TABLE storage.objects (bucket_id text NOT NULL, name text NOT NULL, owner_id text,
  PRIMARY KEY (bucket_id, name));
CREATE TABLE incident_contract.write_control (singleton boolean PRIMARY KEY DEFAULT true, enabled boolean NOT NULL DEFAULT false);
INSERT INTO incident_contract.write_control DEFAULT VALUES;
CREATE ROLE citypulse_incident_v2_writer NOLOGIN NOINHERIT NOBYPASSRLS;

CREATE FUNCTION public.is_admin() RETURNS boolean LANGUAGE sql STABLE SECURITY DEFINER
  SET search_path = public, extensions AS $$
  SELECT EXISTS (SELECT 1 FROM public.profiles WHERE id = auth.uid() AND role = 'admin')
$$;
CREATE FUNCTION public.update_my_location(double precision,double precision) RETURNS void
  LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, extensions AS $func$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM public.profiles WHERE id=auth.uid() AND role='tourist' AND is_active) THEN
    RAISE EXCEPTION 'Active tourist account required' USING ERRCODE='42501';
  END IF;
  INSERT INTO public.user_locations(user_id,location) VALUES
    (auth.uid(), extensions.ST_SetSRID(extensions.ST_MakePoint($2,$1),4326)::extensions.geography)
  ON CONFLICT(user_id) DO UPDATE SET location=excluded.location, updated_at=now();
END
$func$;
CREATE FUNCTION public.get_incident_history_by_zone(p_zone_id bigint)
RETURNS TABLE(incident_id bigint, incident_name text, title text, description text, incident_date timestamptz)
LANGUAGE sql SECURITY DEFINER AS $$
  SELECT i.incident_id, it.incident_name, i.title, i.description, i.created_at
  FROM public.incidents i JOIN public.incident_types it ON it.type_id=i.type_id
  WHERE i.zone_id=p_zone_id AND i.status='Approved' ORDER BY i.created_at DESC
$$;
CREATE FUNCTION public.get_tourist_density_by_zone()
RETURNS TABLE(zone_id bigint, zone_name text, longitude double precision, latitude double precision, radius_meters integer, active_tourists bigint)
LANGUAGE sql SECURITY DEFINER AS $$ SELECT 0::bigint, ''::text, 0::double precision, 0::double precision, 0, 0::bigint WHERE false $$;
CREATE FUNCTION public.submit_incident_v2(bigint,text,double precision,double precision,timestamptz,text,uuid) RETURNS bigint LANGUAGE sql AS $$ SELECT 1::bigint $$;
CREATE FUNCTION public.review_incident_v2(bigint,bigint,text,double precision,double precision,text) RETURNS bigint LANGUAGE sql AS $$ SELECT 1::bigint $$;
CREATE FUNCTION public.correct_incident_location_v2(bigint,bigint,double precision,double precision,text) RETURNS bigint LANGUAGE sql AS $$ SELECT 1::bigint $$;
CREATE FUNCTION incident_contract.require_writes_enabled() RETURNS void LANGUAGE sql AS $$ SELECT NULL::void $$;

GRANT USAGE ON SCHEMA public, auth, storage, extensions, incident_contract TO anon, authenticated, service_role, citypulse_laravel_runtime;
GRANT EXECUTE ON FUNCTION public.is_admin(), public.update_my_location(double precision,double precision),
  public.get_incident_history_by_zone(bigint), public.get_tourist_density_by_zone() TO anon, authenticated, service_role;
GRANT INSERT, SELECT ON public.incidents TO authenticated;
GRANT INSERT, UPDATE, SELECT ON public.user_locations TO authenticated;
GRANT INSERT ON storage.objects TO authenticated;
GRANT SELECT ON public.profiles TO authenticated;
GRANT SELECT, INSERT, UPDATE ON public.admin_notifications, public.admin_notification_watchers TO authenticated;
GRANT SELECT ON public.geofence_zones, public.profiles, public.user_locations TO citypulse_laravel_runtime;
GRANT EXECUTE ON FUNCTION public.get_incident_history_by_zone(bigint), public.get_tourist_density_by_zone() TO citypulse_laravel_runtime;

ALTER TABLE public.incidents ENABLE ROW LEVEL SECURITY;
ALTER TABLE storage.objects ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.admin_notifications ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.admin_notification_watchers ENABLE ROW LEVEL SECURITY;
CREATE POLICY legacy_incident_insert ON public.incidents FOR INSERT TO authenticated WITH CHECK (user_id = auth.uid());
CREATE POLICY legacy_admin_notifications ON public.admin_notifications FOR ALL TO authenticated USING (true) WITH CHECK (true);
CREATE POLICY legacy_admin_watchers ON public.admin_notification_watchers FOR ALL TO authenticated USING (true) WITH CHECK (true);
CREATE POLICY legacy_incident_images ON storage.objects FOR INSERT TO authenticated WITH CHECK (owner_id = auth.uid()::text);

INSERT INTO auth.users VALUES
 ('00000000-0000-4000-8000-000000000001','active-tourist'),
 ('00000000-0000-4000-8000-000000000002','inactive-tourist'),
 ('00000000-0000-4000-8000-000000000003','active-admin'),
 ('00000000-0000-4000-8000-000000000004','inactive-admin');
INSERT INTO public.profiles VALUES
 ('00000000-0000-4000-8000-000000000001','tourist',true),
 ('00000000-0000-4000-8000-000000000002','tourist',false),
 ('00000000-0000-4000-8000-000000000003','admin',true),
 ('00000000-0000-4000-8000-000000000004','admin',false);
INSERT INTO public.geofence_zones VALUES (1,'Synthetic zone',extensions.ST_SetSRID(extensions.ST_MakePoint(123.9,10.3),4326)::extensions.geography,1000);
INSERT INTO public.incident_types VALUES (1,'Synthetic incident');
INSERT INTO storage.buckets VALUES ('incident-images',false),('profile-images',false),('tourist-spots',false);
INSERT INTO public.user_locations(user_id,location,updated_at)
 VALUES ('00000000-0000-4000-8000-000000000001',extensions.ST_SetSRID(extensions.ST_MakePoint(123.9,10.3),4326)::extensions.geography,now());
INSERT INTO public.incidents(user_id,type_id,title,description,zone_id,status)
 VALUES ('00000000-0000-4000-8000-000000000001',1,'Approved report','synthetic',1,'Approved');

-- UI.3.6C.2B.14B — minimal authorization corrections.
--
-- Run after the Android Incident V2 expansion and before coordinated activation.
-- This file intentionally does not grant table privileges to anon/authenticated
-- and does not recreate the revoked Laravel infrastructure client grants.
-- It preserves existing function signatures and uses restrictive policies so
-- existing public/mobile policies remain available only when this guard passes.

BEGIN;

-- is_admin() is referenced by existing administrator policies and Storage
-- policies. Preserve the no-argument signature and make account activation a
-- prerequisite for every existing caller.
DO $$
BEGIN
    IF to_regprocedure('public.is_admin()') IS NULL THEN
        RAISE EXCEPTION 'Required function public.is_admin() is missing';
    END IF;
END
$$;

CREATE OR REPLACE FUNCTION public.is_admin()
RETURNS boolean
LANGUAGE sql
STABLE
SECURITY DEFINER
SET search_path = public, extensions
AS $$
    SELECT EXISTS (
        SELECT 1
        FROM public.profiles p
        WHERE p.id = auth.uid()
          AND p.role = 'admin'
          AND p.is_active IS TRUE
    )
$$;

-- The Android client uses update_my_location(), whose canonical definition
-- validates an active tourist before writing. Remove the direct REST write
-- path so the table policies cannot be used to bypass that validation.
REVOKE INSERT, UPDATE, DELETE ON public.user_locations FROM anon, authenticated;

DO $$
BEGIN
    IF to_regprocedure('public.update_my_location(double precision,double precision)') IS NULL THEN
        RAISE EXCEPTION 'Required function public.update_my_location(double precision,double precision) is missing';
    END IF;
END
$$;

GRANT EXECUTE ON FUNCTION public.update_my_location(double precision,double precision) TO authenticated;

-- No Android or Laravel call site currently uses the legacy history RPC.
-- Keep the verified signature and result type, but require an active admin.
CREATE OR REPLACE FUNCTION public.get_incident_history_by_zone(p_zone_id bigint)
RETURNS TABLE(
    incident_id bigint,
    incident_name text,
    title text,
    description text,
    incident_date timestamp with time zone
)
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path TO 'public'
AS $function$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM public.profiles p
        WHERE p.id = auth.uid()
          AND p.role = 'admin'
          AND p.is_active IS TRUE
    ) THEN
        RAISE EXCEPTION 'Active administrator required' USING ERRCODE = '42501';
    END IF;

    RETURN QUERY
    SELECT i.incident_id, it.incident_name, i.title, i.description, i.created_at
    FROM public.incidents i
    JOIN public.incident_types it ON it.type_id = i.type_id
    WHERE i.zone_id = p_zone_id AND i.status = 'Approved'
    ORDER BY i.created_at DESC;
END;
$function$;

REVOKE EXECUTE ON FUNCTION public.get_incident_history_by_zone(bigint) FROM PUBLIC, anon;
GRANT EXECUTE ON FUNCTION public.get_incident_history_by_zone(bigint) TO authenticated, service_role;

-- No Android or Laravel call site currently uses this RPC; Laravel computes
-- density from user_locations. Preserve the verified no-argument signature,
-- require an active administrator, and count only active tourists.
CREATE OR REPLACE FUNCTION public.get_tourist_density_by_zone()
RETURNS TABLE(
    zone_id bigint,
    zone_name text,
    longitude double precision,
    latitude double precision,
    radius_meters integer,
    active_tourists bigint
)
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path TO 'public', 'extensions'
AS $function$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM public.profiles p
        WHERE p.id = auth.uid()
          AND p.role = 'admin'
          AND p.is_active IS TRUE
    ) THEN
        RAISE EXCEPTION 'Active administrator required' USING ERRCODE = '42501';
    END IF;

    RETURN QUERY
    SELECT gz.zone_id, gz.zone_name,
           extensions.st_x(gz.center::extensions.geometry),
           extensions.st_y(gz.center::extensions.geometry),
           gz.radius_meters,
           count(p.id)::bigint
    FROM public.geofence_zones gz
    LEFT JOIN public.user_locations ul
      ON ul.updated_at >= now() - interval '5 minutes'
     AND extensions.st_dwithin(ul.location, gz.center, gz.radius_meters)
    LEFT JOIN public.profiles p
      ON p.id = ul.user_id
     AND p.role = 'tourist'
     AND p.is_active IS TRUE
    GROUP BY gz.zone_id, gz.zone_name, gz.center, gz.radius_meters;
END;
$function$;

REVOKE EXECUTE ON FUNCTION public.get_tourist_density_by_zone() FROM PUBLIC, anon;
GRANT EXECUTE ON FUNCTION public.get_tourist_density_by_zone() TO authenticated, service_role;

-- Existing administrator policies call is_admin(). These restrictive policies
-- additionally protect administrator mutations if a legacy policy used only a
-- role predicate. They do not restrict public/mobile SELECT operations.
DO $$
DECLARE table_name text;
BEGIN
    IF to_regclass('public.admin_notifications') IS NOT NULL THEN
        EXECUTE 'DROP POLICY IF EXISTS citypulse_active_admin_notifications ON public.admin_notifications';
        EXECUTE 'CREATE POLICY citypulse_active_admin_notifications ON public.admin_notifications AS RESTRICTIVE FOR ALL TO authenticated USING (public.is_admin()) WITH CHECK (public.is_admin())';
    END IF;
    IF to_regclass('public.admin_notification_watchers') IS NOT NULL THEN
        EXECUTE 'DROP POLICY IF EXISTS citypulse_active_admin_notification_watchers ON public.admin_notification_watchers';
        EXECUTE 'CREATE POLICY citypulse_active_admin_notification_watchers ON public.admin_notification_watchers AS RESTRICTIVE FOR ALL TO authenticated USING (public.is_admin()) WITH CHECK (public.is_admin())';
    END IF;
    FOREACH table_name IN ARRAY ARRAY['crime_data','geofence_zones','incident_types','safety_alerts','safety_analytics','tourist_spots'] LOOP
        IF to_regclass('public.' || table_name) IS NOT NULL THEN
            EXECUTE format('DROP POLICY IF EXISTS citypulse_active_admin_%s_insert ON public.%I', table_name, table_name);
            EXECUTE format('CREATE POLICY citypulse_active_admin_%s_insert ON public.%I AS RESTRICTIVE FOR INSERT TO authenticated WITH CHECK (public.is_admin())', table_name, table_name);
            EXECUTE format('DROP POLICY IF EXISTS citypulse_active_admin_%s_update ON public.%I', table_name, table_name);
            EXECUTE format('CREATE POLICY citypulse_active_admin_%s_update ON public.%I AS RESTRICTIVE FOR UPDATE TO authenticated USING (public.is_admin()) WITH CHECK (public.is_admin())', table_name, table_name);
            EXECUTE format('DROP POLICY IF EXISTS citypulse_active_admin_%s_delete ON public.%I', table_name, table_name);
            EXECUTE format('CREATE POLICY citypulse_active_admin_%s_delete ON public.%I AS RESTRICTIVE FOR DELETE TO authenticated USING (public.is_admin())', table_name, table_name);
        END IF;
    END LOOP;
    IF to_regclass('public.incidents') IS NOT NULL THEN
        EXECUTE 'DROP POLICY IF EXISTS citypulse_active_admin_incidents_update ON public.incidents';
        EXECUTE 'CREATE POLICY citypulse_active_admin_incidents_update ON public.incidents AS RESTRICTIVE FOR UPDATE TO authenticated USING (public.is_admin()) WITH CHECK (public.is_admin())';
        EXECUTE 'DROP POLICY IF EXISTS citypulse_active_admin_incidents_delete ON public.incidents';
        EXECUTE 'CREATE POLICY citypulse_active_admin_incidents_delete ON public.incidents AS RESTRICTIVE FOR DELETE TO authenticated USING (public.is_admin())';
    END IF;
END
$$;

-- Reuse the canonical Incident V2 guards rather than adding duplicate trigger
-- logic. These assertions make the dependency explicit and fail closed if the
-- coordinated Android expansion was omitted.
DO $$
BEGIN
    IF to_regprocedure('public.submit_incident_v2(bigint,text,double precision,double precision,timestamptz,text,uuid)') IS NULL
       OR to_regprocedure('public.review_incident_v2(bigint,bigint,text,double precision,double precision,text)') IS NULL
       OR to_regprocedure('public.correct_incident_location_v2(bigint,bigint,double precision,double precision,text)') IS NULL
       OR to_regprocedure('incident_contract.require_writes_enabled()') IS NULL THEN
        RAISE EXCEPTION 'Canonical Incident V2 RPC contract is incomplete';
    END IF;
END
$$;

-- Restrict direct incident submission and incident-image upload to active
-- tourists even if a legacy permissive policy remains. The canonical RPC and
-- trigger still perform the full validation and private-object ownership check.
-- Do not revoke legacy incident INSERT here: Android legacy submission must
-- remain functional until the coordinated V2 activation gate is opened.
DO $$
BEGIN
    IF to_regclass('public.incidents') IS NOT NULL THEN
        EXECUTE 'DROP POLICY IF EXISTS citypulse_active_tourist_incident_insert ON public.incidents';
        EXECUTE 'CREATE POLICY citypulse_active_tourist_incident_insert ON public.incidents AS RESTRICTIVE FOR INSERT TO authenticated WITH CHECK (EXISTS (SELECT 1 FROM public.profiles p WHERE p.id = auth.uid() AND p.role = ''tourist'' AND p.is_active IS TRUE) AND user_id = auth.uid())';
    END IF;
    IF to_regclass('storage.objects') IS NOT NULL THEN
        EXECUTE 'DROP POLICY IF EXISTS citypulse_active_tourist_incident_image_insert ON storage.objects';
        EXECUTE 'CREATE POLICY citypulse_active_tourist_incident_image_insert ON storage.objects AS RESTRICTIVE FOR INSERT TO authenticated WITH CHECK (bucket_id <> ''incident-images'' OR (owner_id = auth.uid()::text AND EXISTS (SELECT 1 FROM public.profiles p WHERE p.id = auth.uid() AND p.role = ''tourist'' AND p.is_active IS TRUE)))';
    END IF;
END
$$;

COMMIT;

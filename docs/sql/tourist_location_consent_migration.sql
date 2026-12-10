-- CityPulse Tourist Location Consent Privacy Migration
-- PREPARED ONLY: do not execute against hosted Supabase without review.
-- Depends on the verified public.profiles and public.user_locations contract.

BEGIN;

CREATE TABLE IF NOT EXISTS public.tourist_location_consent (
    user_id uuid PRIMARY KEY REFERENCES public.profiles(id) ON DELETE CASCADE,
    is_enabled boolean NOT NULL DEFAULT false,
    updated_at timestamptz NOT NULL DEFAULT now()
);

ALTER TABLE public.tourist_location_consent
    ADD COLUMN IF NOT EXISTS revision bigint NOT NULL DEFAULT 0 CHECK (revision >= 0);
UPDATE public.tourist_location_consent SET revision = 1 WHERE is_enabled AND revision = 0;

ALTER TABLE public.tourist_location_consent ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.user_locations ENABLE ROW LEVEL SECURITY;

-- Missing rows remain disabled because all reads default to false and all
-- location writes require an explicit enabled row.
DROP POLICY IF EXISTS tourist_location_consent_select_own ON public.tourist_location_consent;
CREATE POLICY tourist_location_consent_select_own
ON public.tourist_location_consent
FOR SELECT
TO authenticated
USING (user_id = auth.uid());

REVOKE ALL ON TABLE public.tourist_location_consent
FROM PUBLIC, anon, authenticated, citypulse_laravel_runtime;
GRANT SELECT ON TABLE public.tourist_location_consent TO authenticated;

-- Remove direct write paths. The SECURITY DEFINER RPCs below are the only
-- supported write path for authenticated tourists.
REVOKE INSERT, UPDATE, DELETE, TRUNCATE
ON TABLE public.user_locations
FROM PUBLIC, anon, authenticated, citypulse_laravel_runtime;

DO $grants$
DECLARE columns text;
BEGIN
    SELECT string_agg(quote_ident(attname), ', ' ORDER BY attnum) INTO columns
    FROM pg_attribute WHERE attrelid = 'public.user_locations'::regclass AND attnum > 0 AND NOT attisdropped;
    EXECUTE format('REVOKE INSERT (%1$s), UPDATE (%1$s) ON public.user_locations FROM PUBLIC, anon, authenticated, citypulse_laravel_runtime', columns);
END
$grants$;

REVOKE TRUNCATE
ON TABLE public.profiles, public.user_locations
FROM PUBLIC, anon, authenticated;

-- These legacy write policies cannot be used once table write privileges are
-- revoked, but dropping them prevents a later grant from bypassing consent.
DROP POLICY IF EXISTS "Users can create their own location" ON public.user_locations;
DROP POLICY IF EXISTS "Users can update their own location" ON public.user_locations;

-- Administrator raw-location access is not required by the verified consumers;
-- density is served through the restricted Laravel runtime role.
DROP POLICY IF EXISTS "Admins can view user locations" ON public.user_locations;

CREATE OR REPLACE FUNCTION public.tourist_location_consent_enabled(p_user_id uuid)
RETURNS boolean
LANGUAGE sql
STABLE
SECURITY DEFINER
SET search_path = public
AS $$
    SELECT EXISTS (
        SELECT 1
        FROM public.profiles p
        JOIN public.tourist_location_consent c ON c.user_id = p.id
        WHERE p.id = p_user_id
          AND p.role = 'tourist'
          AND p.is_active IS TRUE
          AND c.is_enabled IS TRUE
    )
$$;

ALTER FUNCTION public.tourist_location_consent_enabled(uuid) OWNER TO postgres;
REVOKE ALL ON FUNCTION public.tourist_location_consent_enabled(uuid)
FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.tourist_location_consent_enabled(uuid)
TO citypulse_laravel_runtime;

-- Replace the known Laravel runtime read policy so consent is enforced before
-- the existing Laravel density query is changed.
DROP POLICY IF EXISTS citypulse_laravel_runtime_select_user_locations
ON public.user_locations;
CREATE POLICY citypulse_laravel_runtime_select_user_locations
ON public.user_locations
FOR SELECT
TO citypulse_laravel_runtime
USING (
    public.tourist_location_consent_enabled(user_locations.user_id)
);

-- Remove the legacy overloads instead of letting PostgREST resolve them.
DROP FUNCTION IF EXISTS public.get_my_location_consent();
DROP FUNCTION IF EXISTS public.set_my_location_consent(boolean);
DROP FUNCTION IF EXISTS public.update_my_location(double precision, double precision);

CREATE FUNCTION public.get_my_location_consent()
RETURNS jsonb
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public
AS $function$
DECLARE enabled boolean; current_revision bigint;
BEGIN
    PERFORM pg_advisory_xact_lock(hashtextextended('citypulse:tourist-location:' || auth.uid()::text, 0));
    IF NOT EXISTS (
        SELECT 1 FROM public.profiles
        WHERE id = auth.uid() AND role = 'tourist' AND is_active IS TRUE
    ) THEN
        RAISE EXCEPTION 'Active tourist account required' USING ERRCODE = '42501';
    END IF;
    SELECT is_enabled, revision INTO enabled, current_revision
    FROM public.tourist_location_consent WHERE user_id = auth.uid();
    RETURN jsonb_build_object('is_enabled', COALESCE(enabled, false),
        'revision', COALESCE(current_revision, 0)::text);
END
$function$;

ALTER FUNCTION public.get_my_location_consent() OWNER TO postgres;
REVOKE ALL ON FUNCTION public.get_my_location_consent() FROM PUBLIC, anon;
GRANT EXECUTE ON FUNCTION public.get_my_location_consent() TO authenticated;

CREATE FUNCTION public.set_my_location_consent(p_is_enabled boolean, p_expected_revision bigint)
RETURNS jsonb
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public
AS $function$
DECLARE previous_enabled boolean; current_revision bigint; next_revision bigint;
BEGIN
    IF p_is_enabled IS NULL OR p_expected_revision IS NULL OR p_expected_revision < 0 THEN
        RAISE EXCEPTION 'Valid consent state and revision required' USING ERRCODE = '22023';
    END IF;
    PERFORM pg_advisory_xact_lock(hashtextextended('citypulse:tourist-location:' || auth.uid()::text, 0));
    IF NOT EXISTS (
        SELECT 1 FROM public.profiles
        WHERE id = auth.uid() AND role = 'tourist' AND is_active IS TRUE
    ) THEN
        RAISE EXCEPTION 'Active tourist account required' USING ERRCODE = '42501';
    END IF;
    SELECT is_enabled, revision INTO previous_enabled, current_revision
    FROM public.tourist_location_consent WHERE user_id = auth.uid();
    current_revision := COALESCE(current_revision, 0);
    IF p_expected_revision <> current_revision THEN
        RAISE EXCEPTION 'Consent revision has changed' USING ERRCODE = 'PT409';
    END IF;

    -- Increment even for OFF to OFF to fence a delayed enable at the old revision.
    next_revision := current_revision + 1;
    IF NOT p_is_enabled OR previous_enabled IS DISTINCT FROM TRUE THEN
        DELETE FROM public.user_locations WHERE user_id = auth.uid();
    END IF;
    INSERT INTO public.tourist_location_consent(user_id, is_enabled, updated_at, revision)
    VALUES (auth.uid(), p_is_enabled, now(), next_revision)
    ON CONFLICT (user_id) DO UPDATE SET is_enabled = EXCLUDED.is_enabled,
        updated_at = EXCLUDED.updated_at, revision = EXCLUDED.revision;
    RETURN jsonb_build_object('is_enabled', p_is_enabled, 'revision', next_revision::text);
END
$function$;

ALTER FUNCTION public.set_my_location_consent(boolean, bigint) OWNER TO postgres;
REVOKE ALL ON FUNCTION public.set_my_location_consent(boolean, bigint) FROM PUBLIC, anon;
GRANT EXECUTE ON FUNCTION public.set_my_location_consent(boolean, bigint) TO authenticated;

-- Preserve the verified no-argument density RPC contract. Because it is
-- SECURITY DEFINER, it must apply the consent predicate explicitly rather
-- than relying on user_locations RLS.
DO $$
BEGIN
    IF to_regprocedure('public.get_tourist_density_by_zone()') IS NULL THEN
        RAISE EXCEPTION 'Required density RPC public.get_tourist_density_by_zone() is missing';
    END IF;
END
$$;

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
SET search_path = public, extensions
AS $function$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM public.profiles p
        WHERE p.id = auth.uid()
          AND p.role = 'admin'
          AND p.is_active IS TRUE
    ) THEN
        RAISE EXCEPTION 'Active administrator required' USING ERRCODE = '42501';
    END IF;

    RETURN QUERY
    SELECT gz.zone_id,
           gz.zone_name,
           extensions.ST_X(gz.center::extensions.geometry),
           extensions.ST_Y(gz.center::extensions.geometry),
           gz.radius_meters,
           COUNT(p.id)::bigint
    FROM public.geofence_zones gz
    LEFT JOIN public.user_locations ul
      ON ul.updated_at >= now() - interval '5 minutes'
     AND extensions.ST_DWithin(ul.location, gz.center, gz.radius_meters)
    LEFT JOIN public.profiles p
      ON p.id = ul.user_id
     AND p.role = 'tourist'
     AND p.is_active IS TRUE
     AND EXISTS (
         SELECT 1
         FROM public.tourist_location_consent c
         WHERE c.user_id = p.id
           AND c.is_enabled IS TRUE
     )
    GROUP BY gz.zone_id, gz.zone_name, gz.center, gz.radius_meters
    HAVING COUNT(p.id) >= 5;
END;
$function$;

ALTER FUNCTION public.get_tourist_density_by_zone() OWNER TO postgres;
REVOKE ALL ON FUNCTION public.get_tourist_density_by_zone() FROM PUBLIC, anon, citypulse_laravel_runtime;
GRANT EXECUTE ON FUNCTION public.get_tourist_density_by_zone() TO authenticated;

CREATE FUNCTION public.update_my_location(
    p_latitude double precision,
    p_longitude double precision,
    p_consent_revision bigint
)
RETURNS void
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = public, extensions
AS $function$
BEGIN
    PERFORM pg_advisory_xact_lock(
        hashtextextended('citypulse:tourist-location:' || auth.uid()::text, 0)
    );

    IF p_consent_revision IS NULL OR p_consent_revision <= 0 THEN
        RAISE EXCEPTION 'Valid consent revision required' USING ERRCODE = '22023';
    END IF;

    IF p_latitude IS NULL
       OR p_longitude IS NULL
       OR p_latitude <> p_latitude
       OR p_longitude <> p_longitude
       OR p_latitude NOT BETWEEN -90 AND 90
       OR p_longitude NOT BETWEEN -180 AND 180 THEN
        RAISE EXCEPTION 'Coordinates must be valid latitude and longitude values'
            USING ERRCODE = '22023';
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM public.profiles p
        JOIN public.tourist_location_consent c ON c.user_id = p.id
        WHERE p.id = auth.uid()
          AND p.role = 'tourist'
          AND p.is_active IS TRUE
          AND c.is_enabled IS TRUE
        FOR SHARE OF c
    ) THEN
        RAISE EXCEPTION 'Active tourist account with location consent required'
            USING ERRCODE = '42501';
    END IF;

    IF NOT EXISTS (SELECT 1 FROM public.tourist_location_consent
                   WHERE user_id = auth.uid() AND revision = p_consent_revision) THEN
        RAISE EXCEPTION 'Consent revision has changed' USING ERRCODE = 'PT409';
    END IF;

    INSERT INTO public.user_locations(user_id, location, updated_at)
    VALUES (
        auth.uid(),
        extensions.ST_SetSRID(
            extensions.ST_MakePoint(p_longitude, p_latitude),
            4326
        )::extensions.geography,
        now()
    )
    ON CONFLICT (user_id) DO UPDATE
    SET location = EXCLUDED.location,
        updated_at = now();
END;
$function$;

ALTER FUNCTION public.update_my_location(double precision, double precision, bigint)
OWNER TO postgres;
REVOKE ALL ON FUNCTION public.update_my_location(double precision, double precision, bigint)
FROM PUBLIC, anon;
GRANT EXECUTE ON FUNCTION public.update_my_location(double precision, double precision, bigint)
TO authenticated;

-- Refuse to publish ambiguous or revisionless PostgREST overloads.
DO $contract$
BEGIN
    IF EXISTS (
        SELECT 1 FROM pg_proc
        WHERE pronamespace = 'public'::regnamespace
          AND proname IN ('get_my_location_consent', 'set_my_location_consent', 'update_my_location')
          AND oid NOT IN (
              'public.get_my_location_consent()'::regprocedure,
              'public.set_my_location_consent(boolean,bigint)'::regprocedure,
              'public.update_my_location(double precision,double precision,bigint)'::regprocedure
          )
    ) THEN
        RAISE EXCEPTION 'Unexpected consent or location RPC overload; review before migration';
    END IF;
END
$contract$;

COMMIT;

-- Recovery uses tourist_location_consent_rollback.sql and keeps revisions intact.

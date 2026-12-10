-- REVIEW REQUIRED. Do not execute against hosted Supabase without approval.
-- CCPO hosted operations use Supabase Auth JWTs through PostgREST/Storage.
BEGIN;

DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM public.profiles WHERE role IS NULL OR role NOT IN ('tourist', 'admin', 'ccpo')) THEN
        RAISE EXCEPTION 'Profiles contain unsupported role values; reconcile them before adding the exact role constraint';
    END IF;
END
$$;

ALTER TABLE public.profiles DROP CONSTRAINT IF EXISTS profiles_role_check;
ALTER TABLE public.profiles
    ADD CONSTRAINT profiles_role_check CHECK (role IN ('tourist', 'admin', 'ccpo'));

DO $$
DECLARE trigger_name text;
BEGIN
    FOREACH trigger_name IN ARRAY ARRAY['prevent_profile_role_change', 'prevent_profile_self_activation_change'] LOOP
        IF NOT EXISTS (
            SELECT 1 FROM pg_trigger t
            JOIN pg_class c ON c.oid = t.tgrelid
            JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE n.nspname = 'public' AND c.relname = 'profiles'
              AND t.tgname = trigger_name AND NOT t.tgisinternal AND t.tgenabled = 'O'
        ) THEN
            RAISE EXCEPTION 'Required enabled profiles trigger is missing: %', trigger_name;
        END IF;
    END LOOP;
END
$$;

CREATE OR REPLACE FUNCTION public.is_active_ccpo()
RETURNS boolean LANGUAGE sql STABLE SECURITY DEFINER
SET search_path = pg_catalog, public
AS $$ SELECT EXISTS (SELECT 1 FROM public.profiles p WHERE p.id = auth.uid() AND p.role = 'ccpo' AND p.is_active = true); $$;

CREATE OR REPLACE FUNCTION public.is_active_admin()
RETURNS boolean LANGUAGE sql STABLE SECURITY DEFINER
SET search_path = pg_catalog, public
AS $$ SELECT EXISTS (SELECT 1 FROM public.profiles p WHERE p.id = auth.uid() AND p.role = 'admin' AND p.is_active = true); $$;

CREATE OR REPLACE FUNCTION public.is_active_tourist()
RETURNS boolean LANGUAGE sql STABLE SECURITY DEFINER
SET search_path = pg_catalog, public
AS $$ SELECT EXISTS (SELECT 1 FROM public.profiles p WHERE p.id = auth.uid() AND p.role = 'tourist' AND p.is_active = true); $$;

CREATE OR REPLACE FUNCTION public.ccpo_submission_object_owned(object_path text)
RETURNS boolean LANGUAGE sql STABLE SECURITY DEFINER
SET search_path = pg_catalog, public, storage
AS $$
    SELECT object_path ~ '^dataset-management/uploads/[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.(csv|xlsx)$'
       AND EXISTS (
           SELECT 1 FROM storage.objects o
           WHERE o.bucket_id = 'ccpo-datasets'
             AND o.name = object_path
             AND o.owner_id = auth.uid()::text
       );
$$;

REVOKE ALL ON FUNCTION public.is_active_ccpo() FROM PUBLIC, anon;
GRANT EXECUTE ON FUNCTION public.is_active_ccpo() TO authenticated;
REVOKE ALL ON FUNCTION public.is_active_admin() FROM PUBLIC, anon;
GRANT EXECUTE ON FUNCTION public.is_active_admin() TO authenticated;
REVOKE ALL ON FUNCTION public.is_active_tourist() FROM PUBLIC, anon;
GRANT EXECUTE ON FUNCTION public.is_active_tourist() TO authenticated;
REVOKE ALL ON FUNCTION public.ccpo_submission_object_owned(text) FROM PUBLIC, anon;
GRANT EXECUTE ON FUNCTION public.ccpo_submission_object_owned(text) TO authenticated;

DO $$
DECLARE view_name text;
BEGIN
    FOREACH view_name IN ARRAY ARRAY['tourist_spots_app','geofence_zones_app','safety_model_features','safety_analytics_latest','crime_zone_summary','crime_heatmap_app'] LOOP
        IF to_regclass('public.' || view_name) IS NULL OR (SELECT relkind FROM pg_class WHERE oid = to_regclass('public.' || view_name)) <> 'v' THEN
            RAISE EXCEPTION 'Expected public view is missing or not a view: %', view_name;
        END IF;
        IF NOT EXISTS (SELECT 1 FROM pg_class WHERE oid = to_regclass('public.' || view_name) AND coalesce(reloptions, ARRAY[]::text[]) @> ARRAY['security_invoker=true']) THEN
            RAISE EXCEPTION 'Expected security_invoker=true on public view: %', view_name;
        END IF;
        EXECUTE format('REVOKE INSERT, UPDATE, DELETE, TRUNCATE, REFERENCES, TRIGGER ON public.%I FROM anon, authenticated', view_name);
    END LOOP;
END
$$;

DO $$
DECLARE fn record;
BEGIN
    FOR fn IN SELECT p.oid::regprocedure AS signature FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace WHERE n.nspname = 'public' AND p.proname IN ('get_crime_distribution_by_zone','get_zone_safety_summary') LOOP
        EXECUTE format('REVOKE EXECUTE ON FUNCTION %s FROM PUBLIC, anon, authenticated', fn.signature);
    END LOOP;
END
$$;

DO $$
DECLARE fn record;
BEGIN
    FOR fn IN SELECT p.oid::regprocedure AS signature FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace WHERE n.nspname = 'public' AND p.proname = 'destination_review_summary' LOOP
        EXECUTE format('REVOKE EXECUTE ON FUNCTION %s FROM PUBLIC, anon', fn.signature);
        EXECUTE format('GRANT EXECUTE ON FUNCTION %s TO authenticated', fn.signature);
    END LOOP;
END
$$;

REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON public.profiles FROM PUBLIC, anon, authenticated;
DO $$
DECLARE editable_columns text;
BEGIN
    SELECT string_agg(format('%I', column_name), ', ' ORDER BY ordinal_position)
    INTO editable_columns
    FROM information_schema.columns
    WHERE table_schema = 'public' AND table_name = 'profiles'
      AND column_name IN ('first_name', 'last_name', 'phone_number', 'profile_picture', 'profile_image_url');
    IF editable_columns IS NULL THEN
        RAISE EXCEPTION 'No verified editable profile columns were found';
    END IF;
    EXECUTE 'GRANT UPDATE (' || editable_columns || ') ON public.profiles TO authenticated';
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'citypulse_laravel_runtime') THEN
        IF NOT EXISTS (
            SELECT 1
            FROM information_schema.columns
            WHERE table_schema = 'public'
              AND table_name = 'profiles'
              AND column_name = 'is_active'
        ) THEN
            RAISE EXCEPTION 'Required profiles.is_active column was not found';
        END IF;
        -- The trusted runtime may deactivate tourist profiles, but must not
        -- inherit ordinary authenticated profile-editing columns.
        EXECUTE 'REVOKE UPDATE ON public.profiles FROM citypulse_laravel_runtime';
        EXECUTE 'GRANT UPDATE (is_active) ON public.profiles TO citypulse_laravel_runtime';
    END IF;
END
$$;
REVOKE UPDATE (id, role, created_at, is_active) ON public.profiles FROM PUBLIC, anon, authenticated;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM storage.buckets WHERE id = 'ccpo-datasets' AND public IS FALSE) THEN
        RAISE EXCEPTION 'The private ccpo-datasets bucket must be created and verified before applying storage policies';
    END IF;
END
$$;

DO $$
DECLARE policy_name text;
BEGIN
    FOR policy_name IN
        SELECT policyname FROM pg_policies
        WHERE schemaname = 'storage' AND tablename = 'objects'
          AND policyname NOT IN ('citypulse_ccpo_dataset_select_own','citypulse_ccpo_dataset_insert_own','citypulse_ccpo_dataset_update_own','citypulse_ccpo_dataset_delete_own')
          AND (coalesce(qual, '') ILIKE '%ccpo-datasets%' OR coalesce(with_check, '') ILIKE '%ccpo-datasets%')
    LOOP
        EXECUTE format('DROP POLICY %I ON storage.objects', policy_name);
    END LOOP;
END
$$;

DROP POLICY IF EXISTS citypulse_ccpo_dataset_select_own ON storage.objects;
CREATE POLICY citypulse_ccpo_dataset_select_own ON storage.objects FOR SELECT TO authenticated USING (bucket_id = 'ccpo-datasets' AND ((public.is_active_ccpo() AND owner_id = auth.uid()::text) OR public.is_active_admin()));
DROP POLICY IF EXISTS citypulse_ccpo_dataset_insert_own ON storage.objects;
CREATE POLICY citypulse_ccpo_dataset_insert_own ON storage.objects FOR INSERT TO authenticated WITH CHECK (bucket_id = 'ccpo-datasets' AND public.is_active_ccpo() AND owner_id = auth.uid()::text AND name ~ '^dataset-management/uploads/[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.(csv|xlsx)$');
DROP POLICY IF EXISTS citypulse_ccpo_dataset_update_own ON storage.objects;
DROP POLICY IF EXISTS citypulse_ccpo_dataset_delete_own ON storage.objects;

DO $$
DECLARE table_name text;
BEGIN
    FOREACH table_name IN ARRAY ARRAY['trip_history','reviews','user_locations'] LOOP
        IF to_regclass('public.' || table_name) IS NOT NULL
           AND EXISTS (SELECT 1 FROM pg_class WHERE oid = to_regclass('public.' || table_name) AND relrowsecurity) THEN
            EXECUTE format('DROP POLICY IF EXISTS citypulse_active_tourist_boundary ON public.%I', table_name);
            EXECUTE format('CREATE POLICY citypulse_active_tourist_boundary ON public.%I AS RESTRICTIVE FOR ALL TO authenticated USING (current_user = ''citypulse_laravel_runtime'' OR public.is_active_tourist() OR public.is_active_admin()) WITH CHECK (current_user = ''citypulse_laravel_runtime'' OR public.is_active_tourist() OR public.is_active_admin())', table_name);
        END IF;
    END LOOP;
END
$$;

-- Preserve the existing profile-images bucket visibility, but require an
-- active tourist or Admin for authenticated management of profile images.
DROP POLICY IF EXISTS citypulse_active_profile_image_boundary ON storage.objects;
CREATE POLICY citypulse_active_profile_image_boundary ON storage.objects AS RESTRICTIVE
FOR ALL TO authenticated
USING (bucket_id <> 'profile-images' OR public.is_active_tourist() OR public.is_active_admin())
WITH CHECK (bucket_id <> 'profile-images' OR public.is_active_tourist() OR public.is_active_admin());

COMMIT;

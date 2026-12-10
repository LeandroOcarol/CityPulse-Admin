-- REVIEW REQUIRED. Targeted CCPO institutional access suspension only.
-- Does not revoke the shared Supabase publishable/anon key, remove the ccpo
-- role constraint, delete records, or delete uploaded originals.
BEGIN;

DO $$
DECLARE policy_name text;
BEGIN
    IF to_regclass('public.ccpo_dataset_submissions') IS NOT NULL THEN
        REVOKE SELECT, INSERT, UPDATE, DELETE, TRUNCATE ON public.ccpo_dataset_submissions FROM PUBLIC, anon, authenticated;
        DROP POLICY IF EXISTS ccpo_dataset_submissions_select_own ON public.ccpo_dataset_submissions;
        DROP POLICY IF EXISTS ccpo_dataset_submissions_insert_own ON public.ccpo_dataset_submissions;
    END IF;

    FOR policy_name IN
        SELECT policyname FROM pg_policies
        WHERE schemaname = 'storage' AND tablename = 'objects'
          AND (coalesce(qual, '') ILIKE '%ccpo-datasets%' OR coalesce(with_check, '') ILIKE '%ccpo-datasets%')
    LOOP
        EXECUTE format('DROP POLICY %I ON storage.objects', policy_name);
    END LOOP;

    -- Preserve controlled Admin review through Supabase Auth while disabling
    -- all CCPO upload/read policies.
    IF to_regclass('storage.objects') IS NOT NULL THEN
        CREATE POLICY citypulse_ccpo_emergency_admin_read ON storage.objects
        FOR SELECT TO authenticated
        USING (bucket_id = 'ccpo-datasets' AND public.is_active_admin());
    END IF;
END
$$;

COMMIT;

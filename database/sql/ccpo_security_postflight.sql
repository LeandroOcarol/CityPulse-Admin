-- READ-ONLY post-migration verification. Do not execute through Laravel.
BEGIN;
SET TRANSACTION READ ONLY;

SELECT conname, pg_get_constraintdef(oid) AS definition
FROM pg_constraint WHERE conrelid = 'public.profiles'::regclass AND conname = 'profiles_role_check';

SELECT count(*) AS profile_count, count(*) FILTER (WHERE role IN ('tourist','admin','ccpo')) AS supported_role_count
FROM public.profiles;

SELECT t.tgname, t.tgenabled, pg_get_triggerdef(t.oid) AS definition
FROM pg_trigger t JOIN pg_class c ON c.oid = t.tgrelid JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname = 'public' AND c.relname = 'profiles'
  AND t.tgname IN ('prevent_profile_role_change','prevent_profile_self_activation_change');

SELECT column_name,
       has_column_privilege('authenticated','public.profiles',column_name,'UPDATE') AS authenticated_update,
       has_column_privilege('anon','public.profiles',column_name,'UPDATE') AS anon_update
FROM information_schema.columns
WHERE table_schema = 'public' AND table_name = 'profiles'
  AND column_name IN ('id','role','created_at','is_active','first_name','last_name','phone_number','profile_picture','profile_image_url')
ORDER BY ordinal_position;
SELECT has_table_privilege('authenticated','public.profiles','UPDATE') AS auth_table_update;

SELECT c.relname, c.reloptions,
       has_table_privilege('anon', c.oid, 'INSERT') AS anon_insert,
       has_table_privilege('authenticated', c.oid, 'INSERT') AS authenticated_insert,
       has_table_privilege('authenticated', c.oid, 'UPDATE') AS authenticated_update
FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname = 'public' AND c.relname IN ('tourist_spots_app','geofence_zones_app','safety_model_features','safety_analytics_latest','crime_zone_summary','crime_heatmap_app');

SELECT schemaname, tablename, policyname, roles, cmd, qual, with_check
FROM pg_policies WHERE (schemaname, tablename) IN (('public','ccpo_dataset_submissions'),('storage','objects'));

SELECT conname, pg_get_constraintdef(oid) AS definition
FROM pg_constraint WHERE conrelid = to_regclass('public.ccpo_dataset_submissions');

SELECT c.relname, c.relrowsecurity, c.relforcerowsecurity,
       has_table_privilege('authenticated','public.ccpo_dataset_submissions','SELECT') AS authenticated_select,
       has_table_privilege('authenticated','public.ccpo_dataset_submissions','INSERT') AS authenticated_insert,
       has_table_privilege('authenticated','public.ccpo_dataset_submissions','UPDATE') AS authenticated_update
FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname = 'public' AND c.relname = 'ccpo_dataset_submissions';

SELECT has_column_privilege('authenticated','public.ccpo_dataset_submissions','status','INSERT') AS auth_status_insert,
       has_column_privilege('authenticated','public.ccpo_dataset_submissions','reviewed_by','INSERT') AS auth_reviewer_insert,
       has_column_privilege('authenticated','public.ccpo_dataset_submissions','validation_summary','INSERT') AS auth_validation_insert;

SELECT has_table_privilege('anon','public.ccpo_dataset_submissions','SELECT') AS anon_select,
       has_table_privilege('authenticated','public.ccpo_dataset_submissions','SELECT') AS authenticated_select,
       has_table_privilege('authenticated','public.ccpo_dataset_submissions','UPDATE') AS authenticated_table_update;

SELECT id, public, file_size_limit, allowed_mime_types
FROM storage.buckets WHERE id = 'ccpo-datasets';

SELECT policyname, roles, cmd, qual, with_check
FROM pg_policies WHERE schemaname = 'storage' AND tablename = 'objects';

SELECT p.oid::regprocedure, p.prosecdef, p.proconfig,
       has_function_privilege('anon',p.oid,'EXECUTE') AS anon_execute,
       has_function_privilege('authenticated',p.oid,'EXECUTE') AS authenticated_execute
FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
WHERE n.nspname = 'public' AND p.proname IN ('is_active_ccpo','is_active_admin','get_crime_distribution_by_zone','get_zone_safety_summary','destination_review_summary');

-- Structural output only. Behavioral impersonation/cross-account tests require
-- controlled Auth identities and must be run separately, never anonymously.
ROLLBACK;

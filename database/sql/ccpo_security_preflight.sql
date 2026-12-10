-- READ-ONLY CCPO security preflight. Do not execute through Laravel.
BEGIN;
SET TRANSACTION READ ONLY;

SELECT rolname, rolsuper, rolbypassrls, rolcreaterole, rolcreatedb, rolcanlogin
FROM pg_roles
WHERE rolname IN ('anon','authenticated','citypulse_laravel_runtime','service_role');

SELECT conname, pg_get_constraintdef(oid) AS definition
FROM pg_constraint
WHERE conrelid = 'public.profiles'::regclass AND contype = 'c';

SELECT t.tgname, t.tgenabled, pg_get_triggerdef(t.oid) AS definition
FROM pg_trigger t
JOIN pg_class c ON c.oid = t.tgrelid
JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname = 'public' AND c.relname = 'profiles'
  AND t.tgname IN ('prevent_profile_role_change','prevent_profile_self_activation_change');

SELECT column_name,
       has_column_privilege('authenticated', 'public.profiles', column_name, 'UPDATE') AS authenticated_update,
       has_column_privilege('anon', 'public.profiles', column_name, 'UPDATE') AS anon_update
FROM information_schema.columns
WHERE table_schema = 'public' AND table_name = 'profiles'
  AND column_name IN ('id','role','created_at','is_active','first_name','last_name','phone_number','profile_picture','profile_image_url')
ORDER BY ordinal_position;
SELECT has_table_privilege('authenticated', 'public.profiles', 'UPDATE') AS auth_table_update;

SELECT n.nspname AS schema_name, c.relname, c.relkind, c.reloptions,
       has_table_privilege('anon', c.oid, 'SELECT') AS anon_select,
       has_table_privilege('authenticated', c.oid, 'SELECT') AS authenticated_select,
       has_table_privilege('anon', c.oid, 'INSERT') AS anon_insert,
       has_table_privilege('authenticated', c.oid, 'INSERT') AS authenticated_insert,
       has_table_privilege('anon', c.oid, 'UPDATE') AS anon_update,
       has_table_privilege('authenticated', c.oid, 'UPDATE') AS authenticated_update,
       has_table_privilege('anon', c.oid, 'DELETE') AS anon_delete,
       has_table_privilege('authenticated', c.oid, 'DELETE') AS authenticated_delete
FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname = 'public'
  AND c.relname IN ('tourist_spots_app','geofence_zones_app','safety_model_features','safety_analytics_latest','crime_zone_summary','crime_heatmap_app');

SELECT p.oid::regprocedure AS function_name, p.prosecdef,
       has_function_privilege('anon', p.oid, 'EXECUTE') AS anon_execute,
       has_function_privilege('authenticated', p.oid, 'EXECUTE') AS authenticated_execute,
       p.proconfig, pg_get_functiondef(p.oid) AS definition
FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
WHERE n.nspname = 'public'
  AND p.proname IN ('is_active_ccpo','is_active_admin','get_crime_distribution_by_zone','get_zone_safety_summary','destination_review_summary','update_my_location');

SELECT schemaname, tablename, policyname, roles, cmd, qual, with_check
FROM pg_policies
WHERE (schemaname, tablename) IN (('public','profiles'),('public','ccpo_dataset_submissions'),('storage','objects'));

SELECT column_name, is_nullable, data_type, column_default
FROM information_schema.columns
WHERE table_schema = 'public' AND table_name = 'ccpo_dataset_submissions'
ORDER BY ordinal_position;

SELECT conname, pg_get_constraintdef(oid) AS definition
FROM pg_constraint
WHERE conrelid = to_regclass('public.ccpo_dataset_submissions');

SELECT id, public, file_size_limit, allowed_mime_types
FROM storage.buckets WHERE id = 'ccpo-datasets';

ROLLBACK;

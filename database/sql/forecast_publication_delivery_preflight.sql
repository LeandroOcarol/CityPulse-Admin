-- REVIEW ONLY. Never run against hosted Supabase from this repository.
-- Expected result: every row returns true before the migration is approved.
SELECT to_regclass('public.ccpo_dataset_submissions') IS NOT NULL AS submissions_present,
       to_regclass('public.crime_data') IS NOT NULL AS crime_data_present,
       EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'citypulse_laravel_runtime') AS runtime_role_present;
SELECT extname FROM pg_extension WHERE extname IN ('pgcrypto','postgis') ORDER BY extname;
SELECT current_database() AS database_name, current_user AS executing_role;
SELECT table_name, column_name, data_type FROM information_schema.columns WHERE table_schema = 'public' AND table_name IN ('profiles','forecast_releases','forecast_release_predictions','forecast_destination_mappings') ORDER BY table_name, ordinal_position;
SELECT routine_schema, routine_name, routine_type FROM information_schema.routines WHERE routine_schema = 'public' AND routine_name IN ('is_active_tourist','get_destination_forecast_v1');

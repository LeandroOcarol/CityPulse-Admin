-- REVIEW ONLY. Never run against hosted Supabase from this repository.
SELECT to_regclass('public.crime_heatmap_mobile') IS NOT NULL AS legacy_heatmap_present,
       to_regclass('public.historical_import_records') IS NOT NULL AS dated_provenance_present,
       to_regclass('public.historical_month_coverage') IS NOT NULL AS coverage_present,
       EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'citypulse_laravel_runtime') AS runtime_role_present;
SELECT current_database() AS database_name, current_user AS executing_role;

-- READ ONLY. Review before any publication migration.
SELECT to_regclass('public.forecast_releases') AS forecast_releases,
       to_regclass('public.forecast_release_predictions') AS forecast_release_predictions,
       to_regclass('public.forecast_destination_mappings') AS destination_mappings;
SELECT relname, relrowsecurity FROM pg_class
WHERE relname IN ('forecast_releases','forecast_release_predictions','forecast_destination_mappings');
SELECT rolname, rolsuper, rolbypassrls, rolinherit FROM pg_roles
WHERE rolname IN ('citypulse_laravel_runtime','anon','authenticated');

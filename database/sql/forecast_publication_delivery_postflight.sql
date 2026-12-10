-- REVIEW ONLY. Run after an approved migration in an isolated database first.
SELECT to_regclass('public.forecast_releases') IS NOT NULL AS releases_present,
       to_regclass('public.forecast_release_predictions') IS NOT NULL AS predictions_present,
       to_regclass('public.forecast_destination_mappings') IS NOT NULL AS mappings_present;
SELECT relrowsecurity FROM pg_class WHERE oid IN ('public.forecast_releases'::regclass, 'public.forecast_release_predictions'::regclass);
SELECT policyname, tablename, roles, cmd FROM pg_policies WHERE schemaname = 'public' AND tablename IN ('forecast_releases','forecast_release_predictions','forecast_destination_mappings') ORDER BY tablename, policyname;
SELECT has_function_privilege('authenticated', 'public.get_destination_forecast_v1(text,date)', 'EXECUTE') AS tourist_rpc_granted,
       has_function_privilege('anon', 'public.get_destination_forecast_v1(text,date)', 'EXECUTE') AS anon_rpc_granted;

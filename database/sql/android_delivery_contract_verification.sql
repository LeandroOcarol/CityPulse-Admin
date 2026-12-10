-- REVIEW ONLY. Execute only against an explicitly isolated PostgreSQL database.
-- This script performs catalog inspection; it does not mutate schema or data.

SELECT n.nspname AS schema_name,
       p.proname AS function_name,
       pg_get_function_identity_arguments(p.oid) AS identity_arguments,
       pg_get_function_result(p.oid) AS return_definition,
       p.prosecdef AS security_definer,
       p.provolatile AS volatility
FROM pg_proc p
JOIN pg_namespace n ON n.oid = p.pronamespace
WHERE n.nspname = 'public'
  AND p.proname IN ('get_destination_forecast_v1', 'get_temporal_heatmap_v1')
ORDER BY p.proname;

SELECT routine_schema, routine_name, privilege_type, grantee
FROM information_schema.routine_privileges
WHERE routine_schema = 'public'
  AND routine_name IN ('get_destination_forecast_v1', 'get_temporal_heatmap_v1')
ORDER BY routine_name, grantee, privilege_type;

SELECT p.proname AS function_name,
       pg_get_functiondef(p.oid) LIKE '%is_active_tourist() IS DISTINCT FROM TRUE%' AS fails_closed_for_null_auth,
       pg_get_functiondef(p.oid) LIKE '%publication_batch_id%' AS exposes_temporal_batch_id
FROM pg_proc p
JOIN pg_namespace n ON n.oid = p.pronamespace
WHERE n.nspname = 'public'
  AND p.proname IN ('get_destination_forecast_v1', 'get_temporal_heatmap_v1');

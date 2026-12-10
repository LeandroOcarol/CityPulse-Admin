SELECT to_regclass('public.tourist_spot_operating_hours') AS schedule_table;
SELECT relrowsecurity FROM pg_class WHERE oid = 'public.tourist_spot_operating_hours'::regclass;
SELECT grantee, privilege_type FROM information_schema.role_table_grants
WHERE table_schema = 'public' AND table_name = 'tourist_spot_operating_hours'
  AND grantee IN ('anon', 'authenticated', 'citypulse_laravel_runtime')
ORDER BY grantee, privilege_type;
SELECT has_table_privilege('authenticated', 'public.tourist_spot_operating_hours', 'SELECT') AS authenticated_select,
       has_table_privilege('authenticated', 'public.tourist_spot_operating_hours', 'INSERT') AS authenticated_insert,
       has_table_privilege('authenticated', 'public.tourist_spot_operating_hours', 'UPDATE') AS authenticated_update,
       has_table_privilege('authenticated', 'public.tourist_spot_operating_hours', 'DELETE') AS authenticated_delete,
       has_table_privilege('citypulse_laravel_runtime', 'public.tourist_spot_operating_hours', 'SELECT,INSERT,UPDATE') AS runtime_schedule_management,
       has_table_privilege('citypulse_laravel_runtime', 'public.tourist_spot_operating_hours', 'DELETE') AS runtime_delete;
SELECT policyname, roles, cmd, qual, with_check
FROM pg_policies WHERE schemaname = 'public' AND tablename = 'tourist_spot_operating_hours'
ORDER BY policyname;

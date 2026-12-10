-- READ ONLY structural verification. Behavioral RLS tests require isolated identities.
SELECT conname, pg_get_constraintdef(oid)
FROM pg_constraint
WHERE conrelid IN ('public.forecast_releases'::regclass, 'public.forecast_release_predictions'::regclass);
SELECT schemaname, tablename, policyname, permissive, roles, qual, with_check
FROM pg_policies
WHERE tablename IN ('forecast_releases','forecast_release_predictions','forecast_destination_mappings');
SELECT table_schema, table_name, privilege_type, grantee
FROM information_schema.role_table_grants
WHERE table_name IN ('forecast_releases','forecast_release_predictions','forecast_destination_mappings');

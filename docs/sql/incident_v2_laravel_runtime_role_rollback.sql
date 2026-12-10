-- LOCAL LARAVEL MODULE EXTENSION ROLLBACK ONLY.
-- Android's canonical role, directory view, Incident V2 policies, and
-- revision SELECT grant are intentionally preserved here.
BEGIN;
SELECT enabled FROM incident_contract.write_control WHERE singleton FOR UPDATE;
DO $$
BEGIN
    IF (SELECT enabled FROM incident_contract.write_control WHERE singleton) IS DISTINCT FROM false THEN
        RAISE EXCEPTION 'Close the V2 write gate before removing the runtime extension';
    END IF;
    IF EXISTS (SELECT 1 FROM pg_stat_activity WHERE usename = 'citypulse_laravel_runtime' AND pid <> pg_backend_pid()) THEN
        RAISE EXCEPTION 'Laravel runtime still has open connections';
    END IF;
    IF EXISTS (SELECT 1 FROM public.incident_location_revisions)
       OR EXISTS (SELECT 1 FROM public.incidents WHERE submission_key IS NOT NULL
          OR occurred_at IS NOT NULL OR proposed_location IS NOT NULL
          OR verified_location IS NOT NULL OR review_version <> 0) THEN
        RAISE EXCEPTION 'V2 evidence exists; use pause and forward recovery';
    END IF;
END
$$;

REVOKE INSERT, UPDATE ON public.tourist_spots FROM citypulse_laravel_runtime;
REVOKE INSERT, UPDATE, DELETE ON public.crime_data, public.safety_alerts,
    public.geofence_zones FROM citypulse_laravel_runtime;
REVOKE UPDATE (is_active) ON public.profiles FROM citypulse_laravel_runtime;
REVOKE SELECT (admin_id, started_at), INSERT (admin_id, started_at)
    ON public.admin_notification_watchers FROM citypulse_laravel_runtime;
REVOKE SELECT (id, admin_id, source_type, source_id, title, message,
    target_url, created_at, read_at),
    INSERT (admin_id, source_type, source_id, title, message, target_url,
        created_at, read_at), UPDATE (read_at)
    ON public.admin_notifications FROM citypulse_laravel_runtime;

DO $$
DECLARE policy_row record;
BEGIN
    FOR policy_row IN
        SELECT schemaname, tablename, policyname FROM pg_policies
        WHERE schemaname = 'public' AND policyname LIKE 'citypulse_laravel_runtime_%'
    LOOP
        EXECUTE format('DROP POLICY IF EXISTS %I ON %I.%I', policy_row.policyname,
            policy_row.schemaname, policy_row.tablename);
    END LOOP;
END
$$;
COMMIT;

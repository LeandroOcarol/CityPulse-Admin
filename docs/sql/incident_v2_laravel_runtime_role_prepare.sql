-- LOCAL LARAVEL MODULE EXTENSION ONLY.
-- Android's ui_3_6c_2b_4_laravel_runtime_prepare.sql owns the role,
-- directory view, reviewed-definer registry, and canonical Incident V2 reads.
BEGIN;
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'citypulse_laravel_runtime') THEN
        RAISE EXCEPTION 'Run Android Laravel runtime preparation before this extension';
    END IF;
    IF to_regclass('incident_contract.laravel_tourist_directory') IS NULL THEN
        RAISE EXCEPTION 'Canonical Laravel tourist directory is missing';
    END IF;
END
$$;

GRANT SELECT ON incident_contract.laravel_tourist_directory TO citypulse_laravel_runtime;
GRANT SELECT ON public.profiles, public.tourist_spots, public.crime_data,
    public.safety_alerts, public.trip_history, public.reviews,
    public.user_locations, public.incident_types TO citypulse_laravel_runtime;
GRANT UPDATE (is_active) ON public.profiles TO citypulse_laravel_runtime;
GRANT INSERT, UPDATE ON public.tourist_spots TO citypulse_laravel_runtime;
GRANT INSERT, UPDATE, DELETE ON public.crime_data, public.safety_alerts,
    public.geofence_zones TO citypulse_laravel_runtime;

-- Incident V2 evidence is readable but never directly mutable by Laravel.
GRANT SELECT ON public.incidents, public.incident_location_revisions
    TO citypulse_laravel_runtime;
REVOKE INSERT, UPDATE, DELETE, TRUNCATE, REFERENCES, TRIGGER
    ON public.incidents, public.incident_location_revisions
    FROM citypulse_laravel_runtime;

-- Notification watcher initialization and synchronization.
GRANT SELECT (admin_id, started_at), INSERT (admin_id, started_at)
    ON public.admin_notification_watchers TO citypulse_laravel_runtime;
GRANT SELECT (id, admin_id, source_type, source_id, title, message,
    target_url, created_at, read_at),
    INSERT (admin_id, source_type, source_id, title, message, target_url,
        created_at, read_at), UPDATE (read_at)
    ON public.admin_notifications TO citypulse_laravel_runtime;
REVOKE DELETE, TRUNCATE, REFERENCES, TRIGGER
    ON public.admin_notification_watchers, public.admin_notifications
    FROM citypulse_laravel_runtime;

DO $$
DECLARE table_name text; column_name text; sequence_name text;
BEGIN
    FOREACH table_name IN ARRAY ARRAY[
        'tourist_spots', 'crime_data', 'safety_alerts', 'geofence_zones',
        'admin_notifications'
    ] LOOP
        FOREACH column_name IN ARRAY ARRAY[
            'tourist_id', 'crime_id', 'alert_id', 'zone_id', 'id'
        ] LOOP
            IF to_regclass('public.' || table_name) IS NOT NULL
               AND EXISTS (SELECT 1 FROM pg_attribute
                   WHERE attrelid = to_regclass('public.' || table_name)
                     AND attname = column_name AND attnum > 0 AND NOT attisdropped) THEN
                sequence_name := pg_get_serial_sequence('public.' || table_name, column_name);
                IF sequence_name IS NOT NULL THEN
                    EXECUTE format(
                        'GRANT USAGE, SELECT ON SEQUENCE %s TO citypulse_laravel_runtime',
                        sequence_name::regclass);
                END IF;
            END IF;
        END LOOP;
    END LOOP;
END
$$;

-- Extension policies have a distinct prefix; Android policies are preserved.
DO $$
BEGIN
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_select_profiles ON public.profiles FOR SELECT TO citypulse_laravel_runtime USING (true)';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_update_profile_active ON public.profiles FOR UPDATE TO citypulse_laravel_runtime USING (role = ''tourist'') WITH CHECK (role = ''tourist'')';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_select_tourist_spots ON public.tourist_spots FOR SELECT TO citypulse_laravel_runtime USING (true)';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_insert_tourist_spots ON public.tourist_spots FOR INSERT TO citypulse_laravel_runtime WITH CHECK (true)';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_update_tourist_spots ON public.tourist_spots FOR UPDATE TO citypulse_laravel_runtime USING (true) WITH CHECK (true)';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_select_crime_data ON public.crime_data FOR SELECT TO citypulse_laravel_runtime USING (true)';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_write_crime_data ON public.crime_data FOR ALL TO citypulse_laravel_runtime USING (true) WITH CHECK (true)';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_select_safety_alerts ON public.safety_alerts FOR SELECT TO citypulse_laravel_runtime USING (true)';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_write_safety_alerts ON public.safety_alerts FOR ALL TO citypulse_laravel_runtime USING (true) WITH CHECK (true)';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_select_geofence_zones ON public.geofence_zones FOR SELECT TO citypulse_laravel_runtime USING (true)';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_write_geofence_zones ON public.geofence_zones FOR ALL TO citypulse_laravel_runtime USING (true) WITH CHECK (true)';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_select_trip_history ON public.trip_history FOR SELECT TO citypulse_laravel_runtime USING (true)';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_select_reviews ON public.reviews FOR SELECT TO citypulse_laravel_runtime USING (true)';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_select_user_locations ON public.user_locations FOR SELECT TO citypulse_laravel_runtime USING (true)';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_select_incident_types ON public.incident_types FOR SELECT TO citypulse_laravel_runtime USING (true)';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_select_admin_notifications ON public.admin_notifications FOR SELECT TO citypulse_laravel_runtime USING (true)';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_insert_admin_notifications ON public.admin_notifications FOR INSERT TO citypulse_laravel_runtime WITH CHECK (true)';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_update_admin_notifications ON public.admin_notifications FOR UPDATE TO citypulse_laravel_runtime USING (true) WITH CHECK (true)';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_select_notification_watchers ON public.admin_notification_watchers FOR SELECT TO citypulse_laravel_runtime USING (true)';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_insert_notification_watchers ON public.admin_notification_watchers FOR INSERT TO citypulse_laravel_runtime WITH CHECK (true)';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_select_incidents ON public.incidents FOR SELECT TO citypulse_laravel_runtime USING (true)';
    EXECUTE 'CREATE POLICY citypulse_laravel_runtime_select_revisions ON public.incident_location_revisions FOR SELECT TO citypulse_laravel_runtime USING (true)';
END
$$;

DO $$
DECLARE table_name text;
BEGIN
    FOREACH table_name IN ARRAY ARRAY[
        'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'
    ] LOOP
        IF to_regclass('public.' || table_name) IS NOT NULL THEN
            EXECUTE format(
                'GRANT SELECT, INSERT, UPDATE, DELETE ON public.%I TO citypulse_laravel_runtime',
                table_name);
        END IF;
    END LOOP;
END
$$;
COMMIT;

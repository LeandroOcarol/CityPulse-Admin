\set ON_ERROR_STOP on
\echo 'runtime role identity'
SELECT current_user, session_user, rolsuper, rolbypassrls, rolinherit, rolcanlogin
FROM pg_roles WHERE rolname = current_user;
\echo 'runtime role privileges'
SELECT has_table_privilege(current_user, 'public.incidents', 'SELECT') AS incident_read,
       has_table_privilege(current_user, 'public.incidents', 'INSERT,UPDATE,DELETE') AS incident_write,
       has_table_privilege(current_user, 'incident_contract.laravel_tourist_directory', 'SELECT') AS directory_read,
       pg_has_role(current_user, 'citypulse_incident_v2_writer', 'MEMBER') AS writer_membership;
\echo 'tourist directory is readable; admin identity is omitted'
SELECT count(*) AS tourist_directory_rows FROM incident_contract.laravel_tourist_directory;
\echo 'module read/write smoke checks'
SELECT count(*) FROM public.profiles;
INSERT INTO public.crime_data (type_id, crime_date, severity, crime_count, source) VALUES (1, current_date, 'low', 1, 'synthetic');
INSERT INTO public.safety_alerts (title, alert_level, is_active) VALUES ('Synthetic alert', 'low', true);
INSERT INTO public.tourist_spots (name, category, address) VALUES ('Synthetic spot', 'test', 'local');
INSERT INTO public.geofence_zones (zone_name, zone_type) VALUES ('Synthetic zone', 'test');
INSERT INTO public.admin_notifications
    (admin_id, source_type, source_id, title, message, target_url)
VALUES
    ('22222222-2222-4222-8222-222222222222', 'synthetic', 'runtime-smoke',
     'Synthetic notification', 'test', '/admin/dashboard');
UPDATE public.profiles SET is_active = false WHERE role = 'tourist';
UPDATE public.admin_notifications SET read_at = now() WHERE title = 'Synthetic notification';
\echo 'expected denials are asserted by the PowerShell driver'

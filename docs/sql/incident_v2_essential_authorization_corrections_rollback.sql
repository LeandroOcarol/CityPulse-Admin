-- UI.3.6C.2B.14B rollback.
--
-- This safe rollback removes only the policies introduced by the correction
-- file. It intentionally does not restore direct user_locations writes,
-- anonymous RPC execution, the previous inactive-account behavior, or any
-- revoked Laravel infrastructure privileges. It cannot be used to bypass
-- committed Incident V2 evidence protections.

BEGIN;

DROP POLICY IF EXISTS citypulse_active_admin_notifications ON public.admin_notifications;
DROP POLICY IF EXISTS citypulse_active_admin_notification_watchers ON public.admin_notification_watchers;
DROP POLICY IF EXISTS citypulse_active_tourist_incident_insert ON public.incidents;
DROP POLICY IF EXISTS citypulse_active_tourist_incident_image_insert ON storage.objects;
DO $$
DECLARE table_name text;
BEGIN
    FOREACH table_name IN ARRAY ARRAY['crime_data','geofence_zones','incident_types','safety_alerts','safety_analytics','tourist_spots'] LOOP
        IF to_regclass('public.' || table_name) IS NOT NULL THEN
            EXECUTE format('DROP POLICY IF EXISTS citypulse_active_admin_%s_insert ON public.%I', table_name, table_name);
            EXECUTE format('DROP POLICY IF EXISTS citypulse_active_admin_%s_update ON public.%I', table_name, table_name);
            EXECUTE format('DROP POLICY IF EXISTS citypulse_active_admin_%s_delete ON public.%I', table_name, table_name);
        END IF;
    END LOOP;
END
$$;
DROP POLICY IF EXISTS citypulse_active_admin_incidents_update ON public.incidents;
DROP POLICY IF EXISTS citypulse_active_admin_incidents_delete ON public.incidents;

-- These are intentionally not GRANT statements. The pre-correction state is
-- not reconstructed because direct writes and anonymous execution were the
-- findings being corrected, and the revoked hosted client permissions must
-- remain revoked.

COMMIT;

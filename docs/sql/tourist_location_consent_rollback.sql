-- CityPulse Tourist Location Consent SAFE ROLLBACK
-- Prepared for local/staging use only. This rollback deliberately does not
-- restore non-consensual collection or direct table writes.

BEGIN;

-- Stop all consent/location RPC activity while preserving privacy enforcement.
REVOKE EXECUTE ON FUNCTION public.get_my_location_consent() FROM PUBLIC, anon, authenticated;
REVOKE EXECUTE ON FUNCTION public.set_my_location_consent(boolean, bigint) FROM PUBLIC, anon, authenticated;
REVOKE EXECUTE ON FUNCTION public.update_my_location(double precision, double precision, bigint)
FROM PUBLIC, anon, authenticated;
REVOKE EXECUTE ON FUNCTION public.get_tourist_density_by_zone()
FROM PUBLIC, anon, authenticated, citypulse_laravel_runtime;

-- Keep direct INSERT/UPDATE/DELETE/TRUNCATE restrictions in place.
REVOKE INSERT, UPDATE, DELETE, TRUNCATE
ON TABLE public.user_locations
FROM PUBLIC, anon, authenticated;
REVOKE TRUNCATE
ON TABLE public.profiles, public.user_locations
FROM PUBLIC, anon, authenticated;

-- Keep the consent-filtered runtime policy and consent-check function in place.
-- Do not drop tourist_location_consent: that would destroy the consent revision
-- state and could make a later restoration unsafe.

COMMIT;

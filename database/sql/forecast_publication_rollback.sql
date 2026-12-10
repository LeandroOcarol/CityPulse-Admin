-- NON-DESTRUCTIVE emergency disable. Preserve releases, predictions, and evidence.
BEGIN;
REVOKE EXECUTE ON FUNCTION public.get_destination_forecast_v1(text, date) FROM PUBLIC, anon, authenticated;
UPDATE public.forecast_releases
SET publication_status = 'withdrawn', withdrawn_at = now(), withdrawal_reason = 'Emergency publication disable', updated_at = now()
WHERE publication_status = 'published';
COMMIT;
-- Do not drop tables, delete predictions, remove the CCPO role, or revoke the
-- shared Supabase API key. Restore delivery only after a reviewed postflight.

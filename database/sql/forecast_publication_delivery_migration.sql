-- REVIEW ONLY. Do not execute against hosted Supabase without approval.
BEGIN;

CREATE TABLE IF NOT EXISTS public.forecast_releases (
    forecast_id uuid PRIMARY KEY,
    run_id uuid NOT NULL,
    model_version text NOT NULL,
    target_month date NOT NULL CHECK (target_month = date_trunc('month', target_month)::date),
    historical_input_cutoff date NOT NULL,
    issued_at timestamptz NOT NULL,
    valid_from date NOT NULL,
    valid_until date NOT NULL CHECK (valid_until >= valid_from),
    eligibility_status text NOT NULL CHECK (eligibility_status IN ('eligible','blocked','research_only')),
    approval_status text NOT NULL CHECK (approval_status IN ('pending_review','approved','rejected')),
    publication_status text NOT NULL CHECK (publication_status IN ('unpublished','published','withdrawn','superseded','expired')) DEFAULT 'unpublished',
    release_version integer NOT NULL CHECK (release_version > 0),
    evidence_fingerprint text NOT NULL CHECK (evidence_fingerprint ~ '^[0-9a-f]{64}$'),
    approved_by uuid,
    approved_at timestamptz,
    published_by uuid,
    published_at timestamptz,
    withdrawn_by uuid,
    withdrawn_at timestamptz,
    withdrawal_reason text,
    supersedes_forecast_id uuid REFERENCES public.forecast_releases(forecast_id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (target_month, release_version)
);

ALTER TABLE IF EXISTS public.forecast_releases
    ADD COLUMN IF NOT EXISTS source_mode text,
    ADD COLUMN IF NOT EXISTS baseline_artifact_sha256 text,
    ADD COLUMN IF NOT EXISTS evaluation_artifact_sha256 text,
    ADD COLUMN IF NOT EXISTS model_artifact_sha256 text,
    ADD COLUMN IF NOT EXISTS forecast_artifact_sha256 text,
    ADD COLUMN IF NOT EXISTS eligible_source_snapshot_fingerprint text,
    ADD COLUMN IF NOT EXISTS geographic_mapping_fingerprint text,
    ADD COLUMN IF NOT EXISTS classification_mapping_fingerprint text,
    ADD COLUMN IF NOT EXISTS feature_schema_version text,
    ADD COLUMN IF NOT EXISTS training_artifact_sha256 text,
    ADD COLUMN IF NOT EXISTS candidate_artifact_sha256 text,
    ADD COLUMN IF NOT EXISTS confusion_artifact_sha256 text,
    ADD COLUMN IF NOT EXISTS prediction_csv_artifact_sha256 text,
    ADD COLUMN IF NOT EXISTS generation_completed_at timestamptz,
    ADD COLUMN IF NOT EXISTS registry_sync_status text NOT NULL DEFAULT 'pending',
    ADD COLUMN IF NOT EXISTS geographic_mapping_version text NOT NULL DEFAULT '';
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM public.forecast_releases WHERE source_mode IS NULL OR source_mode NOT IN ('operational','research')) THEN
        RAISE EXCEPTION 'Existing forecast releases require an explicit compatible source_mode before publication is enabled';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid = 'public.forecast_releases'::regclass AND conname = 'forecast_release_source_mode_ck') THEN
        ALTER TABLE public.forecast_releases ADD CONSTRAINT forecast_release_source_mode_ck CHECK (source_mode IN ('operational','research'));
    END IF;
END $$;
ALTER TABLE public.forecast_releases ALTER COLUMN source_mode SET NOT NULL;

CREATE TABLE IF NOT EXISTS public.forecast_release_predictions (
    forecast_id uuid NOT NULL REFERENCES public.forecast_releases(forecast_id) ON DELETE RESTRICT,
    geographic_identifier text NOT NULL,
    geographic_area text NOT NULL,
    predicted_risk_level text NOT NULL CHECK (predicted_risk_level IN ('Low','Medium','High')),
    PRIMARY KEY (forecast_id, geographic_identifier)
);

CREATE TABLE IF NOT EXISTS public.forecast_destination_mappings (
    destination_id text PRIMARY KEY,
    geographic_identifier text NOT NULL,
    mapping_version text NOT NULL,
    evidence_reference text NOT NULL,
    verified_by uuid NOT NULL,
    verified_at timestamptz NOT NULL,
    active boolean NOT NULL DEFAULT true
);

CREATE UNIQUE INDEX IF NOT EXISTS one_published_forecast_per_target
    ON public.forecast_releases (target_month) WHERE publication_status = 'published';
CREATE INDEX IF NOT EXISTS forecast_release_validity_idx
    ON public.forecast_releases (publication_status, valid_from, valid_until);

ALTER TABLE public.forecast_releases ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.forecast_release_predictions ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.forecast_destination_mappings ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON public.forecast_releases, public.forecast_release_predictions, public.forecast_destination_mappings FROM PUBLIC, anon, authenticated;

-- The delivery RPC exposes only currently valid published forecasts and is
-- intentionally backed by auth.uid()-checked mappings at the RPC boundary.
DROP VIEW IF EXISTS public.forecast_delivery_app;
CREATE OR REPLACE FUNCTION public.get_destination_forecast_v1(p_destination_id text, p_target_month date DEFAULT NULL)
RETURNS TABLE(
    contract_version text, availability_status text, release_id uuid,
    publication_version integer, destination_id text, geographic_identifier text,
    geographic_area text, predicted_risk_level text, target_month date,
    historical_input_cutoff date, model_version text, issued_at timestamptz,
    valid_from date, valid_until date, published_at timestamptz
)
LANGUAGE plpgsql STABLE SECURITY DEFINER
SET search_path = pg_catalog, public
AS $$
DECLARE now_manila timestamp := now() AT TIME ZONE 'Asia/Manila';
        today_manila date := now_manila::date;
BEGIN
    IF auth.uid() IS NULL OR public.is_active_tourist() IS DISTINCT FROM TRUE THEN
        RAISE EXCEPTION 'Active tourist authorization is required' USING ERRCODE = '42501';
    END IF;
    RETURN QUERY
    SELECT 'v1'::text, 'available'::text, r.forecast_id, r.release_version,
           m.destination_id, p.geographic_identifier, p.geographic_area,
           p.predicted_risk_level, r.target_month, r.historical_input_cutoff,
           r.model_version, r.issued_at, r.valid_from, r.valid_until, r.published_at
      FROM public.forecast_destination_mappings m
      JOIN public.forecast_release_predictions p ON p.geographic_identifier = m.geographic_identifier
      JOIN public.forecast_releases r ON r.forecast_id = p.forecast_id
     WHERE m.destination_id = p_destination_id AND m.active = true
       AND r.source_mode = 'operational' AND r.eligibility_status = 'eligible'
       AND r.approval_status = 'approved' AND r.publication_status = 'published'
        AND r.target_month = date_trunc('month', today_manila::timestamp)::date
        AND (p_target_month IS NULL OR date_trunc('month', p_target_month::timestamp)::date = date_trunc('month', today_manila::timestamp)::date)
        AND r.issued_at <= now()
        AND r.published_at IS NOT NULL AND r.published_at <= now()
        AND r.valid_from >= r.target_month
       AND r.valid_from <= today_manila AND r.valid_until >= today_manila
        AND r.valid_until <= (r.target_month + interval '1 month - 1 day')::date
        AND r.valid_from >= (r.published_at AT TIME ZONE 'Asia/Manila')::date
       AND r.geographic_mapping_version = m.mapping_version
     ORDER BY r.target_month DESC, r.release_version DESC LIMIT 1;
    IF NOT FOUND THEN
        RETURN QUERY SELECT 'v1'::text, 'unavailable'::text, NULL::uuid, NULL::integer,
            p_destination_id, NULL::text, NULL::text, NULL::text, NULL::date,
            NULL::date, NULL::text, NULL::timestamptz, NULL::date, NULL::date, NULL::timestamptz;
    END IF;
END;
$$;

REVOKE ALL ON FUNCTION public.get_destination_forecast_v1(text, date) FROM PUBLIC, anon;
GRANT EXECUTE ON FUNCTION public.get_destination_forecast_v1(text, date) TO authenticated;

-- Review required: grant only the local Admin runtime and the authenticated
-- delivery boundary after confirming the existing auth/RLS contract.
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'citypulse_laravel_runtime') THEN
        RAISE EXCEPTION 'citypulse_laravel_runtime must exist before publication migration';
    END IF;
    EXECUTE 'GRANT SELECT, INSERT, UPDATE ON public.forecast_releases TO citypulse_laravel_runtime';
    EXECUTE 'GRANT SELECT, INSERT ON public.forecast_release_predictions TO citypulse_laravel_runtime';
    EXECUTE 'GRANT SELECT ON public.forecast_destination_mappings TO citypulse_laravel_runtime';
    EXECUTE 'DROP POLICY IF EXISTS forecast_releases_runtime ON public.forecast_releases';
    EXECUTE 'CREATE POLICY forecast_releases_runtime ON public.forecast_releases FOR ALL TO citypulse_laravel_runtime USING (true) WITH CHECK (true)';
    EXECUTE 'DROP POLICY IF EXISTS forecast_predictions_runtime ON public.forecast_release_predictions';
    EXECUTE 'CREATE POLICY forecast_predictions_runtime ON public.forecast_release_predictions FOR INSERT TO citypulse_laravel_runtime WITH CHECK (true)';
    EXECUTE 'DROP POLICY IF EXISTS forecast_predictions_read_runtime ON public.forecast_release_predictions';
    EXECUTE 'CREATE POLICY forecast_predictions_read_runtime ON public.forecast_release_predictions FOR SELECT TO citypulse_laravel_runtime USING (true)';
    EXECUTE 'DROP POLICY IF EXISTS forecast_mappings_runtime ON public.forecast_destination_mappings';
    EXECUTE 'CREATE POLICY forecast_mappings_runtime ON public.forecast_destination_mappings FOR SELECT TO citypulse_laravel_runtime USING (true)';
END $$;

COMMIT;

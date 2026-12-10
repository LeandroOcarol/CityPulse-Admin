-- REVIEW REQUIRED. Do not execute against hosted Supabase without explicit approval.
-- Sensitive model and forecast artifacts remain in private local storage.
BEGIN;

CREATE TABLE IF NOT EXISTS public.monthly_predictive_runs (
    id uuid PRIMARY KEY,
    run_type text NOT NULL CHECK (run_type IN ('research_evaluation','monthly_forecast')),
    status text NOT NULL CHECK (status IN ('queued','running','completed','failed','cancelled')),
    historical_input_cutoff date NOT NULL,
    target_month date NOT NULL,
    input_fingerprint text NOT NULL CHECK (input_fingerprint ~ '^[0-9a-f]{64}$'),
    model_version text,
    artifact_path text,
    artifact_sha256 text,
    diagnostics text,
    started_at timestamptz,
    completed_at timestamptz,
    created_by uuid NOT NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (id, target_month)
);

CREATE TABLE IF NOT EXISTS public.monthly_forecast_versions (
    id uuid PRIMARY KEY,
    run_id uuid NOT NULL REFERENCES public.monthly_predictive_runs(id),
    target_month date NOT NULL,
    historical_input_cutoff date NOT NULL,
    model_version text NOT NULL,
    forecast_artifact_path text NOT NULL,
    forecast_artifact_sha256 text NOT NULL CHECK (forecast_artifact_sha256 ~ '^[0-9a-f]{64}$'),
    evaluation_artifact_path text,
    review_status text NOT NULL CHECK (review_status IN ('research_only','pending_review','approved','rejected','superseded')),
    operational_eligibility text NOT NULL CHECK (operational_eligibility IN ('blocked','research_only','eligible')),
    eligibility_reason text NOT NULL,
    issued_at timestamptz NOT NULL,
    published_at timestamptz,
    supersedes_id uuid REFERENCES public.monthly_forecast_versions(id),
    created_by uuid NOT NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS monthly_predictive_runs_target_idx ON public.monthly_predictive_runs (target_month, created_at DESC);
CREATE INDEX IF NOT EXISTS monthly_forecast_versions_target_idx ON public.monthly_forecast_versions (target_month, created_at DESC);

ALTER TABLE public.monthly_predictive_runs ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.monthly_forecast_versions ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON public.monthly_predictive_runs, public.monthly_forecast_versions FROM PUBLIC, anon, authenticated;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'citypulse_laravel_runtime') THEN
        RAISE EXCEPTION 'citypulse_laravel_runtime must exist before the predictive metadata migration';
    END IF;
    EXECUTE 'GRANT SELECT, INSERT, UPDATE ON public.monthly_predictive_runs, public.monthly_forecast_versions TO citypulse_laravel_runtime';
END
$$;

DROP POLICY IF EXISTS monthly_predictive_runs_admin_runtime ON public.monthly_predictive_runs;
CREATE POLICY monthly_predictive_runs_admin_runtime ON public.monthly_predictive_runs
    FOR ALL TO citypulse_laravel_runtime USING (current_user = 'citypulse_laravel_runtime') WITH CHECK (current_user = 'citypulse_laravel_runtime');
DROP POLICY IF EXISTS monthly_forecast_versions_admin_runtime ON public.monthly_forecast_versions;
CREATE POLICY monthly_forecast_versions_admin_runtime ON public.monthly_forecast_versions
    FOR ALL TO citypulse_laravel_runtime USING (current_user = 'citypulse_laravel_runtime') WITH CHECK (current_user = 'citypulse_laravel_runtime');

COMMIT;

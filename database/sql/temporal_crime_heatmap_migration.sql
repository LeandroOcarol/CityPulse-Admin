-- REVIEW ONLY. Do not execute against hosted Supabase without approval.
BEGIN;
CREATE TABLE IF NOT EXISTS public.temporal_heatmap_releases (
    release_id uuid PRIMARY KEY,
    requested_period text NOT NULL CHECK (requested_period IN ('all','latest_complete_month','last_3_complete_months','last_6_complete_months')),
    resolved_period_start date NOT NULL,
    resolved_period_end date NOT NULL CHECK (resolved_period_end >= resolved_period_start),
    historical_input_cutoff date NOT NULL,
    source_mode text NOT NULL CHECK (source_mode IN ('research','operational')),
    coverage_status text NOT NULL,
    spatial_coverage_status text NOT NULL,
    aggregation_methodology_version text NOT NULL,
    publication_status text NOT NULL CHECK (publication_status IN ('generated','published','withdrawn','superseded','expired')) DEFAULT 'generated',
    publication_version integer NOT NULL CHECK (publication_version > 0),
    generated_at timestamptz NOT NULL,
    published_at timestamptz,
    withdrawn_at timestamptz,
    withdrawal_reason text,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);
ALTER TABLE IF EXISTS public.temporal_heatmap_releases
    ADD COLUMN IF NOT EXISTS source_snapshot_fingerprint text,
    ADD COLUMN IF NOT EXISTS coverage_evidence_reference text,
    ADD COLUMN IF NOT EXISTS spatial_eligibility_evidence_reference text,
    ADD COLUMN IF NOT EXISTS publication_batch_id uuid,
    ADD COLUMN IF NOT EXISTS reviewed_by uuid,
    ADD COLUMN IF NOT EXISTS reviewing_admin_at timestamptz,
    ADD COLUMN IF NOT EXISTS published_by uuid,
    ADD COLUMN IF NOT EXISTS valid_from date,
    ADD COLUMN IF NOT EXISTS valid_until date,
    ADD COLUMN IF NOT EXISTS methodology_evidence_fingerprint text;
CREATE TABLE IF NOT EXISTS public.temporal_heatmap_release_cells (
    release_id uuid NOT NULL REFERENCES public.temporal_heatmap_releases(release_id) ON DELETE RESTRICT,
    grid_x integer NOT NULL,
    grid_y integer NOT NULL,
    latitude numeric NOT NULL,
    longitude numeric NOT NULL,
    incident_count integer NOT NULL CHECK (incident_count >= 5),
    concentration_class text NOT NULL CHECK (concentration_class IN ('Lower concentration','Moderate concentration','High concentration')),
    PRIMARY KEY (release_id, grid_x, grid_y)
);
CREATE INDEX IF NOT EXISTS temporal_heatmap_release_lookup ON public.temporal_heatmap_releases (requested_period, publication_status, resolved_period_end DESC);
CREATE UNIQUE INDEX IF NOT EXISTS temporal_heatmap_release_version_unique ON public.temporal_heatmap_releases (requested_period, publication_version);
CREATE UNIQUE INDEX IF NOT EXISTS temporal_heatmap_one_published_period ON public.temporal_heatmap_releases (requested_period) WHERE publication_status = 'published';
ALTER TABLE public.temporal_heatmap_releases ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.temporal_heatmap_release_cells ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON public.temporal_heatmap_releases, public.temporal_heatmap_release_cells FROM PUBLIC, anon, authenticated;
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'citypulse_laravel_runtime') THEN
        EXECUTE 'GRANT SELECT, INSERT, UPDATE ON public.temporal_heatmap_releases TO citypulse_laravel_runtime';
        EXECUTE 'GRANT SELECT, INSERT ON public.temporal_heatmap_release_cells TO citypulse_laravel_runtime';
        EXECUTE 'DROP POLICY IF EXISTS temporal_heatmap_runtime ON public.temporal_heatmap_releases';
        EXECUTE 'CREATE POLICY temporal_heatmap_runtime ON public.temporal_heatmap_releases FOR ALL TO citypulse_laravel_runtime USING (true) WITH CHECK (true)';
        EXECUTE 'DROP POLICY IF EXISTS temporal_heatmap_cells_runtime ON public.temporal_heatmap_release_cells';
        EXECUTE 'CREATE POLICY temporal_heatmap_cells_runtime ON public.temporal_heatmap_release_cells FOR ALL TO citypulse_laravel_runtime USING (true) WITH CHECK (true)';
    END IF;
END $$;

-- PostgreSQL cannot change a function's OUT/return-table definition with
-- CREATE OR REPLACE FUNCTION. Replace only the routine so the persisted
-- release and cell tables remain untouched during an approved migration.
DROP FUNCTION IF EXISTS public.get_temporal_heatmap_v1(text, date);

CREATE OR REPLACE FUNCTION public.get_temporal_heatmap_v1(p_requested_period text, p_as_of date DEFAULT NULL)
RETURNS TABLE(contract_version text, availability_status text, release_id uuid, publication_version integer, publication_batch_id uuid, requested_period text, resolved_start date, resolved_end date, historical_input_cutoff date, source_mode text, aggregation_methodology_version text, generated_at timestamptz, published_at timestamptz, valid_from date, valid_until date, grid_x integer, grid_y integer, latitude numeric, longitude numeric, incident_count integer, concentration_class text)
LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = pg_catalog, public AS $$
DECLARE today_manila date := (now() AT TIME ZONE 'Asia/Manila')::date;
BEGIN
    IF auth.uid() IS NULL OR public.is_active_tourist() IS DISTINCT FROM TRUE THEN RAISE EXCEPTION 'Active tourist authorization is required' USING ERRCODE = '42501'; END IF;
    RETURN QUERY SELECT 'v1', 'available', r.release_id, r.publication_version, r.publication_batch_id, r.requested_period, r.resolved_period_start, r.resolved_period_end, r.historical_input_cutoff, r.source_mode, r.aggregation_methodology_version, r.generated_at, r.published_at, r.valid_from, r.valid_until, c.grid_x, c.grid_y, c.latitude, c.longitude, c.incident_count, c.concentration_class
      FROM public.temporal_heatmap_releases r JOIN public.temporal_heatmap_release_cells c ON c.release_id = r.release_id
     WHERE r.requested_period = p_requested_period
       AND r.publication_status = 'published'
       AND r.source_mode = 'operational'
       AND r.coverage_status = 'complete'
       AND r.spatial_coverage_status = 'verified_boundary_and_coordinate_records'
       AND r.publication_batch_id IS NOT NULL
       AND r.reviewed_by IS NOT NULL
       AND r.reviewing_admin_at IS NOT NULL
       AND r.methodology_evidence_fingerprint IS NOT NULL
       AND r.generated_at <= now()
       AND r.published_at IS NOT NULL
       AND r.published_at <= now()
       AND r.valid_from <= today_manila
       AND r.valid_until >= today_manila
     ORDER BY r.publication_version DESC LIMIT 1000;
    IF NOT FOUND THEN RETURN QUERY SELECT 'v1','unavailable',NULL::uuid,NULL::integer,NULL::uuid,p_requested_period,NULL::date,NULL::date,NULL::date,NULL::text,NULL::text,NULL::timestamptz,NULL::timestamptz,NULL::date,NULL::date,NULL::integer,NULL::integer,NULL::numeric,NULL::numeric,NULL::integer,NULL::text; END IF;
END; $$;
REVOKE ALL ON FUNCTION public.get_temporal_heatmap_v1(text, date) FROM PUBLIC, anon;
GRANT EXECUTE ON FUNCTION public.get_temporal_heatmap_v1(text, date) TO authenticated;
COMMIT;

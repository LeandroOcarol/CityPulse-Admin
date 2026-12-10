    -- REVIEW REQUIRED. Do not execute against hosted Supabase without explicit approval.
    -- Prepared for the trusted local Admin runtime and future institutional import.
    BEGIN;

    ALTER TABLE public.ccpo_dataset_submissions
        ADD COLUMN IF NOT EXISTS coverage_confirmed boolean NOT NULL DEFAULT false,
        ADD COLUMN IF NOT EXISTS coverage_confirmed_by uuid,
        ADD COLUMN IF NOT EXISTS coverage_confirmed_at timestamptz,
        ADD COLUMN IF NOT EXISTS processing_artifact_path text,
        ADD COLUMN IF NOT EXISTS processing_run_id uuid,
        ADD COLUMN IF NOT EXISTS processing_summary jsonb NOT NULL DEFAULT '{}'::jsonb,
        ADD COLUMN IF NOT EXISTS import_batch_id uuid,
        ADD COLUMN IF NOT EXISTS imported_by uuid,
        ADD COLUMN IF NOT EXISTS imported_at timestamptz,
        ADD COLUMN IF NOT EXISTS import_summary jsonb NOT NULL DEFAULT '{}'::jsonb;
    ALTER TABLE public.ccpo_dataset_submissions
        ADD COLUMN IF NOT EXISTS processing_artifact_sha256 text CHECK (processing_artifact_sha256 IS NULL OR processing_artifact_sha256 ~ '^[0-9a-f]{64}$');

    CREATE TABLE IF NOT EXISTS public.historical_import_records (
        id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
        source_record_key text NOT NULL UNIQUE,
        submission_id uuid NOT NULL REFERENCES public.ccpo_dataset_submissions(id),
        import_batch_id uuid NOT NULL,
        crime_id bigint NOT NULL,
        source_organization text NOT NULL,
        content_fingerprint text NOT NULL CHECK (content_fingerprint ~ '^[0-9a-f]{64}$'),
        canonical_area text NOT NULL,
        geographic_identifier text,
        coordinate_eligible boolean NOT NULL DEFAULT false,
        processing_version text NOT NULL,
        imported_by uuid NOT NULL,
        created_at timestamptz NOT NULL DEFAULT now(),
        updated_at timestamptz NOT NULL DEFAULT now()
    );

    CREATE TABLE IF NOT EXISTS public.historical_month_coverage (
        month_start date PRIMARY KEY,
        status text NOT NULL CHECK (status IN ('missing','received','incomplete','validated','imported_complete','imported_unconfirmed','corrected','superseded')),
        submission_id uuid REFERENCES public.ccpo_dataset_submissions(id),
        confirmed_complete boolean NOT NULL DEFAULT false,
        submitted_record_count integer NOT NULL DEFAULT 0 CHECK (submitted_record_count >= 0),
        valid_record_count integer NOT NULL DEFAULT 0 CHECK (valid_record_count >= 0),
        observed_record_count integer NOT NULL DEFAULT 0 CHECK (observed_record_count >= 0),
        imported_record_count integer NOT NULL DEFAULT 0 CHECK (imported_record_count >= 0),
        duplicate_record_count integer NOT NULL DEFAULT 0 CHECK (duplicate_record_count >= 0),
        conflict_record_count integer NOT NULL DEFAULT 0 CHECK (conflict_record_count >= 0),
        last_updated_by uuid,
        created_at timestamptz NOT NULL DEFAULT now(),
        updated_at timestamptz NOT NULL DEFAULT now()
    );

    -- Existing installations may have the table without the newer integrity fields.
    -- Reconcile only the additive columns; never rewrite existing coverage rows.
    ALTER TABLE IF EXISTS public.historical_month_coverage
        ADD COLUMN IF NOT EXISTS geographic_coverage_confirmed boolean NOT NULL DEFAULT false,
        ADD COLUMN IF NOT EXISTS geographic_coverage_version text,
        ADD COLUMN IF NOT EXISTS submitted_record_count integer NOT NULL DEFAULT 0,
        ADD COLUMN IF NOT EXISTS valid_record_count integer NOT NULL DEFAULT 0,
        ADD COLUMN IF NOT EXISTS observed_record_count integer NOT NULL DEFAULT 0,
        ADD COLUMN IF NOT EXISTS imported_record_count integer NOT NULL DEFAULT 0,
        ADD COLUMN IF NOT EXISTS duplicate_record_count integer NOT NULL DEFAULT 0,
        ADD COLUMN IF NOT EXISTS conflict_record_count integer NOT NULL DEFAULT 0;
    ALTER TABLE IF EXISTS public.historical_month_coverage
        ADD COLUMN IF NOT EXISTS coverage_evidence_reference text,
        ADD COLUMN IF NOT EXISTS geographic_coverage_confirmed_by uuid,
        ADD COLUMN IF NOT EXISTS geographic_coverage_confirmed_at timestamptz;
    ALTER TABLE IF EXISTS public.historical_month_coverage
        ADD COLUMN IF NOT EXISTS zero_reporting_confirmed boolean NOT NULL DEFAULT false,
        ADD COLUMN IF NOT EXISTS zero_reporting_source_organization text,
        ADD COLUMN IF NOT EXISTS zero_reporting_submission_identifier text,
        ADD COLUMN IF NOT EXISTS zero_reporting_confirmed_by uuid,
        ADD COLUMN IF NOT EXISTS zero_reporting_confirmed_at timestamptz,
        ADD COLUMN IF NOT EXISTS zero_reporting_notes text;

    CREATE TABLE IF NOT EXISTS public.historical_coverage_baselines (
        baseline_key text PRIMARY KEY,
        coverage_type text NOT NULL CHECK (coverage_type IN ('research','operational')),
        coverage_start date NOT NULL,
        coverage_end date NOT NULL,
        source_record_count integer NOT NULL CHECK (source_record_count >= 0),
        geographic_area_count integer NOT NULL CHECK (geographic_area_count >= 0),
        feature_dataset_fingerprint text,
        baseline_artifact_sha256 text CHECK (baseline_artifact_sha256 IS NULL OR baseline_artifact_sha256 ~ '^[0-9a-f]{64}$'),
        geographic_mapping_fingerprint text,
        classification_mapping_fingerprint text,
        feature_methodology_version text,
        verified_by uuid,
        verified_at timestamptz,
        verified boolean NOT NULL DEFAULT false,
        evidence_reference text NOT NULL,
        created_at timestamptz NOT NULL DEFAULT now(),
        updated_at timestamptz NOT NULL DEFAULT now(),
        CHECK (coverage_end >= coverage_start)
    );

    CREATE INDEX IF NOT EXISTS historical_import_records_submission_idx ON public.historical_import_records (submission_id);
    CREATE INDEX IF NOT EXISTS historical_import_records_batch_idx ON public.historical_import_records (import_batch_id);
    CREATE INDEX IF NOT EXISTS historical_month_coverage_status_idx ON public.historical_month_coverage (status, month_start);
    CREATE INDEX IF NOT EXISTS crime_data_crime_date_idx ON public.crime_data (crime_date);

    ALTER TABLE public.historical_import_records
        ADD COLUMN IF NOT EXISTS content_fingerprint text,
        ADD COLUMN IF NOT EXISTS canonical_area text,
        ADD COLUMN IF NOT EXISTS geographic_identifier text,
        ADD COLUMN IF NOT EXISTS coordinate_eligible boolean DEFAULT false;
    DO $$
    BEGIN
        IF EXISTS (SELECT 1 FROM public.historical_import_records WHERE content_fingerprint IS NULL OR canonical_area IS NULL) THEN
            RAISE EXCEPTION 'Existing historical_import_records require reviewed fingerprint and geographic backfill before import activation';
        END IF;
    END
    $$;
    ALTER TABLE public.historical_import_records ALTER COLUMN content_fingerprint SET NOT NULL;
    ALTER TABLE public.historical_import_records ALTER COLUMN canonical_area SET NOT NULL;

    -- Explicit mappings keep barangay identity independent from tourist/risk
    -- geofences. Rows must be reviewed and populated from authoritative source
    -- material before operational imports are enabled.
    CREATE TABLE IF NOT EXISTS public.historical_area_mappings (
        id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
        source_organization text NOT NULL,
        raw_area text NOT NULL,
        canonical_area text NOT NULL,
        geographic_identifier text,
        zone_id bigint,
        coordinate_eligible boolean NOT NULL DEFAULT false,
        created_at timestamptz NOT NULL DEFAULT now(),
        updated_at timestamptz NOT NULL DEFAULT now(),
        UNIQUE (source_organization, raw_area)
    );

    CREATE TABLE IF NOT EXISTS public.historical_classification_mappings (
        id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
        raw_classification text NOT NULL UNIQUE,
        canonical_classification text NOT NULL,
        incident_type_id bigint NOT NULL,
        severity text NOT NULL,
        created_at timestamptz NOT NULL DEFAULT now(),
        updated_at timestamptz NOT NULL DEFAULT now()
    );

    CREATE TABLE IF NOT EXISTS public.historical_source_organizations (
        organization_key text PRIMARY KEY,
        display_name text NOT NULL UNIQUE,
        active boolean NOT NULL DEFAULT true,
        created_at timestamptz NOT NULL DEFAULT now(),
        updated_at timestamptz NOT NULL DEFAULT now()
    );

    ALTER TABLE public.historical_import_records ENABLE ROW LEVEL SECURITY;
    ALTER TABLE public.historical_month_coverage ENABLE ROW LEVEL SECURITY;
    ALTER TABLE public.historical_coverage_baselines ENABLE ROW LEVEL SECURITY;
    ALTER TABLE public.historical_area_mappings ENABLE ROW LEVEL SECURITY;
    ALTER TABLE public.historical_classification_mappings ENABLE ROW LEVEL SECURITY;
    ALTER TABLE public.historical_source_organizations ENABLE ROW LEVEL SECURITY;

    DROP POLICY IF EXISTS historical_import_records_admin_runtime ON public.historical_import_records;
    CREATE POLICY historical_import_records_admin_runtime ON public.historical_import_records
        FOR ALL TO citypulse_laravel_runtime USING (current_user = 'citypulse_laravel_runtime') WITH CHECK (current_user = 'citypulse_laravel_runtime');
    DROP POLICY IF EXISTS historical_month_coverage_admin_runtime ON public.historical_month_coverage;
    CREATE POLICY historical_month_coverage_admin_runtime ON public.historical_month_coverage
        FOR ALL TO citypulse_laravel_runtime USING (current_user = 'citypulse_laravel_runtime') WITH CHECK (current_user = 'citypulse_laravel_runtime');
    DROP POLICY IF EXISTS historical_coverage_baselines_admin_runtime ON public.historical_coverage_baselines;
    CREATE POLICY historical_coverage_baselines_admin_runtime ON public.historical_coverage_baselines
        FOR ALL TO citypulse_laravel_runtime USING (current_user = 'citypulse_laravel_runtime') WITH CHECK (current_user = 'citypulse_laravel_runtime');
    DROP POLICY IF EXISTS historical_area_mappings_admin_runtime ON public.historical_area_mappings;
    CREATE POLICY historical_area_mappings_admin_runtime ON public.historical_area_mappings
        FOR ALL TO citypulse_laravel_runtime USING (current_user = 'citypulse_laravel_runtime') WITH CHECK (current_user = 'citypulse_laravel_runtime');
    DROP POLICY IF EXISTS historical_classification_mappings_admin_runtime ON public.historical_classification_mappings;
    CREATE POLICY historical_classification_mappings_admin_runtime ON public.historical_classification_mappings
        FOR ALL TO citypulse_laravel_runtime USING (current_user = 'citypulse_laravel_runtime') WITH CHECK (current_user = 'citypulse_laravel_runtime');
    DROP POLICY IF EXISTS historical_source_organizations_admin_runtime ON public.historical_source_organizations;
    CREATE POLICY historical_source_organizations_admin_runtime ON public.historical_source_organizations
        FOR ALL TO citypulse_laravel_runtime USING (current_user = 'citypulse_laravel_runtime') WITH CHECK (current_user = 'citypulse_laravel_runtime');

    REVOKE ALL ON public.historical_area_mappings, public.historical_classification_mappings, public.historical_source_organizations FROM PUBLIC, anon, authenticated;

    REVOKE ALL ON public.historical_import_records, public.historical_month_coverage, public.historical_coverage_baselines FROM PUBLIC, anon, authenticated;
    DO $$
    BEGIN
        IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'citypulse_laravel_runtime') THEN
            EXECUTE 'GRANT SELECT, INSERT, UPDATE ON public.historical_import_records TO citypulse_laravel_runtime';
            EXECUTE 'GRANT SELECT, INSERT, UPDATE ON public.historical_month_coverage TO citypulse_laravel_runtime';
            EXECUTE 'GRANT SELECT, INSERT, UPDATE ON public.historical_coverage_baselines TO citypulse_laravel_runtime';
            EXECUTE 'GRANT USAGE, SELECT ON SEQUENCE public.historical_import_records_id_seq TO citypulse_laravel_runtime';
            EXECUTE 'GRANT USAGE, SELECT ON SEQUENCE public.historical_area_mappings_id_seq TO citypulse_laravel_runtime';
            EXECUTE 'GRANT USAGE, SELECT ON SEQUENCE public.historical_classification_mappings_id_seq TO citypulse_laravel_runtime';
            EXECUTE 'GRANT SELECT ON public.historical_area_mappings, public.historical_classification_mappings TO citypulse_laravel_runtime';
            EXECUTE 'GRANT SELECT ON public.historical_source_organizations TO citypulse_laravel_runtime';
        END IF;
    END
    $$;

    COMMIT;

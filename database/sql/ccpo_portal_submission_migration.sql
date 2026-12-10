-- REVIEW REQUIRED. Do not execute against hosted Supabase without approval.
-- CCPO uses authenticated Supabase JWTs. No direct CCPO PostgreSQL role is used.
BEGIN;

CREATE TABLE IF NOT EXISTS public.ccpo_dataset_submissions (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    submitted_by uuid NOT NULL REFERENCES auth.users(id),
    source_organization text NOT NULL,
    original_filename text NOT NULL,
    storage_path text NOT NULL,
    file_format text NOT NULL,
    file_size_bytes bigint NOT NULL,
    artifact_sha256 text NOT NULL,
    source_type text NOT NULL DEFAULT 'ccpo_institutional_submission',
    status text NOT NULL DEFAULT 'received',
    declared_coverage_start date,
    declared_coverage_end date,
    validation_status text NOT NULL DEFAULT 'pending',
    review_status text NOT NULL DEFAULT 'pending_review',
    import_status text NOT NULL DEFAULT 'not_imported',
    processing_status text NOT NULL DEFAULT 'not_started',
    validation_summary jsonb NOT NULL DEFAULT '{}'::jsonb,
    failure_reason text,
    reviewed_by uuid REFERENCES auth.users(id),
    reviewed_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT ccpo_submission_format_check CHECK (file_format IN ('csv', 'xlsx')),
    CONSTRAINT ccpo_submission_size_check CHECK (file_size_bytes > 0 AND file_size_bytes <= 52428800),
    CONSTRAINT ccpo_submission_hash_check CHECK (artifact_sha256 ~ '^[0-9a-f]{64}$'),
    CONSTRAINT ccpo_submission_source_check CHECK (source_type IN ('ccpo_institutional_submission', 'admin_local_staging') AND length(btrim(source_organization)) BETWEEN 2 AND 120),
    CONSTRAINT ccpo_submission_coverage_check CHECK (declared_coverage_end IS NULL OR declared_coverage_start IS NULL OR declared_coverage_end >= declared_coverage_start),
    CONSTRAINT ccpo_submission_status_check CHECK (status IN ('received','validating','validated','validation_failed','ready_for_import','pending_review','approved','rejected','discarded','import_completed','import_failed','processing_completed','processing_failed')),
    CONSTRAINT ccpo_submission_validation_check CHECK (validation_status IN ('pending','completed','failed','validation_failed','ready_for_import')),
    CONSTRAINT ccpo_submission_review_check CHECK (review_status IN ('pending_review','approved','rejected') AND ((review_status = 'pending_review' AND reviewed_by IS NULL AND reviewed_at IS NULL) OR (review_status <> 'pending_review' AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL))),
    CONSTRAINT ccpo_submission_import_check CHECK (import_status IN ('not_imported','completed','failed')),
    CONSTRAINT ccpo_submission_processing_check CHECK (processing_status IN ('not_started','queued','completed','failed')),
    CONSTRAINT ccpo_submission_storage_path_unique UNIQUE (storage_path),
    CONSTRAINT ccpo_submission_artifact_unique UNIQUE (submitted_by, artifact_sha256)
);

ALTER TABLE public.ccpo_dataset_submissions ADD COLUMN IF NOT EXISTS file_format text;
ALTER TABLE public.ccpo_dataset_submissions ADD COLUMN IF NOT EXISTS file_size_bytes bigint;
ALTER TABLE public.ccpo_dataset_submissions DROP CONSTRAINT IF EXISTS ccpo_submission_artifact_unique;
ALTER TABLE public.ccpo_dataset_submissions ADD CONSTRAINT ccpo_submission_artifact_unique UNIQUE (submitted_by, artifact_sha256);

DO $$
DECLARE required_column text;
BEGIN
    FOREACH required_column IN ARRAY ARRAY['file_format','file_size_bytes','storage_path','artifact_sha256','submitted_by','source_organization'] LOOP
        IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'ccpo_dataset_submissions' AND column_name = required_column) THEN
            RAISE EXCEPTION 'Existing ccpo_dataset_submissions is incompatible; missing column %', required_column;
        END IF;
    END LOOP;
    IF EXISTS (SELECT 1 FROM public.ccpo_dataset_submissions WHERE file_format IS NULL OR file_size_bytes IS NULL) THEN
        RAISE EXCEPTION 'Existing submissions require reviewed file_format and file_size_bytes backfill before this migration';
    END IF;
    IF EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'ccpo_dataset_submissions' AND column_name = 'file_size_bytes' AND data_type <> 'bigint') THEN
        RAISE EXCEPTION 'Existing ccpo_dataset_submissions.file_size_bytes has an incompatible type';
    END IF;
END
$$;

DO $$
DECLARE constraint_name text;
BEGIN
    FOREACH constraint_name IN ARRAY ARRAY['ccpo_submission_format_check','ccpo_submission_size_check','ccpo_submission_hash_check','ccpo_submission_source_check','ccpo_submission_coverage_check','ccpo_submission_status_check','ccpo_submission_validation_check','ccpo_submission_review_check','ccpo_submission_import_check','ccpo_submission_processing_check','ccpo_submission_storage_path_unique','ccpo_submission_artifact_unique'] LOOP
        IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid = 'public.ccpo_dataset_submissions'::regclass AND conname = constraint_name) THEN
            RAISE EXCEPTION 'Existing ccpo_dataset_submissions is incompatible; missing constraint %', constraint_name;
        END IF;
    END LOOP;
END
$$;

ALTER TABLE public.ccpo_dataset_submissions ENABLE ROW LEVEL SECURITY;

DROP POLICY IF EXISTS ccpo_dataset_submissions_select_own ON public.ccpo_dataset_submissions;
CREATE POLICY ccpo_dataset_submissions_select_own ON public.ccpo_dataset_submissions FOR SELECT TO authenticated
USING (public.is_active_ccpo() AND submitted_by = auth.uid());

DROP POLICY IF EXISTS ccpo_dataset_submissions_insert_own ON public.ccpo_dataset_submissions;
CREATE POLICY ccpo_dataset_submissions_insert_own ON public.ccpo_dataset_submissions FOR INSERT TO authenticated
WITH CHECK (public.is_active_ccpo() AND submitted_by = auth.uid() AND source_type = 'ccpo_institutional_submission' AND public.ccpo_submission_object_owned(storage_path));

-- CCPO clients may insert uploader-owned metadata only. Server-owned statuses
-- are supplied by defaults and may be changed only by the trusted Admin path.
REVOKE ALL ON public.ccpo_dataset_submissions FROM PUBLIC, anon, authenticated;
GRANT SELECT ON public.ccpo_dataset_submissions TO authenticated;
GRANT INSERT (submitted_by, source_organization, original_filename, storage_path, file_format, file_size_bytes, artifact_sha256, source_type, declared_coverage_start, declared_coverage_end)
    ON public.ccpo_dataset_submissions TO authenticated;

DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'citypulse_laravel_runtime') THEN
        EXECUTE 'GRANT SELECT, INSERT, UPDATE ON public.ccpo_dataset_submissions TO citypulse_laravel_runtime';
        EXECUTE 'DROP POLICY IF EXISTS ccpo_dataset_submissions_admin_runtime ON public.ccpo_dataset_submissions';
        EXECUTE 'CREATE POLICY ccpo_dataset_submissions_admin_runtime ON public.ccpo_dataset_submissions FOR ALL TO citypulse_laravel_runtime USING (true) WITH CHECK (true)';
    END IF;
END
$$;

COMMIT;

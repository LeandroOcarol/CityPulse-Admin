-- REVIEW REQUIRED. Do not execute against hosted Supabase without approval.
-- Run before ccpo_security_migration.sql if the private bucket is absent.
-- This script changes only the named institutional bucket.
BEGIN;

DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM storage.buckets WHERE id = 'ccpo-datasets') THEN
        IF EXISTS (SELECT 1 FROM storage.buckets WHERE id = 'ccpo-datasets' AND (public IS DISTINCT FROM false OR file_size_limit IS DISTINCT FROM 52428800)) THEN
            RAISE EXCEPTION 'Existing ccpo-datasets bucket has incompatible privacy or size settings';
        END IF;
    ELSE
        INSERT INTO storage.buckets (id, name, public, file_size_limit, allowed_mime_types)
        VALUES ('ccpo-datasets', 'ccpo-datasets', false, 52428800,
            ARRAY['text/csv','application/csv','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    END IF;
END
$$;

COMMIT;

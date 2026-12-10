-- READ-ONLY submission preflight. Safe before first creation.
BEGIN;
SET TRANSACTION READ ONLY;

SELECT table_schema, table_name, column_name, data_type, is_nullable, column_default
FROM information_schema.columns
WHERE table_schema = 'public' AND table_name = 'ccpo_dataset_submissions'
ORDER BY ordinal_position;

SELECT c.relname, c.relrowsecurity, c.relforcerowsecurity
FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname = 'public' AND c.oid = to_regclass('public.ccpo_dataset_submissions');

SELECT conname, pg_get_constraintdef(oid) AS definition
FROM pg_constraint
WHERE conrelid = to_regclass('public.ccpo_dataset_submissions');

SELECT schemaname, tablename, policyname, roles, cmd, qual, with_check
FROM pg_policies
WHERE schemaname = 'public' AND tablename = 'ccpo_dataset_submissions';

-- Effective table/column privileges are checked in postflight after creation.

ROLLBACK;

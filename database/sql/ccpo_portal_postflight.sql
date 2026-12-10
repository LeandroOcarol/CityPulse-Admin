-- READ-ONLY submission postflight. Run after an approved migration.
BEGIN;
SET TRANSACTION READ ONLY;

SELECT to_regclass('public.ccpo_dataset_submissions') AS submission_table;
SELECT c.relrowsecurity, c.relforcerowsecurity
FROM pg_class c WHERE c.oid = to_regclass('public.ccpo_dataset_submissions');
SELECT conname, pg_get_constraintdef(oid) AS definition
FROM pg_constraint WHERE conrelid = to_regclass('public.ccpo_dataset_submissions');
SELECT policyname, roles, cmd, qual, with_check
FROM pg_policies WHERE schemaname = 'public' AND tablename = 'ccpo_dataset_submissions';
SELECT has_column_privilege('authenticated','public.ccpo_dataset_submissions','status','INSERT') AS auth_status_insert,
       has_column_privilege('authenticated','public.ccpo_dataset_submissions','reviewed_by','INSERT') AS auth_reviewer_insert;

ROLLBACK;

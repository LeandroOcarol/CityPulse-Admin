-- READ-ONLY storage preflight. This script does not create or modify a bucket.
BEGIN;
SET TRANSACTION READ ONLY;

SELECT id, public, file_size_limit, allowed_mime_types
FROM storage.buckets WHERE id = 'ccpo-datasets';

SELECT policyname, roles, cmd, qual, with_check
FROM pg_policies WHERE schemaname = 'storage' AND tablename = 'objects'
  AND policyname LIKE 'citypulse_ccpo_dataset%';

SELECT has_table_privilege('anon','storage.objects','SELECT') AS anon_select,
       has_table_privilege('authenticated','storage.objects','SELECT') AS authenticated_select,
       has_table_privilege('authenticated','storage.objects','INSERT') AS authenticated_insert,
       has_table_privilege('authenticated','storage.objects','UPDATE') AS authenticated_update,
       has_table_privilege('authenticated','storage.objects','DELETE') AS authenticated_delete;

ROLLBACK;

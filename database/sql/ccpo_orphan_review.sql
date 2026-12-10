-- READ-ONLY orphan review. Execute only with a trusted Admin/operator connection.
-- Never delete rows or objects from this query output automatically.
BEGIN;
SET TRANSACTION READ ONLY;

SELECT o.name AS object_path, o.owner_id, o.created_at
FROM storage.objects o
LEFT JOIN public.ccpo_dataset_submissions s
  ON s.storage_path = o.name
WHERE o.bucket_id = 'ccpo-datasets' AND s.id IS NULL
ORDER BY o.created_at;

ROLLBACK;

# CCPO-to-Admin Submission Integration Report

## Root cause

The Admin inventory was designed to merge two sources:

1. Local staged records from the Admin manifest.
2. Institutional CCPO submissions from `public.ccpo_dataset_submissions`.

The institutional lookup used the Admin metadata connection, but `institutionalInventory()` caught every schema, connection, and permission exception and returned an empty array. The Admin controller then treated that result as a normal empty inventory. Consequently, local `historical.csv` remained visible while CCPO submissions disappeared without an integration error.

The Admin runtime connection is `pgsql_runtime`, which is the connection intended for the least-privilege `citypulse_laravel_runtime` role. The CCPO migration grants that role access to the institutional submission table. No service-role shortcut or client RLS bypass is used.

## Corrections

- Added an explicit `citypulse.admin_database_connection` setting, defaulting to `ADMIN_DATABASE_CONNECTION` and then `DB_CONNECTION`.
- Admin institutional inventory now uses that explicit connection instead of relying on an implicit portal-mode fallback.
- Institutional retrieval failures now raise a controlled exception instead of becoming an empty institutional inventory.
- The Admin controller preserves local staged datasets when institutional retrieval fails and displays a non-sensitive availability notice.
- Existing Admin search, status filtering, coverage filtering, sorting, pagination, and review routes remain unchanged.
- Institutional records continue to normalize `storage_path` to the service’s `stored_path` field.
- `find()` therefore resolves institutional records through the same merged inventory used by Review, and `readOriginal()` continues to require an active Admin session and Admin Supabase access token before reading the private object.
- Missing institutional tables are tolerated only in isolated unit tests that intentionally use local-only fixtures; hosted/runtime failures are surfaced.

## Modified files

- `app/Services/DatasetManagementService.php`
- `app/Http/Controllers/DatasetManagementController.php`
- `config/citypulse.php`
- `resources/views/admin/datasets/index.blade.php`
- `tests/Feature/DatasetManagementTest.php`

## Regression coverage

Focused tests cover:

- Mixed local and institutional inventory.
- Admin search, status, and coverage filtering over institutional records.
- Preservation of local records when institutional retrieval fails.
- Source-aware institutional private-file retrieval and CCPO read denial.
- Existing CCPO account scoping and submission behavior.
- Existing Admin sidebar restrictions.

Results:

- **26 tests passed, 176 assertions** across `DatasetManagementTest`, `CcpoPortalTest`, and `AdminSidebarTest`.
- PHP syntax checks passed for changed PHP files.
- Blade compilation passed with `php artisan view:cache`.
- `git diff --check` passed.

## Permissions and security

No hosted SQL, RLS policy, Storage policy, account, or database permission was changed. The correction relies on the existing Admin runtime role and existing CCPO account-scoped RLS. CCPO users continue to retrieve only their own submissions through the user-scoped Supabase API path.

## Remaining blocker and browser verification

The local command environment could not open the configured Supabase PostgreSQL connection because outbound database networking was denied by the execution sandbox. This prevented a live read-only confirmation of the hosted rows from this shell; it does not alter the application fix.

After restarting or refreshing the Admin process with the intended runtime environment, an authorized Admin should verify:

1. Admin Dataset Management shows both local staged records and the two CCPO submissions.
2. Search for `CCPO_TEST_VALID_DO_NOT_IMPORT.csv` returns both records.
3. Coverage filters for `2026-07-01` through `2026-07-31` return both records.
4. `All statuses` shows both Pending and Validation Failed records without collapsing their separate review status.
5. Review opens each institutional record and displays its persisted metadata.
6. A permitted Admin-only private-file review action resolves the Supabase Storage reference; no CCPO session can access that action.
7. If the runtime database is unavailable, the page retains local datasets and visibly reports institutional inventory unavailability instead of showing a false empty state.

Do not approve, delete, process, import, or otherwise modify the synthetic CCPO submissions during this verification.

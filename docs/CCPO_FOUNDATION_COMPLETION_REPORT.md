# CityPulse CCPO Foundation Completion Report

## 1. Confirmed hosted preflight findings

The supplied latest read-only preflight confirms: `profiles.id` is the UUID identity column; the current role check permits only `tourist` and `admin`; profile activation is non-null with a true default; both protection triggers are enabled; `citypulse_laravel_runtime` is not SUPERUSER, BYPASSRLS, or INHERIT; it has only the intended activation UPDATE permission; anonymous and authenticated currently have excessive effective profile UPDATE privileges; the institutional table and bucket are absent; existing incident evidence restrictions are restrictive policies; tourist review policies already use `destination_feedback_access`; trip-history policies lack active-tourist checks; profile-image policies lack tourist-role checks; and no existing permissive policy targets the proposed CCPO bucket.

No additional hosted inspection or hosted write was performed in this task.

## 2. Essential corrections implemented

- Preserved the Supabase JWT-scoped CCPO architecture.
- Kept the exact hosted profile API query on `id` and removed the unsupported `user_id` fallback.
- Added bounded Supabase HTTP timeouts and publishable/anon-key validation.
- Made CCPO authorization tests exercise the HTTP profile boundary when a token is present.
- Added conditional Admin runtime RLS access for institutional metadata.
- Preserved Admin local staging statuses and added file format/size persistence.
- Made `readOriginal()` depend on the trusted source type rather than global metadata configuration.
- Merged institutional database records into the Admin inventory while retaining local manifest records.
- Added owned-object verification, strict UUID-v4 paths, uploader-scoped duplicate checks, immutable originals, and orphan review.
- Added active-tourist restrictive boundaries for existing RLS-enabled `trip_history`, `reviews`, and `user_locations` tables.
- Added active-tourist/Admin restriction for authenticated profile-image management without changing bucket public visibility.
- Added targeted CCPO emergency-disable SQL that preserves the shared Supabase key, tourist/Admin authentication, records, and originals.
- Added PHP limits aligned with the 50 MiB database/Storage contract.

## 3. Final local Admin and CCPO architecture

| Function | Admin | CCPO |
|---|---|---|
| Login/role verification | Existing Admin flow | Supabase Auth JWT plus trusted `profiles.id` lookup |
| Dataset inventory | Local manifest plus institutional metadata table | Own institutional rows through PostgREST |
| Local staging | Private configured Admin disk and existing validator | Not available |
| Institutional originals | Supabase Storage through authorized Admin token | Own upload/read only |
| Status transitions | Trusted Admin/database boundary | Initial row defaults only |
| Discard | Local Admin staging only | Denied |

No service-role, owner, or CCPO direct PostgreSQL credential is required by the hosted CCPO path.

## 4. Profile privilege restrictions

The security migration revokes table-level client UPDATE on `profiles`, then dynamically grants only verified editable fields among `first_name`, `last_name`, `phone_number`, `profile_picture`, and `profile_image_url`. It explicitly revokes `id`, `role`, `created_at`, and `is_active` updates from `PUBLIC`, `anon`, and `authenticated`. The existing `citypulse_laravel_runtime` receives activation UPDATE only when present, alongside the verified editable fields. Existing profile protection triggers and tourist-only registration behavior are retained.

Preflight/postflight now enumerate effective column privileges with `has_column_privilege` and table-level UPDATE state.

## 5. Tourist and institutional role isolation

`is_active_tourist()`, `is_active_ccpo()`, and `is_active_admin()` use `auth.uid()` and trusted profile state. Existing RLS-enabled `trip_history`, `reviews`, and `user_locations` receive a restrictive active-role boundary. Existing incident evidence restrictive policies are preserved. Authenticated management of `profile-images` receives an additional restrictive active-tourist/Admin boundary; public bucket visibility is not changed. Tourist catalog/image behavior is not broadly revoked.

The existing incident V2 and location-consent RPC contracts remain separate. The consent-aware migration must be coordinated before location collection is enabled; Android source remains unmodified.

## 6. Admin inventory integration

In Admin mode, `DatasetManagementService::inventory()` now returns the union of:

1. Existing local manifest records, including `admin_local_staging` uploads.
2. Institutional `ccpo_dataset_submissions` rows from the trusted Admin database connection, when the table exists.

CCPO mode continues to retrieve only the authenticated uploader's institutional rows through PostgREST. Local Admin records never enter CCPO inventory. Institutional status fields are not writable through CCPO routes.

## 7. Original-file retrieval behavior

`readOriginal()` rejects unknown source types and uses:

- `admin_local_staging`: configured private Admin disk.
- `ccpo_institutional_submission`: Supabase `ccpo-datasets` Storage through an active Admin session token.

The method rejects CCPO sessions, missing Admin tokens, inactive Admin sessions, missing files, and unsupported source types. Original update/delete remains unavailable to CCPO.

## 8. Exact migration execution order

1. Review [ccpo_security_preflight.sql](../database/sql/ccpo_security_preflight.sql) and [ccpo_portal_preflight.sql](../database/sql/ccpo_portal_preflight.sql).
2. Use the Supabase Storage dashboard or review [ccpo_bucket_preparation.sql](../database/sql/ccpo_bucket_preparation.sql) to prepare only the private `ccpo-datasets` bucket with the 50 MiB limit and CSV/XLSX MIME types.
3. Run [ccpo_storage_preflight.sql](../database/sql/ccpo_storage_preflight.sql).
4. Apply [ccpo_security_migration.sql](../database/sql/ccpo_security_migration.sql).
5. Apply [ccpo_portal_submission_migration.sql](../database/sql/ccpo_portal_submission_migration.sql).
6. Run [ccpo_security_postflight.sql](../database/sql/ccpo_security_postflight.sql) and [ccpo_portal_postflight.sql](../database/sql/ccpo_portal_postflight.sql).
7. Execute controlled identity cases from [ccpo_security_behavioral_verification.sql](../database/sql/ccpo_security_behavioral_verification.sql).
8. Coordinate the existing [tourist_location_consent_migration.sql](./sql/tourist_location_consent_migration.sql) and verification script separately.

No hosted migration or bucket creation was performed.

## 9. Targeted emergency-disable procedure

Use [ccpo_emergency_disable.sql](../database/sql/ccpo_emergency_disable.sql) to revoke authenticated institutional table access and remove policies referencing `ccpo-datasets`, while recreating an Admin-only read policy for institutional originals. It does not revoke the shared publishable/anon key, remove the `ccpo` role constraint, delete records, delete objects, or alter tourist/Admin authentication.

Separately set the CCPO deployment mode to `admin` or stop the CCPO service. This is access suspension, not schema rollback. Existing records and files remain available for trusted Admin review. [ccpo_orphan_review.sql](../database/sql/ccpo_orphan_review.sql) is read-only and must precede any separately approved cleanup.

## 10. Actual test results

- Focused CCPO/dataset/deployment tests: **22 passed, 98 assertions**.
- Full Laravel suite: **116 tests discovered; 113 passed, 3 skipped, 0 failed; 496 assertions**.
- PHP syntax checks: **passed**.
- Static diagnostics for changed PHP: **no errors**.
- Configuration cache: **passed**.
- Route cache: **passed**.
- Blade cache: **passed**.
- `git diff --check`: **passed**.
- Hosted Supabase tests: **not run by design**.
- Android tests/source changes: **not performed**.
- Docker/Render deployment: **not performed**.

PostgreSQL 17 was detected locally, but a disposable cluster could not start in the managed Windows sandbox because restricted-token creation failed. The installed service also required an unavailable password. No local database security result is claimed as passed.

## 11. Remaining activation blockers

- Hosted migration, bucket preparation, postflight, and controlled behavioral verification remain pending.
- Exact deployed policies for profile images and incident evidence should be reviewed during the authorized migration window.
- The institutional table and bucket do not yet exist in Supabase.
- No CCPO account has been provisioned.

## 12. Readiness for Task 2

**Ready for Task 2 local implementation**, which can begin dataset validation and controlled Admin processing using the separated local/institutional contracts. Hosted activation remains **CONDITIONAL** on the SQL and Storage verification sequence; no automatic import or forecast publication has been added.

## Critical modified files and opening commands

```powershell
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\DatasetManagementService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\SupabaseUserScopedClient.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\tests\Feature\DatasetManagementTest.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\tests\Feature\CcpoPortalTest.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_portal_submission_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_bucket_preparation.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_emergency_disable.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_postflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_portal_postflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_orphan_review.sql"
```

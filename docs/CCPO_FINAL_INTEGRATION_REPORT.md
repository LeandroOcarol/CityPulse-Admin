# CityPulse CCPO Final Integration Corrections Report

## 1. Confirmed defects and corrections

### Profile API compatibility

`SupabaseUserScopedClient` now queries only the verified hosted profile columns: `id,role,is_active,first_name,last_name`, filtered by `id`. The unsupported `user_id` fallback was removed. Returned `id` must equal the authenticated session user ID. Login and subsequent CCPO middleware revalidation use the same trusted path.

Supabase Auth and profile requests now have bounded connection/request timeouts. Failure, timeout, non-2xx response, missing profile, mismatched ID, wrong role, and inactive profile all fail closed. The configured Supabase key is rejected when it is a service-role key; JWT keys must carry the `anon` role or use the publishable-key format.

### Production-equivalent authorization tests

CCPO sessions carrying a Supabase token exercise the HTTP profile lookup even under PHPUnit. Existing fixture sessions without tokens remain available for unrelated local Admin tests. HTTP fakes cover active CCPO acceptance, tourist/Admin role rejection, inactive profiles, mismatched IDs, API failure, and expired tokens. These are mocked authorization tests, not hosted Supabase verification.

### Admin database access under RLS

The submission migration conditionally grants the existing `citypulse_laravel_runtime` role SELECT/INSERT/UPDATE on the institutional metadata table and creates a narrowly scoped `FOR ALL` policy for that role. It does not grant BYPASSRLS or unrelated access. The Admin service also exposes `readOriginal()` for a trusted Admin workflow: local staging uses the configured private disk, while database-backed hosted originals use an authorized Admin Supabase Storage token.

### Admin staging compatibility

The shared metadata contract now supports both trusted `admin_local_staging` and `ccpo_institutional_submission` source types. It permits the existing Admin statuses `validating`, `discarded`, and `ready_for_import`, while CCPO PostgREST INSERT remains limited to the institutional source and initial uploader metadata. Admin PHP now writes `file_format` and `file_size_bytes`; existing manifest-based local staging remains unchanged.

### JSONB normalization

`databaseRowToArray()` accepts arrays/objects returned by PostgREST and JSON strings returned by direct PostgreSQL, without array-to-string warnings.

### Storage ownership and duplicate handling

The submission INSERT policy requires an active CCPO, `submitted_by = auth.uid()`, a strict UUID-v4 storage path, and an existing owned object in the private `ccpo-datasets` bucket. The global checksum uniqueness constraint was replaced with uploader-scoped uniqueness. Trusted Admin review can perform global duplicate detection later without disclosing another uploader's row through PostgREST errors.

CCPO deletion remains disabled. If metadata insertion fails after object upload, the original is retained for trusted orphan review; it is never deleted by the CCPO bearer token. [ccpo_orphan_review.sql](../database/sql/ccpo_orphan_review.sql) provides a read-only review query.

### Institutional role isolation

The security migration adds active-role helper functions based on `auth.uid()`. Where the existing `trip_history`, `reviews`, or `user_locations` tables exist and already have RLS enabled, it adds a restrictive active-tourist boundary while allowing the trusted local Admin runtime. It does not broadly alter catalog, map, routing, alert, or unrelated storage policies. Existing incident V2 and location-consent contracts remain separate and unchanged.

### Effective privilege hardening

Profile table-wide client UPDATE was revoked. Editable profile columns are granted dynamically only when they exist. `id`, `role`, `created_at`, and `is_active` are explicitly excluded from ordinary authenticated updates. The existing Admin runtime receives only verified editable fields plus `is_active`, conditionally when the role exists. Preflight/postflight report effective column and table privileges.

Storage policy cleanup now reviews all existing policies that reference `ccpo-datasets`, not only policies created by this task. CCPO update/delete policies are removed; unrelated buckets are not modified.

### RPC decisions

No Android caller was found for `get_crime_distribution_by_zone` or `get_zone_safety_summary`; authenticated execution is removed pending a verified trusted caller. Their signatures are unchanged. `destination_review_summary` remains available to authenticated callers, while existing incident, consent, density, review, and feedback safeguards are preserved.

## 2. Final Admin and CCPO data-access architecture

| Area | Local Admin | Hosted CCPO |
|---|---|---|
| Authentication | Existing Laravel/Supabase flow | Supabase Auth password flow |
| Identity check | Existing trusted Admin profile boundary | Supabase JWT + `auth.uid()` profile lookup |
| Metadata | Existing direct Admin connection or local manifest | PostgREST with authenticated user token |
| Original files | Existing private disk/configured Admin access | Supabase Storage with authenticated user token |
| Status transitions | Trusted Admin workflow | Initial submission only |
| Database owner/service role | Not required by CCPO | Never supplied |

The legacy `ccpo_runtime` configuration remains only as compatibility residue and is not used by hosted CCPO operations. It must remain unset in CCPO deployment environments.

## 3. Profile and session contract

The profile query is:

```text
GET /rest/v1/profiles?select=id,role,is_active,first_name,last_name&id=eq.<authenticated-user-id>&limit=1
```

The returned profile ID must equal the requested ID, role must equal `ccpo`, and `is_active` must be explicitly true. Tokens must be present and unexpired. Login and every protected CCPO request apply this check.

## 4. Admin staging and institutional submission contracts

Admin local staging retains the existing manifest and validation service. Database-backed Admin staging writes file format/size and may use the trusted Admin-only source/status path. Hosted CCPO submissions use only uploader metadata, default to `received`/`pending`/`pending_review`/`not_imported`/`not_started`, and do not trigger validation, import, processing, or publication.

Required institutional fields are uploader, source, original filename, storage path, format, positive size, checksum declaration, optional coverage dates, and timestamps. The database validates format, size, SHA-256 syntax, date ordering, source type, status values, review consistency, unique storage path, and uploader-scoped checksum uniqueness.

## 5. Admin RLS and private-file retrieval

The existing local Admin runtime receives only institutional metadata permissions needed for listing, review, and trusted status management. The `readOriginal()` contract supports subsequent validation without exposing a CCPO deletion or overwrite operation.

CCPO Storage access is own-object read/upload only. Admin review through Supabase Storage requires an active Admin Auth token; local Admin staging continues using the existing private disk path.

## 6. Storage ownership and integrity model

The prepared bucket procedure establishes a private bucket with a 50 MiB limit and CSV/XLSX MIME types. Laravel/PHP settings are aligned at 50 MiB file size and 52 MiB POST body. Database storage-path checks require a UUID-v4 path under `dataset-management/uploads/`; the RLS helper verifies the object exists in `ccpo-datasets` and is owned by `auth.uid()` before metadata insertion.

Checksum, size, dates, and source remain declarations until trusted Admin validation. They do not establish import or publication eligibility.

## 7. Duplicate and orphan recovery

PostgREST duplicate behavior is uploader-scoped. Global duplicate detection belongs to the trusted Admin review/import stage. A failed metadata response does not authorize CCPO deletion; the object is retained and appears in the read-only orphan review query for trusted cleanup after verifying no legitimate submission references it.

## 8. Tourist and institutional role isolation

The migration adds `is_active_tourist()` and, only for existing RLS-enabled private tables, a restrictive boundary for `trip_history`, `reviews`, and `user_locations`. CCPO JWTs fail that boundary. Existing tourist catalog/map and Android contracts are not broadly revoked. Hosted inspection remains required for profile-image and incident-evidence bucket policies because their exact deployed names and policies are external state.

## 9. Production configuration requirements

Production CCPO must set:

- `CITYPULSE_PORTAL_MODE=ccpo`
- `DATASET_MANAGEMENT_METADATA_STORE=database`
- Supabase URL and publishable/anon key only
- Persistent `APP_KEY`, secure cookies, and HTTPS

It must not set CCPO direct PostgreSQL credentials, Admin runtime credentials, service-role keys, or broad S3 credentials. If metadata store is not `database` in production CCPO mode, the Laravel service fails closed with an actionable configuration error.

## 10. Exact migration order

1. Run read-only [ccpo_security_preflight.sql](../database/sql/ccpo_security_preflight.sql).
2. Run read-only [ccpo_portal_preflight.sql](../database/sql/ccpo_portal_preflight.sql); absent submission tables are handled safely.
3. If the bucket is absent, review and execute [ccpo_bucket_preparation.sql](../database/sql/ccpo_bucket_preparation.sql) in an authorized controlled environment.
4. Run [ccpo_storage_preflight.sql](../database/sql/ccpo_storage_preflight.sql).
5. Apply [ccpo_security_migration.sql](../database/sql/ccpo_security_migration.sql).
6. Apply [ccpo_portal_submission_migration.sql](../database/sql/ccpo_portal_submission_migration.sql).
7. Run [ccpo_security_postflight.sql](../database/sql/ccpo_security_postflight.sql) and [ccpo_portal_postflight.sql](../database/sql/ccpo_portal_postflight.sql).
8. Perform controlled-identity cases from [ccpo_security_behavioral_verification.sql](../database/sql/ccpo_security_behavioral_verification.sql).
9. Coordinate the existing [tourist_location_consent_migration.sql](./sql/tourist_location_consent_migration.sql) and verification script separately before enabling location collection.

No hosted SQL was executed.

## 11. Exact verification commands

```powershell
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_preflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_portal_preflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_bucket_preparation.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_storage_preflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_portal_submission_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_postflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_portal_postflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_behavioral_verification.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_orphan_review.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_rollback.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_portal_submission_rollback.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\SupabaseUserScopedClient.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\PortalSessionAuthorizer.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\DatasetManagementService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Http\Controllers\CcpoAuthController.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\tests\Feature\CcpoPortalTest.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\tests\Feature\DatasetManagementTest.php"
```

## 12. Test results

- Focused CCPO/dataset/deployment tests: **20 passed, 94 assertions**.
- Full Laravel suite: **111 passed, 3 skipped, 0 failed, 492 assertions**.
- PHP syntax checks for changed PHP: **passed**.
- Static diagnostics for changed PHP: **no errors**.
- Configuration cache: **passed**.
- Route cache: **passed**.
- Blade cache: **passed**.
- CCPO route inventory: **7 routes listed**.
- `git diff --check`: **passed**.
- Docker build/runtime: **not run; Docker unavailable**.
- Hosted Supabase tests: **not run by design**.

### Local PostgreSQL rehearsal

PostgreSQL 17.12 and a running Windows PostgreSQL service were found outside PATH. Direct connection required a password that was not available. A disposable cluster initialization succeeded, but PostgreSQL could not start in the managed Windows sandbox because restricted-token creation failed with Windows error codes 87/3. Therefore no local SQL rehearsal was claimed as passed.

## 13. Rollback and emergency disable

The rollback scripts do not drop submission data or delete original files. Safe emergency disable is:

1. Set the deployed CCPO service to an invalid/missing production portal mode and stop/restart it.
2. Revoke the publishable key/session access through the approved Supabase/Auth operator process if direct API access must be disabled immediately.
3. Revoke authenticated INSERT/SELECT policies for the institutional table only after recording a preflight snapshot.
4. Preserve role support while any CCPO profiles exist.
5. Review orphan objects with [ccpo_orphan_review.sql](../database/sql/ccpo_orphan_review.sql); delete only through a separately approved trusted cleanup operation after reference checks.

This procedure does not blindly restore broad grants and does not delete records/files.

## 14. Remaining blockers

- Hosted Supabase preflight, migration, postflight, and controlled behavioral tests remain unexecuted.
- Local SQL rehearsal is blocked by PostgreSQL authentication/sandbox startup constraints described above.
- Docker image verification remains blocked because Docker is unavailable.
- Exact hosted tourist profile-image and incident-evidence storage policies require inspection before claiming complete cross-bucket isolation.
- Existing hosted schema must match the named `profiles_role_check` and submission constraints or be reconciled from preflight before execution.

## 15. Final verdict

**CONDITIONAL GO for local integration; BLOCKED for hosted activation.** The confirmed PHP, SQL, configuration, storage, state-ownership, Admin-staging, and verification defects are corrected locally. The foundation is ready for the next dataset validation/processing task after authorized Supabase verification; no hosted change, account provisioning, deployment, or Android modification was performed.

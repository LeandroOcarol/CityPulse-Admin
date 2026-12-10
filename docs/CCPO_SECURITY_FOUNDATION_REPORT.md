# CityPulse CCPO Security and Database Foundation Report

## 1. Executive summary

Task 1.2 implements the local security and database foundation for the CCPO portal without changing hosted Supabase, provisioning accounts, deploying Render, or modifying Android source. The application now revalidates protected sessions against the trusted profile source outside tests, uses an explicitly separate `ccpo_runtime` database connection, preserves the existing tourist/admin contracts, and prepares repeatable SQL for hosted review.

The local Laravel implementation is **GO for continued local development** and **CONDITIONAL GO for hosted activation**. Hosted activation remains blocked until the SQL preflight, migration, storage policies, restricted role, and postflight checks are reviewed and executed by an authorized operator, followed by Android compatibility verification.

## 2. Existing implementation findings

- The repository already contained the CCPO portal shell, deployment mode configuration, staged dataset service, private-disk support, Docker/Render configuration, and earlier foundation SQL.
- Existing incident V2, tourist consent, feedback, density, and location RPC safeguards were retained.
- Android source inspection confirmed use of `get_my_location_consent`, `set_my_location_consent`, the three-argument `update_my_location`, `tourist_spots_app`, `geofence_zones_app`, `safety_analytics_latest`, and `destination_review_summary`.
- Android source inspection did not find callers for `get_crime_distribution_by_zone` or `get_zone_safety_summary`.
- Hosted database state, grants, RLS, storage policies, and the existing `security_invoker` view options remain unverified; local PostgreSQL rehearsal was attempted but the managed Windows sandbox prevented starting a disposable cluster.

## 3. Implemented architecture

The architecture remains one Laravel repository with four boundaries:

1. Portal mode controls which route families are exposed.
2. Middleware checks the required role and active session.
3. `PortalSessionAuthorizer` revalidates the session against the trusted `profiles` table in non-testing environments.
4. CCPO dataset metadata and storage are separate from official crime records and model outputs.

CCPO production operations use Supabase Auth-token-scoped PostgREST and Storage calls. The CCPO session's Supabase access token is sent to Supabase, where `auth.uid()` and RLS establish identity. The hosted CCPO deployment does not require a direct PostgreSQL runtime credential, service-role key, or administrator database credential.

## 4. Permission matrix

| Actor | Admin mode | CCPO mode | Tourist data | Dataset submission |
|---|---|---|---|---|
| Anonymous | Login only | CCPO login only | Public endpoints only | No |
| Active admin | Admin routes | Denied by portal mode | Existing authorized admin behavior | Admin review/management |
| Active CCPO | Denied | CCPO routes only | No private tourist data | Own institutional submissions |
| Active tourist | Denied | Denied | Existing tourist-owned behavior | No |
| Inactive/missing/invalid profile | Denied | Denied | Denied for protected operations | No |

Role values supplied by the client are not trusted for production authorization. Public registration is not a provisioning path for institutional roles.

## 5. Portal mode and route isolation

`CITYPULSE_PORTAL_MODE=admin` exposes the Admin application. `CITYPULSE_PORTAL_MODE=ccpo` exposes the CCPO login and protected CCPO route family. Invalid values fail closed. In production, a missing mode is not silently converted to Admin; local/testing environments retain an explicit local default for developer compatibility.

Mode checks remain independent from role checks. Route caching was completed successfully, and direct Admin routes return not-found behavior in CCPO mode through the existing portal middleware boundary.

## 6. Authentication and session authorization changes

- Added trusted profile revalidation through `PortalSessionAuthorizer`.
- Added active-account checks for Admin and CCPO protected requests.
- Preserved token expiry checks, session invalidation, CSRF middleware, and logout behavior.
- Invalid role, inactive account, missing profile, expired token, or database lookup failure cannot grant protected access.
- Session fixtures remain supported for local PHPUnit tests; production requests fail closed when the trusted profile cannot be verified.
- Existing Admin tests that expect redirect behavior for expired or malformed sessions remain compatible.

## 7. Restricted database access mechanism

The hosted CCPO runtime is configured for the separate PostgreSQL connection `ccpo_runtime`, using `CCPO_DB_URL` or the individual `CCPO_DB_*` variables. The application does not reuse `citypulse_laravel_runtime`, PostgreSQL owner credentials, or the Supabase service-role key for normal CCPO access.

The prepared submission migration grants authenticated users only uploader metadata columns and requires `public.is_active_ccpo()` plus `submitted_by = auth.uid()` in RLS. Server-owned status, review, import, processing, validation, and audit fields use database defaults and are reserved for the trusted Admin workflow. No caller-selected PostgreSQL setting is used as identity.

This mechanism is prepared locally and is **not proof of hosted enforcement** until the role constraint, helper functions, RLS, REST/Storage behavior, and active/inactive identity cases are verified in Supabase.

## 8. Database view privilege changes

`database/sql/ccpo_security_migration.sql` checks that the six confirmed objects are views and explicitly retain `security_invoker=true`. It revokes direct mutation privileges from `anon` and `authenticated` while preserving SELECT contracts for existing clients:

- `tourist_spots_app`
- `geofence_zones_app`
- `safety_model_features`
- `safety_analytics_latest`
- `crime_zone_summary`
- `crime_heatmap_app`

The migration does not change output columns, types, or view semantics. Actual underlying grants and policies require the hosted preflight.

## 9. RPC authorization changes

- `get_crime_distribution_by_zone` and `get_zone_safety_summary` are prepared for restricted execution because no Android caller was found; the migration removes anonymous/authenticated execution pending a verified trusted caller.
- `destination_review_summary` remains executable by authenticated users for legitimate tourist behavior and is removed from anonymous execution.
- Existing authorization in incident V2, density, feedback, and consent/location functions is preserved.
- The existing three-argument consent-aware `update_my_location` contract remains the required Android-compatible path.

## 10. Profile escalation protection

The application does not accept role or activation state from login payloads as authority. The prepared security migration revokes direct profile INSERT/DELETE/TRUNCATE and direct role/status updates from client roles, while asserting the existing role-protection trigger/function is present. No hosted profile changes or CCPO accounts were created.

Future account provisioning is documented in [CCPO_ACCOUNT_PROVISIONING_PROCEDURE.md](./CCPO_ACCOUNT_PROVISIONING_PROCEDURE.md) and requires an authorized operator plus post-provision route-isolation verification.

## 11. Dataset submission schema and state transitions

The existing staged submission contract is reused and supports UUID identity, trusted uploader, institutional source, original filename, private object reference, format, size, checksum, coverage period, validation details, review details, processing/import provenance, and status fields.

The intended states remain separate:

`received` → `validation_pending`/`validated` → `pending_review` → `approved` or `rejected` → `import_completed`/`import_failed` → `processing_completed`/`processing_failed`.

Upload does not modify official crime records, heatmaps, geofences, alerts, routing scores, or published forecasts. The CCPO test verifies ownership and confirms that a new submission is not approved, imported, or processed automatically.

## 12. Private storage policies

Institutional files use the existing private `ccpo-datasets` bucket contract. The prepared SQL verifies the bucket before creating policies, permits authenticated own-object access, rejects anonymous access, and uses server-controlled object naming. The Laravel service sets private visibility and requires database metadata when a non-local persistent disk is selected.

Hosted bucket existence, object-owner behavior, administrator review access, and cross-bucket denial still require Supabase verification.

## 13. Existing functionality preserved

No Android source, hosted database, published prediction, crime record, route calculation, geofence, safety alert, or Admin visual redesign was performed by this task. Existing tourist consent and incident contracts remain the source of truth.

## 14. Complete changed-file inventory

Task 1.2 changes/additions are:

- `app/Services/PortalSessionAuthorizer.php`
- `app/Http/Middleware/EnsureAdmin.php`
- `app/Http/Middleware/EnsureCcpo.php`
- `app/Http/Controllers/CcpoAuthController.php`
- `app/Http/Controllers/AdminAuthController.php`
- `app/Services/DatasetManagementService.php`
- `config/citypulse.php`
- `config/database.php`
- `config/dataset_management.php`
- `.env.example`
- `database/sql/ccpo_security_preflight.sql`
- `database/sql/ccpo_security_migration.sql`
- `database/sql/ccpo_security_postflight.sql`
- `database/sql/ccpo_security_rollback.sql`
- `database/sql/ccpo_portal_submission_migration.sql`
- `docs/CCPO_ACCOUNT_PROVISIONING_PROCEDURE.md`
- `tests/Feature/CcpoPortalTest.php`
- `tests/Feature/DeploymentPortabilityTest.php`

The worktree also contains earlier uncommitted Task 1 and Task 1.1 changes in Admin controllers, views, CSS, routes, Docker, Render configuration, and reports. Those unrelated changes were preserved and not reverted.

## 15. SQL migration paths and execution order

1. Read-only preflight: [ccpo_security_preflight.sql](../database/sql/ccpo_security_preflight.sql)
2. Security foundation: [ccpo_security_migration.sql](../database/sql/ccpo_security_migration.sql)
3. Submission schema/RLS: [ccpo_portal_submission_migration.sql](../database/sql/ccpo_portal_submission_migration.sql)
4. Postflight: [ccpo_security_postflight.sql](../database/sql/ccpo_security_postflight.sql)
5. Rollback review procedure: [ccpo_security_rollback.sql](../database/sql/ccpo_security_rollback.sql)

Related existing consent scripts must be coordinated, not replaced: `docs/sql/tourist_location_consent_migration.sql` and its verification script.

Manual review commands:

```powershell
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_preflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_portal_submission_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_postflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_rollback.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\docs\sql\tourist_location_consent_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\docs\sql\tourist_location_consent_verification.sql"
```

No command in this report executes a hosted migration.

## 16. Local database rehearsal results

Not executed. `psql` is unavailable and no isolated PostgreSQL/Supabase environment was available. SQL scripts are version-controlled and contain precondition checks, transactional boundaries where appropriate, repeatable policy replacement, and a rollback procedure that refuses unsafe blind privilege restoration.

## 17. Automated test results

- Focused CCPO/dataset/deployment tests: **13 passed, 63 assertions, 0 failed**.
- Full Laravel PHPUnit suite: **107 tests discovered; 104 passed, 3 skipped, 0 failed; 461 assertions**.
- PHP syntax checks for changed PHP files: **passed**.
- Static problem diagnostics for changed security/config files: **no errors**.
- `git diff --check`: **passed**.
- Configuration cache: **passed**.
- Route cache: **passed**.
- Blade/view cache: **passed**.
- Docker image build/runtime: **blocked; Docker unavailable**.
- Hosted Supabase verification: **not run by design**.
- Local PostgreSQL permission rehearsal: **blocked; PostgreSQL 17 is installed, but the running service requires an unavailable password and the disposable cluster could not start because the Windows sandbox rejected PostgreSQL restricted-token creation**.

The three skipped tests are existing suite skips; no new test was represented as a hosted integration test.

## 18. Hosted verification still required

Before activation, an authorized operator must inspect the preflight output, create/verify the dedicated role and grants, verify the six view options, apply the submission/storage policies, run postflight checks, and test direct REST/RPC/storage access as anonymous, tourist, CCPO, admin, and inactive identities. Hosted credentials and account provisioning remain external gates.

## 19. Android compatibility requirements

No Android files were changed. Before hosted policy activation, verify the Android client continues to use the existing tourist-only login/session path and the three-argument consent-aware location RPC. Deploy consent changes only in coordination with the Android client contract. Android must reject Admin and CCPO accounts during session restoration, but backend RLS/RPC authorization must remain authoritative.

Verified Android source reference: `C:\Users\lapiz\Desktop\Projects\CityPulse\CityPulse\app\src\main\java\com\example\citypulse\network\SupabaseApi.java`.

## 20. Render readiness and remaining prerequisites

The existing Dockerfile, entrypoint, `.dockerignore`, `render.yaml`, secure cookie settings, private persistent-storage configuration, and Render portability report remain in place. The hosted service must supply a persistent `APP_KEY`, explicit `CITYPULSE_PORTAL_MODE=ccpo`, restricted `CCPO_DB_*` credentials, Supabase storage settings, HTTPS configuration, and no paid disk/worker/scheduled job.

The image was not built because Docker is unavailable. Render’s current service availability and free-tier limits must be rechecked immediately before deployment.

## 21. Remaining blockers and decisions

- Hosted Supabase SQL execution and verification are intentionally pending.
- The legacy `ccpo_runtime` connection remains in configuration for compatibility but is not used by hosted CCPO operations; it must not be populated for CCPO deployment.
- Private bucket policy behavior and cross-account storage denial are unverified.
- Docker build/runtime is unverified locally.
- The decision was made to fail closed for missing production portal mode while retaining an explicit local/testing Admin default.
- The decision was made to keep the existing Admin runtime role for Admin-only operations and introduce a distinct `ccpo_runtime` path rather than broadening the existing role.

## 22. Recommended next task

Task 1.3 should implement controlled administrator review and transactional import of approved CCPO submissions, beginning with an isolated/local rehearsal and no automatic forecast publication. It depends on approved hosted SQL, verified private storage policies, and confirmed raw-file field mapping.

## 23. Final verdict

**CONDITIONAL GO.** The local security, role-isolation, portal-mode, dataset-staging, and SQL-preparation foundation is implemented and regression-tested. CCPO production activation is not yet authorized: hosted database/storage verification, restricted-role deployment, Android compatibility verification, and Docker/Render runtime verification must be completed first.

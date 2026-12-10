# CityPulse CCPO Security Foundation Corrections Report

## 1. Summary of independently identified problems

The review found that the earlier SQL did not extend the profile role constraint to `ccpo`, did not remove table-level profile UPDATE privileges, used a caller-set PostgreSQL setting as CCPO identity, allowed client-supplied submission status fields, omitted file format/size metadata, allowed mutable/deletable original storage objects, lacked complete Admin review grants, and provided insufficient postflight/rollback verification.

## 2. Corrections implemented

- Added transactional `tourist`, `admin`, and `ccpo` profile role support while retaining the existing public-registration trigger behavior.
- Added enabled-trigger assertions for `prevent_profile_role_change` and `prevent_profile_self_activation_change`.
- Removed client table-wide profile UPDATE and granted only approved editable columns; Admin activation is a separate conditional grant.
- Replaced hosted CCPO direct PostgreSQL metadata/storage access with Supabase Auth-token-scoped PostgREST and Storage calls.
- Added active-role SECURITY DEFINER helpers using `auth.uid()` and restricted search paths.
- Added active CCPO RLS to submission reads/inserts and restricted INSERT to uploader metadata columns.
- Added file format, positive size, SHA-256, coverage, storage path, source, state, and review consistency constraints.
- Removed authenticated update/delete storage policies for immutable originals and restricted object naming.
- Added Admin runtime metadata review grants where the existing runtime role exists.
- Expanded preflight/postflight, added storage preflight, and added a non-executing behavioral verification plan.
- Replaced destructive submission rollback with a safe refusal procedure that preserves institutional data and uploaded originals.

## 3. Selected identity and database access architecture

Hosted CCPO uses the Supabase password-auth flow already used by the application. After login, Laravel stores the short-lived Supabase access token in the encrypted session. CCPO metadata and original-file operations use that token with:

- PostgREST `/rest/v1/ccpo_dataset_submissions`.
- Supabase Storage `/storage/v1/object/ccpo-datasets/...`.

Supabase verifies the JWT and evaluates `auth.uid()` and RLS. Laravel no longer sets `request.jwt.claim.sub`, and the hosted CCPO deployment does not require `citypulse_ccpo_runtime`, `citypulse_laravel_runtime`, PostgreSQL owner credentials, or a service-role key.

The existing direct Laravel database connection remains available for local Admin workflows. The legacy `ccpo_runtime` configuration is retained only for compatibility and must remain unset for hosted CCPO.

## 4. Justification for the architecture change

A direct PostgreSQL client can set a custom session setting unless an independently trusted connection layer controls it. Therefore a policy comparing `current_setting('request.jwt.claim.sub')` with a row owner does not establish identity. Supabase Auth-token-scoped APIs are the simplest secure fit already present in the repository and require configuration/deployment changes rather than a new service or repository.

Hosted CCPO uploads now stop after private storage plus an initial submission row. Validation and all server-owned status transitions remain an Admin-controlled workflow, preventing a CCPO bearer token from directly publishing trusted validation or processing results.

## 5. Effective permission matrix

| Actor | CCPO login | CCPO submission rows | CCPO originals | Admin routes | Tourist private data |
|---|---:|---:|---:|---:|---:|
| Anonymous | No | No | No | No | No |
| Active tourist | No | No | No | No | Own authorized operations only |
| Inactive CCPO | No | No | No | No | No |
| Active CCPO A | Yes | Own rows only | Own immutable originals only | No | No |
| Active CCPO B | Yes | Own rows only | Own immutable originals only | No | No |
| Active admin | Existing Admin flow | Review through trusted Admin path | Review through trusted Admin path | Yes in Admin mode | Existing authorized Admin scope |

Portal mode remains an additional deployment boundary; it does not replace role authorization.

## 6. Submission state and metadata contract

Uploader-provided fields are limited to:

- `submitted_by` (must equal `auth.uid()` through RLS)
- institutional source
- original filename
- server-generated storage path
- `csv`/`xlsx` format
- positive file size within 50 MiB
- lowercase SHA-256 checksum
- optional coverage dates
- fixed institutional source type

Database-owned fields include validation, review, import, processing, publication-related, failure, reviewer, and timestamps. Initial defaults are `received`, `pending`, `pending_review`, `not_imported`, and `not_started`. Duplicate SHA-256 and storage paths are rejected. The application returns a generic duplicate/recording error and does not reveal another uploader's private record.

The database migration detects an existing incompatible table and refuses to continue when required metadata cannot be safely backfilled. It does not fabricate file metadata or raw CCPO field mappings.

## 7. Storage access and immutability model

The `ccpo-datasets` bucket must already exist and be private; this task does not create it. Authenticated upload requires an active CCPO, ownership, and the server-generated path pattern `dataset-management/uploads/<uuid>.(csv|xlsx)`. Active CCPO users may read only their own originals. Active admins may read for review. Authenticated update and delete policies are removed, so an original is immutable; corrections require a new submission/version. Orphan cleanup is a trusted operator/Admin procedure, not a CCPO capability.

The Laravel S3 disk is not used by hosted CCPO. `render.yaml` no longer supplies database-runtime or project-wide AWS storage credentials for CCPO. Supabase Storage access is token-scoped to the intended bucket policies.

## 8. Admin review access

The existing local Admin runtime remains the trusted review boundary. When `citypulse_laravel_runtime` exists, the submission migration grants it metadata SELECT/UPDATE, while the profile migration grants only editable profile fields plus `is_active`. Hosted CCPO has no Admin database credentials. Controlled import, preprocessing, retraining, and publication remain subsequent Admin tasks.

## 9. Profile role and privilege corrections

The security migration replaces the role check with exactly `tourist`, `admin`, or `ccpo`. It asserts both requested profile triggers exist and are enabled. Public registration behavior is unchanged and continues to assign `tourist` through the existing trigger.

Authenticated users receive UPDATE only for `first_name`, `last_name`, `phone_number`, `profile_picture`, and `profile_image_url`. They do not receive table-level UPDATE or UPDATE for `id`, `role`, `created_at`, or `is_active`. Admin activation is granted only to the existing Admin runtime role when present, and existing role/activation triggers remain defense in depth.

## 10. Android compatibility requirements

Android source was inspected read-only and was not modified. The existing client uses the consent-aware three-argument `update_my_location`, consent getters/setters, tourist catalog/map views, and `destination_review_summary`. No Android caller was found for `get_crime_distribution_by_zone` or `get_zone_safety_summary`.

The existing location consent migration must be applied and verified before enabling location collection. It must not be replaced by a competing two-argument implementation. Android session restoration should reject inactive, Admin, and CCPO accounts, but backend RLS/RPC authorization remains authoritative.

## 11. Location consent migration coordination

Review and deploy the existing [tourist_location_consent_migration.sql](./sql/tourist_location_consent_migration.sql) and its verification script before any location-dependent production activation. The sequence is: verify existing RPC signatures and callers, apply the consent migration in a controlled environment, run verification, then coordinate the unchanged Android contract. No location migration was executed here.

## 12. Exact migration execution order

1. Run read-only [ccpo_security_preflight.sql](../database/sql/ccpo_security_preflight.sql).
2. Review the role constraint, profiles triggers, existing grants, private bucket, and existing submission table compatibility.
3. Apply [ccpo_security_migration.sql](../database/sql/ccpo_security_migration.sql) transactionally; it fails if required profile triggers, views, or bucket prerequisites are absent.
4. Apply [ccpo_portal_submission_migration.sql](../database/sql/ccpo_portal_submission_migration.sql), which creates/verifies the submission contract and RLS.
5. Run read-only [ccpo_storage_preflight.sql](../database/sql/ccpo_storage_preflight.sql).
6. Run [ccpo_security_postflight.sql](../database/sql/ccpo_security_postflight.sql).
7. Execute the controlled-identity cases in [ccpo_security_behavioral_verification.sql](../database/sql/ccpo_security_behavioral_verification.sql) only after explicit authorization.
8. Coordinate the existing tourist consent migration separately.

No hosted migration was executed.

## 13. Exact SQL script inventory

- [ccpo_security_preflight.sql](../database/sql/ccpo_security_preflight.sql)
- [ccpo_security_migration.sql](../database/sql/ccpo_security_migration.sql)
- [ccpo_portal_submission_preflight.sql](../database/sql/ccpo_portal_preflight.sql)
- [ccpo_portal_submission_migration.sql](../database/sql/ccpo_portal_submission_migration.sql)
- [ccpo_storage_preflight.sql](../database/sql/ccpo_storage_preflight.sql)
- [ccpo_security_behavioral_verification.sql](../database/sql/ccpo_security_behavioral_verification.sql)
- [ccpo_security_postflight.sql](../database/sql/ccpo_security_postflight.sql)
- [ccpo_security_rollback.sql](../database/sql/ccpo_security_rollback.sql)
- [ccpo_portal_submission_rollback.sql](../database/sql/ccpo_portal_submission_rollback.sql)
- [tourist_location_consent_migration.sql](./sql/tourist_location_consent_migration.sql)
- [tourist_location_consent_verification.sql](./sql/tourist_location_consent_verification.sql)

PowerShell opening commands:

```powershell
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_preflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_portal_preflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_portal_submission_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_storage_preflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_behavioral_verification.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_postflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_rollback.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_portal_submission_rollback.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\docs\sql\tourist_location_consent_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\docs\sql\tourist_location_consent_verification.sql"
```

## 14. Local database rehearsal results

No PostgreSQL server or `psql` executable was available, so actual RLS, grants, trigger behavior, Storage API behavior, and transaction rehearsal remain unexecuted. Laravel tests are not presented as proof of PostgreSQL isolation.

## 15. Automated test results

- Focused CCPO/dataset/deployment tests: **15 passed, 79 assertions**.
- Full Laravel suite: **109 tests discovered; 106 passed, 3 skipped, 0 failed; 477 assertions**.
- Changed PHP syntax checks: **passed**.
- Static diagnostics for changed PHP files: **no errors**.
- Configuration, route, and Blade cache checks: **passed**.
- `git diff --check`: **passed**.
- Docker image/runtime: **blocked because Docker is unavailable**.
- Hosted Supabase checks: **not executed by design**.

## 16. Remaining hosted verification requirements

An authorized operator must verify the exact role constraint, both profile triggers, effective column privileges, helper function configuration, view privileges, RLS expressions, submission defaults/constraints, private bucket limits, immutable storage behavior, Admin review access, and active/inactive/cross-account behavior using disposable identities. The operator must also verify that no CCPO service-role, owner, Admin runtime, or broad Storage credential is present in the hosted environment.

## 17. Rollback safety

Rollback scripts no longer drop the submission table or delete files automatically. Safe rollback disables CCPO deployment mode/routes and revokes newly approved client grants while preserving data. Role support must remain while any `profiles.role='ccpo'` rows exist. Any destructive archival/teardown requires a separate approved backup and retention plan.

## 18. Remaining blockers

- Hosted SQL and Storage execution/verification remain pending.
- Local PostgreSQL rehearsal is unavailable.
- Docker build/runtime remains unavailable.
- Existing hosted profile/view/RPC/storage definitions may differ from assumptions and must be accepted only after preflight.
- The profile constraint migration assumes the existing constraint is named `profiles_role_check`; a differently named incompatible constraint must be reconciled from preflight before execution.

## 19. Final verdict

**CONDITIONAL GO for local implementation; BLOCKED for hosted activation.** The identified SQL and identity defects are corrected locally, the Laravel implementation now uses Supabase-verified identity for hosted CCPO operations, and regression tests pass. Production activation remains gated by authorized Supabase preflight/migration/postflight and controlled behavioral verification.

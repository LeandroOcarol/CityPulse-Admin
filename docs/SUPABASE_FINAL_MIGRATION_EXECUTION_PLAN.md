# CityPulse Final Supabase Migration Execution Plan

**Prepared:** 2026-12-10
**Scope:** controlled preparation only; no hosted SQL, Auth, Storage, or record changes were performed.

## 1. Readiness summary

**Assessment: CONDITIONAL GO for schema preparation; NOT READY for hosted execution or publication.**

The local SQL set is ordered around the real dependencies and is transaction-wrapped. The supplied backup is a valid pre-migration archive according to the owner-provided verification, but it covers only `public` and `routing_private`; it is not a demonstrated recovery copy for Supabase Auth or Storage metadata/objects, and full restoration has not been tested. Hosted execution must wait for the preflight results and the additional metadata-recovery evidence in Section 6.

No SQL migration, account provisioning, bucket change, policy change, Android change, or application-source change was performed during this preparation.

## 2. Exact SQL inventory

Paths below are absolute and refer to the current files in the repository.

### 2.1 Executable schema/data migrations

| Purpose | File | Transaction | Important dependency |
|---|---|---:|---|
| CCPO account security and role isolation | `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_migration.sql` | `BEGIN`/`COMMIT` | `public.profiles`, enabled profile triggers, six security-invoker views, `storage.objects`, private `ccpo-datasets` bucket |
| CCPO dataset submission metadata/RLS | `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_portal_submission_migration.sql` | `BEGIN`/`COMMIT` | `auth.users`, `is_active_ccpo()`, `ccpo_submission_object_owned()`, private bucket |
| Private CCPO bucket creation/compatibility check | `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_bucket_preparation.sql` | `BEGIN`/`COMMIT` | Supabase `storage.buckets`; only executes when approved |
| Historical processing/import structures | `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\historical_dataset_processing_migration.sql` | `BEGIN`/`COMMIT` | CCPO submissions, `crime_data`, `citypulse_laravel_runtime`; existing historical rows must already satisfy new NOT NULL fields |
| Monthly predictive run/version metadata | `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\monthly_predictive_analytics_migration.sql` | `BEGIN`/`COMMIT` | `citypulse_laravel_runtime` |
| Forecast publication tables and tourist RPC | `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\forecast_publication_delivery_migration.sql` | `BEGIN`/`COMMIT` | `is_active_tourist()`, `citypulse_laravel_runtime`; stable existing function signature must be checked |
| Temporal heatmap release tables and Android RPC | `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\temporal_crime_heatmap_migration.sql` | `BEGIN`/`COMMIT` | historical structures, `is_active_tourist()`, `citypulse_laravel_runtime`; legacy heatmap is preserved |
| Tourist location consent and revision RPCs | `C:\Users\lapiz\Desktop\CityPulse-Admin\docs\sql\tourist_location_consent_migration.sql` | `BEGIN`/`COMMIT` | `profiles`, PostGIS `extensions`, `user_locations`, `geofence_zones`, existing density RPC, runtime role |

The consent migration is intentionally a separate workstream. It should not be combined in the same SQL Editor submission with CCPO or analytics migrations.

### 2.2 Read-only preflight and postflight files

| Stage | File |
|---|---|
| CCPO security preflight | `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_preflight.sql` |
| CCPO portal preflight | `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_portal_preflight.sql` |
| CCPO Storage preflight | `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_storage_preflight.sql` |
| CCPO security postflight | `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_postflight.sql` |
| CCPO portal postflight | `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_portal_postflight.sql` |
| Android RPC catalog verification | `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\android_delivery_contract_verification.sql` |
| Forecast schema preflight | `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\forecast_publication_preflight.sql` |
| Forecast delivery preflight | `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\forecast_publication_delivery_preflight.sql` |
| Forecast schema postflight | `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\forecast_publication_postflight.sql` |
| Forecast delivery postflight | `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\forecast_publication_delivery_postflight.sql` |
| Temporal preflight | `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\temporal_crime_heatmap_preflight.sql` |
| Temporal postflight | `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\temporal_crime_heatmap_postflight.sql` |
| Tourist consent verification | `C:\Users\lapiz\Desktop\CityPulse-Admin\docs\sql\tourist_location_consent_verification.sql` |
| CCPO orphan review | `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_orphan_review.sql` |

These are queries or verification harnesses, not migrations. The Android verifier is catalog-only. The tourist verification file is designed for an isolated fixture/database and must not be treated as a hosted production test without an explicitly approved disposable-identity plan.

### 2.3 Rollback and emergency-control files

These are not part of the forward sequence and must not be run pre-emptively:

- `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_rollback.sql` — deliberate stop with manual ACL/policy restoration instructions; no blind rollback.
- `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_portal_submission_rollback.sql` — deliberate stop; preserves submissions and originals.
- `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_emergency_disable.sql` — targeted CCPO policy disable.
- `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\forecast_publication_rollback.sql` — non-destructive publication withdrawal/revocation procedure; see identified correction below.
- `C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\temporal_crime_heatmap_rollback.sql` — revokes delivery and withdraws published temporal releases while preserving evidence.
- `C:\Users\lapiz\Desktop\CityPulse-Admin\docs\sql\tourist_location_consent_rollback.sql` — disables consent/location RPC execution while retaining privacy restrictions and revision state.

### 2.4 Fixtures, rehearsals, obsolete/unsafe files

The following are local or review artifacts and are **not** hosted execution inputs: `docs/sql/tourist_location_consent_local_fixture.sql`, `docs/sql/tourist_location_consent_rehearsal_fixture.sql`, `docs/sql/incident_v2_authorization_local_fixture.sql`, `docs/sql/laravel_runtime_local_fixture.sql`, `docs/sql/laravel_runtime_local_rehearse.sql`, `docs/sql/tourist_spot_operating_hours_local_fixture.sql`, `docs/sql/tourist_spot_operating_hours_local_rehearse.sql`, and the other `docs/sql/*rehearse*.sql` files. The incident V2 correction scripts are outside this focused migration set and must not be rerun based on this plan. No file under `database/sql` is classified as obsolete solely by filename; scripts marked `REVIEW ONLY`, `READ-ONLY`, `BEHAVIORAL TEST PLAN`, rollback, or emergency are excluded from forward migration execution.

## 3. Dependency findings

### CCPO security and submissions

`ccpo_security_migration.sql` changes the exact `profiles.role` check to `tourist|admin|ccpo`, requires both existing enabled profile-protection triggers, recreates active-role SECURITY DEFINER helpers, revokes client writes to profiles and selected views/functions, and installs private-bucket policies. It does not create the `citypulse_laravel_runtime` role. It preserves existing tourist/Admin rows and does not alter incident V2, routing, geofences, or legacy heatmap data.

`ccpo_portal_submission_migration.sql` references `auth.users`, requires the helper functions from the security migration, and limits authenticated CCPO inserts to uploader-owned metadata. The table is safe to create when absent, but an existing table must already have compatible columns, non-null `file_format`/`file_size_bytes`, and every named constraint. Existing rows are not rewritten. A missing or incompatible bucket/object ownership contract must stop the migration.

The security migration dynamically removes policies that reference `ccpo-datasets`, so the Storage policy snapshot must be reviewed before execution. It intentionally leaves other buckets alone, but exact deployed profile-image and incident-evidence policies still require hosted inspection.

### Historical structures and monthly/forecast structures

The historical migration is additive but not data-independent when an existing `historical_import_records` table contains rows: it sets `content_fingerprint` and `canonical_area` NOT NULL and stops if either is missing. Empty new mapping tables are acceptable. No July–November dataset is required merely to install the structures. Official mappings, source identifiers, coverage evidence, and a real dataset are required before an operational import or publication.

The monthly migration creates private runtime-only metadata tables. It does not publish a forecast and does not replace the forecast delivery tables. The forecast delivery migration is the Android-facing publication schema and requires `citypulse_laravel_runtime`; it also creates/replaces `get_destination_forecast_v1(text,date)` and grants it only to `authenticated`. Its transaction is atomic, but `CREATE OR REPLACE FUNCTION` cannot change an existing return definition; the exact existing signature must be checked before execution. Existing published release rows also require explicit `source_mode` before the migration can continue.

The Laravel eligibility rules agree with the latest in-month policy: operational/non-experimental, explicit pending review, verified mapping, sufficient temporal evaluation, issuance no later than target-month end, publication no later than target-month end, `valid_from` within the target month and not before publication, and `valid_until` on target-month end. The database RPC additionally requires approved, eligible, published, operational, currently valid, mapping-version-matched data. Therefore installing these tables does not authorize publishing.

### Temporal heatmap and Android contract

The temporal migration creates release/cell tables, preserves `crime_heatmap_mobile`, adds batch/validity/evidence metadata, and replaces the RPC with `publication_batch_id`, `valid_from`, and `valid_until` in the documented return order. It requires active tourist authorization and only returns operational, reviewed, published, currently valid releases with methodology evidence. The RPC therefore matches the documented Android contract for batch identity and validity metadata; it does not publish any release. The Android document's synthetic example says `"Lower"`, while the SQL/code classification label is `"Lower concentration"`; this is a documentation/fixture correction to approve separately, not a reason to change the working database contract during this preparation.

### Tourist consent

The consent migration depends on the verified `profiles` and `user_locations` shapes, PostGIS functions in `extensions`, `geofence_zones`, and `get_tourist_density_by_zone()`. It removes direct client location writes and legacy overloads, preserves consent revisions, defaults missing consent to disabled, and keeps the density privacy threshold. It must be reviewed against the existing location policies because it intentionally removes direct Admin/raw-location access paths and grants the density RPC to `authenticated`, not the runtime role.

### Privileges and rerun behavior

Execution requires an authorized Supabase SQL Editor identity able to alter tables, functions, policies, grants, Storage metadata, and function ownership where requested. The scripts assume the named roles already exist; they do not create roles. `citypulse_laravel_runtime` is mandatory for forecast and monthly migrations and is effectively mandatory for the historical and consent policy/grant paths. `postgres` ownership is required by the consent migration's `ALTER FUNCTION ... OWNER TO postgres` statements.

Most migrations use `IF NOT EXISTS`, `ADD COLUMN IF NOT EXISTS`, and drop/recreate policies, so reruns are partially idempotent. They are not universally safe reruns: existing incompatible columns/constraints/rows stop; forecast return-signature conflicts can stop; function replacement and policy/grant changes can alter existing behavior; consent migration drops legacy overloads and policies. Never rerun after an uncertain SQL Editor result without a fresh read-only snapshot.

## 4. Exact execution sequence

Execute one file at a time in Supabase SQL Editor. Record the result and preserve the output before proceeding.

1. **Confirm the target and lock the change window.** Verify project/database identity, operator role, no concurrent deployment/import, and that the active Admin and tourist application paths are on hold for the relevant group. Do not paste credentials into this plan or SQL output.
2. **Run read-only CCPO checks:** `ccpo_security_preflight.sql`, `ccpo_portal_preflight.sql`, and `ccpo_storage_preflight.sql`. Stop if unsupported profile roles, missing triggers/views, unexpected existing CCPO policies, incompatible submission rows/constraints, missing required roles, or unexpected bucket settings are reported.
3. **Confirm recovery coverage.** Retain the supplied dump and obtain a current Supabase-managed/PITR recovery point or approved separate exports covering Auth users/profile identity continuity and Storage bucket/object metadata needed for the change. Confirm an operator can restore or access that recovery path. Do not proceed on the `public`/`routing_private` dump alone for Auth/Storage changes.
4. **Prepare the private bucket only if the preflight says it is absent and the bucket name is approved:** execute `ccpo_bucket_preparation.sql`. Stop if it reports an incompatible existing bucket or unexpected policy conflict.
5. **Re-run `ccpo_storage_preflight.sql`.** Continue only when `ccpo-datasets` is private, 50 MiB-limited, MIME-restricted as intended, and existing policy/grant output has been reviewed.
6. **Apply CCPO security:** execute `ccpo_security_migration.sql`. Its own transaction must commit without exception. On any exception, treat the transaction as rolled back, capture the error, and do not continue.
7. **Postflight CCPO security:** execute `ccpo_security_postflight.sql`. Require the exact role check, both enabled triggers, no client profile-role/self-activation writes, RLS/policy output as reviewed, and no accidental unrelated bucket/policy change.
8. **Apply CCPO submission metadata:** execute `ccpo_portal_submission_migration.sql`. Require a clean commit and no existing-row compatibility error.
9. **Postflight CCPO submission:** execute `ccpo_portal_postflight.sql`; then run the structural portion of `ccpo_security_postflight.sql` again if policy output changed. Require RLS, expected constraints, client insert columns limited to uploader fields, and runtime privileges only as approved. Do not create CCPO accounts or run behavioral cases yet.
10. **Apply tourist consent as a separate approved workstream.** First run read-only checks from the existing consent contract/verification procedure against an approved isolated environment and confirm the hosted `user_locations`, PostGIS, density RPC, and runtime policies. If approved, execute `C:\Users\lapiz\Desktop\CityPulse-Admin\docs\sql\tourist_location_consent_migration.sql` alone. Then run its verification only in an isolated disposable database unless the owner separately approves controlled identities. Stop on any missing dependency or any unexpected change to tourist accounts, existing locations, or density behavior.
11. **Run historical preconditions:** execute `forecast_publication_delivery_preflight.sql` for role/extensions/base-table evidence, and inspect `crime_data`, `ccpo_dataset_submissions`, historical tables, incident V2, and geofence references with read-only queries. Do not load the July–November dataset.
12. **Apply historical structures:** execute `historical_dataset_processing_migration.sql`. Require a clean commit. If it stops on missing fingerprints/areas, do not backfill or fabricate values; preserve the transaction rollback and obtain reviewed evidence.
13. **Postflight historical structures:** verify all five historical tables, RLS, runtime policies/privileges, indexes, and that no `crime_data`, incident, geofence, or legacy heatmap rows changed. Empty mapping tables are an acceptable installation state.
14. **Apply monthly predictive metadata:** execute `monthly_predictive_analytics_migration.sql`. Require the runtime role and clean commit. No run or forecast row should be inserted by this preparation.
15. **Postflight monthly metadata:** verify both tables, RLS, runtime-only grants/policies, and zero publication side effects.
16. **Run forecast preflights:** execute `forecast_publication_preflight.sql` and `forecast_publication_delivery_preflight.sql`. Before proceeding, additionally inspect the existing `get_destination_forecast_v1(text,date)` identity/return definition and existing release rows for null/incompatible source mode. Stop if the existing function has a conflicting return definition or if existing releases cannot be reconciled without data changes.
17. **Apply forecast delivery structures:** execute `forecast_publication_delivery_migration.sql`. Require a clean commit. Do not insert mappings, predictions, or releases and do not publish.
18. **Run both forecast postflights:** `forecast_publication_postflight.sql` and `forecast_publication_delivery_postflight.sql`. Require RLS, exact policies, runtime grants, authenticated-only RPC execution, and anonymous execution denied. Behavioral tests require approved isolated identities and are not implied by structural success.
19. **Run temporal preflight:** execute `temporal_crime_heatmap_preflight.sql`. Require legacy `crime_heatmap_mobile` still present if it existed before, historical provenance/coverage structures present, and runtime role present.
20. **Apply temporal structures:** execute `temporal_crime_heatmap_migration.sql`. Require a clean commit. Do not generate or publish a release.
21. **Run temporal postflight and Android catalog verification:** execute `temporal_crime_heatmap_postflight.sql`, then `android_delivery_contract_verification.sql`. Require both RPC signatures to expose the documented fields, including temporal batch/validity metadata, and anonymous execution denied. Do not treat catalog output as behavioral proof.
22. **Final hold point:** keep monthly forecasts and temporal releases unpublished until official source/mapping evidence, verified completeness, methodology evidence, Admin review, and controlled delivery tests are complete. The legacy mobile heatmap remains unchanged and is not a recent temporal release.

## 5. PowerShell file-opening commands and expected results

The owner can open each file with the exact commands below and then paste only the approved, one-at-a-time SQL into Supabase SQL Editor.

```powershell
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_preflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_portal_preflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_storage_preflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_bucket_preparation.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_postflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_portal_submission_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_portal_postflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_behavioral_verification.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_orphan_review.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\docs\sql\tourist_location_consent_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\docs\sql\tourist_location_consent_verification.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\forecast_publication_delivery_preflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\historical_dataset_processing_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\monthly_predictive_analytics_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\forecast_publication_preflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\forecast_publication_delivery_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\forecast_publication_postflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\forecast_publication_delivery_postflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\temporal_crime_heatmap_preflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\temporal_crime_heatmap_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\temporal_crime_heatmap_postflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\android_delivery_contract_verification.sql"
```

For every `BEGIN`/`COMMIT` migration, expected result is one clean committed transaction and no SQL error. Any error, timeout, unexpected row count, unexpected policy/grant, or changed legacy object is a stop condition. For read-only files, expected result is catalog output only; `ROLLBACK` is expected where present. For postflights, “present” is not enough: compare the actual constraints, policies, grants, function identity, and RLS flags with the approved output.

## 6. Backup coverage and limitations

The owner supplied `C:\Users\lapiz\CityPulse-Backups\CityPulse-20261210-200912.dump` with pg_dump exit code 0, 382583 bytes, 438 TOC entries, successful archive listing, PostgreSQL server 17.6, pg_dump 17.12, and `public`/`routing_private` scope. The file exists at that path. `pg_restore` was not available on the current PATH for an independent listing in this preparation, so those archive-verification results are recorded as owner-provided evidence. Full restoration has not been tested.

Before hosted execution, add a recovery point or approved export covering Auth user continuity and Storage bucket/object metadata/objects, and confirm its restore path. The supplied dump is useful for public schema rollback and review, including profiles and application data, but must not be represented as a complete Supabase project backup. Preserve a second immediately-pre-change recovery point if the project exposes PITR/snapshot support.

## 7. Recovery procedures

1. If a transactional migration errors before commit, do not continue. Capture SQL Editor output and rerun read-only preflight after the transaction is confirmed rolled back.
2. If the commit result is unknown, do not rerun. Use a new read-only snapshot and the project recovery point before deciding.
3. For CCPO, disable the deployed CCPO route/mode first, preserve all metadata and uploaded originals, and use `ccpo_emergency_disable.sql` only after reviewing its target policies. Use the two CCPO rollback files as manual-procedure markers; neither performs a blind destructive rollback.
4. For forecast delivery, use the reviewed publication withdrawal/revocation procedure only after verifying its object names; do not delete release evidence or predictions.
5. For temporal delivery, revoke delivery and withdraw published releases with the temporal emergency script; preserve releases/cells for investigation.
6. For tourist consent, use the consent rollback only to disable RPC execution. Keep consent rows, revisions, direct-write restrictions, and deletion-on-withdrawal privacy behavior intact.
7. Never restore broad grants from memory. Restore only ACLs/policies captured in the preflight snapshot, or restore the approved project recovery point under the owner’s recovery procedure.

## 8. Identified blockers and corrections requiring approval

- Hosted preflight has not been run; current hosted schema, roles, policies, function signatures, and existing rows remain unverified.
- Auth/Storage metadata recovery is not covered by the supplied dump evidence and must be added before CCPO bucket/security changes.
- The official CCPO raw-file schema, stable source identifier, geographic mappings, crime-type mappings, and completeness evidence are still required before import or operational publication, but not for installing empty supporting structures.
- The forecast rollback file references `public.forecast_delivery_app`, while the forward migration drops that view and does not recreate it. Do not execute that rollback unchanged; approve a correction or use a reviewed manual emergency procedure.
- The temporal Android synthetic fixture uses `"Lower"` while the SQL/code classification label is `"Lower concentration"`. Correct the fixture/documentation separately; do not change the working SQL contract without approval.
- Exact deployed profile-image and incident-evidence Storage policies remain outside this focused preparation and require read-only hosted inspection before claiming complete cross-bucket isolation.
- No production forecast or temporal heatmap may be published. Installation is not publication and must not be reported as delivery readiness.

## 9. Final handoff

The immediate next action is a controlled, read-only preflight review against the hosted project followed by owner approval of the recovery coverage and the two corrections above. Once those conditions pass, execute the numbered sequence one file at a time. Keep the tourist consent workstream separate, preserve existing accounts and legacy data, and defer real historical import and all publication until evidence and controlled behavioral verification are available.

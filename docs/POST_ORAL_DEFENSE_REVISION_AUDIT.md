# CityPulse post-oral-defense revision audit

**Audit date:** 2026-12-07
**Scope:** Laravel Admin Portal checkout, local analytics artifacts, Supabase contracts present in the repository, and Android-facing contracts that can be inferred from those artifacts.
**Mode:** Read-only. No migration, hosted write, retraining, forecast publication, source-code implementation, dependency installation, commit, or push was performed.

## 1. Executive summary

**Overall recommendation: CONDITIONAL GO for implementation planning; NO-GO for claiming that R1/R2/R3 are already operational.**

The Laravel application is a usable admin shell with shared authentication middleware, CRUD controllers, validation, pagination in several directories, local dataset staging, a static forecast registry, a shared heatmap view, and an opt-in restricted PostgreSQL runtime connection. It is **extendable** for all four revisions, but the revision-critical workflow is not yet end-to-end:

- **R1:** The current forecast artifacts are static local files. The latest registered artifact is the December 2026 experimental forecast with a **2026-06-30** cutoff, six-month horizon, unresolved geographic mapping, and `NOT VERIFIED` predictive validation. No recurring update, import-to-crime-data, retraining, approval, publication, or rollback lifecycle exists in Laravel.
- **R2:** `crime_heatmap_mobile` already exposes `period_start` and `period_end`, so non-destructive temporal metadata exists. The admin controller reads the entire view without a date filter. Filtering therefore needs a new contract or a parameterized aggregation/view; it must not be implemented as a visual relabeling of one all-history aggregate.
- **R3:** A dedicated CCPO role is not implemented. `EnsureAdmin` and multiple controllers require exactly `admin`; the current Supabase/RLS contract is represented mainly by SQL artifacts and cannot be treated as hosted verification. CCPO should begin as a least-privilege submission/review workflow, not an unrestricted administrator account.
- **R4:** This is primarily a business-model/documentation decision. Billing and entitlements are not necessary to satisfy the panel revision and should not precede institutional/data-sharing decisions.

The largest blockers are verified current CCPO data, official geographic identifier mapping, institutional data-sharing authorization, hosted Supabase catalog/RLS verification, Android source/contract verification, and an operational job/queue/approval design.

## 2. Audit evidence and limits

### Confirmed repository evidence

- Branch is `main`; the worktree was dirty before this audit. `git status` reported modified controllers, views, CSS, and tests plus untracked `CITYPULSE_AUDIT.md`, `docs/`, `experimental_evaluation/`, `scripts/`, private artifacts, and new tests/services. These changes were preserved and not normalized.
- The supplied `C:/Users/lapiz/Desktop/Projects/CityPulse/CityPulse/docs/sql/incident_v2_auth_preflight.sql` is readable. It is a `BEGIN TRANSACTION READ ONLY` catalog/preflight script that rolls back; it is not proof that the hosted project was queried in this audit.
- The Android repository path is not readable from this workspace (access denied while resolving `C:/Users/lapiz/Desktop/Projects/CityPulse`). Android compatibility is consequently **unverified**.
- No hosted Supabase connection was attempted. The local `.env` was not reproduced in this report and no credential/token value is exposed.

### Verification status

| Evidence type | Result |
|---|---|
| PHP unit tests | **PASS: 38 tests, 111 assertions** via `vendor/bin/phpunit tests/Unit` |
| Python evaluation tests | **NOT RUN:** configured venv lacks `pytest`; no dependency was installed |
| `php artisan test` | **INCONCLUSIVE:** no output and no completion within the audit run; terminated, not classified as pass/fail |
| Broad selected feature run | **INCONCLUSIVE:** no output and no completion; terminated |
| Hosted Supabase verification | **NOT PERFORMED** |
| Android APK/source contract test | **NOT AVAILABLE** |
| Browser/manual runtime verification | **NOT PERFORMED** |

Checked-in evaluation reports state prior preprocessing and temporal-validation rehearsals passed, but those are historical artifacts and are not a fresh execution in this audit.

## 3. Current architecture assessment

### Laravel

- `routes/web.php` defines one web application, `/admin/*` routes, and one `admin` middleware group. Modules include accounts, spots, incidents, crime records, safety alerts, geofences, heatmap, density map, reports, notifications, datasets, ratings, and predictive analytics.
- `app/Http/Middleware/EnsureAdmin.php:11-50` authorizes by a session snapshot whose role must equal `admin` and checks a stored Supabase token expiry. It does not support CCPO or permission-level authorization.
- `AdminAuthController.php:27-169` authenticates against Supabase password auth, then performs a profile lookup and requires profile role `admin`. It supports either `profiles.id` or `profiles.user_id`, which is compatibility-oriented but increases contract ambiguity.
- Controllers use `DB::table` directly rather than a domain/repository layer. This is reusable for a small portal but couples UI actions to table/view names, columns, PostGIS expressions, and the selected connection.
- Read directories commonly use `paginate(8)` (`CrimeRecordController.php:116-118`, `IncidentReportController.php:194-196`, `TouristAccountController.php:182-184`, `TouristSpotController.php:112-114`, `SafetyAlertController.php:114-116`, `RatingFeedbackController.php:119-121`). Geofences, heatmap, density, and report exports use unpaginated `get()` calls, which are growth bottlenecks.
- `config/database.php:102-116` contains an opt-in `pgsql_runtime` least-privilege connection. The active default connection is not automatically changed by this configuration.
- `config/queue.php:10-120` provides Laravel queue drivers, but no application job, scheduler command, recurring forecast task, or retraining command is present in `routes/console.php`.

### Supabase contract evidence

The repository contains local fixtures, rehearsal scripts, and SQL preparation/verification documents for Incident V2, runtime roles, tourist-location consent, and operating hours. These are useful contract artifacts but are not a canonical schema migration set. The supplied preflight names `incident_contract.write_control`, RPCs `public.submit_incident_v2`, `public.review_incident_v2`, `public.correct_incident_location_v2`, and trigger `incident_contract.guard_incident`; it also checks RLS policies, role membership, and `auth.uid()`.

The Laravel layer references tables/views including `profiles`, `tourist_spots`, `incidents`, `incident_types`, `crime_data`, `crime_heatmap_mobile`, `geofence_zones`, `safety_alerts`, `user_locations`, `trip_history`, `reviews`, notification tables, and `tourist_spot_operating_hours`. A hosted catalog check is required before any schema or permission claim is finalized.

### Security posture

Positive controls confirmed in source:

- session regeneration on login and invalidation/token regeneration on logout (`AdminAuthController.php:145-190`);
- exact role check and token expiry in middleware (`EnsureAdmin.php:13-48`);
- CSRF-protected web forms through Laravel conventions;
- coordinate/radius/status validation in CRUD controllers;
- private incident image retrieval and token-bound Incident V2 RPC client;
- dataset uploads stored under a private disk, UUID path, SHA-256 fingerprint, bounded preview, and duplicate detection (`DatasetManagementService.php:36-103`);
- SQL artifacts explicitly prepare a non-superuser, non-bypass-RLS runtime role.

Risks/limitations:

- authorization is role-wide (`admin`) rather than capability-based; every admin currently has broad operational access;
- session authorization relies on cached role data and does not re-check profile activation/role on every request;
- direct table writes and raw PostGIS SQL are spread across controllers; exact hosted grants/RLS are not proven here;
- dataset manifest is a JSON file, not a durable transactional/audited database workflow;
- unpaginated map/export queries and synchronous file validation can exhaust request memory/time;
- no visible rate limiting, queue isolation, import lock, model registry database, audit-log service, or monitoring contract was found in application code.

## 4. Existing functionality inventory

| Module | Source evidence | Assessment |
|---|---|---|
| Admin login/session | `AdminAuthController`, `EnsureAdmin`, `/admin/login` | IMPLEMENTED; hosted role/profile/RLS behavior unverified |
| Dashboard/notifications | `AdminDashboardController`, `AdminNotificationController` | IMPLEMENTED; counts and recent lists are query-backed; notifications have bounded reads and sync logic |
| Tourist accounts | `TouristAccountController` | IMPLEMENTED; paginated, status update; exact personal-data exposure needs hosted/RLS review |
| Tourist spots/ratings | `TouristSpotController`, `RatingFeedbackController` | IMPLEMENTED; spots/ratings paginated; storage contract and Android consumer unverified |
| Crime records | `CrimeRecordController` | IMPLEMENTED CRUD and pagination; no dataset-import linkage |
| Incidents | `IncidentReportController` | IMPLEMENTED/partially dual-contract; V2 RPC path is feature-flagged and direct legacy paths remain; occurrence timestamp is shown on detail but directory/report filtering uses submission `created_at` |
| Safety alerts | `SafetyAlertController` | IMPLEMENTED lifecycle/status filtering; Android publication contract unverified |
| Geofences | `GeofenceZoneController` | IMPLEMENTED CRUD with deletion guards; index loads all zones; Android synchronization unverified |
| Heatmap | `SafetyHeatMapController`, `CrimeHeatmapPresentation` | IMPLEMENTED display of shared aggregated view; no user-selected temporal filter |
| Tourist density | `TouristDensityMapController`, aggregator/demo services | IMPLEMENTED with availability/demo handling; location freshness/consent and scale require hosted verification |
| Reports/export | `ReportController` | IMPLEMENTED PDF/XLSX and date filters; exports use unpaginated `get()` |
| Dataset management | `DatasetManagementController`, `DatasetManagementService`, `HistoricalDatasetValidator` | PARTIALLY IMPLEMENTED: stage/validate only; no approval/import/retrain/publish/rollback |
| Predictive analytics | `PredictiveAnalyticsController`, `ForecastRegistry` | IMPLEMENTED presentation/eligibility checks over static artifacts; no production lifecycle |

## 5. R1 — recent and updated predictive safety analytics

### Confirmed data and artifact state

The checked-in reconstruction report (`docs/P0_3_predictive_reproducibility_temporal_validation.md`) records the source workbook as `Crime-Data-Jan-1-2025-Jun-30-20261.xlsx`, covering 2025-01-01 through 2026-06-30, with 8,226 source rows, 80 areas, 1,360 training rows, 1,021 observed area-month combinations, and 339 explicit zero combinations. The workbook is a local/private external dependency, not a Supabase feed.

`resources/data/forecast-registry.json:1-58` registers:

- July 2026 baseline: one month ahead, input June 2026, cutoff 2026-06-30, 80 area labels, geographic status `UNVERIFIED`, predictive validation `NOT VERIFIED`, and not approved for official deployment.
- December 2026 experimental: six months ahead, input June 2026, cutoff 2026-06-30, `experimental: true`, geographic status `UNVERIFIED`, predictive validation `NOT VERIFIED`, and “verified July 2026 crime inputs are unavailable.”

The December artifact can functionally reproduce its preserved 80-area output according to `docs/PA-001_december_experimental_forecast_functional_verification.md`; that is not accuracy validation or operational approval.

### Training/evaluation finding

`experimental_evaluation/run_one_month_temporal_validation.py:74-89` uses a reproducible Random Forest configuration (500 trees, seed 42, balanced classes, minimum leaf size 2) and `:106-145` uses chronological expanding windows with a conservative one-month availability lag. The checked-in report records 10 eligible windows/800 rows, RF accuracy 65.375%, balanced accuracy 65.226%, macro F1 65.362%, and a persistence baseline macro F1 64.903%. This is modest comparative evidence for a one-month research evaluation, not December forecast accuracy.

The corrected six-month report documents zero eligible issue-date-aware windows under the six-month minimum history rule. Therefore a six-month operational claim is not scientifically supported by the available data. A one-month horizon is the defensible initial production candidate, subject to real publication-lag measurement and prospective monitoring.

### Automation finding

No code path was found that turns a validated upload into `crime_data`, rebuilds training features, trains/evaluates a model, writes a registry entry, publishes a forecast, or rolls back a release. `DatasetManagementService` ends with `ready_for_import`; the controller explicitly says at `DatasetManagementController.php:99` that no operational records are imported. The registry is a checked-in JSON file, and forecast paths are local private artifacts. New crime records therefore do **not** automatically change predictions.

### Feasibility options

| Option | Reuse | Required changes | Risk/cost | Verdict |
|---|---|---|---|---|
| A. Manual admin update/retrain | validator, reconstruction script, registry presentation, existing tests | admin command/UI, durable run metadata, training worker, temporal evaluation, approval/publish/rollback | Lowest initial cost; high human error and reproducibility risk | EXTENDABLE, suitable pilot |
| B. CCPO submit → admin approve → controlled retrain | validator, private staging, existing admin auth, audit artifacts | CCPO role, submission tables, review UI, row corrections/versioning, import transaction, job, approval gates | Moderate build/operations; depends on agreement and data format | EXTENDABLE, recommended first institutional workflow |
| C. Scheduled processing/retraining with approval | all B components plus queue/scheduler/model registry/monitoring | background workers, locks, immutable artifacts, drift/quality gates, notifications, rollback | Highest ops and security complexity; recurring compute/storage | REQUIRES REFACTORING for current app |
| D. Hybrid: scheduled validation, manual publish | A+B plus automated readiness report | scheduler only for validation/features; humans approve model publication | Balanced; avoids autonomous safety publication | EXTENDABLE, recommended target |

### Recommended lifecycle

1. CCPO submission with source authority, reporting period, coverage semantics, schema version, hash, and sensitive-data declaration.
2. Malware/file/type/size validation; required fields; coordinates and official area mapping; category mapping; duplicate and overlap detection.
3. Immutable staging version and row-level errors; no operational writes.
4. CCPO correction/resubmission; administrator review and approval/rejection with audit trail.
5. Transactional import to a versioned historical crime staging/curated layer; preserve source row IDs and provenance.
6. Reconstruct features using a fixed, versioned preprocessing contract; record cutoff and publication-lag evidence.
7. Queue-based training; temporal expanding-window evaluation against persistence/majority baselines; fail closed on insufficient history or geographic mismatch.
8. Generate a versioned forecast artifact and metadata; admin approval gate; publish only approved artifacts.
9. Expose current forecast with coverage/cutoff/horizon/validation labels; retain prior approved version for rollback.
10. Monitor late-arriving records, drift, class imbalance, failures, and stale publication.

External dependencies are a current CCPO dataset, official PSGC/barangay mapping and boundary authority, institutional agreement, measured reporting delay, and a production job/storage/monitoring environment.

## 6. R2 — historical versus recent dangers

The data model already distinguishes `crime_data.crime_date`, `incidents.occurred_at`, `incidents.created_at`, and review timestamps in the application (`CrimeRecordController.php:44-48`, `IncidentReportController.php:786-793`). The incident directory orders by `created_at` (`IncidentReportController.php:194`) while the detail view displays both occurred and submitted times (`resources/views/admin/incident-reports/show.blade.php:78-80`). Reports use `created_at` for incidents and `crime_date` for crime records (`ReportController.php:30-106`). This is enough for non-destructive filtering, but not yet a unified provenance contract.

`crime_heatmap_mobile` includes `period_start`/`period_end` (`SafetyHeatMapController.php:24-38`). The controller loads every cell, derives one min/max coverage label, and has no query parameter or SQL predicate (`:50-80`). This indicates the current aggregate preserves a coverage period, not necessarily per-incident or multi-period slices. A last-7/30/90-day or custom filter cannot be trusted from the existing view unless the view is known to be rebuilt per requested period.

### Recommended presentation semantics

| Layer | Meaning | Default handling |
|---|---|---|
| Historical police records | verified curated `crime_data`, filtered by occurrence/crime date | all available with explicit coverage label |
| Recent police records | verified police records in selected occurrence range | separate layer/filter |
| Tourist reports | unverified submissions, keyed by occurred/submitted date and status | separate, opt-in, never merged into crime counts |
| Reviewed tourist reports | administratively reviewed reports | separate reviewed-report layer; provenance retained |
| Active alerts | operational advisories by `starts_at`/`ends_at` and active flag | current active-period query |
| Risk zones | configured operational geometry/classification | independent of historical filter unless explicitly approved |
| Forecast | future model output with issue/cutoff/horizon | independent versioned layer |

Candidate choices (7, 30, 90 days, 6/12 months, all, custom) are feasible as UI/query parameters. The recommended first implementation is a server-side date-range query or versioned RPC/view returning `period_start`, `period_end`, `source_type`, `source_status`, and coverage metadata. Use indexed date columns and separate aggregates for verified crime, reviewed incidents, and unverified reports.

The timeframe filter should initially affect **visualization and reports only**. It must not silently alter route scoring, active geofences, or alert policy; those are separate decisions and the existing routing methodology/risk weights remain unchanged.

## 7. R3 — CCPO portal and permissions

### Architecture comparison

| Option | Assessment |
|---|---|
| A. CCPO role in existing Laravel | Best reuse; requires capability middleware, provisioning, RLS/grants, audit trail, and scoped UI |
| B. Separate Laravel app/shared Supabase | Duplicates auth/contracts and increases synchronization/security cost; unjustified now |
| C. Restricted submission portal with admin approval | **Recommended first step**; smallest trust boundary and supports staged data without granting operational powers |
| D. Hybrid | CCPO submits/corrects and views validation; admin approves/imports/trains/publishes |

Current `EnsureAdmin` and `AdminAuthController` cannot admit CCPO without code and database contract changes. The exact profile role constraint, auth trigger, RLS policies, storage policies, RPC privileges, and role provisioning must be verified in hosted Supabase before implementation. The supplied preflight is appropriate evidence to run by an authorized operator later, but was not executed here.

### Proposed least-privilege matrix

| Capability | Tourist | CCPO | Admin |
|---|---:|---:|---:|
| View approved historical records | No/direct mobile contract only | Yes, scoped | Yes |
| Add individual crime record | No | Optional, own submitted staging only | Yes, approved workflow |
| Upload CSV/XLSX | No | Yes, private staging | Yes |
| Edit/correct submitted dataset | No | Own submission before approval | Yes |
| Review validation results | No | Yes, own submissions | Yes |
| Approve/reject/import | No | No | Yes, ideally two-person approval |
| Initiate retraining | No | No | Yes, controlled job |
| Publish/rollback forecast | No | No | Yes |
| Manage tourist accounts | Own account | No | Yes |
| Manage geofences/alerts | No | No | Yes |
| Access tourist reports | Own submitted reports | Scoped operational need only | Yes, audited |
| Access personal/location data | Own minimum | No by default; aggregate only | Need-to-know, audited |
| View audit logs | No | Own submission history | Yes |

Dataset workflow requirements: CSV/XLSX validation, file hash, source/period fields, coordinates and area mapping, category mapping, duplicate/overlap policy, correction versions, preview, transactional import, import history, row-level rejection, audit events, rollback checkpoint, private storage, and sensitive-field scrubbing. The existing validator supports normalized headers, dates, area/classification, duplicate candidates, repeated blotter groups, bounded previews, and `observed_records_only`; it does not implement those approval/import controls.

## 8. R4 — sustainability

Actual cost drivers to document and measure are Google Maps/Routes request volume, Supabase database/auth/storage/bandwidth, Laravel hosting, file retention, queue/model compute, monitoring, administrator review, and support. No provider price or revenue assumption is asserted here.

| Model | Likely customer/value | Technical impact | Recommendation |
|---|---|---|---|
| Free core + institutional subscriptions | city/CCPO/tourism office; dashboards, reporting, data governance | institutional accounts, tenant/scoping, billing optional | Strongest safety/accessibility fit |
| Freemium tourist app | private tourists; convenience/personalization | entitlements, paywall, billing, support | Defer; never paywall core safety warnings |
| Government/tourism partnership | public institution; reports, data exchange, service agreement | role/scoping, audit, SLA, data governance | Primary partnership hypothesis, not a confirmed customer |
| Private tourism partnerships/sponsorship | hotels, guides, attractions | partner accounts/content separation; conflict-of-interest controls | Optional secondary revenue |
| Hybrid | public core + institutional/private services | combines above governance and entitlement work | Long-term option |

R4 does not require billing, subscriptions, payment processing, or entitlements. First produce a cost-and-sustainability brief with scenarios and institutional/privacy assumptions. Implement billing only after an approved paying-customer model and legal/data-protection review.

## 9. Scalability and performance

Confirmed bottlenecks are unpaginated geofence/density/heatmap reads, full-report `get()` exports, JSON manifest inventory/linear search, synchronous spreadsheet validation, local private storage, direct controller queries, and no observed scheduler/worker/lock/monitoring implementation. These are not evidence of a numeric capacity limit.

Recommended tests and acceptance criteria (to be measured, not claimed):

- representative PostgreSQL `EXPLAIN (ANALYZE, BUFFERS)` for crime date, incident occurred/submitted date, alert active window, geofence spatial, and heatmap period queries;
- import benchmark at 8,226, 20k, 50k, and 100k rows, with bounded memory and asynchronous processing;
- concurrent read/load test for admin directories, heatmap, alert feed, and forecast endpoint;
- map/routing request budget and rate-limit test;
- failure/retry/rollback test for partial imports, worker failure, storage loss, and stale forecast;
- acceptance targets should be approved before measurement; at minimum require no unbounded result set in interactive pages, deterministic import idempotency, no partial operational import, and explicit stale-data/error states.

## 10. Cross-platform contracts and routing concern

### Contracts needing Android verification

| Contract | Current Laravel evidence | Likely Android consumer | Compatibility risk |
|---|---|---|---|
| `crime_heatmap_mobile` | columns `grid_x`, `grid_y`, `latitude`, `longitude`, `incident_count`, `period_start`, `period_end` | mobile heatmap | new timeframe query/version must preserve current columns and semantics |
| `geofence_zones` | center PostGIS point, radius, type, alert message; admin CRUD | geofence monitoring/route exposure | newly created rows may be delayed, filtered, or not visible to Android |
| `safety_alerts` | active/scheduled/expired lifecycle, zone relation | alert feed | status/timezone/published fields must remain compatible |
| `incidents` / Incident V2 RPCs | `submit_incident_v2`, `review_incident_v2`, `correct_incident_location_v2`; V2 feature flag | report submission/status/history | RPC payload/status/revision contract must be verified against APK |
| forecast artifact/endpoint | Laravel local registry; comments explicitly say not connected to Supabase or Android routing | forecast display if any | no supported published mobile forecast contract is proven |
| profile role/status | `profiles.role`, `profiles.is_active` | login/account lifecycle | adding CCPO must not change tourist role/status values |
| entitlements | no current contract | future premium features | additive nullable/endpoint contract only after R4 approval |

For each contract, preserve existing response fields, add versioned fields rather than rename/remove, and require Android contract tests or a confirmed APK consumer before deployment. Exact request/response schemas, auth claims, RLS visibility, Edge Functions, and caches require Android source plus hosted Supabase verification.

### Existing unchanged Safety-Aware Route concern

This is a separate regression, not a panel requirement. A newly created admin zone is written by `GeofenceZoneController` but there is no proof in this repository that Android immediately reads it, that an Edge Function/mobile view refreshes, or that a cache invalidates. An unchanged route does not prove a routing-weight defect. Investigate, without changing weights/methodology:

1. verify the zone row and active/public fields in hosted Supabase;
2. verify Android query/RPC/Edge Function and auth visibility;
3. compare timestamps/version/cache headers and client refresh behavior;
4. confirm route input contains the new zone;
5. only then isolate algorithm behavior.

## 11. Traceability matrix

| ID | Official requirement | Current implementation | Reuse | Missing functionality / required changes | Affected modules / dependencies | Security impact | Effort | Verdict |
|---|---|---|---|---|---|---|---|---|
| R1 | Recent, updated predictive analytics | Static July/December local artifacts; cutoff 2026-06-30; both not deployable/verified | validator, reconstruction script, registry, evaluator, tests | versioned data/model registry, CCPO/admin workflow, import, temporal evaluation, queue, approval, publish, rollback | datasets, crime data, analytics, heatmap/mobile; CCPO data, PSGC mapping, measured lag | stale or unvalidated forecast could mislead tourists | M–L | EXTENDABLE for one-month controlled workflow; six-month release BLOCKED |
| R2 | Isolate incident timeframes | date fields exist; heatmap has coverage metadata but controller loads all | date validation, report filters, heatmap view/presentation | parameterized/server-side aggregates, provenance/status layers, indexed date queries, coverage labels | crime/incident/heatmap/reports/Android; schema/view/RPC decision | mixing unverified and verified danger signals | M | EXTENDABLE |
| R3 | CCPO portal for historical data updates | exact-admin auth only; dataset staging only | Laravel portal, validation, private storage, runtime-role SQL artifacts | CCPO role/capabilities, provisioning/RLS/grants, approval/import/audit/rollback, scoped data access | auth, datasets, crime, analytics, storage; institutional agreement and hosted verification | privilege escalation, police/personal-data exposure | L | EXTENDABLE as restricted submission portal; BLOCKED until agreement/hosted contract |
| R4 | Review business model | no billing/entitlement code | existing core app and institutional reporting | business/cost model documentation; billing only if later approved | product/operations; customer and pricing evidence | safety accessibility and privacy | S for documentation; L if billing | READY for documentation; implementation not required |

Verdict meanings follow the requested definitions. `BLOCKED` is used only where an external dependency prevents a safe implementation decision; it does not mean the Laravel architecture must be discarded.

## 12. Prioritized issues

| Priority | Finding | Action before implementation |
|---|---|---|
| P0 | No proof that hosted role/RLS/storage/RPC permissions match the intended security boundary | authorized read-only catalog/preflight and negative authorization tests |
| P0 | Forecast artifacts are not current/approved and six-month issue-date validation has no eligible windows | do not publish; obtain current data and approve horizon/methodology |
| P1 | Dataset staging stops before import/approval/retrain | design durable versioned workflow and transaction boundaries |
| P1 | No CCPO role/capability model | approve permission matrix, institutional agreement, provisioning and RLS design |
| P1 | Heatmap cannot currently filter by requested timeframes | define source/provenance contract and server-side aggregate strategy |
| P1 | Android source unavailable and geofence/heatmap/alert/forecast contracts unverified | obtain Android Codex/source or contract fixtures before breaking changes |
| P1 | Unbounded map/report reads and synchronous local manifest/spreadsheet processing | benchmark and introduce pagination/background jobs before scale claims |
| P2 | Incident list/reports emphasize submitted timestamps while detail has occurrence timestamp | make date semantics explicit per module and query |
| P2 | No application audit-log/monitoring/rollback component for new workflows | add before CCPO production use |
| P3 | Freemium/billing/entitlements | defer until business approval and privacy/accessibility review |

## 13. Recommended implementation sequence

1. Obtain approvals: CCPO data-sharing scope, official geography mapping, forecast horizon, provenance semantics, and whether R2 affects only visualization.
2. Run hosted read-only Supabase preflight and negative authorization tests; obtain Android contracts/source.
3. Define versioned data contracts and migration plan without executing it yet.
4. Build R3 restricted submission/staging/review with audit trail and no operational import.
5. Add R2 server-side verified/recent aggregates and labels while preserving existing fields and route methodology.
6. Implement controlled one-month R1 pipeline with temporal evaluation, approval, publication, and rollback; keep six-month artifacts experimental.
7. Perform Android compatibility, routing-cache, load, failure, and security tests.
8. Write R4 sustainability/business-model revision; defer billing unless explicitly approved.

## 14. Questions requiring approval

1. Is CCPO authorized to provide data, and what fields/retention/access may be shared?
2. Which official PSGC/barangay/boundary mapping is authoritative?
3. Should R2 affect visualization/reports only, or also any operational decision? No routing change is assumed.
4. Is one-month forecasting the approved initial horizon while six-month validation is blocked?
5. Who may approve imports, retraining, and forecast publication, and is dual approval required?
6. What is the source-of-truth Android contract and cache refresh policy for heatmap, zones, alerts, incidents, and forecasts?
7. Which business-model scenario should be documented, and is software billing explicitly out of scope?
8. What deployment environment will run queues, scheduled validation, private storage, monitoring, and backups?

**Final decision:** proceed to design/approval and read-only hosted/Android contract verification (**CONDITIONAL GO**). Do not begin production publication or claim that any panel revision is operationally complete until the P0/P1 blockers above are resolved.

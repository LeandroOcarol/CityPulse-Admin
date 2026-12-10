# CCPO Portal Foundation Report

**Date:** 2026-12-07
**Scope:** CityPulse Admin Laravel repository only. No hosted Supabase change, deployment, account provisioning, or Android repository modification was performed.

## 1. Executive summary

Implemented a locally testable CCPO Portal foundation with a distinct `ccpo` role boundary, deployment-mode isolation, separate authentication entry point, protected dashboard, submission history, and private dataset intake that reuses the existing CSV/XLSX validator. Uploaded submissions remain staging records and do not import crime records, change heatmaps, or publish forecasts.

Readiness is **CONDITIONAL GO**. Local route/config/syntax checks and focused tests pass. Hosted Supabase role/RLS/storage verification, real CCPO provisioning, Android contract verification, and Render build execution remain external gates.

## 2. Existing architecture findings

- Laravel 13.17 on PHP 8.3+ with Supabase Auth/PostgreSQL contracts and Blade UI.
- Existing authentication was an Admin-only Supabase password flow with session-backed role and token expiry.
- Existing dataset management uses private local staging, SHA-256 duplicate detection, bounded preview, and `HistoricalDatasetValidator`; it stops before import.
- Existing forecast artifacts and preprocessing are local/research-oriented; no automated upload-to-import-to-retrain-to-publish lifecycle exists.
- The worktree was already dirty before this task. Existing modifications and untracked audit/analytics work were preserved.
- Hosted Supabase catalog, grants, RLS policies, storage policies, and Android source were not verified in this workspace.

## 3. Implemented foundation architecture

1. `CITYPULSE_PORTAL_MODE` selects `admin` or `ccpo`.
2. `EnsurePortalMode` fails closed for invalid modes and returns 404 for a route belonging to another deployment.
3. Admin routes remain protected by the existing Admin role middleware; CCPO routes use dedicated `EnsureCcpo` middleware.
4. `CcpoAuthController` authenticates through Supabase, then accepts only an active backend profile whose role is exactly `ccpo`.
5. `CcpoPortalController` exposes dashboard and submission intake/history only.
6. `DatasetManagementService::stage()` now records submitting account, source type, declared coverage, validation/review/import/processing states, while retaining the existing private staging behavior.
7. SQL preparation files define the durable metadata contract without executing it.

The current local fallback manifest is retained for compatibility. A hosted CCPO deployment must migrate metadata to durable Supabase storage/database and use private object storage before activation.

## 4. Role and permission matrix

| Capability | Tourist | CCPO | Administrator |
|---|---:|---:|---:|
| CCPO login/portal | No | Yes, active account only | No |
| Admin login/admin routes | No | No | Yes, admin mode |
| Upload CSV/XLSX staging | No | Yes | Yes |
| View own submission history | No | Yes | Yes |
| View other submissions | No | No in shell | Yes |
| Approve/reject/import | No | No | Not implemented in this task; future admin workflow |
| Retrain/publish/rollback | No | No | Existing future boundary; not implemented here |
| Tourist profiles/location/trips/evidence | No | No | Existing admin scope, subject to hosted verification |

Role values are never accepted from the browser. Self-promotion/reactivation is not implemented as a portal capability. Inactive sessions are rejected by protected middleware; login checks the trusted profile.

## 5. Selective deployment behavior

- `CITYPULSE_PORTAL_MODE=admin`: Admin login and all existing `/admin/*` functionality are available; `/ccpo/*` is unavailable.
- `CITYPULSE_PORTAL_MODE=ccpo`: only CCPO login and `/ccpo/*` routes are available; `/admin/login` and `/admin/*` return 404 before controller execution.
- Any other value fails closed with HTTP 503 when the mode middleware runs.
- Route/config caching was verified locally.
- Deployment mode is an additional boundary, not a replacement for role authorization.

## 6. CCPO portal route inventory

| Method | Route | Purpose |
|---|---|---|
| GET/POST | `/ccpo/login` | Separate CCPO authentication |
| GET | `/ccpo/dashboard` | Protected shell dashboard |
| GET | `/ccpo/submissions` | Current account submission history |
| GET/POST | `/ccpo/submissions/create`, `/ccpo/submissions` | CSV/XLSX submission |
| POST | `/ccpo/logout` | Session invalidation and CSRF-protected logout |

## 7. Dataset submission contract

The reusable submission record contains: UUID, source organization, original filename, private storage path, SHA-256, submitter, source type, declared coverage start/end, validation status, review status, import status, processing status, validation result, timestamp, and future failure/review provenance fields.

State intent: `received/validating` → `validation_failed` or `ready_for_import`; review remains `pending_review` until future administrative approval. Import and processing remain `not_imported`/`not_started` in this task. Approval is not presented as import or forecast publication.

The actual supported parser contract was reused: CSV and XLSX with existing header mapping. No official CCPO file structure was invented. Declared coverage is optional until the official source format is confirmed.

## 8. Existing components reused

- `DatasetManagementService`
- `HistoricalDatasetValidator`
- existing private filesystem disk abstraction
- Supabase password authentication endpoint and profile lookup convention
- Laravel CSRF/session regeneration/invalidation
- CityPulse Blade/CSS branding language
- existing admin dataset pages and future preprocessing/forecast boundaries

## 9. New or modified files

New foundation files include `config/citypulse.php`, CCPO controllers, three middleware classes, CCPO Blade views, `public/css/ccpo.css`, `tests/Feature/CcpoPortalTest.php`, `Dockerfile`, `render.yaml`, and four SQL review artifacts. Existing files modified for route/mode/auth/session integration include `routes/web.php`, `bootstrap/app.php`, `EnsureAdmin.php`, `AdminAuthController.php`, `DatasetManagementService.php`, and `.env.example`.

The numerous other modified files shown by Git were pre-existing work in the dirty worktree and were not reverted or normalized.

## 10. Required database migrations and SQL scripts

- `database/sql/ccpo_portal_preflight.sql` — read-only hosted catalog/policy preflight.
- `database/sql/ccpo_portal_submission_migration.sql` — proposed durable table and own-row RLS policies; **manual review required**.
- `database/sql/ccpo_portal_postflight.sql` — read-only verification after approved migration.
- `database/sql/ccpo_portal_submission_rollback.sql` — rollback for the proposed table/policies; **manual review required**.

No SQL was executed. Administrative review/import policies and Supabase Storage policies intentionally remain unfinalized until the preflight confirms the existing project contract.

## 11. Hosted security verification status

**UNVERIFIED.** No hosted connection or credentials were used. Before activation, verify profile role constraints, `is_active`, RLS, storage bucket privacy, authenticated grants, service/runtime roles, RPCs, and negative cross-role access tests. Do not use a service-role or database-owner credential in the public CCPO service.

## 12. Android compatibility findings and follow-up

The Android repository was not modified and was not available for contract verification in this workspace. Required follow-up: confirm that Android accepts only tourist accounts for tourist-only functions, rejects/does not provision `ccpo` accounts, preserves existing profile role values, and that new dataset metadata is not exposed to mobile clients. Existing heatmap, incident, alerts, geofence, routing, and forecast response fields must remain unchanged unless versioned and contract-tested.

## 13. Render Free Web Service compatibility findings

Prepared a provider-neutral Docker path using a standard Apache/PHP image, runtime `PORT`, `0.0.0.0` binding, production debug defaults, startup config/route/view caching, and no Python/ML dependencies. Persistent files must use private Supabase Storage and durable metadata; Render local disk is not a source of truth. Docker was unavailable locally, so the image was not built or started. Official Render documentation was reviewed: Free services have ephemeral filesystems, idle spin-down, and no persistent disks/workers/cron on the free compute plan; treat quotas and account availability as deployment prerequisites.

## 14. Deployment prerequisites

1. Run and review the read-only Supabase preflight.
2. Approve/revise the SQL table, RLS, Storage, and narrowly scoped admin-review contracts.
3. Configure `CITYPULSE_PORTAL_MODE=ccpo`, production `APP_KEY`, `APP_DEBUG=false`, secure session cookies, Supabase Auth values, restricted database credentials, private object storage, and `DATASET_MANAGEMENT_METADATA_STORE=database`.
4. Confirm database-backed sessions are available and migrated.
5. Provision active CCPO accounts only after hosted and Android negative tests pass.
6. Build/start the Docker image and perform browser smoke/security tests.

## 15. Test results

| Check | Result |
|---|---|
| Focused CCPO + existing dataset tests | **PASS: 9 tests, 38 assertions** |
| PHP syntax checks for new PHP/view/config/SQL-named files | **PASS** |
| `php artisan route:list` | **PASS: 66 routes registered** |
| `php artisan config:cache` | **PASS** |
| `php artisan route:cache` | **PASS** |
| `php artisan view:cache` | **PASS** |
| `git diff --check` | **PASS** |
| Full Laravel suite | **PASS: 106 tests, 455 assertions; 103 passed, 3 skipped** after clearing configuration cache |
| Docker build/start | **BLOCKED:** `docker` executable unavailable |
| Hosted Supabase integration | **NOT RUN** |
| Android contract tests | **NOT AVAILABLE** |

## 16. Existing functionality regression assessment

Admin route names and controllers remain in place. Admin mode remains the default. Existing dataset tests pass. Admin authentication now rejects inactive profiles when the trusted profile exposes `is_active`; protected sessions carrying an explicit inactive flag are rejected. The full suite passed 103 tests with 3 documented skips.

## 17. Remaining blockers and security risks

- Hosted RLS/grants/storage are unverified.
- Durable metadata is prepared but not migrated; local manifest storage is unsuitable for Render persistence.
- No admin approval/import pipeline exists yet.
- No official CCPO raw file schema or geographic mapping has been supplied.
- Android source/contracts are unverified.
- Docker and current Render free-tier behavior were not verified locally.
- Supabase profile lookup compatibility (`profiles.id` versus `profiles.user_id`) should be reduced to the confirmed canonical contract before provisioning.

## 18. Decisions made without explicit user guidance

- Used `CITYPULSE_PORTAL_MODE` because it is additive, Laravel-config-cache compatible, and preserves local Admin default behavior.
- Chose a restricted submission-only CCPO shell; CCPO cannot approve, import, retrain, publish, or access tourist operational data.
- Kept the current local manifest as a compatibility fallback while preparing the durable hosted contract.
- Used the existing validator’s verified CSV/XLSX/header mapping rather than inventing an official CCPO schema.

## 19. Minimal implementation path

Run preflight, approve durable metadata/storage policies, provision a small number of active CCPO accounts, validate submissions, and keep administrative review/import manual. Do not publish forecasts from uploads until the later import and evaluation task is complete.

## 20. Extended implementation path

Add durable submission repository, row-level correction/error records, admin approval/rejection, transactional import with provenance, queued preprocessing, temporal evaluation, model/forecast registry, approval/publish/rollback, audit logs, monitoring, and Android contract tests. Keep the current route and state boundaries as the integration surface.

## 21. Recommended next task and dependencies

**Next task:** hosted-contract verification and admin review/import workflow. Dependencies: authorized Supabase read-only access, official CCPO sample file, official geographic mapping, Android contract/source access, and an approved reviewer/provisioning policy.

## 22. Final readiness verdict

**CONDITIONAL GO** for local foundation review and the next implementation task. **BLOCKED** for hosted activation until database/storage/RLS, Android role isolation, durable persistence, Docker/Render smoke tests, and full regression verification are completed.

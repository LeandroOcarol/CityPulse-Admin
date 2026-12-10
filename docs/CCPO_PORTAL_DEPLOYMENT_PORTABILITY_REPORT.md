# CCPO Portal Deployment Portability Report

**Date:** 2026-12-07
**Scope:** Task 1.1; existing CityPulse Laravel repository only. No hosted Supabase changes, account provisioning, deployment, Android modification, or paid service creation.

## Executive summary

The original foundation was **partially provider-independent**: portal mode, authorization, routes, and Laravel contracts were provider-neutral, but the first Dockerfile used the Laravel development server and cached configuration at image build time. Dataset staging also assumed a local JSON manifest and local filesystem path, which would lose data on an ephemeral host.

This task corrected those portability risks without changing portal functionality. The container now uses Apache/PHP, accepts a runtime port, requires a pre-existing `APP_KEY`, caches configuration only after environment injection, and performs no migrations. Dataset staging supports a private Laravel filesystem disk plus an optional database-backed metadata store; local manifest/local disk remains the explicit development fallback. The final readiness verdict is **CONDITIONAL GO**.

## Existing deployment architecture findings

- One Laravel repository with `CITYPULSE_PORTAL_MODE` selecting Admin or CCPO routes.
- Existing Dockerfile used `php artisan serve` and cached configuration during image build.
- No `.dockerignore` existed.
- `DatasetManagementService` manually resolved a local disk root and persisted metadata in `datasets.json`.
- Session configuration defaulted to database but the Render manifest selected database sessions without proving a hosted sessions table.
- Supabase Storage and durable metadata were documented as future requirements but were not wired into the staging service.

## Was the original implementation portable?

**Partially.** The Laravel controllers, middleware, routes, Supabase Auth flow, and portal-mode boundary were portable. The container startup/config cache and local staging persistence were not portable to ephemeral hosting without changes.

## Provider-specific dependencies identified

- Render-specific `PORT` handling belongs only in the container entrypoint/Render manifest; core PHP logic does not inspect a hosting-provider name.
- `render.yaml` remains the Render deployment descriptor only.
- The application uses standard `PORT`, `APP_*`, database, Supabase, session, trusted-proxy, and S3-compatible environment settings.
- No Render API, worker, cron, persistent disk, or provider SDK was added.

## Changes made and reasons

- Replaced the development-server container with PHP 8.3 Apache and required production extensions.
- Added [docker/entrypoint.sh](../docker/entrypoint.sh) to validate `APP_KEY`, configure Apache's runtime port, and cache config/routes/views after secrets are injected.
- Added [.dockerignore](../.dockerignore) to exclude secrets, tests, private data, caches, development dependencies, and local datasets from the build context.
- Added `config/trustedproxy.php` and environment-controlled proxy trust.
- Added `DATASET_MANAGEMENT_METADATA_STORE` configuration.
- Updated `DatasetManagementService` to store files through Laravel's configured disk, validate a temporary copy, and optionally persist submission metadata in `ccpo_dataset_submissions`.
- Changed Render's prepared configuration to encrypted cookie sessions, private S3-compatible storage, and database-backed metadata.
- Added the provider-neutral [CCPO_PORTAL_DEPLOYMENT_GUIDE.md](CCPO_PORTAL_DEPLOYMENT_GUIDE.md).

## Generic Docker compatibility assessment

The Dockerfile is now compatible in design with Render, other container hosts, standard Linux Docker, and local Docker. It binds Apache to `0.0.0.0` on `PORT`, builds assets, does not include Python/ML dependencies, does not run migrations, and fails safely without `APP_KEY`. Actual image build/runtime verification remains blocked because Docker is not installed in the current environment.

## Render compatibility assessment

`render.yaml` uses a free web service, the same Dockerfile, `/up` health checks, and no paid disk/worker/cron/database. Official Render documentation confirms Docker web services, `0.0.0.0`/`PORT` binding, HTTP health checks, and ephemeral Free-service filesystems. Free services can spin down after inactivity and local filesystem changes are lost; therefore Supabase Storage and durable database metadata are mandatory. Render plan availability and quotas remain subject to the current account/terms.

## Alternative hosting compatibility requirements

Other Docker hosts need only inject the same environment variables, route their public port to `PORT`, provide HTTPS/proxy configuration, and provide durable private storage/database access. Institutional/native PHP hosting needs PHP 8.3 extensions, Composer, a `public/` document root, writable Laravel cache paths, shared/persistent sessions, and a private object store.

## Storage and session persistence findings

Local mode intentionally continues to use the JSON manifest and local private disk for existing tests/development. Hosted mode must set `DATASET_MANAGEMENT_DISK=s3` and `DATASET_MANAGEMENT_METADATA_STORE=database` after the reviewed SQL migration. Cookie sessions are the simple single-web-service ephemeral-hosting default in `render.yaml`; a shared database/Redis session store is an alternative if cookie-size or multi-instance requirements arise.

## Portal isolation and security findings

The provider remains independent of role enforcement. Admin mode hides CCPO routes by middleware; CCPO mode returns 404 for Admin routes before controller execution. CCPO authentication still requires a trusted active `ccpo` profile, and protected middleware rejects wrong roles/inactive session flags. No tourist or CCPO access boundary was weakened.

## Exact test results

| Check | Result |
|---|---|
| Unit suite | PASS: 38 tests, 111 assertions |
| CCPO + dataset focused suite | PASS: 9 tests, 38 assertions |
| PHP syntax checks | PASS for modified PHP/config/Blade-related files |
| Config cache | PASS |
| Route cache | PASS |
| Blade/view cache | PASS |
| Git diff check | PASS |
| Docker build/start | BLOCKED: Docker executable unavailable |
| Hosted Supabase | NOT RUN |
| Render deployment | NOT RUN |
| Android compatibility | NOT AVAILABLE |
| Full Laravel suite | PASS: 106 tests, 455 assertions; 103 passed, 3 skipped, after clearing configuration cache |

## Docker verification status

Static inspection is complete. The actual `docker build`, container startup, Apache port binding, and `/up` probe remain unexecuted because Docker is unavailable. No Docker installation was attempted.

## Full regression status

Focused existing dataset functionality remains passing. The full Laravel suite passed after clearing the configuration cache: 103 passed and 3 skipped. A cached-config run produced environment-artifact failures, so the cache was cleared before the authoritative run.

## Modified files

Deployment portability files: [Dockerfile](../Dockerfile), [.dockerignore](../.dockerignore), [docker/entrypoint.sh](../docker/entrypoint.sh), [render.yaml](../render.yaml), [config/dataset_management.php](../config/dataset_management.php), [config/session.php](../config/session.php), [config/trustedproxy.php](../config/trustedproxy.php), [bootstrap/app.php](../bootstrap/app.php), [.env.example](../.env.example), [DatasetManagementService.php](../app/Services/DatasetManagementService.php), and the prepared SQL migration.

Documentation: [CCPO_PORTAL_DEPLOYMENT_GUIDE.md](CCPO_PORTAL_DEPLOYMENT_GUIDE.md) and this report. Existing unrelated dirty-worktree changes were preserved.

## Remaining blockers

1. Docker runtime verification is unavailable locally.
2. Hosted Supabase migration/RLS/storage grants are not verified or applied.
3. The official CCPO raw data format and geographic mapping remain unconfirmed.
4. Docker build/runtime and hosted integration remain unverified.
5. Render deployment and alternative hosting have not been exercised.

## Decisions made without explicit guidance

- Apache was selected over `artisan serve` for a portable production web image.
- Runtime config caching was selected to preserve host-injected `APP_KEY`, portal mode, URLs, and credentials.
- Cookie sessions were selected for the simple Render single-service path because they avoid ephemeral local session files; a shared session backend remains supported as a documented alternative.
- Database metadata plus S3-compatible private storage is the hosted persistence contract; the manifest remains local-only compatibility behavior.

## Recommended next task

Run the prepared Supabase preflight and review the database/storage policies, then complete the admin approval/import workflow. In parallel, run the Docker build and full PHPUnit suite on a machine with Docker and a stable test runtime.

## Final readiness verdict

**CONDITIONAL GO** for provider-independent local implementation and deployment review. **BLOCKED** for hosted activation until durable Supabase persistence, security verification, Docker smoke testing, and full regression results are complete.

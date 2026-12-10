# CityPulse CCPO Portal Deployment Guide

This guide describes the same Laravel application running locally, in a portable container, on Render Free Web Service, on another Docker host, or on an institutional/native PHP server. It does not authorize hosted database changes or deployment.

## 1. Deployment architecture

The application is one Laravel repository. `CITYPULSE_PORTAL_MODE=admin` exposes the existing Admin Portal; `CITYPULSE_PORTAL_MODE=ccpo` exposes only CCPO authentication and submission routes. Hosting provider selection is external to Laravel business logic.

The portable container uses PHP 8.3 with Apache, Composer, Node/Vite-built assets, PostgreSQL support, private object storage, and runtime environment configuration. No Python or machine-learning dependency is needed for the CCPO web runtime.

## 2. Generic application requirements

- PHP 8.3 or a compatible PHP 8.3 container.
- Laravel dependencies from `composer.lock`.
- Node/npm only during asset build, unless prebuilt assets are supplied.
- PostgreSQL connectivity for hosted Supabase/runtime data.
- Supabase Auth credentials and a restricted database role.
- Private S3-compatible storage for raw submissions.
- HTTPS and a reverse proxy in front of the application.

## 3. PHP extensions and dependencies

The Docker image installs `bcmath`, `gd`, `intl`, `mbstring`, `opcache`, `pdo_pgsql`, and `zip`. Composer installs the Laravel, PhpSpreadsheet, and PDF dependencies declared by the repository. Native hosting must provide equivalent extensions before `composer install` and asset compilation.

## 4. Environment variable reference

Never commit real values.

| Variable | Purpose |
|---|---|
| `APP_ENV` | `local`, `testing`, or `production` |
| `APP_DEBUG` | Must be `false` in hosted production |
| `APP_KEY` | Persistent Laravel encryption key; generate once and store as a secret |
| `APP_URL` | Canonical HTTPS URL |
| `CITYPULSE_PORTAL_MODE` | `admin` or `ccpo` |
| `PORT` | HTTP listen port supplied by a host; container defaults to 8080 |
| `DB_CONNECTION` / `DB_RUNTIME_URL` | Restricted PostgreSQL runtime connection |
| `SUPABASE_URL` / `SUPABASE_KEY` | Supabase Auth client configuration |
| `DATASET_MANAGEMENT_DISK` | `local` for development; `s3` for hosted persistence |
| `DATASET_MANAGEMENT_METADATA_STORE` | `manifest` locally; `database` after the reviewed SQL is applied |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_BUCKET`, `AWS_ENDPOINT`, `AWS_DEFAULT_REGION` | S3-compatible private storage settings |
| `SESSION_DRIVER` | `array`/`file` for local tests; `cookie` for the simple ephemeral-hosting path, or a verified shared database/Redis store |
| `SESSION_ENCRYPT` | Recommended `true` for cookie sessions |
| `SESSION_SECURE_COOKIE` | `true` behind HTTPS |
| `SESSION_SAME_SITE` | Usually `lax` |
| `TRUSTED_PROXIES` | Explicit proxy addresses or the provider-approved value |
| `DATASET_MAX_UPLOAD_KB` | Upload limit |

`config:cache` must run after these values are injected. Do not bake a production config cache into the image.

## 5. Local Windows development

1. Copy `.env.example` to `.env` and set `APP_KEY`.
2. Use `CITYPULSE_PORTAL_MODE=admin` for existing Admin work.
3. Keep `DATASET_MANAGEMENT_DISK=local` and `DATASET_MANAGEMENT_METADATA_STORE=manifest` for the current local staging tests.
4. Run `composer install`, `npm install`, `npm run build`, and `php artisan serve`.
5. Run the focused PHPUnit suites before changing the deployment mode.

## 6. Generic Docker build and startup

```powershell
docker build -t citypulse-ccpo .
docker run --rm -p 8080:8080 `
  -e APP_KEY="base64:GENERATED_SECRET" `
  -e APP_ENV=production `
  -e APP_DEBUG=false `
  -e APP_URL=http://localhost:8080 `
  -e CITYPULSE_PORTAL_MODE=ccpo `
  citypulse-ccpo
```

The image uses Apache on `0.0.0.0`, honors `PORT`, builds assets, caches configuration/routes/views at startup, and refuses to start without `APP_KEY`. It never runs migrations automatically.

## 7. Render Free Web Service

Use the repository `render.yaml` or configure a Docker web service using the same `Dockerfile`. Set `CITYPULSE_PORTAL_MODE=ccpo`, production secrets, private S3-compatible storage, and the reviewed database metadata store. `/up` is the health-check path.

Render forwards traffic to the service port and requires binding to `0.0.0.0`; the container reads `PORT`. Render Free services have an ephemeral filesystem, may spin down after inactivity, and do not provide persistent disks, one-off jobs, or workers on the free compute plan. Do not store submissions, metadata, sessions, or backups in the container filesystem. See the official [Render web services documentation](https://render.com/docs/web-services), [health checks documentation](https://render.com/docs/health-checks), and [free services limitations](https://render.com/docs/free).

## 8. Alternative Docker providers

Provide the same image, inject the same variables, map the provider port to `PORT`, configure HTTPS/proxy headers, and configure a health check at `/up`. Do not copy `render.yaml` into provider logic; only adapt the host's deployment manifest.

## 9. Institutional server

Use Docker with a reverse proxy, or PHP-FPM/Apache or PHP-FPM/Nginx with equivalent extensions. Keep `APP_KEY`, Supabase credentials, database credentials, and storage credentials in the institutional secret store. Restrict inbound access, enable TLS, configure backups for Supabase/database/storage, and monitor failed logins/uploads.

## 10. Native PHP/Laravel hosting

Point the web root at `public/`, enable URL rewriting, run `composer install --no-dev --optimize-autoloader`, build Vite assets, set writable `storage/` and `bootstrap/cache/`, configure a shared session backend, and run `php artisan config:cache`, `route:cache`, and `view:cache` after environment injection. Never expose the repository root as the document root.

## 11. Supabase connectivity and restricted credentials

Use a least-privilege runtime role or narrowly scoped RPCs. Do not use a service-role key or database-owner credential in the public CCPO service. Apply and verify the prepared SQL only after a read-only catalog preflight and explicit approval. The existing SQL files are preparation artifacts, not proof of hosted state.

## 12. Persistent storage and sessions

Hosted raw files use the configured private S3-compatible disk. The service validates a temporary local copy, then deletes the temporary file. Hosted metadata uses `ccpo_dataset_submissions` through the database metadata store; the local JSON manifest is development-only. Cookie sessions avoid local session files for the simple single-web-service path; use a verified shared database/Redis session store if cookie size or multi-service requirements make that necessary.

## 13. HTTPS and reverse proxy

Terminate TLS at the approved proxy/provider, forward HTTPS headers, set `SESSION_SECURE_COOKIE=true`, and configure `TRUSTED_PROXIES` narrowly. Do not set a wildcard proxy trust value unless the host's documented network boundary supports it.

## 14. Health-check and startup verification

Verify: container starts with a supplied `APP_KEY`; `/up` returns success; the selected portal login is reachable; the other portal returns 404; protected routes reject anonymous/tourist/wrong-role sessions; storage writes are private; metadata writes reach the durable database; and no migration runs during startup.

## 15. Safe migration procedure

1. Back up/confirm the hosted database recovery path.
2. Run `ccpo_portal_preflight.sql` read-only.
3. Review grants, RLS, storage policy, role mapping, and Android impact.
4. Obtain explicit approval.
5. Apply the reviewed migration manually in a controlled environment.
6. Run `ccpo_portal_postflight.sql` read-only.
7. Test negative authorization paths.
8. Only then set hosted metadata mode to `database`.

## 16. Deployment security checklist

- Persistent `APP_KEY`; no generated key on restart.
- `APP_DEBUG=false`.
- HTTPS and secure, HTTP-only, SameSite cookies.
- Restricted DB/storage credentials.
- Private upload bucket and no public file URLs.
- Database-backed metadata for hosted use.
- No migrations in container startup.
- Admin/CCPO mode and role checks both enabled.
- CSRF and logout behavior verified.
- Upload limits and duplicate checks enabled.
- No secrets in Git, image layers, logs, or reports.

## 17. Free-tier limits and cost considerations

The target remains zero additional recurring hosting expense, subject to provider terms and usage limits. Render Free is suitable for a pilot but is not a guarantee of production availability: idle spin-down, ephemeral filesystems, included instance hours, bandwidth/build limits, and no free persistent disk/worker/cron must be accepted. Supabase Storage/database usage and external API usage remain separate quotas/cost considerations.

## 18. Troubleshooting and rollback

- **Container exits:** confirm `APP_KEY`, PHP extensions, and Composer build output.
- **Wrong portal appears:** inspect `CITYPULSE_PORTAL_MODE` after startup config caching.
- **HTTPS/session loop:** inspect `APP_URL`, `SESSION_SECURE_COOKIE`, proxy trust, and forwarded protocol.
- **Uploads disappear:** verify S3 disk and database metadata store; never use local production storage.
- **Metadata table error:** do not switch to a local manifest in production; complete the approved migration.
- **Rollback:** redeploy the last verified image, restore previous environment values, and keep SQL rollback manual and approved. Do not drop the metadata table while submissions depend on it.

## 19. Verified versus unverified environments

Verified locally: focused PHPUnit tests, PHP syntax, route/config/view caching, and diff checks. Not verified: Docker build/start because Docker is unavailable, hosted Supabase, public Render deployment, native Linux hosting, alternative providers, and Android compatibility.

## 20. Moving to another provider

Copy the repository and Docker image, inject the same standard environment variables, map the provider's listen port to `PORT`, configure HTTPS/health checks, provision durable private object storage and database access, run the approved migration procedure, and execute the route-isolation/storage/session smoke tests. No application logic or authentication code should change.

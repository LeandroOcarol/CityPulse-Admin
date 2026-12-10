# CityPulse — Forecast Publication and Delivery

## Executive summary

The local foundation now separates forecast generation, eligibility, review, publication, and withdrawal. Research and experimental forecasts remain non-publishable. Operational publication is fail-closed until verified baseline evidence, geographic mappings, temporal evaluation, timing, and hosted Supabase activation are available.

## Implemented locally

- `ForecastEligibilityService` evaluates operational mode, mapping status, evaluation sufficiency, artifact metadata, and prospective timing.
- `ForecastPublicationService` supports Admin-only approve/reject, publish, and withdraw transitions in the private generated registry.
- Registry updates are locked and atomic; prior forecast versions are retained.
- Research forecasts remain `RESEARCH_ONLY`; operational versions begin `PENDING_REVIEW` or `BLOCKED`.
- Historical processed artifacts now retain a separate SHA-256 checksum, run identifier, submission identifier, and normalized-row validation.
- Imported historical records do not become coordinate-eligible without verified incident coordinates.
- Contiguous cutoff calculation now requires confirmed reporting, geographic coverage, and evidence references.
- Python forecast input validation now checks strict months, chronology, nonnegative values, severity-weighted scores, and cutoff-bounded evaluation.

## Publication state model

`Generated → Pending Review → Approved → Published`, with `Rejected`, `Blocked`, `Withdrawn`, `Superseded`, and `Expired` terminal or controlled alternatives. Approval never publishes automatically. Late-issued forecasts are blocked from operational publication.

## Supabase publication schema

[forecast_publication_delivery_migration.sql](../database/sql/forecast_publication_delivery_migration.sql) prepares release metadata, area predictions, verified destination mappings, validity indexes, and RLS-enabled tables. It has not been executed. [forecast_publication_preflight.sql](../database/sql/forecast_publication_preflight.sql), [forecast_publication_postflight.sql](../database/sql/forecast_publication_postflight.sql), and [forecast_publication_rollback.sql](../database/sql/forecast_publication_rollback.sql) are review-only procedures.

The future Android contract is destination-scoped and returns only currently valid published data: `forecast_id`, `destination_id`, `geographic_identifier`, `geographic_area`, `predicted_risk_level`, `target_month`, `historical_input_cutoff`, `model_version`, `issued_at`, `valid_from`, `valid_until`, `published_at`, and `contract_version`. Unmapped destinations return unavailable; raw crime records, models, training data, diagnostics, and unapproved forecasts are never delivered.

## Hosted execution order

1. Review the existing security and storage preflight.
2. Run [forecast_publication_preflight.sql](../database/sql/forecast_publication_preflight.sql).
3. Prepare and verify the private publication tables and destination mapping evidence.
4. Apply [forecast_publication_delivery_migration.sql](../database/sql/forecast_publication_delivery_migration.sql) transactionally.
5. Run [forecast_publication_postflight.sql](../database/sql/forecast_publication_postflight.sql).
6. Execute behavioral tests with controlled tourist, inactive, CCPO, Admin, and anonymous identities in an isolated database.
7. Activate delivery only after RLS and mapping evidence are independently verified.

## Verification

- Existing generator verification: 80 research predictions for July 2026; no publication.
- Focused Laravel tests after this change: **25 passed, 123 assertions** for predictive, dataset, and dynamic-feature paths; **3 passed, 6 assertions** for eligibility state decisions.
- Full Laravel suite: **126 passed, 3 skipped, 0 failed, 536 assertions**.
- PHP syntax, configuration cache, route cache, Blade cache, Python syntax, and `git diff --check`: passed.
- Hosted Supabase/RLS verification: pending; no hosted writes were performed.
- Local PostgreSQL rehearsal: remains unavailable under the documented Windows environment limitation.

## Local demonstration

```powershell
Set-Location "C:\Users\lapiz\Desktop\CityPulse-Admin"
php artisan optimize:clear
php artisan serve --host=127.0.0.1 --port=8000
```

Use an active Admin session at `/admin/predictive-analytics`. Research generation is available for local demonstration. Operational publication remains blocked unless verified operational evidence is registered; no hosted release is created by this implementation.

## Completion correction

Forecast publication is no longer treated as complete from a local registry update alone. The current `ForecastPublicationService` requires the release tables on the configured connection, persists release metadata and predictions transactionally, and records withdrawal in the database. Hosted persistence, RLS, and tourist delivery remain unverified because hosted Supabase was not accessed. If the local publication schema is unavailable, the registry is not marked published.

## Critical files

```powershell
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\ForecastEligibilityService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\ForecastPublicationService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\MonthlyPredictiveAnalyticsService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\DatasetManagementService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\scripts\generate_monthly_forecast.py"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\forecast_publication_delivery_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\forecast_publication_preflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\forecast_publication_postflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\forecast_publication_rollback.sql"
```
# Current completion addendum

The current implementation uses the stable forecast identity and immutable prediction design documented in [FORECAST_INTEGRITY_AND_DELIVERY_COMPLETION_REPORT.md](./FORECAST_INTEGRITY_AND_DELIVERY_COMPLETION_REPORT.md). The tourist RPC is prepared as `public.get_destination_forecast_v1(text, date)` in the review-only migration, but it has not been executed against PostgreSQL. Local verification is SQLite-only: the focused integrity tests passed 11/11 and the full Laravel suite passed 131 tests with 3 PostgreSQL integration tests skipped because `RUNTIME_INTEGRATION_PORT` is not configured.

# CityPulse — Forecast Integrity and Delivery Completion

## Executive summary

This phase corrects the remaining forecast integrity defects without changing the temporal heatmap implementation or Android source. Operational feature generation now resolves one evidence-backed baseline and authoritative contiguous cutoff. Zero-reporting is explicit and evidence-backed. Forecast artifacts and prediction identities are validated more strictly. Review records bind evidence fingerprints. Publication uses stable release identity, immutable prediction rows, database-allocated versions under transaction locking, atomic supersession, and database-authoritative withdrawal. The review-only migration adds `public.get_destination_forecast_v1` with active-tourist authorization and Manila validity checks.

## Implemented corrections

- Added `OperationalBaselineResolver` for strict baseline selection, complete-month boundaries, evidence fields, mapping fingerprints, and artifact fingerprints.
- Added controlled `POST /admin/datasets/coverage/zero` confirmation using source, month, evidence, geographic confirmation, administrator, and conflict checks.
- Strengthened research feature parsing: required fields, nonnegative integer counts, and duplicate area-month rejection.
- Strengthened Python schema validation for finite values, integer fields, month-number consistency, target score/class consistency, and chronological training selection.
- Added generated artifact paths/checksums and evidence identity metadata.
- Required explicit active administrator evidence (`is_active === true`) for review, publication, and withdrawal.
- Removed publication-time deletion of prediction rows. Retries reconcile stable forecast identity; conflicting evidence is rejected.
- Added transaction-scoped PostgreSQL advisory locking and database-derived release version allocation.
- Added stable mapping-version requirements and rejected display-name fallback for operational prediction publication.
- Added review-only RPC `public.get_destination_forecast_v1(text, date)`.

## RPC contract

`get_destination_forecast_v1(p_destination_id text, p_target_month date DEFAULT NULL)` requires `public.is_active_tourist()`, resolves only active verified destination mappings, enforces mapping-version compatibility, returns only operational approved published releases valid on the Asia/Manila current date, and returns an explicit `unavailable` row when no release is valid. Anonymous, inactive, CCPO, Admin, withdrawn, superseded, expired, research, experimental, and future-valid releases are excluded or rejected. The SQL is review-only and not executed.

## Verification

The focused integrity set passed: **11 tests, 33 assertions**. The full Laravel suite passed: **131 tests, 547 assertions**, with **3 skips** and no failures. The suite ran with explicit `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:` overrides; the test harness also fail-closes if the metadata connection is not isolated SQLite. Configuration, route, and Blade caches were each built successfully under the isolated override and then cleared; no generated test cache remains. SQLite does not verify PostgreSQL RLS. Hosted Supabase was not accessed. PostgreSQL migration/RLS/RPC execution remains pending.

Python end-to-end execution remains blocked: the repository virtual environments reference the removed interpreter `C:\Users\lapiz\AppData\Local\Programs\Python\Python310\python.exe`. No replacement environment or dependency download was performed.

## Status checklist

| Requirement | Status |
|---|---|
| Shared authoritative baseline selection | Implemented but awaiting PostgreSQL verification |
| Strict baseline boundaries | Implemented and locally testable |
| Baseline artifact verification | Implemented but awaiting fixture/database verification |
| Baseline overlap protection | Existing import protection retained; awaiting PostgreSQL verification |
| Reporting coverage confirmation | Implemented but awaiting PostgreSQL verification |
| Verified zero-reporting support | Implemented but awaiting PostgreSQL verification |
| Contiguous cutoff enforcement | Implemented but awaiting PostgreSQL verification |
| Historical feature validation | Implemented and locally testable |
| Verified zero-crime observations | Implemented and locally testable |
| Python training validation | Implemented in script; syntax/end-to-end pending |
| Actual Python end-to-end execution | Blocked by unavailable local interpreter (existing venv points to removed Python 3.10) |
| Forecast artifact integrity | Implemented but awaiting generated-artifact fixture verification |
| Evidence-backed eligibility | Implemented but awaiting complete operational fixture verification |
| Late first-time publication rejection | Implemented in eligibility path; focused test pending |
| Approval fingerprint binding | Implemented in Admin review state; database verification pending |
| Active administrator authorization | Implemented and locally testable |
| Immutable prediction releases | Implemented but awaiting PostgreSQL verification |
| Database-authoritative version allocation | Implemented but awaiting PostgreSQL verification |
| Stable release identity | Implemented and locally testable in service path |
| Actual transactional publication | Implemented but awaiting PostgreSQL verification |
| Transaction rollback verification | Implemented in transaction path; PostgreSQL test pending |
| Idempotent retry | Implemented in service path; PostgreSQL test pending |
| Registry reconciliation | Partially implemented; recoverable sync state recorded |
| Actual withdrawal | Implemented but awaiting PostgreSQL verification |
| Verified geographic identifiers | Publication now fails closed; official evidence remains required |
| Destination mapping compatibility | Implemented in RPC contract; awaiting PostgreSQL verification |
| Runtime database policies | Prepared SQL, not executed |
| Runtime database permissions | Prepared SQL, not executed |
| Actual tourist forecast RPC | Prepared SQL, not executed |
| Tourist delivery validity enforcement | Prepared SQL, not executed |
| PostgreSQL authorization verification | Blocked by external connectivity/local PostgreSQL availability |
| Full regression verification | Historical result only; not re-claimed after the 2026-12 contract corrections |
| Forecast Android integration readiness | Blocked pending isolated PostgreSQL and Android contract verification |

## Hosted execution order

Run `forecast_publication_delivery_preflight.sql`, verify profile columns/functions and runtime role, apply the historical migration, apply the forecast migration, verify constraints/policies/RPC grants with postflight, then run isolated identity-based tests. Use rollback only to disable delivery while preserving releases, predictions, and evidence. No hosted SQL was executed.

## Critical files

```powershell
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\OperationalBaselineResolver.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\HistoricalFeatureGenerationService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\ForecastRegistry.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\ForecastEligibilityService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\ForecastPublicationService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\scripts\generate_monthly_forecast.py"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\forecast_publication_delivery_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\docs\ANDROID_DATA_DELIVERY_CONTRACT.md"
```

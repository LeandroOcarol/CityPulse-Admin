# CityPulse — Admin Data Integrity and Publication Completion

## Executive summary

This phase corrected fail-open metadata and eligibility behavior, made baseline selection deterministic, preserved zero-crime observations only for evidence-backed complete months, and changed forecast publication from local-registry-only behavior to a database transaction that refuses to claim success when the publication schema is unavailable. Temporal aggregation now fails closed when the original heatmap methodology cannot be proven from local source artifacts.

## Actual corrections

- Strict Manila calendar validation rejects malformed baseline boundaries and ambiguous verified baselines.
- Forecast eligibility uses its supplied current time and rejects future issuance, expired validity, and mismatched validity boundaries.
- Forecast publication requires an active Admin, rechecks eligibility, validates prediction uniqueness/classification, persists release metadata and predictions transactionally, supersedes the prior target release, and records withdrawal in the database.
- Temporal metadata uses explicit replacement rather than PHP array union, so unavailable results cannot retain `available=true`.
- Feature generation materializes zero targets only in explicit available months; missing rolling months exclude observations rather than becoming zero.
- Temporal weighting is count-based in the isolated provisional implementation; predictive severity weights are not reused.

## Original heatmap methodology evidence

The only local evidence is [UI.3.7A_cross_platform_heatmap_assessment.md](UI.3.7A_cross_platform_heatmap_assessment.md), which describes current Laravel code and states that the Android/original source comparison is unavailable. No original SQL generator, projected CRS grid script, or authoritative boundary artifact was found. Exact 250-meter equivalence is therefore **blocked by unavailable source artifacts**; the service defaults to `unverified_spatial_methodology`.

## Verification and external dependencies

The current PHPUnit attempt was stopped because the configured database connection did not return. No hosted Supabase connection was attempted. Prior report counts are historical and are not claimed as current results. PHP syntax, configuration cache, Blade compilation, complete regression, Python end-to-end training, and PostgreSQL authorization remain pending after this patch set. Hosted SQL remains review-only.

## Completion checklist

| Item | Status |
|---|---|
| Historical baseline verification | Implemented but awaiting PostgreSQL verification |
| Baseline overlap protection | Implemented in import path; awaiting PostgreSQL verification |
| Geographic reporting confirmation | Implemented but awaiting PostgreSQL verification |
| Verified zero-reporting support | Not implemented as a separate Admin control; current import requires rows |
| Historical import transaction integrity | Implemented but awaiting PostgreSQL verification |
| Contiguous eligible cutoff | Implemented but awaiting PostgreSQL verification |
| Verified zero-crime training observations | Implemented but awaiting focused test execution |
| Predictive training validation | Existing contract retained; focused verification pending |
| Cutoff-bounded temporal evaluation | Implemented in feature contract; Python run pending |
| Forecast artifact integrity | Partially implemented; additional model/evaluation fingerprints remain |
| Forecast expiration enforcement | Implemented but awaiting focused test execution |
| Forecast eligibility evidence | Implemented but awaiting PostgreSQL verification |
| Administrative approval integrity | Implemented but awaiting focused test execution |
| Actual forecast database publication | Implemented but awaiting PostgreSQL verification |
| Forecast withdrawal | Implemented but awaiting PostgreSQL verification |
| Original heatmap grid verification | Blocked by unavailable source artifacts |
| Original heatmap weighting verification | Blocked by unavailable source artifacts |
| Temporal metadata correction | Implemented but awaiting focused test execution |
| Historical research aggregation support | Blocked by unavailable dated/provenance evidence |
| Spatial coverage handling | Implemented but awaiting PostgreSQL verification |
| Consistent four-timeframe aggregation | Methodology-gated; awaiting PostgreSQL verification |
| Actual temporal database publication | Not implemented in service; prepared SQL only |
| Temporal withdrawal and supersession | Prepared SQL only; not implemented in service |
| Forecast delivery contract | Proposed/unverified hosted contract; no endpoint/RPC exists |
| Temporal heatmap delivery contract | Proposed/unverified hosted contract; no endpoint/RPC exists |
| Runtime database permissions | Prepared SQL, not executed |
| Active-tourist delivery authorization | Prepared SQL, not executed |
| Isolated end-to-end verification | Blocked by configured database connection |
| Full regression verification | Blocked by configured database connection |
| Android integration readiness | Blocked pending Android source and hosted contract verification |

## Hosted execution order

Run `forecast_publication_delivery_preflight.sql`, review schema/roles/extensions, apply the historical and forecast migrations, apply the temporal migration only after methodology evidence is approved, then run postflight and identity-based PostgreSQL tests. Rollback scripts are delivery-disable procedures and must preserve historical data and publication artifacts.

## Critical source files

```powershell
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\DatasetManagementService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\HistoricalFeatureGenerationService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\ForecastEligibilityService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\ForecastPublicationService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\HistoricalTimeframeResolutionService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\TemporalCrimeHeatmapService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\docs\ANDROID_DATA_DELIVERY_CONTRACT.md"
```

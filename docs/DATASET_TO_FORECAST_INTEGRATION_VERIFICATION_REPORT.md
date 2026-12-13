# Dataset-to-Forecast Integration Verification Report

Date: 2026-12-12

## Summary

The implemented workflow is connected across CCPO submission staging, Admin validation/review, controlled processing, database import, historical coverage resolution, operational feature preparation, Random Forest invocation, forecast registration, and later review/publication.

The verification is **PARTIAL**, not a complete end-to-end PASS. Source inspection and focused PHP tests confirm the connection contracts, but the real monthly forecast process could not execute because the configured project Python environment is not runnable.

## Status by workflow stage

| Stage | Status | Evidence / limitation |
|---|---|---|
| CCPO raw submission | PASS | `CcpoPortalController::store()` stages CSV/XLSX submissions through `DatasetManagementService::stage()` and does not write official crime records. |
| Admin validation | PASS | `DatasetManagementController::validateSubmission()` calls `HistoricalDatasetValidator`; required columns, formats, dates, classifications, duplicates, and observed coverage are recorded. |
| Approval/rejection | PASS | Approval requires `ready_for_import` validation and explicit coverage confirmation. Rejected or invalid submissions cannot proceed to processing/import. |
| Historical processing | PASS | `HistoricalDatasetProcessingService` supports CSV/XLSX, strict date normalization, stable source keys, invalid-row reporting, and normalized private artifacts. |
| Processed-artifact review | PASS | Processing requires approval and produces a private, hash-linked artifact. Import verifies submission ID, run ID, source fingerprint, artifact hash, and normalized row count. |
| Database import | PASS | Import is transactional, Admin-only, mapping-gated, duplicate-aware, and inserts `crime_data` plus `historical_import_records` only after successful processing. |
| Coverage verification | PASS | Imported months require complete declared coverage; operational cutoff requires contiguous imported-complete, confirmed, geographically confirmed months with evidence. |
| Operational baseline resolution | PASS | `OperationalBaselineResolver` requires one verified active operational baseline and validates its artifacts and mapping fingerprints. |
| Forecast eligibility | PASS | `ForecastEligibilityService` and `ForecastRegistry::operationalAvailability()` enforce mode, approval, evaluation, geographic validation, deployment eligibility, current period, and artifact integrity. |
| Operational feature preparation | PARTIAL | Source inspection confirms imported records are joined into feature construction, but the full operational preparation was not executed in this run. |
| Random Forest execution | BLOCKED | Laravel reached the process-launch boundary in the generation test, but the configured Python launcher failed before the script started. |
| Forecast registration | PARTIAL | Registration code is present and guarded after artifact identity/hash checks, but no new forecast was generated in this verification. |
| Forecast review/publication safeguards | PASS | Separate review, publish, and withdraw routes use `ForecastPublicationService`; generation registers unpublished output and does not auto-publish. |

## Actual data flow

1. CCPO submission: `CcpoPortalController::store()` → `DatasetManagementService::stage()` → institutional submission metadata and private original upload.
2. Admin validation: `DatasetManagementController::validateSubmission()` → `HistoricalDatasetValidator::validate()`.
3. Approval: `DatasetManagementService::approveSubmission()` requires successful validation, declared complete coverage, and explicit confirmation.
4. Processing: `DatasetManagementService::processSubmission()` → `HistoricalDatasetProcessingService::process()` → private processed artifact.
5. Import: `DatasetManagementService::importSubmission()` verifies the artifact, resolves trusted source/classification/area mappings, inserts `crime_data`, records `historical_import_records`, and updates `historical_month_coverage` transactionally.
6. Cutoff: `DatasetManagementService::latestContiguousEligibleCutoff()` starts at the verified operational baseline and advances only across contiguous, complete, confirmed, geographically confirmed months with evidence.
7. Features: `MonthlyPredictiveAnalyticsService::generate('operational')` obtains the cutoff and calls `HistoricalFeatureGenerationService::prepare('operational', $cutoff)`.
8. Operational feature inputs: `HistoricalFeatureGenerationService::prepareOperational()` loads the verified baseline feature artifacts, then joins imported `crime_data` through `historical_import_records` for records after the baseline end. It aggregates monthly severity counts, weighted scores, and rolling three-month features, then writes run-scoped training and candidate CSVs.
9. Model execution: `MonthlyPredictiveAnalyticsService` invokes `scripts/generate_monthly_forecast.py` with the generated training/candidate paths, cutoff, run ID, input mode, geographic identifiers, mapping fingerprints, classification fingerprint, and source snapshot fingerprint.
10. Registration: generated artifact identity and hashes are checked, then `ForecastRegistry::registerGenerated()` registers the result as a research artifact or operational candidate with `UNPUBLISHED` publication status.

## Database-to-model integration finding

Operational generation does **not** use only the original static research candidate CSV. It uses the static verified baseline artifacts as the baseline portion, then reads newly imported records from:

- `crime_data` for incident date and severity.
- `historical_import_records` for the imported crime linkage and canonical area.
- `historical_month_coverage` for eligible month availability.
- Verified mapping/baseline metadata for geographic identity and evidence fingerprints.

The imported rows are incorporated into the `monthly` aggregate before `buildFeatureRows()` creates rolling features, training rows, and the cutoff-month candidate. The code path is therefore dynamically connected. A live before/after feature comparison was not completed because the Python environment and a fully provisioned isolated operational metadata fixture were unavailable.

## Coverage and cutoff behavior

The implementation fails closed for missing months. It does not infer missing months as zero reporting. Explicit zero-reporting is handled separately by `confirmZeroReportingMonth()` and requires administrator authorization, source registration, evidence, geographic confirmation, and no conflicting imported incident records.

For the illustrative January 2025–June 2026 baseline plus verified July–November 2026 months, the contiguous-cutoff algorithm is designed to resolve November 30, 2026 and the one-month forecast target to December 2026. Those periods were not registered or written to hosted metadata during this verification.

## Python environment

- Configured executable: `.venv/Scripts/python.exe` from `config/predictive_analytics.php`.
- Project environment metadata: Python 3.10.11.
- Actual launcher result: failed with `No Python at 'C:\Users\lapiz\AppData\Local\Programs\Python\Python310\python.exe'`.
- The `.venv/pyvenv.cfg` file points to that missing base installation.
- Python dependency import/version verification and the real forecast script could not run because the interpreter launcher failed first.
- No dependencies were reinstalled and no environment configuration was changed.

This is an environment/configuration blocker, not evidence of a Random Forest script defect.

## Tests executed

Focused command:

```text
php artisan test \
  tests/Feature/CcpoPortalTest.php \
  tests/Feature/DatasetManagementTest.php \
  tests/Feature/PredictiveAnalyticsDatasetTest.php \
  tests/Unit/HistoricalDatasetProcessingServiceTest.php \
  tests/Unit/HistoricalDatasetValidatorTest.php \
  tests/Unit/HistoricalDatasetValidatorScalabilityTest.php \
  tests/Unit/HistoricalFeatureGenerationServiceTest.php \
  tests/Unit/ForecastEligibilityServiceTest.php \
  tests/Unit/ForecastIntegrityControlsTest.php \
  tests/Unit/ForecastRegistryTest.php \
  tests/Unit/MonthlyPredictiveAnalyticsServiceTest.php
```

Result: **64 tests, 63 passed, 257 assertions; 1 error**. The error was the monthly generation test blocked by the missing Python base interpreter. The other processing, validation, coverage, registry, eligibility, authorization, and safeguard tests passed.

Additional checks:

- PHP syntax checks for all inspected PHP files: PASS.
- `git diff --check`: PASS.
- Python syntax/runtime execution: BLOCKED by the unavailable interpreter.

## Generate Forecast readiness

The operational Generate Forecast action is **not ready for final production use in this environment**. The Laravel-side workflow is connected and preserves eligibility, locking, artifact validation, registration, and non-publication safeguards, but the configured Python environment must first be repaired or replaced with a runnable project interpreter. After that, a real isolated operational fixture should verify imported-record deltas in generated training/candidate CSVs and complete artifact registration.

## Remaining requirements before official CCPO operational use

1. Restore or re-create the project Python 3.10 environment without changing the configured methodology or hyperparameters.
2. Verify required Python packages in that environment and run the actual forecast script successfully.
3. Provision isolated operational metadata fixtures covering the verified baseline, mappings, imported records, and complete month coverage.
4. Execute a controlled before/after feature-input comparison using synthetic local data.
5. Confirm official CCPO source, area, classification, geographic, and reporting-coverage evidence before any hosted operational import.
6. Keep review, approval, publication, and hosted-write safeguards in place; no forecast should be auto-published by generation.

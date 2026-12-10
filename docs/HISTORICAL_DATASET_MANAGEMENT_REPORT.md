# CityPulse — Historical Dataset Management and Processing

## 1. Executive summary

This implementation adds a controlled local Admin workflow for institutional historical datasets:

`CCPO upload → private preservation → validation → Admin approval → processing → Admin import confirmation → transactional historical import`.

The implementation preserves the original file, keeps CCPO and local Admin metadata stores separate, records processing/import provenance, tracks declared monthly coverage, and never imports or publishes data on upload. Existing Admin functionality and the existing predictive methodology remain unchanged.

The local demonstration is ready for synthetic fixtures and for an official raw file that matches the verified header aliases. Hosted activation remains conditional because the Supabase migrations and bucket preparation have not been executed, and the official CCPO field/geographic mapping has not been supplied.

**Final verdict: CONDITIONAL GO** for local demonstration and controlled implementation review; **not ready for hosted institutional activation** until the external database/storage gates below are completed.

## 2. Existing processing pipeline findings

The repository contains `HistoricalDatasetValidator`, which supports CSV and XLSX files, maps normalized header aliases, validates dates/areas/classifications, reports duplicate candidates, and intentionally records observed dates rather than inferring complete reporting coverage.

The existing reconstruction script is a fixed-position workbook reconstruction pipeline for the verified research workbook used by the existing predictive dataset. It is not a generic raw CCPO parser. It remains unchanged and is not used to guess a new institutional file format.

The new Laravel adapter reuses the validator's verified header vocabulary and produces normalized rows without inventing geographic coordinates, crime types, or source identifiers. It uses strict ISO date parsing, bounded row counts, duplicate-header rejection, fingerprint verification, and meaningful source row numbers. Rows without a stable blotter/source identifier are marked ambiguous and are blocked from import.

The existing repository evidence includes tests and fixtures for an 8,226-row historical baseline and January 2025–June 2026 research coverage. No July–November 2026 official raw records were present, so no operational records were fabricated or inserted.

## 3. Supported raw formats and unresolved official requirements

Supported formats are CSV and XLSX, with the first worksheet used for XLSX. The adapter recognizes these verified aliases:

| Meaning | Supported aliases |
|---|---|
| Incident date | `dateCommitted`, `incidentDate`, `crime_date`, `crimeDate`, `date` |
| Geographic area | `barangay`, `area`, `geographicArea`, `geographic_area`, `locationArea`, `location_area` |
| Classification | `crimeType`, `crime_type`, `classification`, `crimeCategory`, `crime_category`, `reportCategory`, `report_category` |
| Stable source identifier | `blotterNo`, `blotter_no`, `blotterNumber`, `blotter_number`, `blotter` |

The official CCPO raw schema, authoritative area names, source identifier guarantees, correction/version rules, and exact classification-to-`incident_types` mappings still require confirmation. The importer now requires trusted source-organization, historical-area, and classification mapping tables; it no longer matches raw areas directly to `geofence_zones` or selects an arbitrary incident type by broad report category. It fails closed when mappings are missing or ambiguous and does not assume that a record on the first or last day proves a month is complete.

## 4. Foundation corrections implemented

- Local Admin manifest reads and writes are now independent from institutional database reads and writes.
- Combined inventory is read-only presentation data; institutional records are never copied into the local manifest.
- Existing accidentally copied institutional manifest rows are filtered from Admin presentation when the database is authoritative.
- Original retrieval is source-aware: local staging uses the configured private disk; institutional originals require an active Admin session and authorized Supabase Storage access.
- CCPO sessions cannot read institutional originals through the Admin retrieval path.
- Institutional original fingerprints are checked again immediately before processing.
- Admin local discard remains available; institutional records are not discarded through the local-manifest operation.
- Admin upload now accepts optional declared coverage dates, with server-side date ordering validation.
- Declared coverage must span complete past calendar months before import; current and future months are rejected.
- Existing complete monthly coverage is preserved and is not silently downgraded by later submissions.
- Existing PostgREST JSONB arrays/objects and direct PostgreSQL JSON strings remain supported.
- Production CCPO database/manifest misconfiguration continues to fail closed.
- The sensitive profile privilege correction from the preceding security tasks remains in place, including `is_active` protection and the restricted Admin activation boundary.

## 5. Final submission-to-import workflow

1. CCPO uploads CSV/XLSX through the user-scoped Supabase API and private institutional bucket contract.
2. The original object and submission metadata are retained; server-owned statuses cannot be supplied by the uploader.
3. Admin inventory merges local manifest records with institutional database metadata without persisting the merged result.
4. Admin validates the original through the existing validator.
5. Admin confirms declared reporting coverage and approves or rejects the submission.
6. Admin starts processing; a private, uniquely named JSON processing artifact is created.
7. Admin reviews the processed result and confirms import.
8. Import locks the institutional submission and runs mapped record inserts, provenance, monthly coverage, import summary, and final submission status in one database transaction.
9. Monthly coverage records are updated only from explicit declared coverage plus Admin confirmation. Missing or unconfirmed months remain incomplete.

Upload does not modify `crime_data`, heatmaps, routing, geofences, alerts, forecasts, or published analytics.

## 6. Validation rules and result summary

The existing validator and adapter report:

- file readability and supported extension;
- required header mappings;
- total, valid, and invalid row counts;
- invalid dates, areas, and classifications;
- observed date range;
- declared coverage separately from observed coverage;
- duplicate candidates and repeated blotter groups;
- geographic area count;
- observed months;
- warnings and bounded error/preview details.

No invalid or ambiguous row is silently treated as an importable official record. Sensitive narratives and evidence are not copied into unrestricted logs or previews.

## 7. Administrative states and server enforcement

The workflow uses the existing status fields and adds no competing state system:

`received/uploaded → validating → ready_for_import → approved → processing_completed → import_completed`

Failure/review branches include `validation_failed`, `processing_failed`, `rejected`, and `discarded` for local staging. Approval requires explicit completeness confirmation and declared dates. Processing requires approval. Import requires approval, completed processing, stable source identifiers, and resolvable database mappings. Repeated import is rejected after completion.

The interface exposes only actions applicable to the current record. Server-side service checks enforce the same transitions even if a user submits a direct request.

## 8. Laravel processing integration

`HistoricalDatasetProcessingService` is a conservative local adapter around the verified raw-file contract. It supports CSV/XLSX, uses safe in-process parsing, produces normalized rows and a pipeline version, and fails closed on unresolved required mappings. Private temporary files are removed after validation/processing, while original files remain preserved.

The current implementation does not execute arbitrary commands, accept user-supplied executable paths, or retrain the Random Forest model. This keeps the local demonstration simple and avoids adding a paid worker. The existing fixed-position reconstruction script remains available for the existing research pipeline and is not misrepresented as a generic CCPO processor.

## 9. Incremental import and duplicate prevention

The prepared SQL adds `historical_import_records` with a unique canonical source key, normalized content fingerprint, submission and batch provenance, processing version, responsible Admin, canonical area, geographic identifier, and coordinate eligibility. Explicit `historical_source_organizations`, `historical_area_mappings`, and `historical_classification_mappings` prevent arbitrary geofence/type selection. Import checks exact repeated content and blocks changed content under an existing source identifier for explicit correction review.

Rows without stable identifiers are blocked rather than merged by date/area coincidence. Exact/ambiguous duplicate review and correction-version policy should be finalized against the official CCPO identifier contract in the next task. A failed mapping or database insert rolls back the transaction and preserves the original file.

## 10. Monthly coverage tracking

The prepared `historical_month_coverage` table tracks each month independently. The import service records `imported_complete` only when the Admin explicitly confirmed completeness and the month was observed in the processed rows. Declared months with no observed rows are recorded as `incomplete`; they are never interpreted as zero crimes. This supports catch-up submissions and future monthly submissions without hardcoding July–November 2026.

This implementation does not issue forecasts or retrain models. The next predictive implementation should use only contiguous, trusted eligible months and retain forecast issuance/evaluation provenance. `latestContiguousEligibleCutoff()` provides the reusable cutoff query.

## 11. Dataset Management filtering and pagination

The existing Dataset Management page now retains its Forecast Datasets and Monthly Prediction Status sections and adds search, status, coverage-from, and coverage-to filters. Coverage filters use inclusive overlap semantics against declared coverage dates, use stable upload ordering, preserve query parameters through pagination, and treat unknown coverage as unknown rather than matching a claimed range.

Institutional and local records remain visibly distinguishable by source type. The page does not download originals to populate inventory.

## 12. Storage and archive readiness

Originals remain in private storage, with the existing 50 MiB contract and CSV/XLSX restrictions. Institutional originals use the private `ccpo-datasets` Supabase Storage contract; local Admin originals use the configured private disk. Processing artifacts are separate from originals. No automatic deletion or archival transfer is implemented.

The metadata retains original filename, checksum, source, uploader, coverage declarations, statuses, and provenance so a later institutional archive process can operate without changing the import contract.

## 13. Database changes and proposed execution order

The review-only historical processing migration prepares processing/import provenance, explicit geographic/classification mappings, monthly coverage, indexes, RLS, and restricted Admin-runtime grants. It must not be executed against hosted Supabase by this task.

Proposed later execution order:

1. Read-only CCPO security and storage preflight.
2. Supabase dashboard preparation of the private `ccpo-datasets` bucket with the reviewed MIME and size limits.
3. Existing role/profile/security migration and institutional submission migration, after their prerequisite assertions pass.
4. `historical_dataset_processing_migration.sql` in the same reviewed database change window.
5. Structural postflight and effective privilege verification.
6. Controlled behavioral verification with dedicated test identities in an isolated environment.
7. Enable institutional accounts only after the above checks pass.

No hosted migration, bucket creation, account provisioning, or real historical import was performed.

## 14. Predictive and temporal analysis readiness

The next predictive implementation has standardized, traceable historical rows, import batch provenance, date indexes, and monthly coverage metadata to support cumulative eligible inputs without changing the Random Forest methodology.

Task 4 can aggregate by verified `crime_date` and geographic zone for all-history, latest complete month, latest three/six complete months, and custom ranges. Existing Android heatmap contracts, visualization, routing, geofence classifications, and alerts were not changed.

## 15. Test results

Executed locally after clearing Laravel caches:

- Focused dataset/adapter tests: **16 passed, 0 failed, 58 assertions**.
- Full Laravel suite after publication-foundation integration: **126 passed, 3 skipped, 0 failed, 536 assertions**.
- PHP syntax checks on changed PHP files: **5 passed**.
- `php artisan config:cache`: passed.
- `php artisan route:cache`: passed.
- `php artisan view:cache`: passed.
- `git diff --check`: passed.
- Docker build/runtime: not run in this task; Docker availability remains unverified.
- Hosted Supabase behavioral enforcement: not run by restriction.
- Local PostgreSQL rehearsal: not completed. PostgreSQL 17 is installed, but no usable local password-authenticated test database was available; a disposable cluster could not start under the managed Windows sandbox token. SQLite/HTTP tests are not evidence of PostgreSQL RLS enforcement.

The focused tests include JSONB normalization, production CCPO persistence fail-closed behavior, local/institutional inventory separation, source-aware original retrieval, raw CSV normalization, strict date handling, duplicate-header rejection, empty dataset rejection, fingerprint verification, ambiguous identity handling, unresolved mapping failure, and persisted local validation summaries.

## 16. Remaining blockers

- The official CCPO raw-file schema and stable source identifier contract are not present in the repository.
- Official geographic and crime-type mappings require confirmation before a real import.
- Hosted role, table, RLS, Storage, and restricted Admin-runtime migrations remain pending explicit review and execution.
- A real institutional dataset is required for end-to-end validation of official mappings and monthly completeness.
- Docker and hosted integration remain unverified.
- Rich correction/replacement conflict resolution and row-level rejection presentation should be completed only after the official source format is confirmed.

## 17. Exact local demonstration instructions

1. Start the existing Laravel Admin application with the local environment and an active Admin session.
2. Open Dataset Management and choose **Upload Dataset**.
3. Use a synthetic CSV with `blotterNo,dateCommitted,barangay,crimeType` headers and clearly mark it as a test fixture. Do not import it into the operational database.
4. Optionally enter declared coverage dates, then stage the file.
5. Review validation output. For a workflow demonstration, use a fixture with stable blotter identifiers and mappings that exist only in an isolated test database.
6. Exercise **Approve Dataset**, **Process Dataset**, and **Import Historical Records** only in that isolated environment after reviewing mappings.
7. Verify that local Admin records remain in the local manifest and institutional records remain database-backed.

No Python environment is required for the new Laravel raw-file adapter. The existing research scripts retain their own project dependencies; if their Python tests are later run, use the repository’s configured interpreter and do not install system packages solely for this implementation.

## 18. Critical modified files

Open the primary implementation files with:

```powershell
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\DatasetManagementService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\HistoricalDatasetProcessingService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Http\Controllers\DatasetManagementController.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\resources\views\admin\datasets\create.blade.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\resources\views\admin\datasets\index.blade.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\resources\views\admin\datasets\show.blade.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\routes\web.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\tests\Feature\DatasetManagementTest.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\tests\Unit\HistoricalDatasetProcessingServiceTest.php"
```

Review-only SQL:

```powershell
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\historical_dataset_processing_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_portal_submission_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_bucket_preparation.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_preflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\ccpo_security_postflight.sql"
```

## 19. Recommended next task

The next implementation should first confirm the official CCPO raw format and mappings, then add isolated end-to-end processing fixtures, controlled correction/replacement handling, and the rolling monthly predictive workflow using only imported-complete coverage. A subsequent temporal-analysis implementation can consume verified dates and monthly cutoff metadata for timeframe-aware heatmap aggregation without changing the existing Android contract.

## Predictive integration update

The local historical contract is now consumed by the monthly predictive workflow through the existing reconstructed feature files and a trusted Random Forest adapter. Operational eligibility remains separate from research generation. The workflow requires verified institutional coverage and mappings before operational publication; it does not treat the existing research baseline as officially complete and does not fabricate the July–November 2026 catch-up period.

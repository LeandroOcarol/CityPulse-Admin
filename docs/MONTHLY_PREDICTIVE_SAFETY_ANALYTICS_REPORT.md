# CityPulse — Monthly Predictive Safety Analytics

## 1. Executive summary

CityPulse now has a local Admin workflow that can generate a repeatable one-calendar-month-ahead Random Forest forecast through Laravel. The workflow invokes a trusted local Python script, records a unique run and model version, writes private artifacts, verifies generated outputs, registers the result through the existing `ForecastRegistry`, and exposes it for Admin review.

Generated forecasts are explicitly **research-only** until verified institutional coverage, geographic/classification mappings, chronological evaluation evidence, and administrative approval are available. No forecast is automatically published to Supabase, Android, routing, geofences, or safety alerts.

**Verdict: CONDITIONAL GO** for local research generation and Admin demonstration. Operational publication remains blocked pending the external requirements in this report.

## 2. Existing predictive methodology findings

The verified research implementation is distributed across:

- `scripts/reconstruct_predictive_training_dataset.php`, which reconstructs monthly area features from the known research workbook;
- `experimental_evaluation/run_one_month_temporal_validation.py`, which performs expanding chronological one-month evaluation;
- the stored July baseline metadata and prediction artifacts;
- the stored December six-month experimental artifacts, which are not treated as one-month evidence.

The reconstruction script uses the source workbook's verified area and date positions and classifies the broad source categories into High, Medium, and Low severity groups. The existing model metadata and independent evaluation document the weighting as High=3, Medium=2, Low=1 and the risk thresholds as Low ≤2, Medium 3–11, High ≥12.

The recovered Random Forest configuration is 500 trees, `random_state=42`, `class_weight=balanced`, and `min_samples_leaf=2`, with one-hot area preprocessing and the existing numeric monthly features. No replacement algorithm or unsupported feature was introduced.

## 3. Verified research baseline

Available repository evidence verifies the reconstructed feature dataset, not a newly imported official institutional dataset:

- Feature rows: **1,360**.
- Geographic labels: **80**.
- Feature months: January 2025 through May 2026.
- Target months: February 2025 through June 2026.
- Feature dataset SHA-256: `bd72d70a0b5080b15a067f48e88d6aaa35526e5c28b9b2d44ec32f434e588ade`.
- Existing research source evidence reports approximately 8,226 historical source records covering January 2025 through June 2026.

The 8,226 source-record count and 80 research labels are evidence from the existing reconstruction/evaluation artifacts, not a hosted operational baseline registration. July–November 2026 official records are not present and were not fabricated.

The review-only historical migration now supports an explicit `historical_coverage_baselines` record so research coverage and verified operational coverage can be registered separately. The operational cutoff service refuses to infer an operational starting point from research artifacts alone.

## 4. Historical integrity corrections carried into prediction

- Institutional import uses explicit source organization, area, and classification mappings.
- Raw area names are not matched directly to tourist or risk geofences.
- Canonical area identity is retained independently of coordinate eligibility.
- Area-level records without verified coordinates may support predictive aggregation but are not treated as coordinate-based heatmap records.
- Stable source identifiers and normalized content fingerprints prevent exact repeats; changed content under an existing identifier is blocked for explicit correction review.
- Institutional import locks the submission and finalizes crime records, provenance, monthly coverage, and submission status in one transaction.
- Monthly coverage stores submitted, valid, imported, duplicate, and conflict counts per month.
- Existing complete months are preserved and cannot be silently downgraded.
- An operational eligible cutoff requires a verified operational baseline and contiguous imported-complete months.

## 5. Cumulative feature generation contract

The current local forecast adapter consumes standardized cumulative research feature files rather than reprocessing every raw submission. Its trusted inputs are:

- `CityPulse_random_forest_training_dataset_rebuilt.csv` for chronological training observations;
- `June_2026_candidate_features_rebuilt.csv` for the latest feature month;
- a trusted historical cutoff supplied by Laravel.

The generator validates the required feature schema, selects the candidate feature month at or before the cutoff, trains only on observations whose target month is no later than that feature month, and predicts the following month. It preserves area identity and does not add unresolved records.

The future database adapter must produce the same feature contract from imported operational records. It must exclude incomplete/unconfirmed months and keep missing reporting distinct from verified zero-crime observations.

## 6. Geographic and classification compatibility

The predictor uses the research `barangay` identity already present in the verified feature contract. The historical import boundary now requires reviewed mapping records before an institutional crime record can become operational model input.

Coordinate eligibility is not inferred from a geofence match and no coordinate or barangay centroid is fabricated. The current research artifacts do not establish official PSGC/boundary validation, so generated outputs remain geographically unverified and research-only.

Broad classifications are not used to select an arbitrary `incident_types` row. A reviewed classification mapping must identify the exact incident type and verified severity input. Missing or ambiguous mappings block import.

## 7. Monthly forecasting methodology

The operational horizon is one calendar month ahead using Asia/Manila boundaries. For the available research candidate:

- historical input cutoff: June 30, 2026;
- latest candidate feature month: June 2026;
- generated target month: July 2026;
- forecast horizon: one month.

The generation timestamp is recorded at runtime and is never backdated. A late-issued forecast is not described as a prospective forecast for the entire target month. The generated result is marked `RESEARCH_ONLY` and is not operationally eligible.

## 8. Temporal evaluation methodology and actual results

The existing independent one-month evaluation uses ten chronological expanding windows from August 2025 through May 2026, with 800 area observations. Training precedes each target and uses a conservative one-month reporting lag.

| Model | Accuracy | Balanced accuracy | Macro precision | Macro recall | Macro F1 |
|---|---:|---:|---:|---:|---:|
| Random Forest | 67.000% | 66.974% | 67.646% | 66.974% | 67.247% |
| Persistence | 64.625% | 64.764% | 64.706% | 64.764% | 64.731% |
| Majority class | 34.750% | 33.333% | 11.583% | 33.333% | 17.192% |

These are independently reproduced research evaluation results from the reconstructed feature CSV. They are not December 2026 forecast accuracy, do not validate the six-month experimental forecast, and do not establish operational publication eligibility.

## 9. Model versioning and artifacts

Each Laravel generation receives a UUID run identifier and writes private files under:

`storage/app/private/predictive-analytics/monthly-runs/<run-id>/`

The run records model version, input fingerprint, cutoff, target month, training rows, geographic count, software versions, model artifact checksum, forecast artifact checksum, and generation timestamp. Previous artifacts are not overwritten. A file lock prevents concurrent local generation runs.

The Python script never loads an externally uploaded serialized model. It creates a new trusted model artifact from the configured local feature input.

## 10. Laravel predictive integration

`MonthlyPredictiveAnalyticsService`:

- checks trusted executable, script, and input paths;
- resolves a research or operational cutoff without silently treating research coverage as operational;
- invokes Python with an argument array and bounded timeout;
- rejects concurrent generation;
- validates exit status and nonempty generated predictions;
- verifies generated artifact files;
- registers the result through `ForecastRegistry`;
- keeps generated results private and research-only.

No worker is required for the current local workload. Generation is synchronous with a configurable 900-second timeout. If the verified cumulative pipeline later exceeds normal HTTP limits, the same run metadata contract can be moved to a local queue/worker without changing model or forecast contracts.

## 11. Forecast registry and history

The existing static registry remains unchanged, including the July research baseline and December experimental forecast. Generated monthly versions are stored in a separate private registry file and merged by `ForecastRegistry`; existing artifacts are not overwritten.

Generated entries retain target month, input feature month, cutoff, model version, generation timestamp, geographic labels, checksums, research-only eligibility, and artifact paths. The interface presents bounded generated history and keeps previous versions selectable.

## 12. Administrative review and eligibility

Generation success is not approval. Operational eligibility remains blocked until:

- institutional reporting coverage is verified;
- an operational coverage baseline is registered;
- all geographic/classification mappings are reviewed;
- chronological evaluation evidence is sufficient and reproducible;
- artifact integrity is verified;
- an Admin explicitly reviews and approves the forecast.

No arbitrary accuracy threshold was introduced. The current research result is marked `RESEARCH_ONLY` because geographic validation and operational reporting coverage are unresolved.

## 13. Interface implementation

The existing Predictive Analytics page retains its CityPulse layout, forecast selection, metrics, risk distribution, research notices, and forecast table. It now includes:

- historical input cutoff;
- one-month horizon;
- operational readiness state;
- missing generation requirements;
- `Generate Monthly Forecast` action;
- generated forecast history;
- explicit research-only publication limitation.

The action is server-protected by the existing Admin portal boundary and does not publish output.

## 14. Future Android integration contract

Android was not modified. Future approved forecast delivery should expose only approved area-level forecast rows and metadata:

`forecast_id`, `geographic_identifier`, `geographic_area`, `target_month`, `historical_input_cutoff`, `model_version`, `issued_at`, `valid_from`, `valid_until`, `eligibility_status`, and `publication_status`.

Raw institutional records, private model files, processing diagnostics, and rejected/unapproved forecasts must not be exposed. The existing Android heatmap and routing contracts remain unchanged.

## 15. Temporal analysis readiness

The historical contract preserves incident dates, canonical areas, coordinate eligibility, monthly completeness, cutoff metadata, and import provenance. A later temporal-analysis implementation can support all-history, latest complete month, latest three/six complete months, and custom ranges without changing the current heatmap appearance, `crime_heatmap_mobile` contract, routing, geofences, or alerts.

## 16. Database migration requirements

The review-only migrations are:

- `historical_dataset_processing_migration.sql`: coverage baselines, monthly counts, mappings, provenance, and restricted RLS/grants;
- `monthly_predictive_analytics_migration.sql`: predictive run and forecast-version metadata with RLS and Admin-runtime access.

Proposed later order:

1. Run existing read-only security/storage preflight.
2. Review and populate authoritative source, area, classification, and operational baseline metadata.
3. Apply the historical processing migration transactionally.
4. Apply the predictive analytics migration transactionally.
5. Run structural and effective-permission postflight checks.
6. Run controlled behavioral tests with dedicated identities in an isolated environment.
7. Enable institutional operational eligibility only after review.

No hosted SQL or storage changes were executed.

## 17. Actual verification results

- Full Laravel suite after publication-foundation integration: **126 passed, 3 skipped, 0 failed, 536 assertions**.
- Focused predictive/dataset suite: **32 passed, 144 assertions**.
- Dynamic feature-generation and monthly generation integration tests are included in that focused result.
- Python generator verification: 80 predictions generated for target month July 2026 from the verified June candidate feature file.
- Python syntax compilation for the new generator and existing one-month evaluator: passed.
- PHP syntax, configuration cache, route cache, and Blade cache: verified after implementation.
- Existing research evaluation evidence: 10 eligible windows and 800 observations, as documented in `experimental_evaluation/REPORT.md`.
- Hosted Supabase/RLS verification: not performed.
- Local PostgreSQL rehearsal: remains unavailable under the previously documented managed Windows limitation.

## 18. Remaining blockers

- Official July–November 2026 CCPO data is unavailable.
- Official source organization, geographic, and classification mappings remain unpopulated.
- Research area labels lack verified official PSGC/boundary mapping.
- Operational coverage baseline registration is still pending reviewed evidence.
- Temporal evaluation of newly imported institutional data cannot be claimed until the data exists.
- Hosted migrations, RLS, and storage policies remain unexecuted.
- Android integration is intentionally pending.

## 19. Exact local demonstration instructions

From `C:\Users\lapiz\Desktop\CityPulse-Admin`:

```powershell
php artisan optimize:clear
php artisan serve --host=127.0.0.1 --port=8000
```

Use an active Admin session and open `/admin/predictive-analytics`. The page will show the trusted historical cutoff and generation requirements. When the configured research artifacts and Python environment are present, select **Generate Monthly Forecast**. The generated July 2026 result is a local research artifact only and is not published.

Verified Python interpreter and reproduction command:

```powershell
& "C:\Users\lapiz\Desktop\CityPulse-Admin\experimental_evaluation\venv\Scripts\python.exe" "C:\Users\lapiz\Desktop\CityPulse-Admin\scripts\generate_monthly_forecast.py" `
  --training "C:\Users\lapiz\Desktop\CityPulse-Admin\storage\app\private\predictive-analytics\reconstruction-audit\CityPulse_random_forest_training_dataset_rebuilt.csv" `
  --candidate "C:\Users\lapiz\Desktop\CityPulse-Admin\storage\app\private\predictive-analytics\reconstruction-audit\June_2026_candidate_features_rebuilt.csv" `
  --output-dir "$env:TEMP\citypulse-monthly-run" `
  --historical-cutoff 2026-06-30 `
  --run-id local-demonstration `
  --input-mode research
```

No separate worker is required for the current synchronous local implementation.

## 20. Critical files

```powershell
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\MonthlyPredictiveAnalyticsService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\HistoricalFeatureGenerationService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\ForecastRegistry.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Http\Controllers\PredictiveAnalyticsController.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\scripts\generate_monthly_forecast.py"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\config\predictive_analytics.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\resources\views\admin\predictive-analytics\index.blade.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\monthly_predictive_analytics_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\historical_dataset_processing_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\tests\Unit\MonthlyPredictiveAnalyticsServiceTest.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\tests\Unit\HistoricalFeatureGenerationServiceTest.php"
```

## Temporal analysis integration note

The Admin historical heatmap now has a separate date-preserving timeframe service and does not derive recent periods by filtering all-time aggregate cells. It remains independent from predictive model generation; timeframe selection does not retrain models, alter routing, geofences, or alerts. See [TEMPORAL_CRIME_ANALYSIS_AND_VISUALIZATION_REPORT.md](TEMPORAL_CRIME_ANALYSIS_AND_VISUALIZATION_REPORT.md).

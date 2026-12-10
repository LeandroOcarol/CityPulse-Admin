# P0.3 Predictive Reproducibility and Temporal Validation

## Scope

This audit reproduces the existing training dataset from the private CCPO workbook and evaluates the available temporal validation windows. It does not regenerate, replace, approve, or release July or December forecasts.

Source workbook: `C:/Users/lapiz/Downloads/Crime-Data-Jan-1-2025-Jun-30-20261.xlsx`

## Reproducible preprocessing

The reusable extractor is [reconstruct_predictive_training_dataset.php](../scripts/reconstruct_predictive_training_dataset.php). It uses the existing PHP PhpSpreadsheet dependency and does not add a Python dependency.

Example:

```powershell
php -d memory_limit=512M scripts/reconstruct_predictive_training_dataset.php `
  --source C:/Users/lapiz/Downloads/Crime-Data-Jan-1-2025-Jun-30-20261.xlsx `
  --output C:/Users/lapiz/Desktop/CityPulse-Admin/storage/app/private/predictive-analytics/reconstruction-audit/CityPulse_random_forest_training_dataset_rebuilt.csv `
  --june-output C:/Users/lapiz/Desktop/CityPulse-Admin/storage/app/private/predictive-analytics/reconstruction-audit/June_2026_candidate_features_rebuilt.csv
```

The extractor preserves the researcher-defined rules:

- `INDEX CRIME` → High; weight 3.
- `NON-INDEX CRIME` → Medium; weight 2.
- Other source crime types, including vehicular/traffic incidents and other quasi-offenses → Low; weight 1.
- Risk: Low `0–2`, Medium `3–11`, High `12+`.
- Rolling features include the current feature month and the two previous months.
- Missing area-month combinations are explicit zero rows.
- The target is the following month’s weighted score.
- Source rows are aggregated as supplied; blotter duplicates and the one exact duplicate are not silently removed.
- `month_number` is the calendar month number, not a monotonically increasing dataset index.
- PhpSpreadsheet requires a 512 MB process limit for this workbook.

## Reconciliation results

The extractor reproduced the existing dataset exactly:

- 8,226 source rows.
- 80 source areas.
- 1,360 training rows.
- 1,021 observed area-month combinations.
- 339 explicit zero-combination rows.
- 80 June 2026 candidate rows.
- One exact duplicate extra row retained.

The candidate June features contain 517 total crimes: 50 High, 439 Medium, and 28 Low, with a total weighted score of 1,056.

## Runtime and tests

Interpreter:

```text
.codex/experiments/citypulse-validation-venv/Scripts/python.exe
Python 3.10.11
joblib 1.6.0
numpy 2.2.6
pandas 2.3.3
scikit-learn 1.7.2
scipy 1.15.3
```

`pip check` reported no broken requirements.

Executed tests:

- `tests/python/test_predictive_preprocessing.py`: 4 passed.
- `.codex/experiments/test_six_month_forecast.py`: 9 passed.

## Availability treatment

`dateCommitted` is treated as incident occurrence, while `dateReported` and `dateEncoded` are retained as explicitly labelled retrospective availability proxies only. They do not prove CityPulse receipt or operational availability. The database import timestamp is not used as a historical issue-date proxy.

Verified workbook anomalies:

- 92 negative reporting delays.
- 10 negative encoding delays.
- 279 reporting delays over 30 calendar days.
- 278 encoding delays over 30 calendar days.
- 7 June incidents reported after June 30.
- 9 June incidents encoded after June 30.

For a June 30 cutoff, 510 June records were reported by the cutoff, 508 were encoded by the cutoff, and 508 satisfied both proxy conditions. These differences prevent an unqualified claim that all 517 June records were available at that issue date.

## Temporal evaluation

### Six-month horizon

The corrected issue-date-aware evaluator used month-end issue dates, a one-month reporting-availability assumption, a six-target-month minimum training window, and a six-month target horizon. Six candidate windows were available, targeting January–June 2026. Eligible training target months were 0, 1, 2, 3, 4, and 5 respectively. Therefore:

- Eligible six-month windows: 0.
- Training rows scored: 0.
- Test rows scored: 0.
- Metrics: not produced.
- December regeneration: correctly blocked.

The one-month lag is an explicit sensitivity assumption, not a verified operational fact.

### Separate one-month horizon

Using the same month-end and one-month proxy assumptions, but evaluating only the next month:

- Eligible windows: August 2025–May 2026.
- Eligible windows: 10.
- Evaluation rows: 800.
- Random Forest accuracy: 65.375%.
- Random Forest balanced accuracy: 65.226%.
- Random Forest macro F1: 65.362%.
- Persistence accuracy: 64.875%.
- Persistence balanced accuracy: 64.784%.
- Persistence macro F1: 64.903%.

The one-month result is not evidence of six-month forecast validity and must not be used to approve the December six-month forecast.

## Status

- Runtime restoration: **VERIFIED**.
- Dependency consistency: **VERIFIED**.
- Reproducible preprocessing: **VERIFIED**.
- Source-to-training reconciliation: **VERIFIED**.
- June feature reconstruction: **VERIFIED as source-date reconstruction; NOT VERIFIED as issue-date-available data**.
- Six-month issue-date-aware validation: **BLOCKED by insufficient historical target windows**.
- One-month feasibility evaluation: **VERIFIED as a separate experimental analysis**.
- December forecast release readiness: **NOT VERIFIED**.

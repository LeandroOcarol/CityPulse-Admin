# P0 six-month forecast validation correction

## Finding

The original experiment in `.codex/experiments/six_month_forecast.py` split
examples by `target_month < 2026-01` versus `target_month >= 2026-01`. That is
not an issue-date-aware split: a January 2026 test outcome was scored using a
model trained with outcomes that would not have been available at the July
2025 forecast issue date.

## Corrected contract

Each six-month example has:

- `feature_month`: the month whose features are used;
- `issue_date`: the last day of `feature_month`;
- `target_month`: exactly six months after `feature_month`.

The rehearsal uses a conservative one-month reporting lag because this
repository does not document a daily publication timestamp for monthly crime
outcomes. Therefore, an issue at the end of July may use target outcomes only
through June. Training rows are selected independently for each rolling-origin
window with `target_month <= feature_month - 1 month`.

Preprocessing and categorical encoding are fitted inside each training-window
pipeline. Test observations are never used for fitting, and persistence
baselines are scored on the identical eligible test observations.

Windows with fewer than six distinct eligible training target months are
reported as `insufficient_historical_data`; they are not fitted, scored, or
silently bypassed. Hyperparameters remain the existing fixed Random Forest
configuration and are not tuned on the evaluation windows.

## Available data and decision

The checked-in derived dataset contains 1,360 rows for 80 areas, with feature
months January 2025 through May 2026 and target months February 2025 through
June 2026. The constructed six-month examples cover July 2025 through June
2026 (960 rows). For the 2026 rolling-origin targets, the corrected windows
have zero through five eligible target months under the one-month lag. None
meets the six-month minimum training history.

Consequently, corrected metrics are intentionally unavailable and no corrected
December 2026 forecast is generated. The prior December export remains an
experimental, preserved artifact and must not be presented as corrected.

## Verification requirements

Run the experiment only into a new output directory after restoring a working
Python 3.10 environment:

```text
<python> .codex/experiments/six_month_forecast.py \
  --training-csv storage/app/private/predictive-analytics/CityPulse_random_forest_training_dataset.csv \
  --output-dir <new-output-directory> \
  --june-features <verified-june-feature-file>
```

Do not use the existing `experimental-december-2026` directory as output.
June feature inputs must be independently traced to the historical crime
dataset and must contain exactly the supported 80 areas and no missing model
inputs.

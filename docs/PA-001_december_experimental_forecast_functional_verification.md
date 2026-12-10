# PA-001 — December Experimental Forecast Generation and Reproducibility

## Test objective

Verify that the existing trusted December 2026 Random Forest inference artifact can perform isolated prediction and probability inference using reproducible June 2026 feature inputs. This test assesses functional execution and output reproducibility only; it does not validate predictive accuracy or approve operational release.

## Preconditions

- Use `.codex/experiments/citypulse-validation-venv/Scripts/python.exe`.
- Use the existing final all-history model artifact.
- Do not retrain, overwrite, or publish any forecast artifact.
- Use only the private reconstructed feature file.

## Artifacts and hashes

| Artifact | SHA-256 |
|---|---|
| `six_month_random_forest_final_all_history.joblib` | `E35A1A7CB0AA311A97469E7741238F58217F3DD4133DD1D12C00ECA5A83EC5CE` |
| `six_month_random_forest_evaluation.joblib` | `9115760FD1E8CBDB0FB1E40E42223A98A5212332FB488189D8CB84BD19B1198C` |
| `experimental_december_2026_predictions.csv` | `0627BE8344F231E5B6CF776E287222C166DEFC2B0E1A21A7DD237E8A1766C12A` |
| `six_month_evaluation.json` | `E863D3BA8FC17599D23BE6BA33EDE958D7877AB927031D60EE51FBB6C5985FAD` |
| `June_2026_candidate_features_rebuilt.csv` | `41BBAC7FAD375095280659DE03939F18AE0D149DC3D78FAA84E2E105828249CB` |

## Model and input

The exact final inference artifact is `six_month_random_forest_final_all_history.joblib`, not the evaluation model. It deserializes as:

- scikit-learn `Pipeline`.
- `ColumnTransformer` with one-hot encoding for `barangay` and passthrough numeric fields.
- `RandomForestClassifier`, 500 estimators, `random_state=202612`.
- Classes: `High`, `Low`, `Medium`.
- Nine input features: `barangay`, `month_number`, current severity/count fields, and three-month rolling fields.
- Model ID: `CityPulse-RF-six-month-experimental-202612`.

The rebuilt input contains 80 unique areas, `feature_month=2026-06`, and `month_number=6`. The six-month target is December 2026.

## Procedure and actual results

1. Loaded the trusted local model with `joblib.load`.
2. Loaded the rebuilt June feature file.
3. Called `predict()` and `predict_proba()` twice without retraining.
4. Compared every row with the preserved December export.
5. Recomputed hashes after testing.

Results:

- Classifications generated: 80.
- Unique geographic areas: 80.
- Low: 31.
- Medium: 18.
- High: 31.
- Probability minimum: 0.0.
- Probability maximum: 1.0.
- Probability row sums: 0.9999999999999999 to 1.0.
- Repeated predictions identical: yes.
- Repeated probabilities identical: yes.
- Individual classification matches: 80/80.
- Individual probability rows match the rounded CSV: 80/80.

## Input discrepancy found

The older private candidate file `June_2026_candidate_features.csv` contains `month_number=18`. Testing it produced 73/80 matching classifications. The verified calendar-month convention is 1–12, so a separate corrected file was generated as `June_2026_candidate_features_rebuilt.csv` with `month_number=6`. That corrected file reproduces the official experimental output exactly. The older candidate and official output were not overwritten.

## Automated results

- Laravel predictive analytics feature tests: 13 passed, 63 assertions.
- December functional Python tests: 5 passed.
- Preprocessing reconciliation tests: 4 passed.
- Corrected six-month validation tests: 9 passed.
- PHP syntax check: passed.
- Artifact hashes after testing: unchanged.

## Acceptance assessment

**PASS — functional verification and output reproducibility.**

This pass means the trusted model executes and reproduces the preserved experimental export with verified input semantics. It does not mean:

- predictive accuracy has been validated;
- the six-month issue-date-aware methodology is sufficient;
- the forecast is academically accepted;
- the forecast is approved for operational release or tourist display.

## Laravel Admin presentation

The existing Admin route and view provide a December dataset selector, display `2026-12`, identify the dataset as experimental, show a non-deployable warning, state that it is not verified current safety information, and distinguish it from the July baseline. Relevant implementation is in [PredictiveAnalyticsController.php](../app/Http/Controllers/PredictiveAnalyticsController.php) and [index.blade.php](../resources/views/admin/predictive-analytics/index.blade.php). Browser rendering was not changed by this audit; a manual logged-in browser check remains appropriate.

## Supported oral-defense claims

It is supportable to state that CityPulse can execute the preserved experimental December inference pipeline and reproduce its 80 area classifications from a traceable June feature reconstruction. It is not supportable to claim validated six-month predictive accuracy, operational availability of all June inputs, verified tourist safety, or release approval.

## Files created or modified

Created:

- This PA-001 report.
- Functional regression tests in `tests/python/test_december_forecast_functional.py`.
- A separate corrected private June candidate generated by the reusable preprocessing script.

No model, official December export, July artifact, Android code, hosted data, or release state was modified.

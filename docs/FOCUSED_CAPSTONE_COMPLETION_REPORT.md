# Focused Capstone Completion Report

## Completed

- The December 2026 six-month forecast is retired from active registry and
  administrative selection. Its private model, predictions, evaluation, and
  confusion artifacts are archived under
  `storage/app/private/predictive-analytics/archive/discontinued-december-2026-six-month-experimental/`.
  Research documentation and the July research baseline remain preserved.
- Monthly generation remains one month ahead with the established Random
  Forest configuration. Operational generation still requires verified CCPO
  coverage, stable geographic mappings, and exact identifier evidence; July–
  November 2026 records have not been fabricated or treated as received.
- In-month forecast publication is implemented: actual generation, issuance,
  approval, and publication timestamps are retained; validity starts at the
  later of target-month start and publication date and ends at month end.
  Publication after month end, future issuance, and non-operational or
  unapproved forecasts remain blocked. This is a full-month risk-classification
  forecast, not a remaining-days accuracy claim.
- Registry writes/read-modify operations are lock-protected. Publication
  retries restore authoritative release version and publication timestamps.
- Temporal aggregation now uses the new documented `cebu-utm51n-250m-v1`
  methodology: EPSG:32651, fixed origin (500000E, 1100000N), 250-meter cells,
  actual eligible dated coordinates, verified boundary filtering where the
  PostGIS schema is present, duplicate incident suppression, validated integer
  counts, and minimum published cell count 5. `crime_heatmap_mobile` was not
  modified. The methodology is explicitly not a reconstruction of the legacy
  generator and remains fail-closed until evidence/configuration is enabled.
- Temporal generate/review/publish/withdraw services and the prepared
  `public.get_temporal_heatmap_v1(text,date)` contract remain restricted to
  reviewed operational releases.

## Python and backup results

The requested `.venv` is Python 3.10.11 but lacks pandas, NumPy,
scikit-learn, and joblib. An existing compatible local validation environment
contains all four packages. Using it, the actual generator completed an
isolated **research-only** July 2026 run from the preserved reconstructed
features: 80 predictions and evaluation/model/forecast metadata artifacts.
It was not registered as operational and was not published.

Restoration command for a later approved environment:

```powershell
& "C:\Users\lapiz\Desktop\CityPulse-Admin\.venv\Scripts\python.exe" -m pip install -r ".codex\experiments\requirements-six-month-forecast.txt"
```

Read-only inspection of the PostgreSQL dump verified PostGIS `geography(Point,
4326)` incident storage, occurrence dates/counts, SRID 4326 Cebu multipolygon
boundaries, and historical heatmap cell observations. The original projection,
origin, assignment query, duplicate rule, and weighting explanation were not
present; exact legacy methodology remains unrecoverable.

## Verification and blockers

- Focused suite: **10 passed, 29 assertions**.
- Full Laravel suite: **135 tests, 132 passed, 526 assertions, 3 skipped**.
- PHP syntax and Python syntax checks: passed; actual research generator run:
  passed in the compatible existing environment.
- PostgreSQL migration, RLS, RPC authorization, and publication concurrency:
  not executed because no isolated PostgreSQL runtime was available.
- Hosted Supabase, production credentials, deployment, and Android source were
  untouched.

Operational readiness remains blocked until CCPO July–November records,
verified reporting completeness, official geographic mapping evidence, and
reviewed local PostgreSQL publication verification are available.

## Critical changed files

- `app/Services/ForecastEligibilityService.php`
- `app/Services/ForecastPublicationService.php`
- `app/Services/ForecastRegistry.php`
- `app/Services/TemporalCrimeHeatmapService.php`
- `app/Services/TemporalHeatmapPublicationService.php`
- `config/temporal_heatmap.php`
- `resources/data/forecast-registry.json`
- `tests/Unit/ForecastEligibilityServiceTest.php`
- `tests/Unit/ForecastRegistryTest.php`
- `tests/Unit/TemporalCrimeHeatmapServiceTest.php`
- `tests/Feature/DatasetManagementTest.php`
- `tests/Feature/PredictiveAnalyticsDatasetTest.php`
- `docs/ANDROID_DATA_DELIVERY_CONTRACT.md`
- `storage/app/private/predictive-analytics/archive/discontinued-december-2026-six-month-experimental/README.md`

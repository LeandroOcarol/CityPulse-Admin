# Monthly Prediction and Temporal Methodology Report

## Completed implementation

- Retired the December 2026 six-month experimental forecast from active
  registry and administrative selection. Its private artifacts are archived
  as discontinued experimental research; the July research baseline and
  December monthly target support remain preserved.
- Retained the one-month Random Forest contract and blocked operational
  generation until verified July–November 2026 CCPO data, contiguous coverage,
  and official geographic evidence are available. No additional records were
  fabricated and no December monthly forecast is claimed as generated.
- Enabled controlled in-month publication with actual timestamps and validity
  from the later of target-month start and publication through month end.
  Late, future, unapproved, research, experimental, withdrawn, and expired
  releases remain blocked. This predicts full-month risk classification; it is
  not remaining-days forecasting.
- Implemented the versioned `cebu-utm51n-250m-v1` replacement methodology:
  EPSG:32651, fixed 500000E/1100000N origin, 250-meter cells, actual dated
  eligible coordinates, PostGIS Cebu boundary filtering, validated
  `crime_count` sums, duplicate prevention, and minimum cell suppression of 5.
  It does not claim to reproduce the legacy generator.
- Preserved `crime_heatmap_mobile` and the legacy Android-compatible path.
  Four server-validated timeframe identifiers remain supported. Temporal
  release generate/review/publish/withdraw and the prepared restricted RPC
  `public.get_temporal_heatmap_v1(text,date)` are fail-closed until evidence
  and local PostgreSQL verification are complete.

## Archived inventory and backup findings

Archived December artifacts include predictions, evaluation JSON/CSV, test
predictions, confusion matrix, and both Random Forest joblib models under
`storage/app/private/predictive-analytics/archive/discontinued-december-2026-six-month-experimental/`.

Read-only `pg_restore` inspection of the supplied dump verified PostGIS
`geography(Point,4326)` crime coordinates, occurrence dates, positive
`crime_count`, SRID 4326 Cebu multipolygon boundaries, and the historical
mobile aggregate reference (368 cells, total 6,041, minimum 5, maximum 200).
The original projection, origin, generator query, duplicate rule, and weighting
semantics were absent. The new method is therefore an explicit replacement,
not a recovered original.

## Python and verification

The requested workspace `.venv` lacks pandas, NumPy, scikit-learn, and joblib.
An existing local compatible environment was used for an actual isolated
research-only July run: 80 predictions and evaluation/model/metadata outputs;
it was not registered or published operationally. Python syntax passed.

Restoration command for later approved use:

```powershell
& "C:\Users\lapiz\Desktop\CityPulse-Admin\.venv\Scripts\python.exe" -m pip install -r ".codex\experiments\requirements-six-month-forecast.txt"
```

Focused tests passed: **10 tests, 29 assertions**. Full Laravel regression
passed: **135 tests, 132 passed, 526 assertions, 3 skipped**. PHP syntax,
route/config/Blade cache checks, Python syntax, and `git diff --check` passed.
PostgreSQL RLS/RPC/publication runtime was not executed because no isolated
PostgreSQL runtime was available. Hosted Supabase, Android source, production
credentials, deployment, and existing heatmap records were untouched.

## Remaining blockers and owner decisions

1. Receive and verify CCPO July–November 2026 submissions through the existing
   provenance, duplicate, completeness, geographic, mapping, and approval
   workflow.
2. Bind approved methodology evidence and official geographic mappings before
   operational temporal publication.
3. Execute the prepared SQL and authorization/concurrency tests in isolated
   PostgreSQL before Android integration.
4. Measure reporting delay and prospective one-month evaluation under the
   actual institutional workflow; do not claim remaining-days accuracy.

## Critical changed paths

- `app/Services/ForecastEligibilityService.php`
- `app/Services/ForecastPublicationService.php`
- `app/Services/ForecastRegistry.php`
- `app/Services/TemporalCrimeHeatmapService.php`
- `app/Services/TemporalHeatmapPublicationService.php`
- `config/temporal_heatmap.php`
- `resources/data/forecast-registry.json`
- `docs/ANDROID_DATA_DELIVERY_CONTRACT.md`
- `docs/ORIGINAL_CRIME_HEATMAP_METHODOLOGY_EVIDENCE.md`
- `storage/app/private/predictive-analytics/archive/discontinued-december-2026-six-month-experimental/README.md`

# CityPulse — Temporal Crime Analysis and Visualization

## Executive summary

The Admin Safety Heat Map now supports four server-validated timeframe identifiers: `all`, `latest_complete_month`, `last_3_complete_months`, and `last_6_complete_months`. The existing all-history `crime_heatmap_mobile` presentation remains unchanged by default. Shorter periods use a separate date-preserving historical aggregation path and fail closed when verified operational coverage or incident coordinates are unavailable.

## Implemented functionality

- [HistoricalTimeframeResolutionService.php](../app/Services/HistoricalTimeframeResolutionService.php) resolves consecutive eligible months from the verified operational cutoff using Asia/Manila boundaries.
- [TemporalCrimeHeatmapService.php](../app/Services/TemporalCrimeHeatmapService.php) selects dated, provenance-linked, coordinate-eligible historical records and aggregates them on the versioned EPSG:32651 250-meter grid.
- Existing 150 m circles, stable normalization maximum 200, concentration thresholds, colors, and minimum cell weight 5 are preserved.
- The Admin page includes a compact Reporting Period selector and displays resolved period, source mode, cutoff, and unavailable-state explanations.
- Missing coordinates are not replaced by centroids or geofences. Area-level records remain separate from spatial records.

## Coverage and availability

The timeframe resolver requires a verified operational baseline, consecutive imported-complete months, confirmed reporting completeness, confirmed geographic coverage, and evidence references. It never treats missing months or missing coordinates as zero crimes. The existing research baseline is not automatically operational coverage. With no verified operational baseline, non-default temporal periods correctly remain unavailable.

## Existing all-history compatibility

The default `all` view still reads `public.crime_heatmap_mobile` and does not modify or replace that contract. Exact source-to-cell comparison remains unverified because the existing aggregate does not preserve every incident date and the current local environment does not contain a complete hosted source snapshot. The documented reference values of 368 cells and total weight 6,041 were not hardcoded.

## Spatial methodology

The implementation uses the existing documented grid origin and dimensions (Cebu boundary rectangle 10.20–10.55 latitude, 123.72–123.99 longitude, 0.01-degree cells), stable cell centers, minimum published cell weight 5, and severity weights High 3, Medium 2, Low 1. These values are retained from the repository’s reviewed heatmap evidence and are not recalibrated per timeframe.

## Future Android contract

Prepared SQL defines versioned temporal releases and cells in [temporal_crime_heatmap_migration.sql](../database/sql/temporal_crime_heatmap_migration.sql). The future response should contain only `contract_version`, `requested_period`, resolved dates, historical cutoff, coverage statuses, source mode, publication version, timestamps, methodology version, and privacy-safe grid cells. Raw incidents, coordinates, source identifiers, and private processing metadata are excluded. Anonymous, inactive, CCPO, and tourist publication writes must remain denied by RLS.

## Prepared SQL and execution order

1. Review [temporal_crime_heatmap_preflight.sql](../database/sql/temporal_crime_heatmap_preflight.sql).
2. Verify existing heatmap, profile, tourist, and runtime grants.
3. Review and apply [temporal_crime_heatmap_migration.sql](../database/sql/temporal_crime_heatmap_migration.sql) only after active-tourist read policies are finalized.
4. Run [temporal_crime_heatmap_postflight.sql](../database/sql/temporal_crime_heatmap_postflight.sql).
5. Run controlled identity-based behavior tests in an isolated database.
6. Use [temporal_crime_heatmap_rollback.sql](../database/sql/temporal_crime_heatmap_rollback.sql) only for emergency delivery disable; it preserves releases and cells.

No hosted SQL was executed.

## Verification

- Temporal aggregation tests: **6 passed, 20 assertions** after the initial heatmap test set.
- Full Laravel suite after this implementation: **128 passed, 3 skipped, 0 failed, 542 assertions**.
- Temporal heatmap and presentation tests: **6 passed, 20 assertions**.
- PHP syntax, configuration cache, route cache, Blade cache, and `git diff --check`: passed.
- PostgreSQL RLS and hosted source reconstruction remain unverified.
- Synthetic fixtures are isolated PHPUnit data and are not operational records.

## Local demonstration

```powershell
Set-Location "C:\Users\lapiz\Desktop\CityPulse-Admin"
php artisan optimize:clear
php artisan serve --host=127.0.0.1 --port=8000
```

Open `/admin/safety-heat-map` while authenticated as Admin. Select a reporting period from the selector. `all` preserves the existing published aggregate; other periods display verified temporal results when operational coverage and coordinate-eligible source records exist, otherwise an explicit unavailable state.

## Critical files

```powershell
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\HistoricalTimeframeResolutionService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\TemporalCrimeHeatmapService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Http\Controllers\SafetyHeatMapController.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\resources\views\admin\safety-heat-map\index.blade.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\temporal_crime_heatmap_migration.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\temporal_crime_heatmap_preflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\temporal_crime_heatmap_postflight.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\temporal_crime_heatmap_rollback.sql"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\tests\Unit\TemporalCrimeHeatmapServiceTest.php"
```

## Outstanding blockers

- Official institutional spatial mappings and verified incident coordinates remain incomplete.
- Hosted Supabase migration and RLS behavior remain unverified.
- The prior forecast publication system still has the documented local-registry and hosted-delivery limitations; this phase did not redesign it.

## Correction to the earlier methodology claim

The preceding text incorrectly described the 0.01-degree rectangle and severity weighting as the original verified heatmap methodology. Local source verification found only the provisional Laravel assessment in `docs/UI.3.7A_cross_platform_heatmap_assessment.md`; the original generator SQL/script and any projected 250-meter grid artifact are unavailable. The current service therefore fails closed with `unverified_spatial_methodology` by default. When an explicitly verified fixture is enabled, it uses `crime_count` aggregation and does not reuse predictive severity weights. The historical test counts in this report are not current verification results.

### Targeted backup addendum

The local PostgreSQL dump was inspected read-only with PostgreSQL 17
`pg_restore`. It contains `crime_heatmap_mobile` with the previously reported
368 cells and total weight 6,041, plus PostGIS `crime_data` and
`cebu_city_boundary_parts`. It confirms approximately 250 m coordinate
spacing, but not the original projection, grid origin, assignment query, or
weighting semantics. The methodology classification is therefore **partial
recovery**, not verified equivalence; operational temporal aggregation remains
gated.

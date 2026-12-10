# UI.3.7A — Cross-platform heatmap consistency assessment

## Scope and evidence

This is a read-only assessment. No heatmap implementation, database query, or
environment configuration was changed.

The Laravel implementation is available in this workspace. The Android
project/source and its heatmap implementation are not mounted under the
workspace or the accessible Desktop folders, so Android-specific library and
parameter claims below are marked as verification items rather than inferred.

## Laravel implementation findings

### Data source and aggregation

- [SafetyHeatMapController.php](../app/Http/Controllers/SafetyHeatMapController.php:110)
  reads `crime_data` and requires a non-null PostGIS `location`.
- [SafetyHeatMapController.php](../app/Http/Controllers/SafetyHeatMapController.php:54)
  supports `all`, `30days`, `90days`, and `year`. Date filtering uses the
  stored `crime_date` calendar date and `Asia/Manila` for today.
- [SafetyHeatMapController.php](../app/Http/Controllers/SafetyHeatMapController.php:146)
  applies the provisional rectangle 10.20–10.55 latitude and 123.72–123.99
  longitude. This is not an administrative Cebu City boundary.
- [SafetyHeatMapController.php](../app/Http/Controllers/SafetyHeatMapController.php:195)
  aggregates into 0.01-degree latitude/longitude cells and renders cell
  centers. The view describes this as approximately 1 km, although the actual
  ground width varies with latitude.
- [SafetyHeatMapController.php](../app/Http/Controllers/SafetyHeatMapController.php:228)
  uses `COUNT(*)` for source records and sums `GREATEST(COALESCE(crime_count,
  1), 0)` for the heatmap weight. High-severity totals use the same weight when
  `severity` is `high`; severity does not alter the heatmap weight.
- The controller sends `latitude`, `longitude`, `record_count`,
  `incident_count`, and `high_severity_count` to the Blade view at
  [SafetyHeatMapController.php](../app/Http/Controllers/SafetyHeatMapController.php:271).

### Renderer and visual parameters

- [index.blade.php](../resources/views/admin/safety-heat-map/index.blade.php:251)
  loads deck.gl 8.9.22 and `@deck.gl/google-maps` 8.9.22 from CDN over the
  Google Maps JavaScript API.
- [index.blade.php](../resources/views/admin/safety-heat-map/index.blade.php:326)
  uses `deck.HeatmapLayer` with `aggregation: 'SUM'` and
  `getWeight: incident_count`.
- [index.blade.php](../resources/views/admin/safety-heat-map/index.blade.php:319)
  uses a zoom-dependent pixel radius:
  `round(clamp(44 + (zoom - 12) * 7, 36, 90))`.
- [index.blade.php](../resources/views/admin/safety-heat-map/index.blade.php:334)
  sets `intensity: 1`, `threshold: 0.05`, and `opacity: 0.8`.
- [index.blade.php](../resources/views/admin/safety-heat-map/index.blade.php:337)
  defines the green → yellow → orange → red gradient with explicit RGBA
  stops. Low-intensity suppression is currently represented by the 0.05
  threshold; there is no separate post-query low-weight filter.
- [index.blade.php](../resources/views/admin/safety-heat-map/index.blade.php:353)
  rebuilds only the heatmap layer when zoom changes. The data and cell
  aggregation remain unchanged. The map defaults to zoom 12 and limits zoom to
  14 at [index.blade.php](../resources/views/admin/safety-heat-map/index.blade.php:257).
- Invisible 350 m Google Maps circles provide click targets only; they are not
  additional heatmap coverage, at [index.blade.php](../resources/views/admin/safety-heat-map/index.blade.php:365).

## Cross-platform consistency assessment

The Android renderer, Android query, and Android aggregation code cannot be
verified from the current workspace. Consequently, the following are the
required comparison points before implementation:

| Concern | Laravel evidence | Android value required for sign-off |
|---|---|---|
| Library | deck.gl `HeatmapLayer` over Google Maps | Exact Android heatmap library/provider and version |
| Source | `crime_data.location`, `crime_date`, `crime_count`, `severity` | Supabase table/query and selected columns |
| Coverage | 10.20–10.55 / 123.72–123.99 rectangle | Same rectangle or an explicitly approved common polygon |
| Aggregation | 0.01° cell, rendered at cell center | Same cell origin/size or documented conversion |
| Weight | non-negative `crime_count`, null→1 | Same fallback and clamp semantics |
| Normalization | SUM aggregation, renderer-relative intensity | Same dataset normalization, not platform-local raw scaling |
| Radius | 36–90 px, zoom formula above | Equivalent screen-space radius at zoom 12–14 |
| Opacity | 0.8 | Equivalent effective alpha |
| Gradient | green, yellow, orange, red, explicit RGBA stops | Same color stops and interpolation order |
| Suppression | threshold 0.05 | Same normalized threshold and no low-intensity green wash |
| Filters | period values and Manila calendar date | Same period boundaries and timezone |

The current Laravel implementation must not be independently retuned until
these Android values are supplied. Otherwise identical records can produce
different shapes, coverage, or apparent concentration.

## Proposed common rendering specification

For equivalent filters and viewport levels, both platforms should use this
shared contract:

1. Select records with a valid point and the same period filter. Interpret
   `crime_date` as a calendar date in Philippine Standard Time; do not apply a
   UTC conversion to that date.
2. Apply the same provisional Cebu-area bounds until a verified administrative
   boundary is approved. Records outside the bounds are excluded from both
   platform maps and from the comparable mapped-record count.
3. Assign each point to the same 0.01° cell using the same floor-based cell
   calculation and render the cell center.
4. Use `max(crime_count, 0)` with null treated as 1. Do not add severity
   weighting unless both platforms adopt the same explicit rule.
5. Normalize weights over the selected, filtered heatmap dataset so the same
   maximum has the same maximum intensity on both platforms. A zero-result
   dataset renders no heat layer and an explanatory empty state.
6. Suppress normalized values below 0.05. The lowest visible color is the
   approved green stop; suppressed cells must not create a broad green area.
7. At zoom 12 use an approximately 44 px radius. Use the common 36–90 px
   bounded radius behavior through zoom 14, or an Android meter-radius
   conversion calibrated to produce the same screen-space footprint.
8. Use opacity 0.8 and the same six RGBA stops currently defined in the Laravel
   view. Android should convert alpha handling explicitly because its provider
   may premultiply or apply alpha differently.
9. Keep the map presentation and data coverage limited to the same zoom range
   for comparable screenshots. Click targets and popup hit areas must not be
   treated as heatmap coverage.

### Different libraries

If Android uses a native Google Maps heatmap provider while Laravel continues
to use deck.gl, replacing either library is unnecessary. Equivalent results
should be achieved by sharing the data contract, cell centers, weights,
normalization, threshold, gradient, opacity, and zoom-calibrated radius. A
small platform calibration table may map zoom level to Android meters while
Laravel uses pixels, provided screenshots at zoom 12, 13, and 14 remain within
the agreed visual tolerance.

## Recommendations for UI.3.7 implementation

- Make the shared contract a single documented fixture containing the same
  records, period, cell centers, expected weights, and expected visible/hidden
  cells.
- Add Laravel and Android tests for the same fixture at zoom 12, 13, and 14.
- Compare rendered screenshots for geographic footprint, not only color values.
- Keep the provisional rectangle warning visible on both platforms until a
  common verified boundary is available.
- Apply the newly approved low-intensity suppression identically: threshold
  first, then color interpolation; do not independently remove or add green
  coverage on either platform.
- Before implementation begins, obtain the Android source path or its exact
  heatmap query/provider configuration and fill the Android column in the
  comparison table. This is the only current blocker to claiming full
  cross-platform equivalence.

## Assessment conclusion

Laravel has a well-defined but provisional renderer and aggregation pipeline.
The common specification above prevents independent Laravel tuning and gives
the Android implementation concrete matching targets. Full equivalence cannot
yet be verified because the Android implementation is not available in the
current workspace; no code changes should be implemented until that comparison
is completed.

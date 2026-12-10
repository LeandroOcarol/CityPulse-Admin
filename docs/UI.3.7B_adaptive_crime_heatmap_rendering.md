# UI.3.7B — Final Admin circular crime concentration rendering

The Admin system intentionally uses circular crime concentration overlays while
Android retains its gradient heatmap. Both platforms use the same aggregate
dataset and weights; only the visualization technique differs.

## Shared dataset

Laravel reads these columns from `public.crime_heatmap_mobile` without
reaggregation:

`grid_x`, `grid_y`, `latitude`, `longitude`, `incident_count`, `period_start`,
and `period_end`.

The verified dataset contains 368 cells, total incident weight 6041, minimum
weight 5, maximum weight 200, and historical period January 1, 2025 through
June 30, 2026. The Admin view does not apply unsupported date or offense
filters.

## Stable classification

Both the PHP presentation service and Admin JavaScript normalize every cell
using the verified maximum:

```text
normalized = clamp(incident_count / 200, 0, 1)
```

Classification thresholds are retained from the original circular Admin
implementation:

| Normalized weight | Classification | Color |
|---:|---|---|
| `< 0.40` | Lower concentration | `#4CAF70` |
| `0.40–<0.75` | Moderate concentration | `#F2B744` |
| `>= 0.75` | High concentration | `#DC5144` |

These classifications depend only on the shared cell weight. Panning and
zooming do not change them.

## Circular Admin renderer

The Admin implementation uses one clickable Google Maps `Circle` overlay per
valid aggregate cell. The radius is selected from the inspected grid spacing:
adjacent cells are approximately 250 m apart (about 0.00228 degrees of
longitude and 0.00226 degrees of latitude in the verified view), so 150 m is a
reasonable initial readability radius.

```text
all classifications: radius 150 m
lower:    fill opacity 0.08, zIndex 1
moderate: fill opacity 0.20, zIndex 2
high:     fill opacity 0.30, zIndex 3
stroke:   classification color, opacity 0.35, weight 1
```

The circles represent aggregate cell centers and do not create additional
crime data or merge/recalculate cells. Higher classifications have higher
`zIndex`, keeping moderate/high circles visible and clickable when overlays
overlap. Click popups show the incident weight, classification, aggregate cell
coordinates, historical period, and a historical-data-only disclaimer.

The renderer is implemented in:

- [SafetyHeatMapController.php](../app/Http/Controllers/SafetyHeatMapController.php)
- [CrimeHeatmapPresentation.php](../app/Services/CrimeHeatmapPresentation.php)
- [safety heat map view](../resources/views/admin/safety-heat-map/index.blade.php)

## Data states and messaging

- Unavailable dataset: shows an unavailable-data message and does not create
  overlays.
- Available empty dataset: shows a no-qualifying-concentrations message and
  does not create overlays.
- Valid dataset: renders all valid positive-weight cells.

The page identifies the visualization as historical crime concentration, not
predicted risk or a guarantee of safety. The actual historical period is
displayed, and the legend explains lower, moderate, and high concentration
colors.

## Android coordination

Android may continue using its gradient heatmap. It must consume the same cell
coordinates, incident weights, period values, normalization maximum, and
classification thresholds when displaying equivalent summaries. It should not
infer Admin circle radii or convert Admin circles into additional data points.

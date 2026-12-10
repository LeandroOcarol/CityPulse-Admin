# Original Crime Heatmap Methodology Evidence

## Scope

This is a local, read-only evidence review. No hosted Supabase query, SQL
execution, Android source edit, or `crime_heatmap_mobile` modification was
performed.

## Findings

| Finding | Exact source/artifact | Observed evidence | Classification | Confidence / uncertainty |
|---|---|---|---|---|
| Mobile response shape | Android `app/src/main/java/com/example/citypulse/network/SupabaseApi.java`, `CrimeHeatmapPoint.java` | The client requests `latitude,longitude,incident_count,period_start,period_end` and exposes `grid_x/grid_y` in the model. | Directly verified | High. This verifies consumption, not generation. |
| Existing Admin all-history source | `app/Http/Controllers/SafetyHeatMapController.php` | The default path reads `crime_heatmap_mobile`; the existing mobile dataset is preserved. | Directly verified | High. The view definition is not local. |
| New temporal grid | `app/Services/TemporalCrimeHeatmapService.php` and `config/temporal_heatmap.php` | The replacement implementation uses EPSG:32651, fixed origin 500000E/1100000N, 250-meter cells, actual eligible coordinates, and deterministic UTM cell centers. | Directly verified as new implementation; not original methodology | High for implementation; no claim of legacy equivalence. |
| Provisional rectangle | `app/Services/TemporalCrimeHeatmapService.php:12` | Current code bounds coordinates to 10.20–10.55 latitude and 123.72–123.99 longitude. | Directly verified as current code; not official boundary evidence | High for current code. |
| Current temporal weighting | `app/Services/TemporalCrimeHeatmapService.php:31-40` | Current fixture path sums `crime_count` and does not apply Random Forest severity weights. | Directly verified as current code | High for current code; not proof of legacy generation. |
| Historical research grid analysis | Android `docs/CITYWIDE_HISTORICAL_RISK_REVIEW.md` and `docs/historical_risk_zone_analysis.py` | A separate research analysis documents an approximate 250 m EPSG:32651 lattice and explicitly says it is not an empirically established operational scale. | Supported by partial evidence, not original heatmap proof | Medium. It is a distinct analysis and cannot establish the mobile generator. |
| Original SQL/generator | Local Admin, Android, and scoped `C:\Users\lapiz\CityPulse-Backups` search | No original `crime_heatmap_mobile` generator SQL, PostGIS grid function, regeneration script, or authoritative export was found. | Not recoverable from available artifacts | High for the scoped local search. |
| Published aggregate reference | Existing project reports | Reports repeat 368 cells, total 6,041, min 5, max 200, and class counts, but no local row-level export or generator is available to recalculate them. | Supported by partial evidence | These are reference observations, not algorithm proof. |
| Boundary provenance | `docs/boundary/*` | Candidate GeoJSON files are explicitly non-authoritative/candidate artifacts. | Not recoverable as official methodology | High. No institutional boundary approval was found. |

## Weighting determination

The original meaning of `incident_count` is not recoverable. Local Admin code
uses `crime_count` for the provisional temporal path; the Android renderer
uses the field as a heatmap weight; neither establishes whether the legacy
view used incident-row count, summed crime count, severity weighting, or a
different SQL aggregate. No duplicate, suppression, or historical date
filter contract for the original generator was found.

## Coordinate and date availability

The Android model and current Admin source support latitude/longitude and
period metadata, while the historical research documents describe source
records and date analysis. This does not prove that the legacy published
cells retain incident-level dates, verified occurrence coordinates, stable
source identifiers, or provenance joins. No local export permits an
independent row-level reconstruction of the 368 cells.

## Targeted backup recovery

The read-only `pg_restore --list` and schema/data extraction of
`C:\Users\lapiz\CityPulse-Backups\CityPulse-20261203-121126.dump` found:

- `crime_heatmap_mobile` with **368 cells**, total weight **6,041**, minimum
  **5**, maximum **200**, and coverage dates from **2025-01-01** through
  **2026-06-30**.
- `crime_heatmap_cells` with 405 rows, total weight 7,283, minimum 5, and
  maximum 308.
- `crime_data` with verified PostGIS geography points, occurrence dates,
  positive integer `crime_count`, and severity constraints.
- `cebu_city_boundary_parts` as `MultiPolygon` geometry in SRID 4326, split
  into Cebu City districts.
- Cell-coordinate differences with median latitude/lng increments of about
  0.00226084° / 0.00228303°, consistent with approximately 250 m at Cebu
  latitude.

This is **directly verified backup evidence** for the published aggregate
shape, fields, coverage, and approximate spacing. It does **not** contain the
generator SQL/function, projection/CRS transformation, grid origin, incident
assignment query, duplicate policy, or explanation for the difference between
`crime_heatmap_cells` and `crime_heatmap_mobile`. Exact methodology therefore
remains **not recoverable**.

## New documented methodology (activation remains gated)

The implemented replacement uses a projected Cebu City boundary workflow:
transform verified WGS84 occurrence points against `cebu_city_boundary_parts`
to EPSG:32651, construct a 250 m square grid with the fixed versioned origin,
retain points inside the approved boundary, aggregate validated `crime_count`,
suppress cells below 5, and bind source/methodology fingerprints. It does
**not** claim to reproduce the original heatmap and remains fail-closed until
the evidence/configuration is approved.

## Final determination

**Partial methodology recovery only; original generator not recoverable.**
Temporal operational aggregation remains unavailable until the owner approves
and evidence-binds a new methodology or the missing generator artifacts are
obtained. Research-only aggregation can use the local source schema only when
dated records, verified coordinates, provenance, boundary, and methodology
evidence are all present.

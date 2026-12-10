# Forecast Contract Corrections and Heatmap Methodology Recovery

## Executive summary

Local source verification found concrete forecast contract defects and an
unresolved legacy heatmap methodology. This phase corrected producer/consumer
identity handling, strengthened fail-closed artifact and approval checks,
made publication retry/withdrawal consult authoritative release state, and
kept the existing prospective publication policy. It did not access hosted
Supabase, execute hosted SQL, modify Android, deploy, or change the legacy
heatmap dataset.

## Implemented corrections

- Python prediction CSV now carries `geographic_identifier`,
  `geographic_area`, and a checked legacy `barangay` alias.
- Operational Python generation requires an exact verified expected-ID set,
  mapping version, mapping/classification fingerprints, and source snapshot
  fingerprint. Identifiers are preserved as strings.
- Candidate validation now rejects identity disagreement, duplicates, empty
  identities, inconsistent totals, negative/non-finite values, and invalid
  rolling windows. The established Random Forest settings and severity score
  thresholds remain unchanged.
- Issuance is timestamped after model output, temporal evaluation, and output
  artifacts are complete.
- Baseline resolution rejects invalid date coverage, current/future coverage,
  ambiguous active selection, unsafe paths, and unverifiable baseline files.
- Publication checks exact expected/published identifier equality, validates
  approved evidence binding, requires stable release identity, preserves
  database release timestamps/version on reconciliation, and withdraws from
  authoritative database state even when the local registry is stale.
- The tourist RPC now fails closed when active-tourist authorization returns
  NULL (`IS DISTINCT FROM TRUE`).
- Temporal methodology requires both an explicit evidence file and its
  SHA-256; a boolean setting alone cannot enable it.

## Important remaining limitations

The existing schema/migration has not been executed locally against
PostgreSQL. The migration remains review-only. Some older research/legacy
registry records lack the new evidence fields and remain research-only or
blocked. The strict prospective policy remains unchanged; no timestamp
manipulation was introduced.

## Scheduling conflict and policy options

| Option | Data/model requirement | Workflow and tourist meaning | Risk / recommendation |
|---|---|---|---|
| A: pre-month forecast | Earlier verified cutoff plus a validated horizon/method | Generate before target month; tourist validity can cover the full month | Requires evidence that an earlier feature window is valid for the target. **Most practical if evaluation supports it.** |
| B: in-month labeled forecast | Complete reporting may arrive after month start; explicitly define horizon and evaluation | Valid only from actual publication through month end; never presented as available from month start | More operationally useful but must clearly disclose partial-month validity and avoid retrospective framing. Requires approval. |
| C: strict prospective | No model change; only pre-month eligible runs | No operational forecast when data arrives too late | Safest but may leave months unavailable. This remains the current fail-closed policy. |

No option was silently enabled. Research forecasts remain available only to
authorized administrative research workflows.

## Heatmap recovery

The targeted local backup contains the legacy `crime_heatmap_mobile` reference
exactly (368 cells, total 6,041, minimum 5, maximum 200), `crime_data` with
PostGIS geography and dates, `cebu_city_boundary_parts`, and approximately
250 m cell spacing. It does not contain the generator, projection/grid origin,
assignment query, or weighting explanation. Therefore this is partial
methodology recovery, not exact reconstruction, and temporal operational
publication is not ready.
See [ORIGINAL_CRIME_HEATMAP_METHODOLOGY_EVIDENCE.md](./ORIGINAL_CRIME_HEATMAP_METHODOLOGY_EVIDENCE.md).

## Verification status

| Area | Status |
|---|---|
| Python syntax | Passed with local Python 3.10.11 `py_compile` |
| Python model execution | Blocked: local environment lacks `pandas`; no dependencies installed |
| Focused Laravel baseline | Before corrections: 10 passed, 34 assertions; after stricter mapping gate, the legacy operational fixture is intentionally blocked |
| PostgreSQL/RLS/RPC | Not executed; no isolated PostgreSQL runtime established |
| Hosted Supabase | Not accessed |
| Full Laravel regression | Not claimed after final changes |
| Android source | Read-only inspected; not modified |
| Legacy heatmap records | Preserved and not modified |

## Completion checklist

| Item | Status |
|---|---|
| Python/Laravel prediction contract | Implemented; research compatibility retained, operational identity strict |
| Geographic identifier and mapping propagation | Implemented in corrected operational path; existing legacy baseline lacks evidence |
| Geographic verification workflow | Blocked until trusted mapping table/evidence is supplied; no checkbox-only approval |
| Exact prediction-set validation | Implemented in generator/publication |
| Artifact checksum verification | Implemented for trusted private artifacts; PostgreSQL persistence unexecuted |
| Approval fingerprint enforcement | Implemented in service logic; concurrent PostgreSQL behavior unexecuted |
| Baseline resolver corrections | Implemented; legacy unverified baseline remains blocked |
| Forecast issuance timing | Implemented after evaluation/output artifacts |
| Operational publication policy | Unchanged strict prospective policy; decision required for A/B/C |
| Stable release identity/reconciliation | Implemented in local service; database behavior unexecuted |
| Database-authoritative withdrawal | Implemented in local service; PostgreSQL/RLS unexecuted |
| Forecast SQL compatibility | RPC NULL authorization correction made; migration remains review-only |
| Tourist forecast RPC authorization | Static SQL verified; runtime authorization unexecuted |
| Original spatial grid recovery | Not recoverable from current local artifacts |
| Original weighting recovery | Not recoverable from current local artifacts |
| Geographic boundary recovery | Candidate/non-authoritative artifacts only |
| Historical coordinate availability | Consumer/current-path fields exist; legacy row-level provenance unverified |
| Historical date availability | Dated source path exists; legacy heatmap linkage unverified |
| Source provenance availability | Incomplete for legacy heatmap |
| Temporal aggregation feasibility | Research/operational publication blocked by missing methodology evidence |
| Temporal metadata safeguards | Implemented; evidence file and SHA-256 required |
| Legacy heatmap preservation | Preserved |
| Actual Python execution | Not verified; pandas is unavailable locally |
| PostgreSQL verification | Not executed; no isolated PostgreSQL runtime available |
| Full Laravel regression | Passed: 131 tests, 544 assertions, 3 skipped |
| Readiness for temporal publication | Not ready |
| Readiness for Android integration | Forecast/temporal integration not ready; Android source was read-only inspected |

## Critical changed files

```powershell
code "C:\Users\lapiz\Desktop\CityPulse-Admin\scripts\generate_monthly_forecast.py"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\HistoricalFeatureGenerationService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\MonthlyPredictiveAnalyticsService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\OperationalBaselineResolver.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\ForecastRegistry.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\ForecastPublicationService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\app\Services\TemporalCrimeHeatmapService.php"
code "C:\Users\lapiz\Desktop\CityPulse-Admin\database\sql\forecast_publication_delivery_migration.sql"
```

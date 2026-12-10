# Android Monthly and Temporal Integration Plan

## Scope and delivery status

This is a focused Admin-to-Android preparation plan. No Android source,
hosted Supabase project, credentials, migration execution, deployment, or
production data was changed. The prepared RPCs remain locally unexecuted.

## Authoritative Admin contract

### Monthly forecast

Use `POST /rest/v1/rpc/get_destination_forecast_v1` with
`p_destination_id:text` and optional `p_target_month:date`. PostgREST returns
an array containing one `available` or `unavailable` row. The fields are
`contract_version`, `availability_status`, `release_id`,
`publication_version`, `destination_id`, `geographic_identifier`,
`geographic_area`, `predicted_risk_level`, `target_month`,
`historical_input_cutoff`, `model_version`, `issued_at`, `valid_from`,
`valid_until`, and `published_at`.

The server enforces active-tourist authorization, stable destination mapping,
operational source mode, eligibility, approval, publication, matching mapping
version, and current Manila validity. Research, experimental, expired,
withdrawn, superseded, future-valid, and unpublished releases are excluded.
Mapping version and experimental state are not response fields and must not be
invented as Android client validation. Android validates only the returned
contract, identity, risk enum, dates, timestamps, target month, and validity.
There is no six-month fallback. December 2026 remains unavailable until
July-November CCPO records are received, verified, and used for a monthly
release.

### Temporal heatmap

Use `POST /rest/v1/rpc/get_temporal_heatmap_v1` with
`p_requested_period:text` and optional `p_as_of:date`. Supported values are
exactly `all`, `latest_complete_month`, `last_3_complete_months`, and
`last_6_complete_months`. The response is a JSON array of privacy-safe cells,
with repeated release metadata, or one `unavailable` row.

The aligned response includes the authoritative persisted
`publication_batch_id`, release/version, requested and resolved dates,
historical cutoff, source mode, methodology version, generated/publication
timestamps, validity dates, and grid cell fields. See
[`ANDROID_DATA_DELIVERY_CONTRACT.md`](./ANDROID_DATA_DELIVERY_CONTRACT.md) for
the exact fields and synthetic JSON examples. The prepared SQL now exposes
`publication_batch_id`; isolated PostgreSQL execution is still required before
deployment.

## Android components to retain

- [`SupabaseApi.java`](../../Projects/CityPulse/CityPulse/app/src/main/java/com/example/citypulse/network/SupabaseApi.java)
  retains authenticated REST/RPC access and the legacy heatmap path.
- [`SafetyMapRepository.java`](../../Projects/CityPulse/CityPulse/app/src/main/java/com/example/citypulse/maps/SafetyMapRepository.java)
  retains session-aware map loading and caching.
- [`SafetyMapRenderer.java`](../../Projects/CityPulse/CityPulse/app/src/main/java/com/example/citypulse/maps/SafetyMapRenderer.java)
  and [`HistoricalConcentrations.java`](../../Projects/CityPulse/CityPulse/app/src/main/java/com/example/citypulse/maps/HistoricalConcentrations.java)
  retain colors, concentration presentation, controls, and overlays.
- [`HomeFragment.java`](../../Projects/CityPulse/CityPulse/app/src/main/java/com/example/citypulse/fragments/HomeFragment.java)
  and [`TouristMapActivity.java`](../../Projects/CityPulse/CityPulse/app/src/main/java/com/example/citypulse/activities/TouristMapActivity.java)
  retain the home/full map surfaces, geofences, alerts, and routing.
- [`AuthSessionCoordinator.java`](../../Projects/CityPulse/CityPulse/app/src/main/java/com/example/citypulse/network/AuthSessionCoordinator.java),
  [`AuthSessionStore.java`](../../Projects/CityPulse/CityPulse/app/src/main/java/com/example/citypulse/network/AuthSessionStore.java),
  and [`SessionLifecycle.java`](../../Projects/CityPulse/CityPulse/app/src/main/java/com/example/citypulse/network/SessionLifecycle.java)
  retain token refresh and invalidation.

## Required implementation sequence

1. Add exact RPC request/response models and test-only fixtures to
   [`SupabaseApi.java`](../../Projects/CityPulse/CityPulse/app/src/main/java/com/example/citypulse/network/SupabaseApi.java).
2. Replace the bundled experimental forecast path in
   [`AreaForecastRepository.java`](../../Projects/CityPulse/CityPulse/app/src/main/java/com/example/citypulse/models/AreaForecastRepository.java)
   and [`TouristSpotDetailActivity.java`](../../Projects/CityPulse/CityPulse/app/src/main/java/com/example/citypulse/activities/TouristSpotDetailActivity.java)
   with the monthly RPC. Use stable destination IDs, never display labels or
   barangays. Keep loading, available, unavailable, and transport-error states.
3. Remove active use of December six-month rows in
   [`area_forecast_exports.csv`](../../Projects/CityPulse/CityPulse/app/src/main/res/raw/area_forecast_exports.csv);
   do not use them as an offline fallback. Preserve unrelated historical data.
4. Add one compact timeframe selector to the existing map information/legend
   surface in [`HomeFragment.java`](../../Projects/CityPulse/CityPulse/app/src/main/java/com/example/citypulse/fragments/HomeFragment.java)
   and reuse the selection in [`TouristMapActivity.java`](../../Projects/CityPulse/CityPulse/app/src/main/java/com/example/citypulse/activities/TouristMapActivity.java).
   Default to `all`; do not silently substitute another period.
5. Keep `crime_heatmap_mobile` as an explicitly labeled legacy fallback only
   for All Historical Data when authorized. Never combine legacy and temporal
   cells or interpret unavailable/suppressed data as safety.
6. Gate login and session restoration on the server-authoritative profile
   `role=tourist` and `is_active=true`; reject Admin, CCPO, inactive, missing,
   ambiguous, or failed profile results.

## Cache, errors, and local testing

Cache by session, requested period, release ID/version, publication batch ID,
cutoff, and validity end. Offline data is stale/last-verified only and cannot
be presented as current. RPC `unavailable` is distinct from HTTP/RPC
authorization, invalid-parameter, transport, and database errors. Withdrawn,
superseded, expired, or unverified releases are server-filtered and are not
client safety results.

Use Retrofit `MockWebServer` or existing fake API patterns. Keep all synthetic
forecast and heatmap fixtures in test source sets, never production resources.
Cover active/inactive/Admin/CCPO access, exact RPC paths and parameters,
unavailable results, expired content, stale cache, and malformed responses.

## External blockers and readiness

Hosted Supabase execution, grants/RLS, and production RPC availability remain
unverified. July-November 2026 CCPO data and the resulting December monthly
forecast are not available. Official stable destination mappings must be
verified before forecast delivery is available. Android local model and mock
integration can proceed against the aligned contract; production integration
must wait for isolated PostgreSQL verification and approved deployment.

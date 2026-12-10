# CityPulse Android Data Delivery Contract

## Authority and status

This is the Admin-side contract for local Android integration. The prepared SQL is review-only and has not been executed against hosted Supabase or an isolated PostgreSQL runtime. JSON examples are **synthetic test fixtures**, not operational releases. No Android source or `crime_heatmap_mobile` data is changed by this contract.

Android receives data only through these RPCs. It must not query private release tables, model artifacts, CCPO submissions, individual incidents, or geographic evidence.

## Authorization

Both RPCs require an authenticated session (`auth.uid() IS NOT NULL`) and `public.is_active_tourist() IS TRUE`; the SQL uses `IS DISTINCT FROM TRUE` so NULL helper results fail closed. `PUBLIC` and `anon` execution is revoked and only `authenticated` is granted execution. Admin, CCPO, inactive, and anonymous callers receive an authorization error, not a data row.

## Monthly forecast RPC

**PostgREST path:** `POST /rest/v1/rpc/get_destination_forecast_v1`

**SQL signature:** `public.get_destination_forecast_v1(p_destination_id text, p_target_month date DEFAULT NULL)`.

`p_destination_id` is the stable destination identifier, never a name, barangay label, or display text. `p_target_month` is optional and is matched by calendar month. PostgREST returns a JSON **array** containing one available row or one unavailable row.

Response fields:

| Field | Type | Unavailable |
|---|---|---|
| `contract_version` | string | non-null |
| `availability_status` | `available` or `unavailable` | non-null |
| `release_id` | UUID | null |
| `publication_version` | positive integer | null |
| `destination_id` | string | echoed request |
| `geographic_identifier`, `geographic_area` | string | null |
| `predicted_risk_level` | `Low`, `Medium`, or `High` | null |
| `target_month`, `historical_input_cutoff`, `valid_from`, `valid_until` | date | null |
| `model_version` | string | null |
| `issued_at`, `published_at` | RFC3339 timestamp | null |

The server excludes research-only, experimental, unapproved, unpublished, ineligible, withdrawn, superseded, expired, future-valid, and mapping-invalid releases. It requires an active destination mapping and matching geographic mapping version. Mapping version and experimental state are server-side checks, not Android response fields. Android validates the array shape, availability value, requested destination, risk enum, dates/timestamps, target-month applicability, and validity dates.

Issuance and publication timestamps are actual events. Validity uses Asia/Manila calendar dates: in-month publication is permitted, `valid_from` is no earlier than the target-month start and actual publication date, and publication after the target month is rejected. The discontinued six-month experimental forecast is never a fallback.

**Synthetic available response:**

```json
[{"contract_version":"v1","availability_status":"available","release_id":"00000000-0000-0000-0000-000000000001","publication_version":1,"destination_id":"spot-001","geographic_identifier":"CebuCity-001","geographic_area":"Sample Area","predicted_risk_level":"Medium","target_month":"2026-12-01","historical_input_cutoff":"2026-11-30","model_version":"CityPulse-RF-monthly-v1","issued_at":"2026-12-05T03:00:00Z","valid_from":"2026-12-05","valid_until":"2026-12-31","published_at":"2026-12-05T04:00:00Z"}]
```

**Synthetic unavailable response:**

```json
[{"contract_version":"v1","availability_status":"unavailable","release_id":null,"publication_version":null,"destination_id":"spot-001","geographic_identifier":null,"geographic_area":null,"predicted_risk_level":null,"target_month":null,"historical_input_cutoff":null,"model_version":null,"issued_at":null,"valid_from":null,"valid_until":null,"published_at":null}]
```

## Temporal heatmap RPC

**PostgREST path:** `POST /rest/v1/rpc/get_temporal_heatmap_v1`

**SQL signature:** `public.get_temporal_heatmap_v1(p_requested_period text, p_as_of date DEFAULT NULL)`.

Supported periods are exactly `all`, `latest_complete_month`, `last_3_complete_months`, and `last_6_complete_months`. `p_as_of` is an optional deterministic Manila date for testing; it does not authorize timeframe substitution. PostgREST returns a JSON **array**: one row per privacy-safe cell, with release metadata repeated, or one unavailable row.

Response fields:

| Field | Type | Unavailable |
|---|---|---|
| `contract_version` | string | non-null |
| `availability_status` | `available` or `unavailable` | non-null |
| `release_id` | UUID; `publication_version` integer | null |
| `publication_batch_id` | UUID persisted batch identity | null |
| `requested_period` | string | echoed request |
| `resolved_start`, `resolved_end`, `historical_input_cutoff`, `valid_from`, `valid_until` | date | null |
| `source_mode`, `aggregation_methodology_version` | string | null |
| `generated_at`, `published_at` | RFC3339 timestamp | null |
| `grid_x`, `grid_y` | integer | null |
| `latitude`, `longitude` | numeric cell center | null |
| `incident_count` | integer privacy-suppressed aggregate | null |
| `concentration_class` | string | null |

`publication_batch_id` is the authoritative persisted batch identifier from `temporal_heatmap_releases`; the prepared RPC now returns it consistently. Available rows require an operational, reviewed, published, currently valid release and non-null methodology evidence. Raw coordinates, incident identifiers, institutional records, suppressed cells, and diagnostics are never returned.

**Synthetic available response:**

```json
[{"contract_version":"v1","availability_status":"available","release_id":"00000000-0000-0000-0000-000000000002","publication_version":1,"publication_batch_id":"00000000-0000-0000-0000-000000000003","requested_period":"latest_complete_month","resolved_start":"2026-11-01","resolved_end":"2026-11-30","historical_input_cutoff":"2026-11-30","source_mode":"operational","aggregation_methodology_version":"cebu-grid-250m-v1","generated_at":"2026-12-02T02:00:00Z","published_at":"2026-12-03T02:00:00Z","valid_from":"2026-11-01","valid_until":"2026-11-30","grid_x":10,"grid_y":20,"latitude":10.3157,"longitude":123.8854,"incident_count":5,"concentration_class":"Lower"}]
```

**Synthetic unavailable response:**

```json
[{"contract_version":"v1","availability_status":"unavailable","release_id":null,"publication_version":null,"publication_batch_id":null,"requested_period":"last_3_complete_months","resolved_start":null,"resolved_end":null,"historical_input_cutoff":null,"source_mode":null,"aggregation_methodology_version":null,"generated_at":null,"published_at":null,"valid_from":null,"valid_until":null,"grid_x":null,"grid_y":null,"latitude":null,"longitude":null,"incident_count":null,"concentration_class":null}]
```

The RPC does not return separate expired, withdrawn, superseded, or unverified statuses; those releases are filtered and produce `unavailable`. Transport, database, invalid-parameter, and authorization failures are HTTP/RPC errors and must not be converted into a safety result.

## Legacy, cache, and offline behavior

The existing `crime_heatmap_mobile` REST source remains unchanged. It may be used only for **All Historical Data** when no verified temporal release is available and the legacy source is explicitly authorized. Display its actual coverage dates; never label it as a recent timeframe or combine it with temporal-release cells. Missing, unavailable, or suppressed data is not evidence of safety.

Cache by requested period, release ID, publication version, batch ID, cutoff, and validity. Offline content must be labeled stale/last verified and cannot be presented as a currently verified publication. Expired, withdrawn, or superseded content must not be current.

The contract is suitable for local Android models and test fixtures after isolated PostgreSQL review. Hosted deployment, RPC execution, grants, RLS, and production release availability remain unverified.

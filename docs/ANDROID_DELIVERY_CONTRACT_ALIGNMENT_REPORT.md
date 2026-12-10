# Android Delivery Contract Alignment Report

## Discrepancies identified and corrected

- The temporal documentation listed `publication_batch_id`, but the prepared
  RPC did not return it. The RPC now returns the persisted
  `temporal_heatmap_releases.publication_batch_id` and `valid_from`/
  `valid_until` fields.
- The temporal documentation used the wrong parameter name `p_as_of_date`.
  The authoritative parameter is `p_as_of`.
- The monthly integration plan implied Android should validate mapping version
  and experimental state. Those are server-side eligibility checks and are not
  response fields; the plan now requires Android to validate only observable
  fields.
- Both RPCs return PostgreSQL table results, therefore PostgREST returns JSON
  arrays. The contract and synthetic examples now reflect that shape.

## Final RPC contracts

- `POST /rest/v1/rpc/get_destination_forecast_v1`, parameters
  `p_destination_id:text` and `p_target_month:date DEFAULT NULL`.
- `POST /rest/v1/rpc/get_temporal_heatmap_v1`, parameters
  `p_requested_period:text` and `p_as_of:date DEFAULT NULL`.
- Temporal periods remain exactly `all`, `latest_complete_month`,
  `last_3_complete_months`, and `last_6_complete_months`.
- Exact response fields, nullability, array shape, examples, date semantics,
  cache rules, and error behavior are in
  [`ANDROID_DATA_DELIVERY_CONTRACT.md`](./ANDROID_DATA_DELIVERY_CONTRACT.md).

## Guarantees and readiness

The prepared SQL requires an authenticated active tourist and fails closed for
NULL authorization-helper results. It revokes public/anonymous execution and
filters forecast releases by operational mode, eligibility, approval,
publication, validity, stable destination mapping, and matching mapping
version. Temporal delivery requires operational, reviewed, published, valid
releases with methodology evidence. Filtered lifecycle states return the
actual SQL `unavailable` row; authorization, invalid-parameter, transport, and
database failures remain errors.

Legacy `crime_heatmap_mobile` remains unchanged and may only support an
explicitly authorized All Historical Data compatibility path. It is never a
recent-timeframe result or a source to combine with temporal cells.

## Files modified

- [`database/sql/temporal_crime_heatmap_migration.sql`](../database/sql/temporal_crime_heatmap_migration.sql)
  — aligned temporal return columns and repeatable routine replacement.
- [`docs/ANDROID_DATA_DELIVERY_CONTRACT.md`](./ANDROID_DATA_DELIVERY_CONTRACT.md)
  — authoritative RPC and Android handling contract.
- [`docs/ANDROID_MONTHLY_AND_TEMPORAL_INTEGRATION_PLAN.md`](./ANDROID_MONTHLY_AND_TEMPORAL_INTEGRATION_PLAN.md)
  — resolved contract and approved interface placements.
- [`database/sql/android_delivery_contract_verification.sql`](../database/sql/android_delivery_contract_verification.sql)
  — read-only isolated-PostgreSQL preflight for later execution.

No Android source, production credentials, hosted database, migration target,
or operational release was modified.

## Verification

Static SQL inspection confirmed the final signatures, return-column order,
`publication_batch_id` propagation, explicit unavailable rows, active-tourist
fail-closed check, and least-privilege grants in the prepared migration. The
read-only verification script is ready for an isolated PostgreSQL run.

An isolated PostgreSQL runtime was not available in this cycle, so RPC
execution, RLS behavior, grants, and runtime JSON were **not claimed as
passed**. PHP/contract checks and `git diff --check` are reported with the
actual run results in the completion response. Hosted Supabase remains out of
scope.

## Android verdict

**Local development readiness: ready** for response models, mock fixtures,
request wiring, and UI state handling against the documented contract.

**Production deployment readiness: not ready** until the prepared SQL is
reviewed/executed in an approved isolated or hosted environment, RPC
authorization and response behavior are verified, official mappings are
available, and the project owner approves deployment. No production forecast
or temporal release was generated or published here.

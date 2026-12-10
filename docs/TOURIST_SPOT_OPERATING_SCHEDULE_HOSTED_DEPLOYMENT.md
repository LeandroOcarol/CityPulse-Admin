# Tourist Spot Operating Schedule Hosted Deployment

This runbook is limited to the operating schedule enhancement. It does not
populate schedules, modify `tourist_spots`, change legacy `opening_hours`, or
activate Incident V2.

## SQL order

1. Run the read-only [preflight query](./sql/tourist_spot_operating_hours_preflight.sql)
   and record the tourist spot count, legacy opening-hours fingerprint, role
   privileges, and Incident V2 control state.
2. Through the approved Supabase migration channel, run the exact
   [deployment SQL](./sql/tourist_spot_operating_hours_prepare.sql).
3. Run the [verification SQL](./sql/tourist_spot_operating_hours_verify.sql).
   Expected schedule privileges are authenticated `SELECT` only and runtime
   `SELECT, INSERT, UPDATE`; runtime `DELETE` must be false.
4. Compare the post-deployment tourist spot count and legacy fingerprint with
   the preflight result. The deployment creates only the child table and its
   policies; it does not insert seven rows for existing spots.

The runtime does not receive `DELETE` because Laravel persists a complete
weekly schedule with seven keyed `updateOrInsert` operations inside the same
database transaction as the tourist spot update. Deleting and recreating rows
is not part of the application contract.

## Rollback

Only if the verification fails and no schedule data must be retained, run the
[rollback SQL](./sql/tourist_spot_operating_hours_rollback.sql) through the
approved migration channel. It removes the policies, revokes schedule table
grants, and drops only `public.tourist_spot_operating_hours`. It does not alter
`public.tourist_spots` or legacy `opening_hours` values.

## Manual smoke checklist

Laravel:

- Open create/edit for an existing spot and confirm legacy `opening_hours` is
  unchanged until structured schedule is explicitly enabled and saved.
- Save seven closed/unknown rows and confirm the compact grouped display.
- Save a Tue–Sat schedule and verify the list, detail, and map popup.
- Verify Open Now/Closed Now at opening time, closing time, and an overnight
  carryover boundary in Asia/Manila.
- Confirm navigation remains available for a closed attraction with a warning.
- Force a schedule write failure in a non-production rehearsal and confirm the
  tourist spot update rolls back with it.

Android:

- Read the child table directly through Supabase for an active spot.
- Confirm inactive-spot schedule rows are not returned to authenticated users.
- Confirm a complete Sunday 22:00–02:00 row reports open on Monday at 01:00,
  but a complete Monday `unknown` row reports `Hours Unknown` after 02:00.
- Confirm an incomplete seven-row schedule always reports `hours_unknown`.
- Confirm anonymous reads and authenticated writes are rejected.
- Confirm closed attractions still expose navigation with a closed warning.

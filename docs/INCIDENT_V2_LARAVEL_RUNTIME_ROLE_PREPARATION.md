# Incident V2 Laravel runtime-role preparation

Status: local proposal only. No role creation, grant, hosted SQL, credential rotation, or V2 activation was performed.

## Confirmed audit input

The manual audit found the current Laravel connection uses `postgres` as both `current_user` and `session_user`. It is not superuser, but it has `rolbypassrls`, `rolcreaterole`, and `rolreplication`; `public.incidents` is owned by `postgres`. This role must not be used for Incident V2 activation.

## Application privilege inventory

The controllers use direct Postgres access for the following areas:

| Area | Tables / dependencies | Operations |
| --- | --- | --- |
| Authentication and dashboard | `profiles`, `tourist_spots`, `incidents`, `crime_data`, `safety_alerts`, `trip_history`, `auth.users` | SELECT; profile admin lookup |
| Incident reports | `incidents`, `incident_types`, `profiles`, `auth.users`, `geofence_zones`, `incident_location_revisions` | SELECT; legacy review UPDATE and legacy DELETE only before V2; V2 revision reads |
| Geofences | `geofence_zones`, `incidents`, `tourist_spots`, `profiles` | SELECT, INSERT, UPDATE, DELETE with incident-reference precheck |
| Crime records | `crime_data`, `incident_types`, `geofence_zones` | SELECT, INSERT, UPDATE, DELETE; PostGIS expressions |
| Safety alerts | `safety_alerts`, `geofence_zones`, `profiles` | SELECT, INSERT, UPDATE, DELETE |
| Tourist spots | `tourist_spots`, `profiles`, `geofence_zones` | SELECT, INSERT, UPDATE |
| Tourist accounts | `profiles`, `trip_history`, `reviews`, `incidents` | SELECT; profile status UPDATE |
| Reviews and analytics | `reviews`, `tourist_spots`, `crime_data`, `user_locations`, `geofence_zones` | SELECT |
| Notifications | `admin_notifications`, plus raw reads from `incidents`, `profiles`, `reviews` | SELECT, INSERT, UPDATE |
| Reports | Configured report tables above | SELECT |

Laravel's database-backed sessions and cache also require separate `sessions` and `cache` table privileges if those drivers remain enabled. Jobs require `jobs` and `failed_jobs` privileges if queue workers are used. File-backed drivers avoid those database dependencies.

The application also uses PostGIS functions in the `extensions` schema and raw SQL. Those functions must remain executable by the runtime role, but the runtime role must not receive schema ownership, `CREATE` on protected schemas, `BYPASSRLS`, `SUPERUSER`, `CREATEROLE`, or `REPLICATION`.

## Separation proposal

1. Create a dedicated `NOINHERIT`, `NOBYPASSRLS`, `NOSUPERUSER`, `NOCREATEROLE`, `NOREPLICATION` login role for Laravel. Set its password out-of-band in the deployment secret manager; never commit it or place it in the repository.
2. Transfer ownership of guarded Incident V2 relations and guard functions to the dedicated database migration/RPC owner, not to the Laravel runtime role.
3. Grant the runtime role only the table and sequence privileges required by the inventory, then validate every operation under the actual RLS policies. The proposal deliberately does not grant `incident_v2_writer` membership.
4. Keep maintenance, migration, ownership-transfer, trigger, and role-management credentials outside the running Laravel process. Use a DBA-controlled migration channel for those operations.
5. Configure Laravel to use the runtime connection only after the rehearsal verifies all modules. The existing `DB_*` values are intentionally unchanged in this task.

## Zone foreign-key reconciliation

The existing database uses `incidents.zone_id ON DELETE SET NULL`. The Laravel geofence delete path first refuses deletion when incidents reference the zone. The V2 contract protects incident evidence and requires reconciliation of parent deletion/cascade behavior. Before activation, choose and document one approved policy:

- retain `SET NULL`, preserve the Laravel precheck, and explicitly approve the resulting unassignment behavior; or
- migrate to `ON DELETE RESTRICT` and retain the precheck as a friendly application error.

The application must not bypass this decision, and Incident V2 correction must continue to reject reports with a non-null `zone_id` until the zone association is resolved.

## Verification and rollback

Use the local SQL files in `docs/sql/` during an isolated rehearsal. Verification must prove the runtime role's effective attributes, ownership, memberships, grants, RLS state, trigger state, sequence usage, session/cache/job access, and the zone foreign-key action. Rollback revokes the proposed grants and drops only the unreferenced runtime login role; it must not alter Incident V2 guards, evidence, or hosted data.

## Required regression coverage before adoption

Run existing feature suites plus focused tests for every direct-write module: geofence create/update/delete with referenced incidents, crime CRUD, safety-alert CRUD, tourist-spot CRUD, tourist-account status changes, notifications, reports/exports, dashboard counts, session persistence, cache locks, queue jobs, private incident images, and V2 RPC bearer-token behavior. Include RLS-denial tests for cross-account reads and attempts to alter Incident V2 evidence or triggers.

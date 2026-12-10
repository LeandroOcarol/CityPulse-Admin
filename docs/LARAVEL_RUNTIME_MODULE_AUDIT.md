# Laravel restricted runtime audit

This inventory is based on the controllers and configuration in this repository. It is a local review artifact; it does not authorize hosted execution.

| Module | Relations read | Relations written | Runtime contract |
| --- | --- | --- | --- |
| Administrator authentication | `profiles` | none | Login remains Auth-backed; the post-login profile lookup is direct and does not read `auth.users`. |
| Dashboard | `profiles`, `tourist_spots`, `incidents`, `crime_data`, `safety_alerts`, `trip_history` | none | `SELECT`; incident reads are retained, incident writes are not. |
| Tourist accounts | `profiles`, tourist directory view, `trip_history`, `reviews`, `incidents` | `profiles.is_active` for tourist rows | Column-limited profile update plus role-specific RLS. |
| Tourist attractions | `tourist_spots`, `geofence_zones` | `tourist_spots` insert/update | Explicit table privileges and writable-table RLS. |
| Geofences | `geofence_zones`, `incidents`, `tourist_spots` | `geofence_zones` insert/update/delete | Existing incident-reference precheck remains application behavior. |
| Safety alerts | `safety_alerts`, `geofence_zones`, `profiles` | `safety_alerts` insert/update/delete | Explicit table privileges and writable-table RLS. |
| Crime records | `crime_data`, `incident_types`, `geofence_zones` | `crime_data` insert/update/delete | PostGIS execution remains dependency of the existing database contract. |
| Predictive analytics / maps | `crime_data`, `user_locations`, `tourist_spots`, `geofence_zones` | none | `SELECT` only. |
| Ratings and feedback | `reviews`, `tourist_spots`, `profiles`, tourist directory view | none | All Auth email joins use the tourist-only directory under `pgsql_runtime`. |
| Notifications | `admin_notification_watchers`, `admin_notifications`, supporting incident/profile/review reads | watcher initialization; notification insert/deduplication; `read_at` update | `source_id` is part of the hosted uniqueness contract; no notification deletion or broad update privilege. |
| Reports / exports | `profiles`, `tourist_spots`, `incidents`, `crime_data`, `safety_alerts`, `trip_history` | none | `SELECT` on configured report tables. |
| Laravel infrastructure | optional `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` | driver-dependent CRUD | Grants are conditional on table existence; current repository uses file sessions/cache and database queue. |
| Incident V2 | incidents and revisions read | no direct incident or revision mutation | Android's canonical revision `SELECT` grant is preserved; review and correction call authenticated Supabase RPCs; feature remains disabled by default. |

The runtime role is `LOGIN`, `NOINHERIT`, `NOSUPERUSER`, `NOBYPASSRLS`, `NOCREATEROLE`, `NOCREATEDB`, and `NOREPLICATION`, with no writer-role membership. It receives no privilege on `auth.users`, no protected-table ownership, and no direct Incident V2 mutation privilege.

Sequence privileges are derived from the actual writable relation key names during rehearsal rather than granted for the whole schema. Security-definer routines and triggers remain subject to the coordinated Incident V2 activation review.

# Incident V2 and Laravel restricted runtime coordination

This is the local, pre-deployment reconciliation for the Android SQL contract and the Laravel module extension. It is not a production activation procedure and does not connect to hosted Supabase.

## Canonical execution order

1. Create a fresh isolated PostgreSQL/PostGIS cluster and load synthetic fixtures.
2. Run Android `ui_3_6c_2b_1_incident_v2_expand.sql` once. It owns the Incident V2 contract, writer role, RPCs, guards, RLS, and ownership transfers.
3. Run Android `ui_3_6c_2b_4_laravel_runtime_prepare.sql` once. It owns the restricted role's core Incident V2 read contract, tourist directory view, reviewed-definer registry, and core policies. Do not run a second role-creation script against a coordinated database.
4. Run `docs/sql/incident_v2_laravel_runtime_role_prepare.sql` as the idempotent Laravel module extension. It adds module grants and policies for dashboard, tourist accounts, attractions, geofences, alerts, crime, maps, ratings, notifications, exports, and Laravel infrastructure where those tables exist. Its overlapping grants are monotonic and its policy names are separate from the Android Incident V2 policies.
5. Set the runtime password only in the isolated fixture, verify role attributes, role memberships, ownership, RLS, column privileges, triggers, foreign keys, and reachable `SECURITY DEFINER` routines. The verifier must run as an admin connection while checking effective privileges for the runtime role.
6. Activate Incident V2 only in a coordinated environment using Android `ui_3_6c_2b_1_incident_v2_activate.sql`, after its transaction-local role and storage prerequisites pass. The activation script owns the write gate and RPC execute policy; Laravel must not receive direct incident mutation grants.
7. Run the actual Laravel integration suite with `database.default=pgsql_runtime` and a process-scoped synthetic configuration. This is separate from SQL smoke checks and SQLite tests.
8. After use, run Android `ui_3_6c_2b_1_incident_v2_pause.sql` to close the write gate. Pause is the safe post-use action and is compatible with retained evidence.
9. Before use only, with a closed gate, no evidence, and no runtime sessions, run the local extension rollback first. Confirm Android's runtime role, directory view, and revision `SELECT` grant remain intact; then run Android `ui_3_6c_2b_4_laravel_runtime_rollback_preuse.sql`, followed by Android `ui_3_6c_2b_1_incident_v2_rollback_preuse.sql` if the whole expansion must be removed. Never use either pre-use rollback after evidence exists.

## Reconciliation findings

- Android owns the Incident V2 writer role, contract tables, RPCs, guards, core incident policies, directory view, and reviewed-definer registry. The Laravel extension must not replace or drop those objects.
- The local extension preserves Android's `SELECT` on `incident_location_revisions` and explicitly revokes only direct revision mutations. It creates only `citypulse_laravel_runtime_*` module policies. Policy overlap is reviewed explicitly because PostgreSQL permissive policies combine.
- Notifications require `admin_notification_watchers(admin_id, started_at)` and `admin_notifications.source_id` with the hosted uniqueness contract `(admin_id, source_type, source_id)`. The runtime can initialize watchers, insert/deduplicate notifications, and update only `read_at`; it cannot delete notifications.
- Tourist attractions are insert/update only for this extension; deletion is not granted. Referenced geofence deletion remains protected by the canonical `ON DELETE RESTRICT` cutover constraint.
- Android rollback owns removal of the core role/view/contract objects. The local rollback removes only extension-introduced module privileges and policies; it intentionally does not drop the runtime role, directory view, or Android revision read path.
- `pause.sql` is forward-safe after evidence. `rollback_preuse.sql` is guarded by the write gate, open-session check, and evidence check.
- Runtime access is read-only for `incidents` and `incident_location_revisions`. Incident review and location correction remain authenticated administrator RPC operations; no direct incident writes are granted.
- The runtime role is `NOINHERIT`, `NOSUPERUSER`, `NOBYPASSRLS`, has no privileged-role membership, does not own protected objects, and has no `auth` schema usage.

The Android files remain the authoritative production SQL. The local files are only the Laravel module extension, verifier, synthetic fixture, and rehearsal harness used to prove the contract before coordinated activation.

## UI.3.6C.2B.10 backup and boundary rehearsal

The local backup rehearsal was completed on 2026-11-29 using a fresh PostgreSQL 17.12/PostGIS 3.5.3 cluster bound to `127.0.0.1:55495`. The original archives were read only. SHA-256 values were recorded in the sanitized [backup restoration log](./backup_restoration_rehearsal_20261129-214804.log): public `2ACF79327C3F93ECE428C6A99637F4FC886CB68A6FB584597FB8383EC56C0C87`; Auth/Storage `473AD597B3DFD3D84DD5F7FD519B4DCA9A0E7CBE076EBA71D18B706A4C1330A5`. Both `pg_restore` operations exited 0.

The restore used local compatibility adjustments only: the PostGIS and pgcrypto extensions were installed in the local `extensions` schema, archived schema-create entries were omitted because the schemas already existed, hosted ownership/ACLs were not restored, and local no-op `public.handle_new_user()` and `public.is_admin()` stubs satisfied archived Auth/Storage dependencies. These stubs are not evidence of Supabase Auth, PostgREST, or Storage service recovery. The archived Storage database metadata restored successfully, but object binaries were not present in the database archives.

Sanitized structural checks passed: 25 public tables, 27 Auth tables, 10 Storage tables, 47 foreign keys, 415 indexes, and 14 non-internal triggers. Restored counts included 6 tourist attractions, 6 non-empty attraction image references, 19 Storage object metadata rows, 3 buckets, 6 Auth users, and 2 boundary parts. All six attraction references matched a restored Storage object metadata row; no image-file binaries were available for byte-level verification, and disposable test images remain excluded.

`public.cebu_city_boundary_parts.boundary` is `MULTIPOLYGON`, SRID 4326, with two valid non-empty parts and bounds approximately longitude 123.765223–123.936631 and latitude 10.259782–10.539146. The union is a valid WGS84 MultiPolygon, but the two source parts overlap (`BOUNDARY_OVERLAP_PAIRS=1`). The table contains only `source_objectid`, `district_name`, and `boundary`; no authoritative issuer, dataset release, version, or source attribution was restored. Repository documentation still records that an approved Cebu City boundary was unavailable. A longitude/latitude [non-authoritative candidate GeoJSON](./boundary/cebu_city_boundary_candidate_non_authoritative.geojson) and its geometry checksum are retained for review only; it must not be supplied to production Incident V2 until the team confirms provenance, overlap handling, jurisdiction coverage, and version evidence. No bounding rectangle or synthetic replacement was used.

The final marker was `BACKUP_RESTORATION_REHEARSAL_SUCCESS`, `PGCTL_STOP_EXIT=0`, and `TEMP_ROOT_REMOVED=True`. This proves database-archive restoration and structural inspection only; it does not restore or validate the hosted Auth, PostgREST, Storage, object CDN, or other Supabase services.

Recommended next phase: obtain an authoritative, versioned Cebu City administrative boundary with source and coverage evidence; reconcile the overlapping source parts with GIS review; separately obtain an object-level Storage backup if binary image restoration is required; then repeat the coordinated staging rehearsal before any production activation.

## UI.3.6C.2B.11 boundary provenance and Storage backup verification

The retained candidate was re-read and verified locally on 2026-11-29. It is a one-feature `FeatureCollection` containing a WGS84 `MultiPolygon`; the file is 15,833 bytes and parses successfully. The documented geometry SHA-256 `2d495ae7933b224db019e0d3371e663ac8a55d65d923c752dea6bd79c965fdfb` exactly matches a fresh recomputation from the candidate geometry. The candidate remains explicitly non-authoritative with `version=unknown` and `provenance_status=requires team confirmation`.

The Android and Laravel repositories, the user Downloads/Documents trees, and the retained restoration materials were searched for a source dataset, import script, provider, publication/release date, version, or authoritative coverage statement for `public.cebu_city_boundary_parts`. No such source was found. The only local boundary-related material is the restored table, its non-authoritative candidate, and documentation that an approved boundary was unavailable. The restored parts are valid, non-empty `MULTIPOLYGON` geometries in SRID 4326, with one overlapping pair; their union is a valid WGS84 `MultiPolygon`. The overlap may be an expected administrative-part artifact, but there is no provenance or GIS coverage evidence to establish that, and no evidence that the union is the complete intended City of Cebu jurisdiction. The candidate must not be approved for Incident V2. Team action remains to obtain an official, versioned City of Cebu administrative boundary from the Cebu City planning/GIS authority or the Philippine Statistics Authority PSGC boundary publication, with issuer, release date/version, CRS, jurisdiction coverage, and permitted-use evidence. NAMRIA is an appropriate authoritative-source contact for national geospatial data, but it is not attribution for this unverified candidate.

The six previously selected attraction backups were found under the private backup directory. All are non-zero and have valid local image decoding:

| Attraction | Relative backup path | Bytes | SHA-256 | Local decode |
| --- | --- | ---: | --- | --- |
| Basilica del Santo Niño | `storage/tourist-spots/basilica_santo_nino.jpg` | 100,680 | `98417eadebfa24069ad80b3f8e4df02df296e385563266e2d1a2c7b35a7d0402` | JPEG, 675x450 |
| Fort San Pedro | `storage/tourist-spots/fort_san_pedro.jpg` | 162,999 | `4c9c98d65395bf5106d6293848dbb31a9fd1f8104d50147f0c9fce469fa8866f` | JPEG, 680x451 |
| Magellan's Cross | `storage/tourist-spots/magellans_cross.jpg` | 111,685 | `9a63ea3875eb6c61e0fad70cc278e60781719e2fb3dc938f04cb2750cb4eb8e6` | JPEG, 680x451 |
| Casa Gorordo Museum | `storage/tourist-spots/main-images/casa-gorordo-museum-156519ef-f743-4897-904c-f502a0a69ca0.jpg` | 11,119 | `77a45e24c688be7c7cb8396d6807b71dc68f4b6f80324bcd01086c4d3ddefd8a` | JPEG, 299x168 |
| Cebu Taoist Temple | `storage/tourist-spots/main-images/taoist-temple-c2bf6158-c4da-42d4-b9f7-ce7f5e0193df.webp` | 44,452 | `85bb10f6d9a7c528388ab8192e921daa4cd29f42e3ea01d186503068ef01aa74` | WebP, 500x375 |
| TOPS | `storage/tourist-spots/main-images/tops-4b2a5ad6-a3ab-4866-8941-d06c0aa6ec70.webp` | 25,016 | `e2bb137dc46a07a8322697348ca0030ad1f20687c6d18bbae712ceeb0a9d3e24` | WebP, 500x333 |

The prior isolated restoration matched all six tourist-attraction image references to restored Storage object metadata (`IMAGE_REFERENCE_COUNT=6`, `IMAGE_METADATA_MATCH_COUNT=6`). This verifies local file integrity and correspondence to the restored metadata keys only; it does not establish byte-for-byte equality with hosted Storage objects because no hosted object download was performed. Disposable incident images, profile images, and the test tourist-attraction image remain intentionally excluded.

The three restricted-runtime Laravel tests were skipped because `RestrictedRuntimeDatabaseIntegrationTest::setUp()` requires `RUNTIME_INTEGRATION_PORT` (and the isolated runtime credentials) and calls `markTestSkipped` when that process-scoped fixture is absent. They are intentional environment guards, not failed assertions or SQLite results. They remain an outstanding repeatable integration check for this exact test class, although the earlier combined rehearsal and the prior local runtime integration evidence remain separate actual PostgreSQL checks. The full suite otherwise completed with 35 passed, 3 skipped, and 133 assertions.

The retained rehearsal log was checked for credential assignments, connection URLs containing passwords, bearer tokens, JWT-shaped values, service-role/anonymous key assignments, and email-like credential values; none were found. Schema names, table names, and SQL object names are present by design. No new temporary server was started for this verification pass, and the prior restoration cluster was stopped with its temporary root removed.

### Next read-only hosted security verification plan

This is a plan only; no hosted Supabase connection or SQL execution was performed. Using the existing single project and a team-approved read-only access path, capture sanitized metadata only: (1) role attributes, memberships, ownership, ACLs, and effective privileges for the restricted runtime; (2) RLS enablement, policies, grants, column grants, and sequence access for the Laravel modules; (3) reachable `SECURITY DEFINER` functions, owners, `search_path`, execute grants, and trigger dependencies; (4) the Incident V2 disabled gate, RPC-only review/location-correction path, revision `SELECT` preservation, and denial of direct incident/revision mutations; (5) directory-view, notification, and private-image access contracts; and (6) absence of superuser, `BYPASSRLS`, protected-table ownership, writer-role membership, unrestricted Auth access, and privileged-role assumption. Record only object names, privilege outcomes, and error classes—never row values, tokens, or credentials. Stop after evidence capture; make no hosted changes.

Remaining blockers are authoritative boundary provenance/coverage, independent confirmation of the overlapping parts, an object-level Storage backup or hosted-object hashes for byte equality, and execution of the guarded Laravel PostgreSQL test class with a fresh isolated runtime fixture. No production approval or activation is implied by this evidence.

## UI.3.6C.2B.14B essential authorization corrections

The local correction pair [incident_v2_essential_authorization_corrections.sql](./sql/incident_v2_essential_authorization_corrections.sql) and [incident_v2_essential_authorization_corrections_rollback.sql](./sql/incident_v2_essential_authorization_corrections_rollback.sql) was prepared on 2026-11-29. No hosted SQL was executed.

The correction is intentionally small. It replaces the existing no-argument `public.is_admin()` body so all existing administrator and private-image policies require `profiles.role = 'admin'` and `profiles.is_active IS TRUE`; removes direct `INSERT`, `UPDATE`, and `DELETE` from `anon` and `authenticated` on `user_locations`; removes anonymous execution from every installed `get_incident_history_by_zone` and `get_tourist_density_by_zone` overload; and adds restrictive active-account policies for administrator notifications, incident submission, and `incident-images` uploads. It grants only the existing `update_my_location(double precision,double precision)` RPC to `authenticated` and does not restore any of the nine revoked Laravel infrastructure table grants.

The Android source confirms that location updates use the `update_my_location` RPC. No Android or Laravel call site for either legacy zone RPC was found locally. The density map controller computes density from `user_locations` directly. Therefore anonymous execution is removed while authenticated compatibility is retained pending the hosted read-only audit. The exact hosted function definitions and signatures were not present in either repository; the correction deliberately does not guess or rewrite those bodies. Before hosted execution, capture their definitions and add the active-administrator/active-counted-tourist predicate to the existing functions while preserving their signatures and return types.

Incident V2 already contains the required active-tourist submission check, active-administrator review/correction checks, service-area validation, write gate, private `incident-images` ownership check, immutable evidence trigger, and RPC-only mutation contract. The correction adds only a restrictive policy as a defense against legacy direct REST inserts/uploads; it does not duplicate or replace the canonical trigger/RPC guards. Direct incident and revision DML remains revoked for client roles, and revision `SELECT` access is unchanged.

### Recommended hosted execution order — approval required

1. In the existing Supabase project, run the metadata-only [hosted audit SQL](./sql/incident_v2_hosted_readonly_security_audit.sql) and capture sanitized outputs, including exact definitions for `is_admin`, `get_tourist_density_by_zone`, and `get_incident_history_by_zone`.
2. Confirm that no Android release or Laravel route depends on anonymous history/density execution. The local source review found no such dependency.
3. Review the correction SQL against the captured hosted function signatures. If the zone functions have different signatures or return contracts, revise only their existing bodies; do not add wrappers or change RPC signatures.
4. Run the correction SQL in a transaction after the Android Incident V2 expansion and Laravel runtime preparation, but before Incident V2 activation. Verify `is_admin()` for active/inactive admin fixtures, direct-write denials, active-tourist submission/upload behavior, active-admin notification access, and preserved revision `SELECT`.
5. Activate Incident V2 only through the existing coordinated activation script. No Laravel runtime preparation or rollback script may restore the nine revoked anon/authenticated infrastructure grants.

The local correction SQL has not been applied to a database in this phase. Local checks are limited to static SQL validation and the application regression suite; hosted function definitions, existing policy names, and effective PostgREST behavior remain blockers requiring the team-approved read-only audit first. Rollback removes only the four newly introduced restrictive policies and intentionally does not restore the insecure direct-write or anonymous-execution paths.

## UI.3.6C.2B.14B final authorization compatibility verification

### Hosted authorization correction status

The team reports that the following corrections were manually applied and
verified in the hosted Supabase project; Laravel records this as deployment
evidence only and does not execute the SQL again:

```sql
ALTER POLICY "Admins can view all incidents"
ON public.incidents
USING (public.is_admin());

ALTER POLICY "Admins can view all incident types"
ON public.incident_types
USING (public.is_admin());
```

These completed hosted changes are separate from the timestamp presentation
correction in this report and do not alter stored incident timestamps or the
Laravel review workflow.

The exact hosted definitions from Step 4B were reconciled locally without changing their signatures or return types. `get_incident_history_by_zone(bigint)` now permits only an active administrator or the explicitly authorized `service_role`; anonymous execution is revoked. `get_tourist_density_by_zone()` now requires an active administrator and counts only profiles with `role = 'tourist'` and `is_active IS TRUE`. Both functions retain `SECURITY DEFINER` and their hosted search paths. No Android or Laravel source call site was found for either legacy zone RPC; Laravel computes density from `user_locations` directly.

The earlier draft's direct incident DML revoke was removed. Legacy Android incident `INSERT` remains available through the existing policy until the coordinated Incident V2 activation. The active-tourist restrictive policy and existing canonical trigger/RPC checks remain in place. Direct `user_locations` table writes remain denied so clients must use `update_my_location`; the RPC itself retains the active-tourist check. The new restrictive policies target `authenticated` only and therefore do not block `citypulse_incident_v2_writer` or the JWT-free `citypulse_laravel_runtime` role.

The focused local rehearsal used PostgreSQL 17 and PostGIS from `C:\Program Files\PostgreSQL\17\bin`, a fresh loopback-only cluster on port 55482, and synthetic records only. The reusable driver is [run_authorization_correction_rehearsal.ps1](../scripts/run_authorization_correction_rehearsal.ps1), the fixture is [incident_v2_authorization_local_fixture.sql](./sql/incident_v2_authorization_local_fixture.sql), and the sanitized log is [authorization_correction_rehearsal_20261130-000113.log](./authorization_correction_rehearsal_20261130-000113.log). The success marker was `AUTHORIZATION_CORRECTION_REHEARSAL_SUCCESS`; all expected denials returned exit code 1; rollback assertions returned true for removal of correction policies, continued anonymous RPC denial, preserved revoked runtime grants, and retained V2 RPC presence. The temporary cluster stopped cleanly and was removed.

The focused public-view review found no local Android or Laravel dependency on the legacy history/density RPCs. Existing public/mobile views and public active-content policies remain outside this correction. The unresolved exposure is hosted-data dependent: the exact ACLs and definitions of any public views such as mobile heatmap/safety views still require the already-prepared metadata-only hosted audit. No personal rows or view contents were queried locally or hosted.

### Final coordinated deployment order

1. Run Android `ui_3_6c_2b_1_incident_v2_expand.sql` once with the approved boundary and disabled write gate.
2. Run Android `ui_3_6c_2b_4_laravel_runtime_prepare.sql` once.
3. Run the existing Laravel module extension [incident_v2_laravel_runtime_role_prepare.sql](./sql/incident_v2_laravel_runtime_role_prepare.sql), which must not restore the nine revoked anon/authenticated infrastructure grants.
4. Run [incident_v2_essential_authorization_corrections.sql](./sql/incident_v2_essential_authorization_corrections.sql). Confirm active/inactive admin behavior, anonymous RPC denial, active-tourist density counting, legacy incident submission, direct location-write denial, preserved revision `SELECT`, and runtime/writer policy isolation.
5. Provision the restricted Laravel password out of band and switch Laravel to the restricted connection only after the permission verifier passes. Do not place credentials in repository files.
6. Run Android `ui_3_6c_2b_1_incident_v2_activate.sql` only after the preceding checks and coordinated approval. This is the point at which the Incident V2 write gate and RPC-only mutation contract become active.
7. Use Android pause for post-use shutdown. Use pre-use rollback only before evidence exists and only in the documented guarded order; never use rollback to remove or bypass committed Incident V2 evidence protections.

The correction rollback is deliberately conservative: it removes only the four correction policies and does not restore anonymous execution, direct location writes, inactive-account authorization, or revoked Laravel infrastructure permissions.

## UI.3.6C.2B.12 geographic source comparison and hosted audit preparation

The public source comparison was performed on 2026-11-29 without connecting to Supabase. The [Geoportal Philippines](https://www.geoportal.gov.ph/) site is a public NAMRIA geoportal and exposes a `Municipal Boundary (APPROXIMATE)` layer listing, but its interactive layer download was not reliably extractable from this execution environment. It is therefore a discovery/source-of-record path, not a downloaded candidate.

The documented [ArcGIS City-Municipal Boundaries layer](https://services1.arcgis.com/IwZZTMxZCmAmFYvF/ArcGIS/rest/services/City_Municipal_Boundaries/FeatureServer/0) is the most suitable targeted public source found. It is a polygon feature layer with a targeted query endpoint and supports GeoJSON. Its metadata describes the layer as city/municipal extents and states that the original source was NAMRIA, digitally rectified by DPWH Geospatial Information and Analytics staff; the service metadata gives a February/March 2022 lineage note and cites the Philippine Statistics Authority. The service describes its source/coverage as national city and municipality boundaries, but does not provide a Cebu-specific legal boundary release, accuracy statement, or license sufficient to approve a production service area. The public [HDX/OCHA COD-AB PHL dataset](https://data.humdata.org/dataset/cod-ab-phl) was not fetchable from this environment (HTTP 403), so no nationwide download was attempted. Its use would also require checking the dataset release, source lineage, license, and the exact Cebu City feature before comparison.

The ArcGIS extraction request, to be run manually in a browser or GIS client, is:

`https://services1.arcgis.com/IwZZTMxZCmAmFYvF/ArcGIS/rest/services/City_Municipal_Boundaries/FeatureServer/0/query?where=MUNICIPAL%3D%27Cebu%20City%27&outFields=*&returnGeometry=true&outSR=4326&f=geojson`

Save the response as a separately named review artifact, record the HTTP retrieval date, service item/layer URL, metadata text, license/use limitations, and SHA-256. Validate geometry type, validity, empty parts, area, bounds, landmark inclusion, neighboring-city exclusion, and overlap against [cebu_city_boundary_candidate_non_authoritative.geojson](./boundary/cebu_city_boundary_candidate_non_authoritative.geojson). Do not replace the existing candidate or approve the ArcGIS result automatically. The exact comparison remains blocked because the targeted geometry response was inaccessible from this coding environment and the HDX endpoint returned 403.

The recommended service-area candidate is therefore: obtain the targeted ArcGIS feature or an official Geoportal/NAMRIA export, normalize it to WGS84 longitude/latitude, validate it locally, compare its union and differences with the restored two-part candidate, and submit both artifacts to the team for explicit jurisdiction and overlap approval. No bounding rectangle or unofficial substitute is recommended.

The exact metadata-only hosted audit batches are in [incident_v2_hosted_readonly_security_audit.sql](./sql/incident_v2_hosted_readonly_security_audit.sql). They are grouped into four read-only transactions: role/membership/ownership/ACL inventory; Incident V2 gate, direct-mutation denial, column grants, RLS, and reachable definer review; triggers, Storage/notification policies, sequences, and constraints; and migration compatibility inventory. They intentionally return no personal records, credentials, tokens, or object contents. They must be run manually in the existing project's SQL Editor only after team-approved read-only access is arranged. The agent did not execute them.

Minimum manual actions are: retrieve the targeted Cebu City feature; record its provenance, version/date, license, and checksum; complete the geometry comparison and obtain team approval; execute the four SQL batches in a read-only transaction context; preserve sanitized result exports; and stop without applying any SQL change. Hosted Incident V2 activation remains out of scope.

## UI.3.6C.2B.13 final boundary comparison status

The targeted download was independently located and verified at the beginning of this phase as `C:\Users\lapiz\Downloads\cebu_city_dpwh_boundary.geojson.json`, 25,910 bytes, SHA-256 `213e27e7db4000b4e1cd95963d5f7b116c9864fb5ce1ee6b65245fccbfae3f00`. Its parsed metadata showed two Cebu City district features, municipality code `072217000`, WGS84 GeoJSON, and a March 30, 2022 last-edited timestamp. The original artifact was not modified.

Before the comparison driver could read it for derived calculations, the file disappeared from the Downloads tree. A recursive local search under `C:\Users\lapiz` no longer finds the filename. The driver stopped before creating a database, importing geometry, or producing a merged candidate; its sanitized failure log is [boundary_comparison_rehearsal_20261129-221303.log](./boundary_comparison_rehearsal_20261129-221303.log), and its temporary root was removed. No intersection, symmetric-difference, area, exact-attraction containment, neighboring-city, or edge-behavior result is claimed from this phase.

The reusable local driver is [run_boundary_comparison_rehearsal.ps1](../scripts/run_boundary_comparison_rehearsal.ps1). Once the original file is restored at the exact Downloads path, it will use a fresh loopback-only PostgreSQL/PostGIS cluster on port 55517, import both district geometries and the prior candidate, calculate union validity, EPSG:32651 areas, intersection, symmetric difference, coverage, district overlap, and point containment, then stop and remove the temporary cluster. It does not modify port 5432 or the original download.

The six exact tourist-attraction coordinates still require a readable restored `public.tourist_spots` dataset with the backed-up latitude/longitude values. The comparison driver is designed to read those values from the local public archive without logging the coordinates, but it did not reach that stage. The prior six Storage metadata matches therefore remain valid, but exact coordinate containment against the newly sourced boundary remains unverified.

The minimum blocker is to restore the unchanged downloaded file from the team’s local copy or download it again using the documented targeted ArcGIS query, then confirm the expected SHA-256 before rerunning the driver. No service-area boundary is prepared for approval until the original artifact is available and the comparison outputs are reviewed.

## UI.3.6C.2B.13 resumed final comparison

The team-relocated original was found at `C:\Users\lapiz\Desktop\Projects\CityPulse\CityPulse\docs\boundary\cebu_city_dpwh_boundary.geojson.json`. It remains unchanged, is 25,910 bytes, and independently hashes to `213e27e7db4000b4e1cd95963d5f7b116c9864fb5ce1ee6b65245fccbfae3f00`. The source contains two valid WGS84 district features for municipality code `072217000`, with the source feature edit timestamp corresponding to 2022-03-30. The comparison driver now accepts `-SourcePath` and defaults to this relocated path.

The successful isolated PostgreSQL/PostGIS comparison is recorded in [boundary_comparison_rehearsal_20261129-222708.log](./boundary_comparison_rehearsal_20261129-222708.log). Both the source union and the prior restored-database candidate are valid `ST_MultiPolygon` geometries in EPSG:4326. Their EPSG:32651 areas are both 352.413251 km²; intersection is 352.413250 km²; symmetric difference is 0.000002 km² (approximately 2 m²); and both mutual coverage percentages are 100.000000 at the logged precision. Bounds are effectively identical: official `123.765223000372, 10.2597818588142, 123.936630999907, 10.5391459998829`; candidate `123.765223, 10.259781859, 123.936631, 10.539146`.

The First District area is 172.419284 km² and the Second District area is 179.994762 km². Their overlap is 794.320 m². All six exact `public.tourist_spots.location` values restored from the private public archive were inside the official union: Basilica Minore del Santo Niño, Casa Gorordo Museum, Fort San Pedro, Magellan's Cross, TOPS, and Taoist Temple. The query used the backed-up geography points, not approximate reference coordinates, and logged only attraction names and boolean containment results.

Representative point checks classified Cebu City center as inside and representative Mandaue, Lapu-Lapu, and Talisay points as outside. A sampled outer-boundary point returned `ST_Covers=true`; the PostGIS `ST_Contains` result was also true for the sampled point, so edge handling must use the service contract's intended `ST_Covers`/boundary semantics rather than infer a legal edge rule from this point test. The district-overlap result confirms that the two source features should be unioned for service-area validation and not treated as mutually exclusive partitions.

The merged review candidate is [cebu_city_dpwh_boundary_candidate_review.geojson](./boundary/cebu_city_dpwh_boundary_candidate_review.geojson). It is an unsimplified, unbuffered WGS84 `MultiPolygon` generated by PostGIS union. Whole-file SHA-256 is `492313e8d35b7a60c70d538bd10293e48635e0fd714a9acadc8821320868d569`; canonical geometry SHA-256 is `2d495ae7933b224db019e0d3371e663ac8a55d65d923c752dea6bd79c965fdfb`, matching the existing candidate geometry checksum. This establishes geometric identity between the restored database boundary and the DPWH/NAMRIA-derived download, but it does not prove the database import lineage because the restored table lacked authoritative provider/version metadata.

Source documentation is the [ArcGIS City-Municipal Boundaries layer](https://services1.arcgis.com/IwZZTMxZCmAmFYvF/ArcGIS/rest/services/City_Municipal_Boundaries/FeatureServer/0), whose metadata attributes the original source to NAMRIA and digital rectification to DPWH GIA staff, with PSA references and a 2022 lineage note. The local artifact timestamp is 2026-11-29 22:05:29. The service metadata did not state a production license or legal-authority guarantee; therefore the merged file is a recommended review candidate only and requires explicit team approval. It must not be described as a legally authoritative boundary.

Remaining blockers are explicit team approval of jurisdiction, overlap treatment, source licensing/permitted use, and the Incident V2 service-area configuration; confirmation that the team accepts the ArcGIS/NAMRIA/DPWH lineage for production use; and the separate hosted read-only security audit using [incident_v2_hosted_readonly_security_audit.sql](./sql/incident_v2_hosted_readonly_security_audit.sql). No production boundary record was changed and Incident V2 remains disabled by default.

## UI.3.6C.2B.14B focused Storage and RPC compatibility correction

The correction SQL was narrowed on 2026-11-30 using the exact Step 4B hosted definitions. The `storage.objects` restrictive policy now applies its active-tourist and owner check only when `bucket_id = 'incident-images'`; non-incident buckets pass through to their existing policies. The owner comparison uses the hosted text column directly against `auth.uid()::text`. Profile-image and tourist-spot uploads therefore retain their existing authorization paths.

Both zone RPCs now authorize through `auth.uid()` and an active profile check inside the `SECURITY DEFINER` body. They do not use `current_user` as the caller identity. The separately privileged `service_role` exception was removed; the functions rely on the existing authenticated execution path and active administrator validation, avoiding an unnecessary effective-owner bypass. Existing administrator mutation policies are supplemented with active-admin restrictive policies using `public.is_admin()`; public/mobile SELECT behavior is not changed.

Focused rehearsal results are in [authorization_correction_rehearsal_20261130-000014.log](./authorization_correction_rehearsal_20261130-000014.log). Against a fresh PostgreSQL 17/PostGIS cluster, active incident-image upload passed, active profile-image upload passed, active tourist-spot upload passed, inactive incident-image upload was denied, active/inactive RPC authorization behaved as expected, legacy incident insertion passed, direct location-table insertion was denied, and rollback assertions remained true. The cluster stopped and was removed. No hosted SQL was executed.

The only remaining hosted review item is confirmation that all administrator mutation policies use `public.is_admin()` rather than role-only predicates; the local correction now enforces that condition for the known administrator-managed tables without affecting mobile reads. The previously revoked Laravel infrastructure permissions remain revoked.

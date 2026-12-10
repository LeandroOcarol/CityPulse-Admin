[CmdletBinding()]
param(
    [int]$Port = 55480,
    [string]$PostgresBin = 'C:\Program Files\PostgreSQL\17\bin',
    [string]$Workspace = 'C:\Users\lapiz\Desktop\CityPulse-Admin',
    [string]$AndroidRoot = 'C:\Users\lapiz\Desktop\Projects\CityPulse\CityPulse',
    [string]$LogPath = ''
)
$ErrorActionPreference = 'Stop'
$env:Path = "$PostgresBin;$PostgresBin\postgisgui;$env:Path"
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
if (-not $LogPath) { $LogPath = Join-Path $Workspace "docs\combined_runtime_rehearsal_$stamp.log" }
$cluster = Join-Path $env:TEMP "citypulse-combined-runtime-$stamp-$Port"
New-Item -ItemType Directory -Force -Path (Split-Path -Parent $LogPath) | Out-Null
function Log([string]$line) { $line | Tee-Object -FilePath $LogPath -Append }
function Psql([string]$label, [string]$user, [string]$password, [string]$file, [string]$sql = '', [int]$expected = 0, [switch]$ExpectedFailure) {
    Log "=== $label ==="
    $env:PGPASSWORD = $password
    $old = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    if ($file) { & (Join-Path $PostgresBin 'psql.exe') -X -v ON_ERROR_STOP=1 -h 127.0.0.1 -p $Port -U $user -d postgres -f $file 2>&1 | Tee-Object -FilePath $LogPath -Append }
    else { & (Join-Path $PostgresBin 'psql.exe') -X -v ON_ERROR_STOP=1 -h 127.0.0.1 -p $Port -U $user -d postgres -c $sql 2>&1 | Tee-Object -FilePath $LogPath -Append }
    $code = $LASTEXITCODE; $ErrorActionPreference = $old
    Log "EXIT_CODE=$code"
    if ($code -ne $expected) { throw "$label expected exit $expected, got $code" }
}
function PsqlWithSettings([string]$label, [string]$file, [string]$settings, [string]$user='postgres', [string]$password='', [int]$expected=0) {
    Log "=== $label ==="; $env:PGPASSWORD = $password
    $old=$ErrorActionPreference; $ErrorActionPreference='Continue'
    & (Join-Path $PostgresBin 'psql.exe') -X -v ON_ERROR_STOP=1 -h 127.0.0.1 -p $Port -U $user -d postgres -c $settings -f $file 2>&1 | Tee-Object -FilePath $LogPath -Append
    $code=$LASTEXITCODE; $ErrorActionPreference=$old; Log "EXIT_CODE=$code"
    if($code -ne $expected){throw "$label expected exit $expected, got $code"}
}
$pgCtl=Join-Path $PostgresBin 'pg_ctl.exe'; $initdb=Join-Path $PostgresBin 'initdb.exe'; $postgres=Join-Path $PostgresBin 'postgres.exe'
$adminPass='synthetic-admin-only'; $runtimePass='synthetic-runtime-only'; $server=$null
try {
    Log "REHEARSAL_START=$stamp"; Log "PORT=$Port"; Log "CLUSTER=$cluster"
    New-Item -ItemType Directory -Force -Path $cluster | Out-Null
    & $initdb -D $cluster -U postgres --auth-local=trust --auth-host=trust --no-locale 2>&1 | Tee-Object -FilePath $LogPath -Append
    if($LASTEXITCODE -ne 0){throw "initdb failed with exit $LASTEXITCODE"}
    $server=Start-Process -FilePath $postgres -ArgumentList "-D `"$cluster`" -p $Port -h 127.0.0.1" -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $cluster 'server.out') -RedirectStandardError (Join-Path $cluster 'server.err')
    $ready=$false; for($i=0;$i -lt 30;$i++){& (Join-Path $PostgresBin 'pg_isready.exe') -h 127.0.0.1 -p $Port -d postgres | Out-Null;if($LASTEXITCODE -eq 0){$ready=$true;break};Start-Sleep -Milliseconds 500}; if(-not $ready){throw 'isolated server did not become ready'}
    Psql 'SERVER_IDENTITY' postgres '' '' "SELECT current_setting('server_version'), current_setting('port'), current_database();"
    Psql 'SYNTHETIC_BASE_FIXTURE' postgres '' (Join-Path $Workspace 'docs\sql\laravel_runtime_local_fixture.sql')
    $expand=Join-Path $AndroidRoot 'docs\sql\ui_3_6c_2b_1_incident_v2_expand.sql'
    $prepare=Join-Path $AndroidRoot 'docs\sql\ui_3_6c_2b_4_laravel_runtime_prepare.sql'
    $activate=Join-Path $AndroidRoot 'docs\sql\ui_3_6c_2b_1_incident_v2_activate.sql'
    $pause=Join-Path $AndroidRoot 'docs\sql\ui_3_6c_2b_1_incident_v2_pause.sql'
    $androidRollback=Join-Path $AndroidRoot 'docs\sql\ui_3_6c_2b_4_laravel_runtime_rollback_preuse.sql'
    if(!(Test-Path $expand) -or !(Test-Path $prepare) -or !(Test-Path $activate)){throw 'Android canonical SQL files are missing'}
    $boundarySettings = @"
SELECT set_config('citypulse.incident_boundary_geojson', json_build_object('type','Polygon','coordinates', json_build_array(json_build_array(json_build_array(123.88,10.28),json_build_array(123.92,10.28),json_build_array(123.92,10.32),json_build_array(123.88,10.32),json_build_array(123.88,10.28))))::text, false);
SELECT set_config('citypulse.incident_boundary_version','synthetic-v1',false);
SELECT set_config('citypulse.incident_boundary_source','synthetic-fixture',false);
"@
    PsqlWithSettings 'ANDROID_INCIDENT_V2_EXPAND' $expand $boundarySettings
    Psql 'ANDROID_LARAVEL_RUNTIME_PREPARE' postgres '' $prepare
    Psql 'LARAVEL_MODULE_EXTENSION' postgres '' (Join-Path $Workspace 'docs\sql\incident_v2_laravel_runtime_role_prepare.sql')
    Psql 'SET_SYNTHETIC_PASSWORDS' postgres '' '' "ALTER ROLE postgres PASSWORD '$adminPass'; ALTER ROLE citypulse_laravel_runtime PASSWORD '$runtimePass';"
    $hba=Join-Path $cluster 'pg_hba.conf'; (Get-Content -Raw $hba) -replace '(host\s+all\s+all\s+127\.0\.0\.1/32\s+)trust','$1scram-sha-256' -replace '(host\s+all\s+all\s+::1/128\s+)trust','$1scram-sha-256' | Set-Content -NoNewline $hba
    & $pgCtl -D $cluster reload 2>&1 | Tee-Object -FilePath $LogPath -Append; Log "PGCTL_RELOAD_EXIT=$LASTEXITCODE"; if($LASTEXITCODE -ne 0){throw 'reload failed'}
    Psql 'PASSWORD_AUTH_RUNTIME' citypulse_laravel_runtime $runtimePass '' "SELECT current_user, session_user;"
    PsqlWithSettings 'ANDROID_INCIDENT_V2_ACTIVATE' $activate "SELECT set_config('citypulse.incident_laravel_role','citypulse_laravel_runtime',false);" postgres $adminPass
    Psql 'FINAL_ROLE_VERIFIER' postgres $adminPass (Join-Path $Workspace 'docs\sql\incident_v2_laravel_runtime_role_verify.sql')
    Psql 'LARAVEL_SQL_PERMISSION_SMOKE' citypulse_laravel_runtime $runtimePass (Join-Path $Workspace 'docs\sql\laravel_runtime_local_rehearse.sql')
    Psql 'DENY_DIRECT_INCIDENT_INSERT' citypulse_laravel_runtime $runtimePass '' "INSERT INTO public.incidents (user_id, type_id, title, description, status) VALUES ('11111111-1111-4111-8111-111111111111', 1, 'unauthorized', 'blocked', 'Pending');" 1
    Psql 'DENY_DIRECT_REVISION_INSERT' citypulse_laravel_runtime $runtimePass '' "INSERT INTO public.incident_location_revisions (incident_id, review_version, action, new_location, reviewed_by, reason, boundary_version) VALUES (1, 99, 'Approval', extensions.ST_SetSRID(extensions.ST_MakePoint(123.9,10.3),4326)::extensions.geography, '22222222-2222-4222-8222-222222222222', 'blocked', 'synthetic-v1');" 1
    Psql 'REFERENCED_GEOFENCE_DELETE_PROTECTION' citypulse_laravel_runtime $runtimePass '' "DELETE FROM public.geofence_zones WHERE zone_id = 1;" 1
    Log '=== LARAVEL_PGSQL_RUNTIME_TESTS ==='; $env:RUNTIME_INTEGRATION_PORT=[string]$Port; $env:RUNTIME_INTEGRATION_PASSWORD=$runtimePass; $env:RUNTIME_INTEGRATION_ADMIN_PASSWORD=$adminPass; Push-Location $Workspace; try{& php artisan test --filter RestrictedRuntimeDatabaseIntegrationTest 2>&1 | Tee-Object -FilePath $LogPath -Append;$code=$LASTEXITCODE}finally{Pop-Location}; Log "EXIT_CODE=$code"; if($code -ne 0){throw "Laravel integration failed with exit $code"}
    Psql 'CANONICAL_PAUSE_PREUSE_SCENARIO' postgres $adminPass $pause
    Psql 'LOCAL_EXTENSION_ROLLBACK_PREUSE' postgres $adminPass (Join-Path $Workspace 'docs\sql\incident_v2_laravel_runtime_role_rollback.sql')
    Psql 'VERIFY_CORE_GRANTS_PRESERVED_AFTER_EXTENSION_ROLLBACK' postgres $adminPass '' "DO `$`$ BEGIN IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname='citypulse_laravel_runtime') OR to_regclass('incident_contract.laravel_tourist_directory') IS NULL OR NOT has_table_privilege('citypulse_laravel_runtime','public.incident_location_revisions','SELECT') THEN RAISE EXCEPTION 'Android core runtime objects or revision SELECT were damaged'; END IF; END `$`$;"
    Psql 'ANDROID_RUNTIME_ROLLBACK_PREUSE' postgres $adminPass $androidRollback
    Psql 'ANDROID_LARAVEL_RUNTIME_REPREPARE' postgres $adminPass $prepare
    Psql 'LARAVEL_MODULE_EXTENSION_REPREPARE' postgres $adminPass (Join-Path $Workspace 'docs\sql\incident_v2_laravel_runtime_role_prepare.sql')
    Psql 'RESET_SYNTHETIC_RUNTIME_PASSWORD' postgres $adminPass '' "ALTER ROLE citypulse_laravel_runtime PASSWORD '$runtimePass';"
    Psql 'CREATE_POST_USE_EVIDENCE' postgres $adminPass '' "BEGIN; SET LOCAL ROLE citypulse_incident_v2_writer; SELECT set_config('request.jwt.claim.sub','22222222-2222-4222-8222-222222222222',true); INSERT INTO public.incident_location_revisions (incident_id, review_version, action, new_location, reviewed_by, reason, boundary_version) VALUES (1, 1, 'Approval', extensions.ST_SetSRID(extensions.ST_MakePoint(123.9,10.3),4326)::extensions.geography, '22222222-2222-4222-8222-222222222222', 'synthetic evidence', 'synthetic-v1'); COMMIT;"
    Psql 'CANONICAL_PAUSE_POSTUSE_SCENARIO' postgres $adminPass $pause
    Psql 'LOCAL_EXTENSION_ROLLBACK_MUST_REFUSE_POSTUSE' postgres $adminPass (Join-Path $Workspace 'docs\sql\incident_v2_laravel_runtime_role_rollback.sql') '' 3
    Psql 'ANDROID_RUNTIME_ROLLBACK_MUST_REFUSE_POSTUSE' postgres $adminPass $androidRollback '' 3
    Log 'COMBINED_RUNTIME_REHEARSAL_SUCCESS'; exit 0
} catch { Log "REHEARSAL_FAILURE=$($_.Exception.Message)"; exit 1 }
finally { Remove-Item Env:PGPASSWORD,Env:RUNTIME_INTEGRATION_PORT,Env:RUNTIME_INTEGRATION_PASSWORD,Env:RUNTIME_INTEGRATION_ADMIN_PASSWORD -ErrorAction SilentlyContinue; if($server -and -not $server.HasExited){& $pgCtl -D $cluster -m fast -w stop 2>&1 | Tee-Object -FilePath $LogPath -Append;Log "PGCTL_STOP_EXIT=$LASTEXITCODE"};if(Test-Path $cluster){Remove-Item -LiteralPath $cluster -Recurse -Force};Log 'TEMP_CLUSTER_REMOVED=true' }

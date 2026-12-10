[CmdletBinding()]
param(
    [int]$Port = 55470,
    [string]$PostgresBin = 'C:\Program Files\PostgreSQL\17\bin',
    [string]$Workspace = 'C:\Users\lapiz\Desktop\CityPulse-Admin',
    [string]$LogPath = ''
)

$ErrorActionPreference = 'Stop'
$env:Path = "$PostgresBin;$PostgresBin\postgisgui;$env:Path"
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
if (-not $LogPath) { $LogPath = Join-Path $Workspace "docs\laravel_runtime_rehearsal_$stamp.log" }
$cluster = Join-Path $env:TEMP "citypulse-laravel-runtime-$stamp-$Port"
$logDir = Split-Path -Parent $LogPath
New-Item -ItemType Directory -Force -Path $logDir | Out-Null

function Log([string]$line) { $line | Tee-Object -FilePath $LogPath -Append }
function Run-Psql([string]$label, [string]$sqlFile, [string]$user, [string]$password, [int]$expected = 0) {
    Log "=== $label ==="
    $env:PGPASSWORD = $password
    $oldPreference = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    & (Join-Path $PostgresBin 'psql.exe') -X -v ON_ERROR_STOP=1 -h 127.0.0.1 -p $Port -U $user -d postgres -f $sqlFile 2>&1 | Tee-Object -FilePath $LogPath -Append
    $code = $LASTEXITCODE
    $ErrorActionPreference = $oldPreference
    Log "EXIT_CODE=$code"
    if ($code -ne $expected) { throw "$label expected exit $expected, got $code" }
}
function Run-Sql([string]$label, [string]$sql, [string]$user, [string]$password, [int]$expected = 0) {
    Log "=== $label ==="
    $env:PGPASSWORD = $password
    $oldPreference = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    & (Join-Path $PostgresBin 'psql.exe') -X -v ON_ERROR_STOP=1 -h 127.0.0.1 -p $Port -U $user -d postgres -c $sql 2>&1 | Tee-Object -FilePath $LogPath -Append
    $code = $LASTEXITCODE
    $ErrorActionPreference = $oldPreference
    Log "EXIT_CODE=$code"
    if ($code -ne $expected) { throw "$label expected exit $expected, got $code" }
}

$postgres = Join-Path $PostgresBin 'postgres.exe'
$pgCtl = Join-Path $PostgresBin 'pg_ctl.exe'
$initdb = Join-Path $PostgresBin 'initdb.exe'
$psql = Join-Path $PostgresBin 'psql.exe'
$server = $null
$adminPassword = 'synthetic-admin-only'
$runtimePassword = 'synthetic-runtime-only'
try {
    Log "REHEARSAL_START=$stamp"
    Log "CLUSTER=$cluster"
    Log "PORT=$Port"
    New-Item -ItemType Directory -Force -Path $cluster | Out-Null
    & $initdb -D $cluster -U postgres --auth-local=trust --auth-host=trust --no-locale 2>&1 | Tee-Object -FilePath $LogPath -Append
    if ($LASTEXITCODE -ne 0) { throw "initdb failed with exit $LASTEXITCODE" }
    $server = Start-Process -FilePath $postgres -ArgumentList "-D `"$cluster`" -p $Port -h 127.0.0.1" -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $cluster 'server.out') -RedirectStandardError (Join-Path $cluster 'server.err')
    $ready = $false
    for ($i = 0; $i -lt 30; $i++) {
        & (Join-Path $PostgresBin 'pg_isready.exe') -h 127.0.0.1 -p $Port -d postgres | Out-Null
        if ($LASTEXITCODE -eq 0) { $ready = $true; break }
        Start-Sleep -Milliseconds 500
    }
    if (-not $ready) { throw 'isolated server did not become ready' }
    Run-Sql 'SERVER_IDENTITY' "SELECT current_setting('server_version'), current_setting('port'), current_database();" 'postgres' ''
    Run-Psql 'SYNTHETIC_FIXTURE' (Join-Path $Workspace 'docs\sql\laravel_runtime_local_fixture.sql') 'postgres' ''
    Run-Psql 'LARAVEL_MODULE_PREPARE' (Join-Path $Workspace 'docs\sql\incident_v2_laravel_runtime_role_prepare.sql') 'postgres' ''
    Run-Sql 'SET_SYNTHETIC_PASSWORDS' "ALTER ROLE postgres PASSWORD '$adminPassword'; ALTER ROLE citypulse_laravel_runtime PASSWORD '$runtimePassword';" 'postgres' ''
    $hba = Join-Path $cluster 'pg_hba.conf'
    (Get-Content -Raw $hba) -replace '(host\s+all\s+all\s+127\.0\.0\.1/32\s+)trust', '$1scram-sha-256' -replace '(host\s+all\s+all\s+::1/128\s+)trust', '$1scram-sha-256' | Set-Content -NoNewline $hba
    & $pgCtl -D $cluster reload 2>&1 | Tee-Object -FilePath $LogPath -Append
    Log "PGCTL_RELOAD_EXIT=$LASTEXITCODE"
    if ($LASTEXITCODE -ne 0) { throw 'pg_ctl reload failed' }
    Run-Sql 'PASSWORD_AUTH_RUNTIME' "SELECT current_user, session_user;" 'citypulse_laravel_runtime' $runtimePassword
    Run-Sql 'PASSWORD_AUTH_WRONG_PASSWORD' "SELECT 1;" 'citypulse_laravel_runtime' 'wrong-synthetic-password' 2
    $env:PGPASSWORD = $runtimePassword
    Run-Psql 'LOCAL_RUNTIME_SQL_REHEARSAL' (Join-Path $Workspace 'docs\sql\laravel_runtime_local_rehearse.sql') 'citypulse_laravel_runtime' $runtimePassword
    Run-Psql 'FINAL_ROLE_VERIFIER' (Join-Path $Workspace 'docs\sql\incident_v2_laravel_runtime_role_verify.sql') 'postgres' $adminPassword
    Log '=== LARAVEL_PGSQL_RUNTIME_TESTS ==='
    $env:RUNTIME_INTEGRATION_PORT = [string]$Port
    $env:RUNTIME_INTEGRATION_PASSWORD = $runtimePassword
    Push-Location $Workspace
    try { & php artisan test --filter RestrictedRuntimeDatabaseIntegrationTest 2>&1 | Tee-Object -FilePath $LogPath -Append; $code = $LASTEXITCODE } finally { Pop-Location }
    Log "EXIT_CODE=$code"
    if ($code -ne 0) { throw "Laravel integration tests failed with exit $code" }
    Run-Psql 'PRE_USE_ROLLBACK' (Join-Path $Workspace 'docs\sql\incident_v2_laravel_runtime_role_rollback.sql') 'postgres' $adminPassword
    Run-Psql 'LARAVEL_MODULE_REPREPARE_AFTER_PREUSE_ROLLBACK' (Join-Path $Workspace 'docs\sql\incident_v2_laravel_runtime_role_prepare.sql') 'postgres' $adminPassword
    Run-Sql 'POST_USE_PAUSE_GATE' "UPDATE incident_contract.write_control SET enabled=true WHERE singleton; UPDATE incident_contract.write_control SET enabled=false WHERE singleton;" 'postgres' $adminPassword
    Run-Sql 'POST_USE_EVIDENCE' "INSERT INTO public.incident_location_revisions (incident_id, review_version) VALUES (1, 1);" 'postgres' $adminPassword
    Run-Psql 'POST_USE_ROLLBACK_MUST_REFUSE' (Join-Path $Workspace 'docs\sql\incident_v2_laravel_runtime_role_rollback.sql') 'postgres' $adminPassword 3
    Log 'RUNTIME_REHEARSAL_SUCCESS'
    exit 0
} catch {
    Log "REHEARSAL_FAILURE=$($_.Exception.Message)"
    exit 1
} finally {
    Remove-Item Env:PGPASSWORD -ErrorAction SilentlyContinue
    Remove-Item Env:RUNTIME_INTEGRATION_PORT -ErrorAction SilentlyContinue
    Remove-Item Env:RUNTIME_INTEGRATION_PASSWORD -ErrorAction SilentlyContinue
    if ($server -and -not $server.HasExited) {
        & $pgCtl -D $cluster -m fast -w stop 2>&1 | Tee-Object -FilePath $LogPath -Append
        Log "PGCTL_STOP_EXIT=$LASTEXITCODE"
    }
    if (Test-Path $cluster) { Remove-Item -LiteralPath $cluster -Recurse -Force }
    Log 'TEMP_CLUSTER_REMOVED=true'
}

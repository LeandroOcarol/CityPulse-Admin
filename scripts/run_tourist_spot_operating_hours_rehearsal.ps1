[CmdletBinding()]
param(
    [int]$Port = 55491,
    [string]$PostgresBin = 'C:\Program Files\PostgreSQL\17\bin',
    [string]$Workspace = 'C:\Users\lapiz\Desktop\CityPulse-Admin',
    [string]$LogPath = ''
)

$ErrorActionPreference = 'Stop'
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$cluster = Join-Path $env:TEMP "citypulse-schedule-$stamp-$Port"
if (-not $LogPath) { $LogPath = Join-Path $Workspace "docs\tourist_spot_operating_hours_rehearsal_$stamp.log" }
$initdb = Join-Path $PostgresBin 'initdb.exe'
$postgres = Join-Path $PostgresBin 'postgres.exe'
$pgctl = Join-Path $PostgresBin 'pg_ctl.exe'
$psql = Join-Path $PostgresBin 'psql.exe'
$ready = Join-Path $PostgresBin 'pg_isready.exe'
$server = $null

function Invoke-Psql([string]$sqlFile, [string]$user = 'postgres', [int]$expected = 0) {
    $oldPreference = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    & $psql -X -v ON_ERROR_STOP=1 -h 127.0.0.1 -p $Port -U $user -d postgres -f $sqlFile 2>&1 | Tee-Object -FilePath $LogPath -Append
    $code = $LASTEXITCODE
    $ErrorActionPreference = $oldPreference
    if ($code -ne $expected) { throw "psql expected exit $expected, got $code" }
}

try {
    New-Item -ItemType Directory -Force -Path $cluster, (Split-Path -Parent $LogPath) | Out-Null
    & $initdb -D $cluster -U postgres --auth=trust --no-locale --no-sync 2>&1 | Tee-Object -FilePath $LogPath -Append
    if ($LASTEXITCODE -ne 0) { throw "initdb failed with exit $LASTEXITCODE" }
    $server = Start-Process $postgres -ArgumentList "-D `"$cluster`" -p $Port -h 127.0.0.1" -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $cluster 'server.out') -RedirectStandardError (Join-Path $cluster 'server.err')
    for ($i = 0; $i -lt 30; $i++) { & $ready -h 127.0.0.1 -p $Port -d postgres | Out-Null; if ($LASTEXITCODE -eq 0) { break }; Start-Sleep -Milliseconds 500 }
    if ($LASTEXITCODE -ne 0) { throw 'isolated server did not become ready' }
    Invoke-Psql (Join-Path $Workspace 'docs\sql\tourist_spot_operating_hours_local_fixture.sql')
    & $psql -X -v ON_ERROR_STOP=1 -h 127.0.0.1 -p $Port -U postgres -d postgres -c "CREATE ROLE citypulse_laravel_runtime LOGIN;" 2>&1 | Tee-Object -FilePath $LogPath -Append
    Invoke-Psql (Join-Path $Workspace 'docs\sql\tourist_spot_operating_hours_prepare.sql')
    Invoke-Psql (Join-Path $Workspace 'docs\sql\tourist_spot_operating_hours_verify.sql')
    & $psql -X -v ON_ERROR_STOP=1 -h 127.0.0.1 -p $Port -U postgres -d postgres -c "SET ROLE authenticated; SELECT count(*) FROM public.tourist_spot_operating_hours;" 2>&1 | Tee-Object -FilePath $LogPath -Append
    if ($LASTEXITCODE -ne 0) { throw "authenticated schedule read failed with exit $LASTEXITCODE" }
    $oldPreference = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    & $psql -X -v ON_ERROR_STOP=1 -h 127.0.0.1 -p $Port -U postgres -d postgres -c "SET ROLE authenticated; INSERT INTO public.tourist_spot_operating_hours (tourist_id, day_of_week, schedule_status, is_24_hours) VALUES (1, 1, 'closed', false);" 2>&1 | Tee-Object -FilePath $LogPath -Append
    $authenticatedWriteCode = $LASTEXITCODE
    $ErrorActionPreference = $oldPreference
    if ($authenticatedWriteCode -eq 0) { throw 'authenticated write unexpectedly succeeded' }
    Invoke-Psql (Join-Path $Workspace 'docs\sql\tourist_spot_operating_hours_local_rehearse.sql') 'citypulse_laravel_runtime' 3
    $oldPreference = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    & $psql -X -v ON_ERROR_STOP=1 -h 127.0.0.1 -p $Port -U postgres -d postgres -f (Join-Path $Workspace 'docs\sql\tourist_spot_operating_hours_transaction_rehearse.sql') 2>&1 | Tee-Object -FilePath $LogPath -Append
    $transactionCode = $LASTEXITCODE
    $ErrorActionPreference = $oldPreference
    if ($transactionCode -eq 0) { throw 'invalid schedule transaction unexpectedly committed' }
    Invoke-Psql -sqlFile (Join-Path $Workspace 'docs\sql\tourist_spot_operating_hours_verify.sql')
    & $psql -X -v ON_ERROR_STOP=1 -h 127.0.0.1 -p $Port -U postgres -d postgres -c "SELECT name = 'Synthetic attraction' AS tourist_update_rolled_back FROM public.tourist_spots WHERE tourist_id = 1;" 2>&1 | Tee-Object -FilePath $LogPath -Append
    if ($LASTEXITCODE -ne 0) { throw 'transaction rollback assertion failed' }
    Invoke-Psql (Join-Path $Workspace 'docs\sql\tourist_spot_operating_hours_rollback.sql')
    Add-Content $LogPath 'TOURIST_SPOT_OPERATING_HOURS_REHEARSAL_SUCCESS'
} finally {
    if ($server -and -not $server.HasExited) { & $pgctl -D $cluster -m fast -w stop 2>&1 | Tee-Object -FilePath $LogPath -Append }
    if (Test-Path $cluster) { Remove-Item -LiteralPath $cluster -Recurse -Force }
}

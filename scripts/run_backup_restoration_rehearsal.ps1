$ErrorActionPreference = 'Stop'

$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$repo = Split-Path -Parent $PSScriptRoot
$log = Join-Path $repo ("docs\backup_restoration_rehearsal_{0}.log" -f $stamp)
$tempRoot = Join-Path ([System.IO.Path]::GetTempPath()) ("citypulse-backup-{0}-{1}" -f $stamp, [guid]::NewGuid().ToString('N'))
$dataDir = Join-Path $tempRoot 'data'
$socketDir = Join-Path $tempRoot 'socket'
$port = 55495
$pgBin = 'C:\Program Files\PostgreSQL\17\bin'
$backupDir = Join-Path $env:USERPROFILE 'Documents\CityPulse-Backups\pre-incident-v2'
$publicDump = Join-Path $backupDir 'citypulse_public_pre_incident_v2.dump'
$authDump = Join-Path $backupDir 'citypulse_auth_storage_pre_incident_v2.dump'
$postgres = Join-Path $pgBin 'postgres.exe'
$initdb = Join-Path $pgBin 'initdb.exe'
$pgCtl = Join-Path $pgBin 'pg_ctl.exe'
$psql = Join-Path $pgBin 'psql.exe'
$pgRestore = Join-Path $pgBin 'pg_restore.exe'
$server = $null
$logLines = [System.Collections.Generic.List[string]]::new()

function Log([string]$Message) {
    $line = "{0} {1}" -f (Get-Date -Format 's'), $Message
    $logLines.Add($line)
    Write-Output $line
}

function Invoke-Psql([string]$Sql, [switch]$AllowFailure) {
    $out = & $psql -h 127.0.0.1 -p $port -U postgres -d postgres -X -v ON_ERROR_STOP=1 -At -F '|' -c $Sql 2>&1
    $code = $LASTEXITCODE
    if ($out) { $out | ForEach-Object { Log ("PSQL " + $_) } }
    Log ("PSQL_EXIT={0}" -f $code)
    if (-not $AllowFailure -and $code -ne 0) { throw "psql failed with exit code $code" }
    return $out
}

function Invoke-Restore([string]$Dump, [string]$Label) {
    Log ("RESTORE_BEGIN={0}" -f $Label)
    $list = Join-Path $tempRoot ("{0}.list" -f $Label)
    & $pgRestore -l $Dump 2>&1 | Where-Object { $_ -notmatch '\b(SCHEMA|ACL - SCHEMA)\b' -and $_ -notmatch 'FUNCTION public (handle_new_user|is_admin)\(' } | Set-Content -LiteralPath $list -Encoding UTF8
    if ($LASTEXITCODE -ne 0) { throw "could not create pg_restore list for $Label" }
    $old = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    & $pgRestore -h 127.0.0.1 -p $port -U postgres -d postgres --no-owner --no-privileges --exit-on-error --verbose -L $list $Dump 2>&1 | ForEach-Object { Log ("RESTORE " + [string]$_) }
    $code = $LASTEXITCODE
    $ErrorActionPreference = $old
    Log ("RESTORE_EXIT={0} LABEL={1}" -f $code, $Label)
    if ($code -ne 0) { throw "pg_restore $Label failed with exit code $code" }
}

try {
    if (-not (Test-Path -LiteralPath $publicDump) -or -not (Test-Path -LiteralPath $authDump)) { throw 'Expected backup archives are missing.' }
    New-Item -ItemType Directory -Path $tempRoot -Force | Out-Null
    New-Item -ItemType Directory -Path $socketDir -Force | Out-Null
    $env:Path = "$pgBin;$($pgBin)\postgisgui;$env:Path"
    Log ("BACKUP_PUBLIC_SHA256=" + (Get-FileHash -Algorithm SHA256 -LiteralPath $publicDump).Hash)
    Log ("BACKUP_AUTH_STORAGE_SHA256=" + (Get-FileHash -Algorithm SHA256 -LiteralPath $authDump).Hash)
    Log ("TEMP_ROOT=" + $tempRoot)
    Log ("PORT=" + $port)

    & $initdb -D $dataDir -U postgres --auth-local=trust --auth-host=trust --no-locale 2>&1 | ForEach-Object { Log ("INITDB " + $_) }
    if ($LASTEXITCODE -ne 0) { throw "initdb failed with exit code $LASTEXITCODE" }
    Add-Content -LiteralPath (Join-Path $dataDir 'postgresql.conf') -Value "listen_addresses = '127.0.0.1'`nport = $port`nlog_min_messages = warning"
    $server = Start-Process -FilePath $postgres -ArgumentList "-D `"$dataDir`" -p $port -h 127.0.0.1" -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $tempRoot 'server.out') -RedirectStandardError (Join-Path $tempRoot 'server.err')
    $ready = $false
    for ($i = 0; $i -lt 30; $i++) { & (Join-Path $pgBin 'pg_isready.exe') -h 127.0.0.1 -p $port -d postgres | Out-Null; if ($LASTEXITCODE -eq 0) { $ready = $true; break }; Start-Sleep -Milliseconds 500 }
    if (-not $ready) {
        if (Test-Path -LiteralPath (Join-Path $tempRoot 'server.err')) { Get-Content -LiteralPath (Join-Path $tempRoot 'server.err') | ForEach-Object { Log ("SERVER_ERR " + $_) } }
        if (Test-Path -LiteralPath (Join-Path $tempRoot 'server.out')) { Get-Content -LiteralPath (Join-Path $tempRoot 'server.out') | ForEach-Object { Log ("SERVER_OUT " + $_) } }
        throw 'isolated server did not become ready'
    }
    Invoke-Psql "SELECT 'SERVER_IDENTITY', current_database(), inet_server_addr(), inet_server_port(), version();" | Out-Null
    Invoke-Psql "CREATE SCHEMA IF NOT EXISTS extensions; CREATE EXTENSION IF NOT EXISTS postgis SCHEMA extensions; CREATE EXTENSION IF NOT EXISTS pgcrypto SCHEMA extensions; CREATE SCHEMA IF NOT EXISTS auth; CREATE SCHEMA IF NOT EXISTS storage; DO `$`$DECLARE r text; BEGIN FOREACH r IN ARRAY ARRAY['supabase_admin','supabase_auth_admin','supabase_storage_admin','authenticator','anon','authenticated','service_role'] LOOP IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname=r) THEN EXECUTE format('CREATE ROLE %I NOLOGIN',r); END IF; END LOOP; END`$`$;" | Out-Null
    Invoke-Psql "CREATE FUNCTION public.handle_new_user() RETURNS trigger LANGUAGE plpgsql AS `$`$BEGIN RETURN NEW; END;`$`$;" | Out-Null
    Invoke-Psql "CREATE FUNCTION public.is_admin() RETURNS boolean LANGUAGE sql STABLE AS 'SELECT false';" | Out-Null
    Invoke-Restore $authDump 'auth_storage'
    Invoke-Restore $publicDump 'public'

    Log 'RESTORE_METADATA_BEGIN'
    Invoke-Psql "SELECT 'TABLES_PUBLIC', count(*) FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname='public' AND c.relkind IN ('r','p'); SELECT 'TABLES_AUTH', count(*) FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname='auth' AND c.relkind IN ('r','p'); SELECT 'TABLES_STORAGE', count(*) FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname='storage' AND c.relkind IN ('r','p');" | Out-Null
    Invoke-Psql "SELECT n.nspname, c.relname, c.reltuples::bigint FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname IN ('public','auth','storage') AND c.relkind IN ('r','p') ORDER BY 1,2;" | Out-Null
    Invoke-Psql "SELECT 'FK_COUNT', count(*) FROM pg_constraint WHERE contype='f'; SELECT 'INDEX_COUNT', count(*) FROM pg_class WHERE relkind='i'; SELECT 'TRIGGER_COUNT', count(*) FROM pg_trigger WHERE NOT tgisinternal;" | Out-Null
    Invoke-Psql "SELECT 'ATTRACTION_ROWS', count(*) FROM public.tourist_spots; SELECT 'STORAGE_OBJECT_ROWS', count(*) FROM storage.objects; SELECT 'STORAGE_BUCKET_ROWS', count(*) FROM storage.buckets; SELECT 'AUTH_USER_ROWS', count(*) FROM auth.users; SELECT 'BOUNDARY_ROWS', count(*) FROM public.cebu_city_boundary_parts;" | Out-Null
    Invoke-Psql "SELECT 'IMAGE_REFERENCE_COUNT', count(*) FROM public.tourist_spots WHERE COALESCE(image_url,'') <> ''; SELECT 'INCIDENT_ZONE_LINKS', count(*) FROM public.incidents WHERE zone_id IS NOT NULL; SELECT 'REVIEW_SPOT_LINKS', count(*) FROM public.reviews WHERE tourist_id IS NOT NULL;" -AllowFailure | Out-Null
    Invoke-Psql "SELECT 'IMAGE_METADATA_MATCH_COUNT', count(DISTINCT t.tourist_id) FROM public.tourist_spots t JOIN storage.objects o ON t.image_url LIKE '%' || o.name WHERE o.bucket_id IN (SELECT id::text FROM storage.buckets);" -AllowFailure | Out-Null
    Invoke-Psql "SELECT 'STORAGE_IMAGE_OBJECT_COUNT', count(*) FROM storage.objects WHERE name ~* '\\.(jpg|jpeg|png|webp)$';" -AllowFailure | Out-Null
    Log 'RESTORE_METADATA_END'

    Log 'BOUNDARY_METADATA_BEGIN'
    Invoke-Psql "SELECT column_name, data_type, udt_name FROM information_schema.columns WHERE table_schema='public' AND table_name='cebu_city_boundary_parts' ORDER BY ordinal_position;" | Out-Null
    Invoke-Psql "SELECT 'GEOMETRY_COLUMNS', f_geometry_column, type, srid FROM extensions.geometry_columns WHERE f_table_schema='public' AND f_table_name='cebu_city_boundary_parts';" | Out-Null
    Invoke-Psql "SELECT 'GEOMETRY_STATS', geom_type, srid, row_count, empty_count, invalid_count, extensions.ST_XMin(extent), extensions.ST_XMax(extent), extensions.ST_YMin(extent), extensions.ST_YMax(extent) FROM (SELECT extensions.ST_GeometryType(boundary) AS geom_type, extensions.ST_SRID(boundary) AS srid, count(*) AS row_count, count(*) FILTER (WHERE extensions.ST_IsEmpty(boundary)) AS empty_count, count(*) FILTER (WHERE NOT extensions.ST_IsValid(boundary)) AS invalid_count, extensions.ST_Extent(boundary) AS extent FROM public.cebu_city_boundary_parts GROUP BY 1,2) s ORDER BY 1,2;" | Out-Null
    Invoke-Psql "SELECT 'DISTRICT_COLUMN_CANDIDATES', column_name FROM information_schema.columns WHERE table_schema='public' AND table_name='cebu_city_boundary_parts' AND column_name ILIKE ANY(ARRAY['%district%','%barangay%','%name%','%part%','%id%']);" | Out-Null
    Invoke-Psql "WITH u AS (SELECT extensions.ST_Multi(extensions.ST_UnaryUnion(extensions.ST_Collect(boundary))) AS geom FROM public.cebu_city_boundary_parts) SELECT 'BOUNDARY_UNION_STATS', extensions.ST_GeometryType(geom), extensions.ST_SRID(geom), extensions.ST_IsValid(geom), extensions.ST_IsEmpty(geom), count(*) FROM u, public.cebu_city_boundary_parts GROUP BY geom; SELECT 'BOUNDARY_OVERLAP_PAIRS', count(*) FROM public.cebu_city_boundary_parts a JOIN public.cebu_city_boundary_parts b ON a.source_objectid < b.source_objectid AND extensions.ST_Overlaps(a.boundary,b.boundary);" | Out-Null
    Invoke-Psql "SELECT 'BOUNDARY_CANDIDATE_GEOJSON', extensions.ST_AsGeoJSON(extensions.ST_Multi(extensions.ST_UnaryUnion(extensions.ST_Collect(boundary)))) FROM public.cebu_city_boundary_parts;" | Out-Null
    Log 'BOUNDARY_METADATA_END'
    Log 'BACKUP_RESTORATION_REHEARSAL_SUCCESS'
}
catch {
    Log ("REHEARSAL_ERROR=" + $_.Exception.Message)
    Log 'BACKUP_RESTORATION_REHEARSAL_FAILED'
    exit 1
}
finally {
    if ($server) {
        if (-not $server.HasExited) { & $pgCtl -D $dataDir -m fast -w stop 2>&1 | ForEach-Object { Log ("PGCTL_STOP " + $_) }; Log ("PGCTL_STOP_EXIT=" + $LASTEXITCODE) }
    }
    if (Test-Path -LiteralPath $log) { }
    New-Item -ItemType Directory -Path (Split-Path -Parent $log) -Force | Out-Null
    $logLines | Set-Content -LiteralPath $log -Encoding UTF8
    if (Test-Path -LiteralPath $tempRoot) { Remove-Item -LiteralPath $tempRoot -Recurse -Force }
    Log ("TEMP_ROOT_REMOVED=" + (-not (Test-Path -LiteralPath $tempRoot)))
    $logLines | Set-Content -LiteralPath $log -Encoding UTF8
}

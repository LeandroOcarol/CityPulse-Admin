param(
    [string]$SourcePath = 'C:\Users\lapiz\Desktop\Projects\CityPulse\CityPulse\docs\boundary\cebu_city_dpwh_boundary.geojson.json'
)

$ErrorActionPreference = 'Stop'

$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$repo = Split-Path -Parent $PSScriptRoot
$log = Join-Path $repo ("docs\boundary_comparison_rehearsal_{0}.log" -f $stamp)
$tempRoot = Join-Path ([IO.Path]::GetTempPath()) ("citypulse-boundary-{0}-{1}" -f $stamp, [guid]::NewGuid().ToString('N'))
$dataDir = Join-Path $tempRoot 'data'
$port = 55517
$pgBin = 'C:\Program Files\PostgreSQL\17\bin'
$pg = @{
    initdb = Join-Path $pgBin 'initdb.exe'
    postgres = Join-Path $pgBin 'postgres.exe'
    pgctl = Join-Path $pgBin 'pg_ctl.exe'
    psql = Join-Path $pgBin 'psql.exe'
    pgrestore = Join-Path $pgBin 'pg_restore.exe'
    ready = Join-Path $pgBin 'pg_isready.exe'
}
$officialPath = $SourcePath
$candidatePath = Join-Path $repo 'docs\boundary\cebu_city_boundary_candidate_non_authoritative.geojson'
$mergedPath = Join-Path $repo 'docs\boundary\cebu_city_dpwh_boundary_candidate_review.geojson'
$backupDump = Join-Path $env:USERPROFILE 'Documents\CityPulse-Backups\pre-incident-v2\citypulse_public_pre_incident_v2.dump'
$authDump = Join-Path $env:USERPROFILE 'Documents\CityPulse-Backups\pre-incident-v2\citypulse_auth_storage_pre_incident_v2.dump'
$server = $null
$logLines = [System.Collections.Generic.List[string]]::new()

function Log([string]$Message) {
    $line = "{0} {1}" -f (Get-Date -Format 's'), $Message
    $logLines.Add($line)
    Write-Output $line
}

function Psql([string]$Sql, [hashtable]$Vars = @{}) {
    $args = @('-h','127.0.0.1','-p',$port,'-U','postgres','-d','postgres','-X','-v','ON_ERROR_STOP=1','-At','-F','|')
    foreach($key in $Vars.Keys) { $args += @('-v',("{0}={1}" -f $key,$Vars[$key])) }
    $args += @('-c',$Sql)
    $out = & $pg.psql @args 2>&1
    $code = $LASTEXITCODE
    $out | ForEach-Object { Log ("PSQL " + [string]$_) }
    Log ("PSQL_EXIT={0}" -f $code)
    if($code -ne 0) { throw "psql failed with exit code $code" }
    return @($out)
}

function PsqlFile([string]$Sql) {
    $file = Join-Path $tempRoot ("query-{0}.sql" -f [guid]::NewGuid().ToString('N'))
    [IO.File]::WriteAllText($file, $Sql, (New-Object System.Text.UTF8Encoding($false)))
    $out = & $pg.psql -h 127.0.0.1 -p $port -U postgres -d postgres -X -v ON_ERROR_STOP=1 -At -F '|' -f $file 2>&1
    $code = $LASTEXITCODE
    $out | ForEach-Object { Log ("PSQL " + [string]$_) }
    Log ("PSQL_EXIT={0}" -f $code)
    Remove-Item -LiteralPath $file -Force -ErrorAction SilentlyContinue
    if($code -ne 0) { throw "psql file failed with exit code $code" }
    return @($out)
}

try {
    if(-not (Test-Path -LiteralPath $officialPath)) { throw 'Downloaded boundary file is missing.' }
    if(-not (Test-Path -LiteralPath $candidatePath)) { throw 'Existing candidate GeoJSON is missing.' }
    if(-not (Test-Path -LiteralPath $backupDump)) { throw 'Public backup archive is missing.' }
    if(-not (Test-Path -LiteralPath $authDump)) { throw 'Auth/Storage backup archive is missing.' }
    New-Item -ItemType Directory -Path $tempRoot -Force | Out-Null
    $env:Path = "$pgBin;$($pgBin)\postgisgui;$env:Path"
    Log ('OFFICIAL_PATH=' + $officialPath)
    Log ('OFFICIAL_BYTES=' + (Get-Item -LiteralPath $officialPath).Length)
    Log ('OFFICIAL_SHA256=' + (Get-FileHash -LiteralPath $officialPath -Algorithm SHA256).Hash)
    Log ('CANDIDATE_SHA256=' + (Get-FileHash -LiteralPath $candidatePath -Algorithm SHA256).Hash)
    Log ('PORT=' + $port)

    $official = Get-Content -Raw -LiteralPath $officialPath | ConvertFrom-Json
    $candidate = Get-Content -Raw -LiteralPath $candidatePath | ConvertFrom-Json
    if($official.type -ne 'FeatureCollection' -or $official.features.Count -ne 2) { throw 'Official file is not the expected two-feature FeatureCollection.' }
    if($candidate.type -ne 'FeatureCollection' -or $candidate.features.Count -ne 1) { throw 'Candidate is not the expected one-feature FeatureCollection.' }

    $oldErrorAction = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    & $pg.initdb -D $dataDir -U postgres --auth=trust --no-locale --no-sync 2>&1 | ForEach-Object { Log ('INITDB ' + $_) }
    $initdbExit = $LASTEXITCODE
    $ErrorActionPreference = $oldErrorAction
    if($initdbExit -ne 0) { throw "initdb failed with exit code $initdbExit" }
    Add-Content -LiteralPath (Join-Path $dataDir 'postgresql.conf') -Value "listen_addresses = '127.0.0.1'`nport = $port`nlog_min_messages = warning"
    $server = Start-Process -FilePath $pg.postgres -ArgumentList "-D `"$dataDir`" -p $port -h 127.0.0.1" -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $tempRoot 'server.out') -RedirectStandardError (Join-Path $tempRoot 'server.err')
    $ready = $false
    for($i=0; $i -lt 30; $i++) { & $pg.ready -h 127.0.0.1 -p $port -d postgres | Out-Null; if($LASTEXITCODE -eq 0) {$ready=$true;break}; Start-Sleep -Milliseconds 500 }
    if(-not $ready) { throw 'isolated server did not become ready' }
    Psql "CREATE SCHEMA extensions; CREATE EXTENSION postgis SCHEMA extensions; CREATE EXTENSION pgcrypto SCHEMA extensions; CREATE SCHEMA auth; CREATE SCHEMA storage; DO `$`$DECLARE r text; BEGIN FOREACH r IN ARRAY ARRAY['supabase_admin','supabase_auth_admin','supabase_storage_admin','authenticator','anon','authenticated','service_role'] LOOP IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname=r) THEN EXECUTE format('CREATE ROLE %I NOLOGIN',r); END IF; END LOOP; END`$`$; CREATE FUNCTION public.handle_new_user() RETURNS trigger LANGUAGE plpgsql AS `$`$BEGIN RETURN NEW; END;`$`$; CREATE FUNCTION public.is_admin() RETURNS boolean LANGUAGE sql STABLE AS 'SELECT false';"
    $list = Join-Path $tempRoot 'public.list'
    $authList = Join-Path $tempRoot 'auth_storage.list'
    $restoreList = @(& $pg.pgrestore -l $backupDump 2>&1 | Where-Object {$_ -notmatch '\b(SCHEMA|ACL - SCHEMA)\b' -and $_ -notmatch 'FUNCTION public (handle_new_user|is_admin)\('})
    $authRestoreList = @(& $pg.pgrestore -l $authDump 2>&1 | Where-Object {$_ -notmatch '\b(SCHEMA|ACL - SCHEMA)\b' -and $_ -notmatch 'FUNCTION public (handle_new_user|is_admin)\('})
    [IO.File]::WriteAllLines($list, [string[]]$restoreList, (New-Object System.Text.UTF8Encoding($false)))
    [IO.File]::WriteAllLines($authList, [string[]]$authRestoreList, (New-Object System.Text.UTF8Encoding($false)))
    & $pg.pgrestore -h 127.0.0.1 -p $port -U postgres -d postgres --no-owner --no-privileges --exit-on-error -L $authList $authDump 2>&1 | ForEach-Object { Log ('RESTORE_AUTH ' + $_) }
    if($LASTEXITCODE -ne 0) { throw "auth/storage restore failed with exit code $LASTEXITCODE" }
    & $pg.pgrestore -h 127.0.0.1 -p $port -U postgres -d postgres --no-owner --no-privileges --exit-on-error -L $list $backupDump 2>&1 | ForEach-Object { Log ('RESTORE ' + $_) }
    if($LASTEXITCODE -ne 0) { throw "pg_restore failed with exit code $LASTEXITCODE" }

    Psql "CREATE TABLE public.boundary_official (district text NOT NULL, geom extensions.geometry(MultiPolygon,4326) NOT NULL); CREATE TABLE public.boundary_candidate (geom extensions.geometry(MultiPolygon,4326) NOT NULL);" | Out-Null
    foreach($feature in $official.features) {
        $district = [string]$feature.properties.CONG_DIST
        $geom = ($feature.geometry | ConvertTo-Json -Compress -Depth 100)
        $districtSql = $district.Replace("'", "''")
        $geomSql = $geom.Replace("'", "''")
        PsqlFile "INSERT INTO public.boundary_official(district,geom) VALUES ('$districtSql', extensions.ST_Multi(extensions.ST_Force2D(extensions.ST_GeomFromGeoJSON('$geomSql'))));" | Out-Null
    }
    $candidateGeom = ($candidate.features[0].geometry | ConvertTo-Json -Compress -Depth 100)
    $candidateGeomSql = $candidateGeom.Replace("'", "''")
    PsqlFile "INSERT INTO public.boundary_candidate(geom) VALUES (extensions.ST_Multi(extensions.ST_Force2D(extensions.ST_GeomFromGeoJSON('$candidateGeomSql'))));" | Out-Null

    $sql = @"
WITH official AS (SELECT extensions.ST_UnaryUnion(extensions.ST_Collect(geom)) AS g FROM public.boundary_official),
candidate AS (SELECT extensions.ST_UnaryUnion(extensions.ST_Collect(geom)) AS g FROM public.boundary_candidate),
metrics AS (
 SELECT official.g AS og, candidate.g AS cg,
        extensions.ST_Transform(official.g,32651) AS om,
        extensions.ST_Transform(candidate.g,32651) AS cm
 FROM official,candidate)
SELECT 'OFFICIAL_UNION|type='||extensions.ST_GeometryType(og)||'|srid='||extensions.ST_SRID(og)||'|valid='||extensions.ST_IsValid(og)||'|area_km2='||round((extensions.ST_Area(om)/1000000)::numeric,6) FROM metrics
UNION ALL SELECT 'CANDIDATE_UNION|type='||extensions.ST_GeometryType(cg)||'|srid='||extensions.ST_SRID(cg)||'|valid='||extensions.ST_IsValid(cg)||'|area_km2='||round((extensions.ST_Area(cm)/1000000)::numeric,6) FROM metrics
UNION ALL SELECT 'INTERSECTION|area_km2='||round((extensions.ST_Area(extensions.ST_Intersection(om,cm))/1000000)::numeric,6) FROM metrics
UNION ALL SELECT 'SYMMETRIC_DIFFERENCE|area_km2='||round((extensions.ST_Area(extensions.ST_SymDifference(om,cm))/1000000)::numeric,6) FROM metrics
UNION ALL SELECT 'OFFICIAL_COVERAGE_BY_CANDIDATE_PCT='||round((100*extensions.ST_Area(extensions.ST_Intersection(om,cm))/NULLIF(extensions.ST_Area(om),0))::numeric,6) FROM metrics
UNION ALL SELECT 'CANDIDATE_COVERAGE_BY_OFFICIAL_PCT='||round((100*extensions.ST_Area(extensions.ST_Intersection(om,cm))/NULLIF(extensions.ST_Area(cm),0))::numeric,6) FROM metrics
UNION ALL SELECT 'BOUNDS_OFFICIAL='||array_to_string(ARRAY[extensions.ST_XMin(extensions.ST_Envelope(og)),extensions.ST_YMin(extensions.ST_Envelope(og)),extensions.ST_XMax(extensions.ST_Envelope(og)),extensions.ST_YMax(extensions.ST_Envelope(og))],'|') FROM metrics
UNION ALL SELECT 'BOUNDS_CANDIDATE='||array_to_string(ARRAY[extensions.ST_XMin(extensions.ST_Envelope(cg)),extensions.ST_YMin(extensions.ST_Envelope(cg)),extensions.ST_XMax(extensions.ST_Envelope(cg)),extensions.ST_YMax(extensions.ST_Envelope(cg))],'|') FROM metrics;
SELECT 'DISTRICT|'||district||'|valid='||extensions.ST_IsValid(geom)||'|area_km2='||round((extensions.ST_Area(extensions.ST_Transform(geom,32651))/1000000)::numeric,6) FROM public.boundary_official ORDER BY district;
SELECT 'DISTRICT_OVERLAP|area_m2='||round(extensions.ST_Area(extensions.ST_Transform(extensions.ST_Intersection(a.geom,b.geom),32651))::numeric,3) FROM public.boundary_official a JOIN public.boundary_official b ON a.district < b.district;
SELECT 'MERGED_GEOJSON_SHA256|'||encode(extensions.digest(extensions.ST_AsGeoJSON(extensions.ST_Multi(extensions.ST_UnaryUnion(extensions.ST_Collect(geom))))::bytea,'sha256'),'hex') FROM public.boundary_official;
"@
    Psql $sql | Out-Null
    $mergedRows = Psql "SELECT extensions.ST_AsGeoJSON(extensions.ST_Multi(extensions.ST_UnaryUnion(extensions.ST_Collect(geom)))) FROM public.boundary_official;"
    $mergedGeometryText = ($mergedRows | Where-Object { [string]$_ -match '^\s*\{' } | Select-Object -Last 1).ToString().Trim()
    if(-not $mergedGeometryText) { throw 'Merged boundary GeoJSON was not returned by PostGIS.' }
    $mergedArtifact = [ordered]@{
        type = 'FeatureCollection'
        features = @([ordered]@{
            type = 'Feature'
            properties = [ordered]@{
                source = 'DPWH/NAMRIA-derived City-Municipal Boundaries ArcGIS layer'
                source_file_sha256 = (Get-FileHash -LiteralPath $officialPath -Algorithm SHA256).Hash.ToLowerInvariant()
                municipality_code = '072217000'
                districts = @('Cebu City (First District)','Cebu City (Second District)')
                retrieved_at = (Get-Item -LiteralPath $officialPath).LastWriteTime.ToString('o')
                authoritative = $false
                approval_status = 'requires explicit team approval'
            }
            geometry = ($mergedGeometryText | ConvertFrom-Json)
        })
        metadata = [ordered]@{
            source = 'DPWH/NAMRIA-derived City-Municipal Boundaries ArcGIS layer'
            source_url = 'https://services1.arcgis.com/IwZZTMxZCmAmFYvF/ArcGIS/rest/services/City_Municipal_Boundaries/FeatureServer/0'
            source_file_sha256 = (Get-FileHash -LiteralPath $officialPath -Algorithm SHA256).Hash.ToLowerInvariant()
            retrieved_at = (Get-Item -LiteralPath $officialPath).LastWriteTime.ToString('o')
            crs = 'EPSG:4326'
            coordinate_order = 'longitude,latitude'
            authoritative = $false
            approval_status = 'requires explicit team approval'
        }
    }
    [IO.File]::WriteAllText($mergedPath, ($mergedArtifact | ConvertTo-Json -Depth 100), (New-Object System.Text.UTF8Encoding($false)))
    Log ('MERGED_ARTIFACT=' + $mergedPath)
    Log ('MERGED_ARTIFACT_SHA256=' + (Get-FileHash -LiteralPath $mergedPath -Algorithm SHA256).Hash)
    $canonicalGeometry = (($mergedArtifact.features[0].geometry | ConvertTo-Json -Compress -Depth 100))
    $hashBytes = [Text.Encoding]::UTF8.GetBytes($canonicalGeometry)
    $sha = [Security.Cryptography.SHA256]::Create()
    try { Log ('MERGED_GEOMETRY_CANONICAL_SHA256=' + ([BitConverter]::ToString($sha.ComputeHash($hashBytes))).Replace('-','').ToLowerInvariant()) } finally { $sha.Dispose() }

    # Exact coordinates are read from the restored backup's tourist_spots rows; values are not logged.
    $cols = Psql "SELECT string_agg(column_name,',' ORDER BY ordinal_position) FROM information_schema.columns WHERE table_schema='public' AND table_name='tourist_spots' AND column_name IN ('name','location');"
    if(([string]$cols -notmatch 'location')) { throw 'tourist_spots location column was not available in the restored backup.' }
    Psql "WITH u AS (SELECT extensions.ST_UnaryUnion(extensions.ST_Collect(geom)) AS g FROM public.boundary_official) SELECT 'ATTRACTION|'||name||'|inside='||extensions.ST_Contains(u.g, location::extensions.geometry) FROM public.tourist_spots t CROSS JOIN u WHERE lower(t.name) LIKE ANY(ARRAY['%basilica%','%fort san pedro%','%magellan%','%casa gorordo%','%taoist%','%tops%']) ORDER BY name;" | Out-Null
    Psql "WITH u AS (SELECT extensions.ST_UnaryUnion(extensions.ST_Collect(geom)) AS g FROM public.boundary_official), pts(name,lon,lat) AS (VALUES ('Cebu City center',123.8930,10.3090),('Mandaue representative',123.9410,10.3230),('Lapu-Lapu representative',123.9490,10.3100),('Talisay representative',123.8500,10.2500)) SELECT 'REFERENCE_POINT|'||name||'|inside='||extensions.ST_Contains(u.g,extensions.ST_SetSRID(extensions.ST_Point(lon,lat),4326)) FROM pts CROSS JOIN u ORDER BY name;" | Out-Null
    Psql "WITH u AS (SELECT extensions.ST_UnaryUnion(extensions.ST_Collect(geom)) AS g FROM public.boundary_official), b AS (SELECT extensions.ST_GeometryN(extensions.ST_Boundary(g),1) AS line FROM u), p AS (SELECT extensions.ST_LineInterpolatePoint(line,0.5) AS point FROM b) SELECT 'BOUNDARY_EDGE|covers='||extensions.ST_Covers(u.g,p.point)||'|contains='||extensions.ST_Contains(u.g,p.point) FROM u,p;" | Out-Null
    Psql "WITH u AS (SELECT extensions.ST_UnaryUnion(extensions.ST_Collect(geom)) AS g FROM public.boundary_official), b AS (SELECT extensions.ST_ExteriorRing(extensions.ST_GeometryN(g,1)) AS line FROM u), p AS (SELECT extensions.ST_LineInterpolatePoint(line,0.5) AS point FROM b) SELECT 'BOUNDARY_OUTER_EDGE|covers='||extensions.ST_Covers(u.g,p.point)||'|contains='||extensions.ST_Contains(u.g,p.point) FROM u,p;" | Out-Null
    Log 'BOUNDARY_COMPARISON_SUCCESS'
}
catch { Log ('REHEARSAL_ERROR=' + $_.Exception.Message); Log 'BOUNDARY_COMPARISON_FAILED'; exit 1 }
finally {
    if($server -and -not $server.HasExited) { & $pg.pgctl -D $dataDir -m fast -w stop 2>&1 | ForEach-Object { Log ('PGCTL_STOP ' + $_) }; Log ('PGCTL_STOP_EXIT=' + $LASTEXITCODE) }
    New-Item -ItemType Directory -Path (Split-Path -Parent $log) -Force | Out-Null
    $logLines | Set-Content -LiteralPath $log -Encoding UTF8
    if(Test-Path -LiteralPath $tempRoot) { Remove-Item -LiteralPath $tempRoot -Recurse -Force }
    Log ('TEMP_ROOT_REMOVED=' + (-not (Test-Path -LiteralPath $tempRoot)))
    $logLines | Set-Content -LiteralPath $log -Encoding UTF8
}

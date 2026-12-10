[CmdletBinding()]
param(
    [int]$Port = 55482,
    [string]$PostgresBin = 'C:\Program Files\PostgreSQL\17\bin',
    [string]$Workspace = 'C:\Users\lapiz\Desktop\CityPulse-Admin',
    [string]$LogPath = ''
)
$ErrorActionPreference = 'Stop'
$env:Path = "$PostgresBin;$($PostgresBin)\postgisgui;$env:Path"
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$cluster = Join-Path $env:TEMP "citypulse-auth-correction-$stamp-$Port"
if (-not $LogPath) { $LogPath = Join-Path $Workspace "docs\authorization_correction_rehearsal_$stamp.log" }
$pg = Join-Path $PostgresBin 'psql.exe'; $initdb=Join-Path $PostgresBin 'initdb.exe'; $pgctl=Join-Path $PostgresBin 'pg_ctl.exe'; $postgres=Join-Path $PostgresBin 'postgres.exe'; $ready=Join-Path $PostgresBin 'pg_isready.exe'
function RunSql([string]$label,[string]$file,[string]$sql='', [string]$user='postgres',[int]$expected=0){
  Add-Content $LogPath "=== $label ==="
  $old=$ErrorActionPreference; $ErrorActionPreference='Continue'
  if($file){& $pg -X -v ON_ERROR_STOP=1 -h 127.0.0.1 -p $Port -U $user -d postgres -f $file 2>&1 | Tee-Object -FilePath $LogPath -Append}
  else {& $pg -X -v ON_ERROR_STOP=1 -h 127.0.0.1 -p $Port -U $user -d postgres -c $sql 2>&1 | Tee-Object -FilePath $LogPath -Append}
  $code=$LASTEXITCODE; $ErrorActionPreference=$old; Add-Content $LogPath "EXIT_CODE=$code"; if($code -ne $expected){throw "$label expected $expected got $code"}
}
$server=$null
try {
  New-Item -ItemType Directory -Force -Path $cluster,(Split-Path -Parent $LogPath) | Out-Null
  $oldErrorAction=$ErrorActionPreference; $ErrorActionPreference='Continue'
  & $initdb -D $cluster -U postgres --auth=trust --no-locale --no-sync 2>&1 | ForEach-Object { Add-Content $LogPath ("INITDB " + $_); Write-Output $_ }
  $initdbExit=$LASTEXITCODE; $ErrorActionPreference=$oldErrorAction
  if($initdbExit -ne 0){throw "initdb failed with exit $initdbExit"}
  $server=Start-Process $postgres -ArgumentList "-D `"$cluster`" -p $Port -h 127.0.0.1" -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $cluster 'server.out') -RedirectStandardError (Join-Path $cluster 'server.err')
  for($i=0;$i -lt 30;$i++){& $ready -h 127.0.0.1 -p $Port -d postgres | Out-Null;if($LASTEXITCODE -eq 0){break};Start-Sleep -Milliseconds 500}
  if($LASTEXITCODE -ne 0){throw 'isolated server not ready'}
  RunSql 'FIXTURE' (Join-Path $Workspace 'docs\sql\incident_v2_authorization_local_fixture.sql')
  RunSql 'CORRECTIONS' (Join-Path $Workspace 'docs\sql\incident_v2_essential_authorization_corrections.sql')
  RunSql 'ACTIVE_ADMIN_HISTORY' '' "SET ROLE authenticated; SELECT set_config('request.jwt.claim.sub','00000000-0000-4000-8000-000000000003',false); SELECT count(*) FROM public.get_incident_history_by_zone(1);" postgres
  RunSql 'INACTIVE_ADMIN_HISTORY_DENIED' '' "SET ROLE authenticated; SELECT set_config('request.jwt.claim.sub','00000000-0000-4000-8000-000000000004',false); SELECT count(*) FROM public.get_incident_history_by_zone(1);" postgres 1
  RunSql 'ANON_HISTORY_DENIED' '' "SET ROLE anon; SELECT public.get_incident_history_by_zone(1);" postgres 1
  RunSql 'ACTIVE_ADMIN_DENSITY' '' "SET ROLE authenticated; SELECT set_config('request.jwt.claim.sub','00000000-0000-4000-8000-000000000003',false); SELECT active_tourists FROM public.get_tourist_density_by_zone();" postgres
  RunSql 'INACTIVE_ADMIN_DENSITY_DENIED' '' "SET ROLE authenticated; SELECT set_config('request.jwt.claim.sub','00000000-0000-4000-8000-000000000004',false); SELECT * FROM public.get_tourist_density_by_zone();" postgres 1
  RunSql 'LEGACY_ACTIVE_TOURIST_INSERT' '' "SET ROLE authenticated; SELECT set_config('request.jwt.claim.sub','00000000-0000-4000-8000-000000000001',false); INSERT INTO public.incidents(user_id,type_id,title,description,status) VALUES ('00000000-0000-4000-8000-000000000001',1,'legacy','kept','Pending');" postgres
  RunSql 'ACTIVE_INCIDENT_IMAGE_UPLOAD' '' "SET ROLE authenticated; SELECT set_config('request.jwt.claim.sub','00000000-0000-4000-8000-000000000001',false); INSERT INTO storage.objects(bucket_id,name,owner_id) VALUES ('incident-images','00000000-0000-4000-8000-000000000001/photo.jpg','00000000-0000-4000-8000-000000000001');" postgres
  RunSql 'ACTIVE_PROFILE_IMAGE_UPLOAD_PRESERVED' '' "SET ROLE authenticated; SELECT set_config('request.jwt.claim.sub','00000000-0000-4000-8000-000000000001',false); INSERT INTO storage.objects(bucket_id,name,owner_id) VALUES ('profile-images','00000000-0000-4000-8000-000000000001/profile.jpg','00000000-0000-4000-8000-000000000001');" postgres
  RunSql 'ACTIVE_TOURIST_SPOT_IMAGE_UPLOAD_PRESERVED' '' "SET ROLE authenticated; SELECT set_config('request.jwt.claim.sub','00000000-0000-4000-8000-000000000003',false); INSERT INTO storage.objects(bucket_id,name,owner_id) VALUES ('tourist-spots','spot.jpg','00000000-0000-4000-8000-000000000003');" postgres
  RunSql 'INACTIVE_INCIDENT_IMAGE_UPLOAD_DENIED' '' "SET ROLE authenticated; SELECT set_config('request.jwt.claim.sub','00000000-0000-4000-8000-000000000002',false); INSERT INTO storage.objects(bucket_id,name,owner_id) VALUES ('incident-images','00000000-0000-4000-8000-000000000002/photo.jpg','00000000-0000-4000-8000-000000000002');" postgres 1
  RunSql 'DIRECT_LOCATION_WRITE_DENIED' '' "SET ROLE authenticated; SELECT set_config('request.jwt.claim.sub','00000000-0000-4000-8000-000000000001',false); INSERT INTO public.user_locations(user_id,location) VALUES ('00000000-0000-4000-8000-000000000001',extensions.ST_SetSRID(extensions.ST_MakePoint(123.9,10.3),4326)::extensions.geography);" postgres 1
  RunSql 'ACTIVE_LOCATION_RPC' '' "SET ROLE authenticated; SELECT set_config('request.jwt.claim.sub','00000000-0000-4000-8000-000000000001',false); SELECT public.update_my_location(10.3,123.9);" postgres
  RunSql 'INACTIVE_LOCATION_RPC_DENIED' '' "SET ROLE authenticated; SELECT set_config('request.jwt.claim.sub','00000000-0000-4000-8000-000000000002',false); SELECT public.update_my_location(10.3,123.9);" postgres 1
  RunSql 'RUNTIME_POLICY_ISOLATION' '' "SET ROLE citypulse_laravel_runtime; SELECT has_table_privilege(current_user,'public.admin_notifications','SELECT') AS runtime_select, pg_has_role(current_user,'citypulse_incident_v2_writer','MEMBER') AS writer_member;" postgres
  RunSql 'SAFE_ROLLBACK' (Join-Path $Workspace 'docs\sql\incident_v2_essential_authorization_corrections_rollback.sql')
  RunSql 'ROLLBACK_ASSERTIONS' '' "SELECT NOT EXISTS (SELECT 1 FROM pg_policies WHERE policyname LIKE 'citypulse_active_%') AS correction_policies_removed, NOT has_function_privilege('anon','public.get_incident_history_by_zone(bigint)','EXECUTE') AS anonymous_history_still_denied, NOT has_function_privilege('anon','public.get_tourist_density_by_zone()','EXECUTE') AS anonymous_density_still_denied, NOT has_table_privilege('citypulse_laravel_runtime','public.admin_notifications','SELECT') AS revoked_runtime_grant_preserved, to_regprocedure('public.submit_incident_v2(bigint,text,double precision,double precision,timestamptz,text,uuid)') IS NOT NULL AS v2_contract_present;" postgres
  Add-Content $LogPath 'AUTHORIZATION_CORRECTION_REHEARSAL_SUCCESS'
} catch { Add-Content $LogPath "REHEARSAL_FAILURE=$($_.Exception.Message)"; throw }
finally { if($server -and -not $server.HasExited){& $pgctl -D $cluster -m fast -w stop 2>&1 | Tee-Object -FilePath $LogPath -Append}; if(Test-Path $cluster){Remove-Item -LiteralPath $cluster -Recurse -Force}; Add-Content $LogPath 'TEMP_CLUSTER_REMOVED=true' }

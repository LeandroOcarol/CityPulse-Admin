<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TemporalCrimeHeatmapService
{
    private const MIN_CELL_WEIGHT = 5;
    private const UTM_ZONE = 51;
    private const METHODOLOGY_VERSION = 'cebu-utm51n-250m-v1';

    public function __construct(private readonly HistoricalTimeframeResolutionService $timeframes) {}

    public function aggregate(string $period): array
    {
        $resolved = $this->timeframes->resolve($period);
        if (!($resolved['available'] ?? false)) return $this->unavailable($resolved, $resolved['availability_status'] ?? 'unavailable', $resolved['reason'] ?? 'Verified reporting coverage is unavailable.');
        if (!(bool) config('temporal_heatmap.methodology_verified', false) || !$this->methodologyEvidenceIsVerified()) return $this->unavailable($resolved, 'unverified_spatial_methodology', 'The versioned 250-meter methodology evidence is not verified.');
        $connection = (string) config('dataset_management.metadata_connection') ?: config('database.default');
        foreach (['historical_import_records', 'crime_data'] as $table) if (!Schema::connection($connection)->hasTable($table)) return $this->unavailable($resolved, 'unavailable_source_records', 'Date-preserving historical source records are unavailable.');
        $columns = Schema::connection($connection)->getColumnListing('crime_data');
        $hasLatLng = in_array('latitude', $columns, true) && in_array('longitude', $columns, true);
        $hasLocation = in_array('location', $columns, true);
        if (!$hasLatLng && !$hasLocation) return $this->unavailable($resolved, 'insufficient_spatial_data', 'The source schema has no verified incident-level coordinate representation.');
        $hasBoundary = Schema::connection($connection)->hasTable('cebu_city_boundary_parts');
        if ((bool) config('temporal_heatmap.require_verified_boundary', true) && !$hasBoundary) return $this->unavailable($resolved, 'missing_verified_boundary', 'A verified Cebu City boundary is required for operational aggregation.');
        $query = DB::connection($connection)->table('historical_import_records as h')->join('crime_data as c', 'c.crime_id', '=', 'h.crime_id')->whereBetween('c.crime_date', [$resolved['resolved_start'], $resolved['resolved_end']])->where('h.coordinate_eligible', true);
        if ($hasLatLng) $query->whereNotNull('c.latitude')->whereNotNull('c.longitude'); elseif ($hasLocation) $query->whereNotNull('c.location');
        if ($hasBoundary && $hasLocation && DB::connection($connection)->getDriverName() === 'pgsql') $query->whereExists(function ($boundary) { $boundary->select(DB::raw('1'))->from('cebu_city_boundary_parts as b')->whereRaw('ST_Covers(b.boundary, c.location::geometry)'); });
        $select = ['c.crime_id','c.crime_date','c.crime_count','h.source_record_key'];
        if ($hasLatLng) { $select[]='c.latitude'; $select[]='c.longitude'; } else { $select[]=DB::raw('ST_Y(c.location::geometry) as latitude'); $select[]=DB::raw('ST_X(c.location::geometry) as longitude'); }
        $rows = $query->get($select); $cells=[]; $seen=[]; $size=(float)config('temporal_heatmap.grid_size_meters',250);
        foreach ($rows as $row) {
            $identity=(string)($row->crime_id ?? $row->source_record_key ?? ''); if ($identity==='' || isset($seen[$identity])) continue; $seen[$identity]=true;
            $lat=filter_var($row->latitude ?? null,FILTER_VALIDATE_FLOAT); $lng=filter_var($row->longitude ?? null,FILTER_VALIDATE_FLOAT); $count=filter_var($row->crime_count ?? null,FILTER_VALIDATE_INT);
            if ($lat===false || $lng===false || $count===false || $count<1 || $lat<10.0 || $lat>11.0 || $lng<123.0 || $lng>124.5) continue;
            [$easting,$northing]=$this->toUtm((float)$lat,(float)$lng); $originE=(float)config('temporal_heatmap.grid_origin_easting',500000); $originN=(float)config('temporal_heatmap.grid_origin_northing',1100000); $x=(int)floor(($easting-$originE)/$size); $y=(int)floor(($northing-$originN)/$size); $key=$x.':'.$y;
            if (!isset($cells[$key])) { [$centerLat,$centerLng]=$this->fromUtm($originE+(($x+.5)*$size),$originN+(($y+.5)*$size)); $cells[$key]=['grid_x'=>$x,'grid_y'=>$y,'latitude'=>$centerLat,'longitude'=>$centerLng,'incident_count'=>0,'period_start'=>$resolved['resolved_start'],'period_end'=>$resolved['resolved_end']]; }
            $cells[$key]['incident_count']+=(int)$count;
        }
        $minimum=(int)config('temporal_heatmap.minimum_cell_weight',self::MIN_CELL_WEIGHT); $published=array_values(array_filter($cells,static fn(array $cell):bool=>$cell['incident_count']>=$minimum));
        $metadata=array_replace($resolved,['available'=>count($published)>0,'availability_status'=>count($published)>0?'available':($rows->isEmpty()?'no_publishable_coordinates':'verified_complete_no_publishable_cells'),'source_mode'=>'operational','spatial_coverage_status'=>$hasBoundary?'verified_boundary_and_coordinate_records':'test_boundary_override','suppressed_cell_count'=>count($cells)-count($published),'duplicate_records_suppressed'=>count($rows)-count($seen),'generated_at'=>now('Asia/Manila')->toIso8601String(),'aggregation_methodology_version'=>self::METHODOLOGY_VERSION,'grid_crs'=>(string)config('temporal_heatmap.grid_crs','EPSG:32651'),'grid_size_meters'=>(int)$size,'minimum_cell_weight'=>$minimum]);
        return ['cells'=>CrimeHeatmapPresentation::normalizeCells($published),'metadata'=>$metadata];
    }

    /**
     * Summarize eligible dated historical records without using spatially
     * suppressed heatmap cells as a proxy for the recorded incident total.
     */
    public function summarize(string $period): array
    {
        $resolved = $this->timeframes->resolve($period);
        if (!($resolved['available'] ?? false)) {
            return [
                'available' => false,
                'reason' => $resolved['reason'] ?? 'Verified operational reporting coverage is unavailable.',
                'metadata' => $resolved,
            ];
        }

        $connection = (string) config('dataset_management.metadata_connection') ?: config('database.default');
        foreach (['historical_import_records', 'crime_data'] as $table) {
            if (!Schema::connection($connection)->hasTable($table)) {
                return [
                    'available' => false,
                    'reason' => 'Date-preserving historical records are unavailable.',
                    'metadata' => $resolved,
                ];
            }
        }
        if (!Schema::connection($connection)->hasColumn('historical_import_records', 'canonical_area')) {
            return [
                'available' => false,
                'reason' => 'Validated geographic historical records are unavailable.',
                'metadata' => $resolved,
            ];
        }

        $rows = DB::connection($connection)->table('historical_import_records as h')
            ->join('crime_data as c', 'c.crime_id', '=', 'h.crime_id')
            ->whereBetween('c.crime_date', [$resolved['resolved_start'], $resolved['resolved_end']])
            ->whereNotNull('h.canonical_area')
            ->where('h.canonical_area', '<>', '')
            ->get(['c.crime_id', 'h.canonical_area']);

        $eligible = $rows->unique(static fn ($row): string => (string) $row->crime_id)->values();
        $months = CarbonImmutable::parse($resolved['resolved_start'], 'Asia/Manila')
            ->startOfMonth()
            ->diffInMonths(CarbonImmutable::parse($resolved['resolved_end'], 'Asia/Manila')->startOfMonth()) + 1;
        $recordedCrimes = $eligible->count();
        $affectedAreas = $eligible->pluck('canonical_area')->filter()->unique()->count();

        return [
            'available' => true,
            'recorded_crimes' => $recordedCrimes,
            'affected_areas' => $affectedAreas,
            'monthly_average' => $months > 0 ? $recordedCrimes / $months : null,
            'complete_months' => $months,
            'metadata' => $resolved,
        ];
    }

    private function unavailable(array $resolved,string $status,string $reason):array { return ['cells'=>[],'metadata'=>array_replace($resolved,['available'=>false,'availability_status'=>$status,'spatial_coverage_status'=>$status,'reason'=>$reason])]; }
    private function methodologyEvidenceIsVerified():bool { $path=(string)config('temporal_heatmap.methodology_evidence_path',''); $expected=strtolower((string)config('temporal_heatmap.methodology_evidence_sha256','')); return (bool)config('temporal_heatmap.methodology_verified',false)&&$path!==''&&is_file($path)&&preg_match('/^[0-9a-f]{64}$/',$expected)===1&&hash_equals($expected,strtolower((string)hash_file('sha256',$path))); }
    private function toUtm(float $lat,float $lon):array { $a=6378137.0;$e=0.00669438;$k=0.9996;$p=deg2rad($lat);$l=deg2rad($lon);$o=deg2rad(471);$ep=$e/(1-$e);$n=$a/sqrt(1-$e*sin($p)**2);$t=tan($p)**2;$c=$ep*cos($p)**2;$aa=cos($p)*($l-$o);$m=$a*((1-$e/4-3*$e**2/64-5*$e**3/256)*$p-(3*$e/8+3*$e**2/32+45*$e**3/1024)*sin(2*$p)+(15*$e**2/256+45*$e**3/1024)*sin(4*$p)-(35*$e**3/3072)*sin(6*$p));return [$k*$n*($aa+(1-$t+$c)*$aa**3/6+(5-18*$t+$t**2+72*$c-58*$ep)*$aa**5/120)+500000,$k*($m+$n*tan($p)*($aa**2/2+(5-$t+9*$c+4*$c**2)*$aa**4/24+(61-58*$t+$t**2+600*$c-330*$ep)*$aa**6/720))]; }
    private function fromUtm(float $easting,float $northing):array { $a=6378137.0;$e=0.00669438;$k=0.9996;$ep=$e/(1-$e);$e1=(1-sqrt(1-$e))/(1+sqrt(1-$e));$x=$easting-500000;$m=$northing/$k;$mu=$m/($a*(1-$e/4-3*$e**2/64-5*$e**3/256));$p=$mu+(3*$e1/2-27*$e1**3/32)*sin(2*$mu)+(21*$e1**2/16-55*$e1**4/32)*sin(4*$mu)+(151*$e1**3/96)*sin(6*$mu);$n=$a/sqrt(1-$e*sin($p)**2);$t=tan($p)**2;$c=$ep*cos($p)**2;$r=$a*(1-$e)/(1-$e*sin($p)**2)**1.5;$d=$x/($n*$k);$lat=$p-($n*tan($p)/$r)*($d**2/2-(5+3*$t+10*$c-4*$c**2-9*$ep)*$d**4/24+(61+90*$t+298*$c+45*$ep-252*$ep**2-3*$c**2)*$d**6/720);$o=deg2rad(471);$lon=$o+($d-(1+2*$t+$c)*$d**3/6+(5-2*$c+28*$t-3*$c**2+8*$ep+24*$t**2)*$d**5/120)/cos($p);return [rad2deg($lat),rad2deg($lon)]; }
}

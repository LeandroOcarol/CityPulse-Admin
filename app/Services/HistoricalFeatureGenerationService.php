<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

class HistoricalFeatureGenerationService
{
    private const FEATURE_COLUMNS = ['barangay','feature_month','month_number','current_total_crimes','current_high_crimes','current_medium_crimes','current_low_crimes','current_weighted_score','rolling_3m_total_crimes','rolling_3m_weighted_score','target_month','target_weighted_score','target_risk_level'];

    public function __construct(private readonly OperationalBaselineResolver $baselines) {}

    public function prepare(string $mode, string $cutoff): array
    {
        if (!in_array($mode, ['research', 'operational'], true)) throw new RuntimeException('Unsupported historical feature input mode.');
        $cutoffDate = Carbon::createFromFormat('!Y-m-d', $cutoff);
        if ($cutoffDate === false || $cutoffDate->format('Y-m-d') !== $cutoff || !$cutoffDate->isLastOfMonth()) throw new RuntimeException('Historical cutoff must be the last day of a calendar month.');
        $runId = (string) Str::uuid();
        $directory = rtrim((string) config('predictive_analytics.run_directory'), '\\/').DIRECTORY_SEPARATOR.$runId;
        File::ensureDirectoryExists($directory);
        if ($mode === 'research') {
            $training = (string) config('predictive_analytics.training_feature_path');
            $candidate = (string) config('predictive_analytics.candidate_feature_path');
            if (!is_file($training) || !is_file($candidate)) throw new RuntimeException('The configured research feature artifacts are unavailable.');
            return ['run_id' => $runId, 'mode' => $mode, 'cutoff' => $cutoff, 'training_path' => $training, 'candidate_path' => $candidate, 'directory' => $directory, 'input_fingerprint' => hash('sha256', (string) hash_file('sha256', $training).hash_file('sha256', $candidate))];
        }
        return $this->prepareOperational($runId, $cutoff, $directory);
    }

    private function prepareOperational(string $runId, string $cutoff, string $directory): array
    {
        $connection = (string) config('dataset_management.metadata_connection') ?: config('database.default');
        foreach (['historical_coverage_baselines','historical_month_coverage','historical_import_records'] as $table) {
            if (!Schema::connection($connection)->hasTable($table)) throw new RuntimeException('Operational feature generation requires the reviewed '.$table.' table.');
        }
        $baseline = $this->baselines->resolve($connection);
        $cutoff = $this->baselines->assertCutoff($cutoff, $baseline, $connection);
        $baselineEnd = Carbon::parse($baseline->coverage_end, 'Asia/Manila')->endOfMonth();
        $dataset = $this->researchAggregates();
        $mapping = $this->verifiedGeographicMapping($connection, $baseline, array_keys($dataset['areas']));
        $areas = array_keys($dataset['areas']);
        $months = [];
        $cursor = Carbon::parse($baseline->coverage_start)->startOfMonth();
        $cutoffMonth = Carbon::parse($cutoff)->format('Y-m');
        while ($cursor->format('Y-m') <= $cutoffMonth) { $months[] = $cursor->format('Y-m'); $cursor->addMonth(); }
        $coverage = DB::connection($connection)->table('historical_month_coverage')->whereBetween('month_start', [$baseline->coverage_start, $cutoff])->get()->keyBy(fn ($row) => Carbon::parse($row->month_start)->format('Y-m'));
        foreach ($months as $month) {
            if (Carbon::parse($month.'-01')->lte($baselineEnd)) continue;
            $row = $coverage->get($month);
            if ($row === null || $row->status !== 'imported_complete' || !((bool) ($row->confirmed_complete ?? false)) || !((bool) ($row->geographic_coverage_confirmed ?? false)) || trim((string) ($row->coverage_evidence_reference ?? '')) === '') throw new RuntimeException('Operational coverage is incomplete, unconfirmed, lacks confirmed geographic coverage, or lacks evidence for '.$month.'.');
        }
        $imports = DB::connection($connection)->table('historical_import_records as h')->join('crime_data as c', 'c.crime_id', '=', 'h.crime_id')->whereBetween('c.crime_date', [$baselineEnd->copy()->addDay()->toDateString(), $cutoff])->get(['c.crime_date','h.canonical_area','c.severity','h.source_record_key']);
        foreach ($imports as $row) {
            if (!isset($dataset['areas'][$row->canonical_area])) throw new RuntimeException('Operational record has an unsupported geographic area: '.$row->canonical_area);
            $month = Carbon::parse($row->crime_date)->format('Y-m');
            $severity = strtolower((string) $row->severity);
            if (!in_array($severity, ['high','medium','low'], true)) throw new RuntimeException('Operational record has an unsupported verified severity.');
            $dataset['monthly'][$month][$row->canonical_area] ??= ['high' => 0, 'medium' => 0, 'low' => 0];
            $dataset['monthly'][$month][$row->canonical_area][$severity]++;
        }
        // The verified baseline plus every confirmed incremental month form the
        // availability set. A missing month is not silently converted to a
        // zero-valued observation; only an area absent from an available month
        // receives a materialized zero observation.
        $feature = $this->buildFeatureRows($dataset['monthly'], $areas, $months, $cutoffMonth, array_fill_keys($months, true));
        foreach ($feature as &$row) { $row['geographic_area'] = $mapping[$row['barangay']]['geographic_area']; $row['geographic_identifier'] = $mapping[$row['barangay']]['geographic_identifier']; }
        unset($row);
        $training = array_values(array_filter($feature, static fn (array $row): bool => $row['feature_month'] < $cutoffMonth && $row['target_risk_level'] !== null));
        $candidate = array_values(array_filter($feature, static fn (array $row): bool => $row['feature_month'] === $cutoffMonth));
        if ($candidate === [] || $training === []) throw new RuntimeException('Operational feature generation produced insufficient training or candidate rows.');
        $trainingPath = $directory.DIRECTORY_SEPARATOR.'training_features.csv';
        $candidatePath = $directory.DIRECTORY_SEPARATOR.'candidate_features.csv';
        $this->writeCsv($trainingPath, self::FEATURE_COLUMNS, $training);
        $candidateColumns = array_merge(array_slice(self::FEATURE_COLUMNS, 0, 10), ['geographic_area', 'geographic_identifier']);
        $this->writeCsv($candidatePath, $candidateColumns, $candidate);
        $fingerprint = hash('sha256', hash_file('sha256', $trainingPath).hash_file('sha256', $candidatePath).hash('sha256', json_encode($coverage->toArray())));
        $expectedPath = $directory.DIRECTORY_SEPARATOR.'expected_geographic_identifiers.txt';
        File::put($expectedPath, implode(PHP_EOL, array_keys($mapping)).PHP_EOL);
        File::put($directory.DIRECTORY_SEPARATOR.'feature_metadata.json', json_encode(['run_id'=>$runId,'input_mode'=>'operational','historical_cutoff'=>$cutoff,'feature_month'=>$cutoffMonth,'training_rows'=>count($training),'candidate_rows'=>count($candidate),'geographic_area_count'=>count($areas),'eligible_source_record_count'=>$imports->count(),'input_fingerprint'=>$fingerprint,'feature_schema_version'=>'monthly-area-features-v1','mapping_version'=>$baseline->geographic_mapping_version,'geographic_mapping_fingerprint'=>$baseline->geographic_mapping_fingerprint,'classification_mapping_fingerprint'=>$baseline->classification_mapping_fingerprint,'eligible_source_snapshot_fingerprint'=>$fingerprint], JSON_PRETTY_PRINT));
        return ['run_id'=>$runId,'mode'=>'operational','cutoff'=>$cutoff,'training_path'=>$trainingPath,'candidate_path'=>$candidatePath,'directory'=>$directory,'input_fingerprint'=>$fingerprint,'expected_geographic_identifiers'=>$expectedPath,'geographic_mapping_version'=>$baseline->geographic_mapping_version,'geographic_mapping_fingerprint'=>$baseline->geographic_mapping_fingerprint,'classification_mapping_fingerprint'=>$baseline->classification_mapping_fingerprint,'eligible_source_snapshot_fingerprint'=>$fingerprint,'baseline_artifact_fingerprint'=>$baseline->feature_dataset_fingerprint,'baseline_artifact_sha256'=>$baseline->baseline_artifact_sha256 ?? null,'baseline_artifact_path'=>$baseline->baseline_artifact_path ?? null];
    }

    private function verifiedGeographicMapping(string $connection, object $baseline, array $areas): array
    {
        foreach (['geographic_mapping_version', 'geographic_mapping_fingerprint', 'classification_mapping_fingerprint'] as $field) {
            if (!preg_match('/^[0-9a-f]{64}$/i', (string) ($baseline->{$field} ?? '')) && str_ends_with($field, 'fingerprint')) throw new RuntimeException('Verified geographic and classification mapping fingerprints are required for operational generation.');
            if (trim((string) ($baseline->{$field} ?? '')) === '') throw new RuntimeException('Verified geographic mapping evidence is incomplete.');
        }
        if (!Schema::connection($connection)->hasTable('historical_geographic_mappings')) throw new RuntimeException('The verified geographic mapping evidence table is unavailable.');
        $rows = DB::connection($connection)->table('historical_geographic_mappings')->whereIn('canonical_area', $areas)->where('active', true)->where('verified', true)->get();
        $mapping = [];
        foreach ($rows as $row) {
            $area = trim((string) ($row->canonical_area ?? '')); $id = trim((string) ($row->geographic_identifier ?? '')); $name = trim((string) ($row->geographic_area ?? ''));
            if ($area === '' || $id === '' || $name === '' || isset($mapping[$area])) throw new RuntimeException('Geographic mapping evidence is missing, duplicated, or invalid.');
            $mapping[$area] = ['geographic_identifier' => $id, 'geographic_area' => $name];
        }
        if (count($mapping) !== count($areas) || count(array_unique(array_column($mapping, 'geographic_identifier'))) !== count($areas)) throw new RuntimeException('The verified geographic mapping does not exactly cover the historical feature set.');
        return $mapping;
    }

    private function researchAggregates(): array
    {
        $training = $this->readCsv((string) config('predictive_analytics.training_feature_path'));
        $candidate = $this->readCsv((string) config('predictive_analytics.candidate_feature_path'));
        $monthly = []; $areas = [];
        foreach (array_merge($training, $candidate) as $row) {
            $required = ['barangay','feature_month','current_high_crimes','current_medium_crimes','current_low_crimes'];
            foreach ($required as $field) if (!array_key_exists($field, $row) || trim((string) $row[$field]) === '') throw new RuntimeException('Research feature artifact is missing required field '.$field.'.');
            $area = trim((string) $row['barangay']); $month = trim((string) $row['feature_month']);
            if ($area === '' || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) throw new RuntimeException('Research feature artifact contains an invalid geographic identity or month.');
            foreach (['current_high_crimes','current_medium_crimes','current_low_crimes'] as $field) {
                if (!preg_match('/^\d+$/', (string) $row[$field])) throw new RuntimeException('Research feature artifact contains a non-integer crime count.');
            }
            if (isset($monthly[$month][$area])) throw new RuntimeException('Research feature artifact contains duplicate area-month observations.');
            $areas[$area] = true;
            $monthly[$month][$area] = ['high'=>(int) $row['current_high_crimes'],'medium'=>(int) $row['current_medium_crimes'],'low'=>(int) $row['current_low_crimes']];
        }
        if ($areas === []) throw new RuntimeException('The research feature artifacts contain no supported geographic areas.');
        return compact('monthly','areas');
    }

    private function buildFeatureRows(array $monthly, array $areas, array $months, string $cutoffMonth, array $availableMonths = []): array
    {
        $rows = [];
        foreach ($months as $index => $month) {
            $targetMonth = Carbon::parse($month.'-01')->addMonth()->format('Y-m');
            foreach ($areas as $area) {
                $rollingMonths = [];
                for ($offset=0; $offset<=2; $offset++) $rollingMonths[] = Carbon::parse($month.'-01')->subMonths($offset)->format('Y-m');
                if ($availableMonths !== [] && array_diff($rollingMonths, array_keys($availableMonths)) !== []) continue;
                $current = $monthly[$month][$area] ?? ['high'=>0,'medium'=>0,'low'=>0];
                $rolling = ['high'=>0,'medium'=>0,'low'=>0]; $rollingTotal = 0;
                for ($offset=0; $offset<=2; $offset++) {
                    $rollingMonth = Carbon::parse($month.'-01')->subMonths($offset)->format('Y-m');
                    $part = $monthly[$rollingMonth][$area] ?? ['high'=>0,'medium'=>0,'low'=>0];
                    foreach ($rolling as $key => $value) $rolling[$key] += $part[$key];
                    $rollingTotal += array_sum($part);
                }
                $currentTotal = array_sum($current); $score = $current['high']*3 + $current['medium']*2 + $current['low']; $rollingScore = $rolling['high']*3 + $rolling['medium']*2 + $rolling['low'];
                $targetAvailable = $availableMonths === [] || array_key_exists($targetMonth, $availableMonths);
                $target = $monthly[$targetMonth][$area] ?? ($targetAvailable ? ['high'=>0,'medium'=>0,'low'=>0] : null); $targetScore = $target === null ? null : $target['high']*3 + $target['medium']*2 + $target['low'];
                $rows[] = ['barangay'=>$area,'feature_month'=>$month,'month_number'=>(int) substr($month,5,2),'current_total_crimes'=>$currentTotal,'current_high_crimes'=>$current['high'],'current_medium_crimes'=>$current['medium'],'current_low_crimes'=>$current['low'],'current_weighted_score'=>$score,'rolling_3m_total_crimes'=>$rollingTotal,'rolling_3m_weighted_score'=>$rollingScore,'target_month'=>$targetMonth,'target_weighted_score'=>$targetScore,'target_risk_level'=>$targetScore === null ? null : ($targetScore <= 2 ? 'Low' : ($targetScore <= 11 ? 'Medium' : 'High'))];
            }
        }
        return $rows;
    }

    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'rb'); if ($handle === false) throw new RuntimeException('Feature artifact could not be opened.');
        $headers = fgetcsv($handle); $rows=[];
        while (($row=fgetcsv($handle))!==false) { $rows[] = array_combine($headers, array_pad($row,count($headers),null)); }
        fclose($handle); return $rows;
    }

    private function writeCsv(string $path, array $headers, array $rows): void
    {
        $handle=fopen($path,'wb'); if($handle===false) throw new RuntimeException('Feature artifact could not be written.'); fputcsv($handle,$headers);
        foreach($rows as $row) fputcsv($handle, array_map(static fn($header)=>$row[$header] ?? '', $headers)); fclose($handle);
    }
}

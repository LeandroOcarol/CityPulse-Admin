<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

class MonthlyPredictiveAnalyticsService
{
    public function __construct(
        private readonly ForecastRegistry $registry,
        private readonly DatasetManagementService $datasets,
        private readonly HistoricalFeatureGenerationService $features,
    ) {}

    public function readiness(string $mode = 'research'): array
    {
        $requirements = [];
        if (!is_file((string) config('predictive_analytics.python_executable'))) $requirements[] = 'The configured Python environment is unavailable.';
        if (!is_file((string) config('predictive_analytics.forecast_script'))) $requirements[] = 'The trusted forecast script is unavailable.';
        if (!in_array($mode, ['research', 'operational'], true)) $requirements[] = 'Unsupported forecast input mode.';
        $cutoff = $this->historicalCutoff($mode);
        if ($cutoff === null) $requirements[] = 'No eligible historical cutoff is registered.';
        return ['ready' => $requirements === [], 'generation_ready' => $requirements === [], 'requirements' => $requirements, 'historical_cutoff' => $cutoff, 'input_mode' => $mode, 'operational_eligible' => false, 'eligibility_reason' => $mode === 'research' ? 'Research input mode is not eligible for operational publication.' : 'Generation readiness is not administrative approval or publication authorization.'];
    }

    public function generate(string $mode = 'research'): array
    {
        $readiness = $this->readiness($mode);
        if (!$readiness['ready']) throw new RuntimeException(implode(' ', $readiness['requirements']));
        $featureInput = $this->features->prepare($mode, $readiness['historical_cutoff']);
        $runId = $featureInput['run_id']; $directory = $featureInput['directory'];
        $lockPath = rtrim((string) config('predictive_analytics.run_directory'), '\\/').DIRECTORY_SEPARATOR.'.generation.lock';
        File::ensureDirectoryExists(dirname($lockPath)); $lock = fopen($lockPath, 'c+');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Another monthly forecast generation is already running.');
        try {
            $command = [(string) config('predictive_analytics.python_executable'), (string) config('predictive_analytics.forecast_script'), '--training', $featureInput['training_path'], '--candidate', $featureInput['candidate_path'], '--output-dir', $directory, '--historical-cutoff', $readiness['historical_cutoff'], '--run-id', $runId, '--input-mode', $mode];
            foreach (['expected_geographic_identifiers' => '--expected-geographic-identifiers', 'geographic_mapping_version' => '--geographic-mapping-version', 'geographic_mapping_fingerprint' => '--geographic-mapping-fingerprint', 'classification_mapping_fingerprint' => '--classification-mapping-fingerprint', 'eligible_source_snapshot_fingerprint' => '--eligible-source-snapshot-fingerprint'] as $key => $option) {
                if (isset($featureInput[$key])) { $command[] = $option; $command[] = (string) $featureInput[$key]; }
            }
            $process = new Process($command);
            $process->setTimeout((int) config('predictive_analytics.timeout_seconds', 900)); $process->run();
            if (!$process->isSuccessful()) throw new RuntimeException('Monthly forecast generation failed: '.substr(preg_replace('/\s+/', ' ', $process->getErrorOutput()), 0, 500));
            $metadataPath = $directory.DIRECTORY_SEPARATOR.'run_metadata.json'; $metadata = json_decode((string) file_get_contents($metadataPath), true);
            if (!is_array($metadata) || ($metadata['status'] ?? null) !== 'generated' || ($metadata['run_id'] ?? null) !== $runId || ($metadata['input_mode'] ?? null) !== $mode || ($metadata['historical_input_cutoff'] ?? null) !== $readiness['historical_cutoff'] || empty($metadata['predictions'])) throw new RuntimeException('The forecast output identity or input cutoff is invalid.');
            $modelPath=$directory.DIRECTORY_SEPARATOR.'model.joblib'; $forecastPath=$directory.DIRECTORY_SEPARATOR.'forecast.json'; $csv=$directory.DIRECTORY_SEPARATOR.'monthly_predictions.csv'; $evaluationPath=$directory.DIRECTORY_SEPARATOR.'evaluation.json'; $confusionPath=$directory.DIRECTORY_SEPARATOR.'confusion.csv';
            foreach ([$metadataPath,$modelPath,$forecastPath,$csv,$evaluationPath,$confusionPath] as $artifact) if (!is_file($artifact) || !is_readable($artifact)) throw new RuntimeException('A generated forecast artifact is missing.');
            if (($metadata['model_artifact_sha256'] ?? '') !== hash_file('sha256',$modelPath) || ($metadata['forecast_artifact_sha256'] ?? '') !== hash_file('sha256',$forecastPath) || ($metadata['prediction_csv_sha256'] ?? '') !== hash_file('sha256',$csv)) throw new RuntimeException('Generated artifact integrity verification failed.');
            $evaluationStatus=$metadata['evaluation']['status'] ?? 'insufficient_evidence'; $eligibility=$mode==='research'?'RESEARCH_ONLY':($evaluationStatus==='sufficient'?'PENDING_REVIEW':'BLOCKED');
            $expectedIdentifiers = array_values(array_filter(array_map('strval', $metadata['expected_geographic_identifiers'] ?? [])));
            $actualIdentifiers = array_values(array_filter(array_map(static fn (array $row): string => trim((string) ($row['geographic_identifier'] ?? '')), $metadata['predictions'] ?? [])));
            $geographicStatus = $mode === 'operational'
                && trim((string) ($metadata['geographic_mapping_version'] ?? '')) !== ''
                && preg_match('/^[0-9a-f]{64}$/i', (string) ($metadata['geographic_mapping_fingerprint'] ?? '')) === 1
                && preg_match('/^[0-9a-f]{64}$/i', (string) ($metadata['classification_mapping_fingerprint'] ?? '')) === 1
                && $expectedIdentifiers !== [] && count($expectedIdentifiers) === count($actualIdentifiers)
                && count(array_diff($expectedIdentifiers, $actualIdentifiers)) === 0
                ? 'VERIFIED' : 'UNVERIFIED';
            $relative=fn(string $path): string=>ltrim(str_replace(rtrim(storage_path('app/private/predictive-analytics'),'\\/'),'',$path),'\\/');
            $definition=['label'=>'Generated '.($mode==='research'?'research':'operational candidate').' forecast '.$metadata['target_month'],'metadata_path'=>$relative($metadataPath),'evaluation_path'=>$relative($evaluationPath),'confusion_path'=>$relative($confusionPath),'prediction_path'=>$relative($csv),'evaluation_format'=>'json','prediction_period'=>$metadata['target_month'],'input_feature_period'=>$metadata['feature_month'],'forecast_horizon'=>'1 month ahead','forecast_horizon_months'=>1,'model_identifier'=>$metadata['model_version'],'model_version'=>$metadata['model_version'],'experimental'=>false,'input_mode'=>$mode,'dataset_type'=>$mode==='research'?'Generated research forecast':'Generated operational candidate','historical_data_cutoff'=>$metadata['historical_input_cutoff'],'deployment_eligibility'=>$mode==='research'?'RESEARCH_ONLY':($evaluationStatus==='sufficient'?'PENDING_REVIEW':'BLOCKED'),'geographic_validation_status'=>$geographicStatus,'geographic_area_count'=>$metadata['geographic_area_count'],'geographic_area_labels'=>array_values(array_map(static fn(array $row):string=>$row['geographic_area'],$metadata['predictions'])),'functional_verification_status'=>'VERIFIED','predictive_validation_status'=>$evaluationStatus==='sufficient'?'REVIEW_REQUIRED':'INSUFFICIENT_EVIDENCE','evaluation_status'=>$evaluationStatus,'generation_timestamp'=>$metadata['issued_at'],'issued_at'=>$metadata['issued_at'],'artifact_sha256'=>hash_file('sha256',$csv),'prediction_csv_sha256'=>hash_file('sha256',$csv),'approval_status'=>'PENDING_REVIEW','review_status'=>'PENDING_REVIEW','publication_status'=>'UNPUBLISHED','eligibility_status'=>$mode==='research'?'RESEARCH_ONLY':($evaluationStatus==='sufficient'?'PENDING_REVIEW':'BLOCKED'),'next_input_feature_period'=>null,'next_prediction_period'=>null,'next_forecast_readiness'=>$mode==='research'?'Requires verified operational inputs.':($evaluationStatus==='sufficient'?'Requires reviewed geographic evidence before approval.':'Insufficient temporal evaluation evidence.')];
            foreach (['training_artifact_path'=>$featureInput['training_path'],'candidate_artifact_path'=>$featureInput['candidate_path'],'model_artifact_path'=>$modelPath,'forecast_artifact_path'=>$forecastPath,'evaluation_artifact_path'=>$evaluationPath,'confusion_artifact_path'=>$confusionPath] as $pathField=>$path) { $definition[$pathField]=$relative($path); $definition[str_replace('_path','_sha256',$pathField)]=hash_file('sha256',$path); }
            if (!empty($featureInput['baseline_artifact_path'])) $definition['baseline_artifact_path']=$relative((string) $featureInput['baseline_artifact_path']);
            $definition['baseline_artifact_fingerprint']=$featureInput['baseline_artifact_fingerprint'] ?? null;
            $definition['baseline_artifact_sha256']=$featureInput['baseline_artifact_sha256'] ?? null;
            $definition['geographic_identifiers']=array_values(array_filter(array_map(static fn(array $row): string => trim((string) ($row['geographic_identifier'] ?? '')), $metadata['predictions'])));
            $definition['eligible_source_snapshot_fingerprint']=$metadata['eligible_source_snapshot_fingerprint'] ?? ($featureInput['eligible_source_snapshot_fingerprint'] ?? null);
            $definition['feature_schema_version']=$metadata['feature_schema_version'] ?? 'reconstructed-monthly-v1';
            $definition['geographic_mapping_version']=$metadata['geographic_mapping_version'] ?? ($metadata['mapping_version'] ?? null);
            $definition['geographic_mapping_fingerprint']=$metadata['geographic_mapping_fingerprint'] ?? ($featureInput['geographic_mapping_fingerprint'] ?? null);
            $definition['classification_mapping_fingerprint']=$metadata['classification_mapping_fingerprint'] ?? ($featureInput['classification_mapping_fingerprint'] ?? null);
            $definition['evidence_fingerprint']=hash('sha256', json_encode(['run_id'=>$runId,'baseline_artifact_sha256'=>$definition['baseline_artifact_sha256'],'eligible_source_snapshot_fingerprint'=>$definition['eligible_source_snapshot_fingerprint'],'geographic_mapping_fingerprint'=>$definition['geographic_mapping_fingerprint'],'classification_mapping_fingerprint'=>$definition['classification_mapping_fingerprint'],'training_artifact_sha256'=>$definition['training_artifact_sha256'],'candidate_artifact_sha256'=>$definition['candidate_artifact_sha256'],'model_artifact_sha256'=>$definition['model_artifact_sha256'],'forecast_artifact_sha256'=>$definition['forecast_artifact_sha256'],'evaluation_artifact_sha256'=>$definition['evaluation_artifact_sha256'],'confusion_artifact_sha256'=>$definition['confusion_artifact_sha256'],'feature_schema_version'=>$definition['feature_schema_version'],'model_version'=>$definition['model_version'],'cutoff'=>$definition['historical_data_cutoff'],'target'=>$definition['prediction_period']], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
            $definition['forecast_id']=(string) Str::uuid();
            $this->registry->registerGenerated('monthly_'.$metadata['target_month'].'_'.$runId,$definition);
            return ['run_id'=>$runId,'metadata'=>$metadata,'definition'=>$definition,'eligibility'=>$eligibility];
        } finally { flock($lock,LOCK_UN); fclose($lock); }
    }

    private function historicalCutoff(string $mode): ?string
    {
        if ($mode==='operational') { try { return $this->datasets->latestContiguousEligibleCutoff(); } catch (\Throwable) { return null; } }
        $baseline=$this->registry->all()['july']['historical_data_cutoff'] ?? null;
        return is_string($baseline) && preg_match('/^\d{4}-\d{2}-\d{2}$/',$baseline) ? $baseline : null;
    }
}

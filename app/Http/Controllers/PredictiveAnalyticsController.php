<?php

namespace App\Http\Controllers;

use App\Services\ForecastRegistry;
use App\Services\ForecastPublicationService;
use App\Services\MonthlyPredictiveAnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PredictiveAnalyticsController extends Controller
{
    private readonly ForecastRegistry $forecastRegistry;

    public function __construct(?ForecastRegistry $forecastRegistry = null)
    {
        $this->forecastRegistry = $forecastRegistry ?? new ForecastRegistry();
    }

    public function index(Request $request)
    {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        $datasets = $this->forecastRegistry->all();
        $predictiveService = app(MonthlyPredictiveAnalyticsService::class);
        $predictiveReadiness = $predictiveService->readiness();
        $operationalReadiness = $predictiveService->readiness('operational');

        if ($datasets === []) {
            return view('admin.predictive-analytics.index', [
                'metadata' => [], 'modelName' => null, 'modelType' => null,
                'trainingRows' => null, 'testRows' => null, 'testTargetMonth' => null,
                'features' => [], 'riskLabelRule' => [], 'severityWeighting' => [],
                'modelNotes' => [], 'evaluation' => [], 'confusionMatrix' => [],
                'predictions' => [], 'predictedBarangays' => 0, 'predictionMonth' => null,
                'predictionSourceFile' => null, 'riskDistribution' => ['Low' => 0, 'Medium' => 0, 'High' => 0],
                'riskPercentages' => ['Low' => 0, 'Medium' => 0, 'High' => 0],
                'averageConfidence' => null, 'fileStatus' => [], 'datasets' => [],
                'datasetKey' => null, 'datasetError' => 'No valid forecast datasets are registered.',
                'datasetLabel' => 'Forecast data unavailable', 'datasetType' => 'Unavailable',
                'inputFeaturePeriod' => null, 'forecastHorizon' => null, 'modelIdentifier' => null,
                'isExperimentalDataset' => false, 'historicalDataCutoff' => null,
                'deploymentEligibility' => 'Unavailable', 'geographicValidationStatus' => 'Unavailable',
                'nextInputFeaturePeriod' => null, 'nextPredictionPeriod' => null,
                'nextForecastReadiness' => 'Register a validated forecast dataset.',
                'functionalVerificationStatus' => 'NOT VERIFIED',
                'predictiveValidationStatus' => 'NOT VERIFIED', 'generationTimestamp' => null,
                'geographicAreaCount' => 0, 'artifactSha256' => null,
                'operationalForecastAvailable' => false,
                'operationalUnavailableReason' => 'No valid forecast datasets are registered.',
                'selectedDatasetOperational' => false,
                'predictiveReadiness' => $predictiveReadiness,
                'forecastHistory' => [],
                'operationalReadiness' => $operationalReadiness,
            ]);
        }

        $defaultDataset = array_key_first($datasets);
        $requestedDataset = (string) $request->query('dataset', $defaultDataset ?? '');
        $datasetError = null;

        if (! array_key_exists($requestedDataset, $datasets)) {
            $datasetError = 'Unknown forecast selection. Showing the first available forecast dataset.';
            $requestedDataset = $defaultDataset;
        }

        $datasetKey = $requestedDataset;
        $dataset = $datasets[$datasetKey];

        if (! $this->datasetFilesAvailable($dataset)) {
            $datasetError = 'The selected forecast files are unavailable or invalid.';
            $availableDatasetKey = collect($datasets)
                ->filter(fn (array $available): bool => $this->datasetFilesAvailable($available))
                ->keys()
                ->first();

            if ($availableDatasetKey !== null && $availableDatasetKey !== $datasetKey) {
                $datasetKey = $availableDatasetKey;
                $dataset = $datasets[$datasetKey];
            }
        }

        $selectedOperational = $this->datasetFilesAvailable($dataset)
            ? $this->forecastRegistry->operationalAvailability($dataset)
            : [
                'available' => false,
                'reason' => 'The selected forecast files are unavailable or invalid.',
            ];

        $operationalForecastAvailable = collect($datasets)->contains(
            function (array $candidate): bool {
                if (! $this->datasetFilesAvailable($candidate)) {
                    return false;
                }

                return $this->forecastRegistry->operationalAvailability($candidate)['available'];
            }
        );

        /*
        |--------------------------------------------------------------------------
        | 1. Load Random Forest Metadata
        |--------------------------------------------------------------------------
        */

        $metadataPath = $dataset['metadata_path'];

        $metadata = [];
        $metadataLoaded = false;

        if (is_file($metadataPath) && is_readable($metadataPath)) {
            $contents = file_get_contents($metadataPath);

            if ($contents !== false) {
                $decoded = json_decode($contents, true);

                if (
                    json_last_error() === JSON_ERROR_NONE &&
                    is_array($decoded)
                ) {
                    $metadata = $decoded;
                    $metadataLoaded = true;
                }
            }
        }

        if (($dataset['metadata_source'] ?? null) === 'evaluation') {
            $experiment = $this->readJson($dataset['evaluation_path']);

            $metadata = [
                'model_name' => $dataset['label'] ?? 'Experimental forecast dataset',
                'model_type' => 'RandomForestClassifier',
                'training_rows' => $experiment['final_model_training_rows'] ?? null,
                'test_rows' => $experiment['test_rows'] ?? null,
                'test_target_month' => isset($experiment['test_target_months'])
                    ? implode(' to ', $experiment['test_target_months'])
                    : null,
                'accuracy' => $experiment['metrics']['accuracy'] ?? null,
                'features' => $experiment['features'] ?? [],
                'risk_label_rule' => [],
                'severity_weighting' => [],
                'notes' => [
                    'Experimental local forecast only; not connected to Supabase or Android routing.',
                    'Evaluation metrics are held-out six-month results and are separate from the July baseline.',
                ],
            ];

            $metadataLoaded = $experiment !== [];
        }

        $modelName = $metadata['model_name'] ?? null;
        $modelType = $metadata['model_type'] ?? null;

        $trainingRows = $metadata['training_rows'] ?? null;
        $testRows = $metadata['test_rows'] ?? null;
        $testTargetMonth = $metadata['test_target_month'] ?? null;

        $features = $metadata['features'] ?? [];
        $riskLabelRule = $metadata['risk_label_rule'] ?? [];
        $severityWeighting = $metadata['severity_weighting'] ?? [];
        $modelNotes = $metadata['notes'] ?? [];

        $accuracy = isset($metadata['accuracy']) &&
            is_numeric($metadata['accuracy'])
                ? (float) $metadata['accuracy']
                : null;

        $accuracyPercentage = $accuracy !== null
            ? round($accuracy * 100, 2)
            : null;

        /*
        |--------------------------------------------------------------------------
        | 2. Load Random Forest Evaluation Results
        |--------------------------------------------------------------------------
        */

        $evaluationPath = $dataset['evaluation_path'];
        $evaluationRows = $dataset['evaluation_format'] === 'json'
            ? $this->evaluationRowsFromJson($this->readJson($evaluationPath))
            : $this->readCsv($evaluationPath);

        $evaluation = [];

        foreach ($evaluationRows as $row) {
            $class = trim((string) ($row['class'] ?? ''));

            if ($class === '') {
                continue;
            }

            $evaluation[] = [
                'class' => $class,
                'precision' => $this->toNumber(
                    $row['precision'] ?? null
                ),
                'recall' => $this->toNumber(
                    $row['recall'] ?? null
                ),
                'f1_score' => $this->toNumber(
                    $row['f1_score'] ?? null
                ),
                'support' => $this->toNumber(
                    $row['support'] ?? null
                ),
            ];
        }

        $evaluationClasses = array_values(array_filter(
            $evaluation,
            static fn (array $row): bool => in_array(
                $row['class'] ?? '',
                ['Low', 'Medium', 'High'],
                true
            )
        ));

        $evaluationMacroF1 = count($evaluationClasses) > 0
            ? round(
                array_sum(array_column($evaluationClasses, 'f1_score')) /
                    count($evaluationClasses),
                4
            )
            : null;

        $evaluationBalancedAccuracy = count($evaluationClasses) > 0
            ? round(
                array_sum(array_column($evaluationClasses, 'recall')) /
                    count($evaluationClasses),
                4
            )
            : null;

        /*
        |--------------------------------------------------------------------------
        | 3. Load Confusion Matrix
        |--------------------------------------------------------------------------
        */

        $confusionPath = $dataset['confusion_path'];

        $confusionRows = $this->readConfusionCsv($confusionPath);

        $confusionMatrix = [];

        foreach ($confusionRows as $row) {
            $actual = trim(
                (string) ($row['actual_class'] ?? '')
            );

            if ($actual === '') {
                continue;
            }

            // Normalize labels such as actual_High to High.
            $actual = preg_replace('/^actual_/i', '', $actual);

            $confusionMatrix[] = [
                'actual_class' => $actual,
                'predicted_Low' => (int) (
                    $row['predicted_Low'] ?? 0
                ),
                'predicted_Medium' => (int) (
                    $row['predicted_Medium'] ?? 0
                ),
                'predicted_High' => (int) (
                    $row['predicted_High'] ?? 0
                ),
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | 4. Load the Latest Valid Barangay Risk Prediction Export
        |--------------------------------------------------------------------------
        |
        | Do not bind the dashboard to a calendar month. The export itself
        | declares the prediction period, and the latest valid export is used.
        | This keeps the dashboard honest when a newer inference is unavailable.
        |--------------------------------------------------------------------------
        */

        $predictionPath = $dataset['prediction_path'];
        $predictionRows = $this->readCsv($predictionPath);

        // An artifact-level experimental marker is authoritative. Registry text
        // cannot turn an experimental export into an approved forecast.
        $artifactMarkedExperimental = collect($predictionRows)->contains(
            static fn (array $row): bool => filter_var($row['experimental'] ?? false, FILTER_VALIDATE_BOOLEAN) === true
        );
        if ($artifactMarkedExperimental) {
            $dataset['experimental'] = true;
            $dataset['predictive_validation_status'] = 'NOT VERIFIED';
        }

        if (! $this->predictionRowsAreValid(
            $predictionRows,
            $dataset
        )) {
            $predictionPath = null;
            $predictionRows = [];
        }

        $predictionSourceFile = $predictionPath !== null
            ? basename($predictionPath)
            : null;

        $predictions = [];

        $riskDistribution = [
            'Low' => 0,
            'Medium' => 0,
            'High' => 0,
        ];

        $predictionMonths = [];
        $totalConfidence = 0;
        $confidenceCount = 0;

        foreach ($predictionRows as $row) {
            $barangay = trim(
                (string) ($row['barangay'] ?? '')
            );

            $riskLevel = ucfirst(strtolower(trim(
                (string) ($row['predicted_risk_level'] ?? '')
            )));

            $predictionMonth = trim(
                (string) ($row['prediction_for_month'] ?? '')
            );

            if (
                $barangay === '' ||
                !array_key_exists($riskLevel, $riskDistribution) ||
                !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $predictionMonth)
            ) {
                continue;
            }

            $confidence = $this->toNumber(
                $row['confidence'] ?? null
            );

            $probHigh = $this->toNumber(
                $row['prob_high'] ?? null
            );

            $probMedium = $this->toNumber(
                $row['prob_medium'] ?? null
            );

            $probLow = $this->toNumber(
                $row['prob_low'] ?? null
            );

            $predictions[] = [
                'barangay' => $barangay,
                'prediction_for_month' => $predictionMonth,
                'risk_level' => $riskLevel,
                'confidence' => $confidence,
                'confidence_percentage' => $confidence !== null
                    ? round($confidence * 100, 2)
                    : null,

                'prob_high' => $probHigh,
                'prob_medium' => $probMedium,
                'prob_low' => $probLow,

                'current_total_crimes' => (int) (
                    $row['current_total_crimes'] ?? 0
                ),

                'current_high_crimes' => (int) (
                    $row['current_high_crimes'] ?? 0
                ),

                'current_medium_crimes' => (int) (
                    $row['current_medium_crimes'] ?? 0
                ),

                'current_low_crimes' => (int) (
                    $row['current_low_crimes'] ?? 0
                ),

                'current_weighted_score' => $this->toNumber(
                    $row['current_weighted_score'] ?? null
                ),

                'rolling_3m_total_crimes' => $this->toNumber(
                    $row['rolling_3m_total_crimes'] ?? null
                ),

                'rolling_3m_weighted_score' => $this->toNumber(
                    $row['rolling_3m_weighted_score'] ?? null
                ),
            ];

            $riskDistribution[$riskLevel]++;

            $predictionMonths[$predictionMonth] = true;

            if ($confidence !== null) {
                $totalConfidence += $confidence;
                $confidenceCount++;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | 5. Prediction Summary
        |--------------------------------------------------------------------------
        */

        $predictedBarangays = count($predictions);

        $predictionMonth = count($predictionMonths) === 1
            ? array_key_first($predictionMonths)
            : null;

        $averageConfidence = $confidenceCount > 0
            ? round(
                ($totalConfidence / $confidenceCount) * 100,
                2
            )
            : null;

        $riskPercentages = [];

        foreach ($riskDistribution as $level => $count) {
            $riskPercentages[$level] = $predictedBarangays > 0
                ? round(($count / $predictedBarangays) * 100, 2)
                : 0;
        }

        /*
        |--------------------------------------------------------------------------
        | 6. Sort Predictions
        |--------------------------------------------------------------------------
        |
        | High-risk predictions appear first,
        | followed by Medium and Low.
        | Within a risk level, higher model
        | confidence appears first.
        |
        */

        $riskOrder = [
            'High' => 0,
            'Medium' => 1,
            'Low' => 2,
        ];

        usort($predictions, function ($a, $b) use ($riskOrder) {
            $riskComparison =
                $riskOrder[$a['risk_level']] <=>
                $riskOrder[$b['risk_level']];

            if ($riskComparison !== 0) {
                return $riskComparison;
            }

            return ($b['confidence'] ?? -1)
                <=> ($a['confidence'] ?? -1);
        });

        $directorySearch = trim((string) $request->query('search', ''));
        $directoryRisk = (string) $request->query('risk', 'all');
        if (!in_array($directoryRisk, ['all', 'High', 'Medium', 'Low'], true)) {
            $directoryRisk = 'all';
        }

        $filteredPredictions = array_values(array_filter(
            $predictions,
            static function (array $prediction) use ($directorySearch, $directoryRisk): bool {
                $matchesSearch = $directorySearch === ''
                    || str_contains(strtolower((string) ($prediction['barangay'] ?? '')), strtolower($directorySearch));
                $matchesRisk = $directoryRisk === 'all'
                    || ($prediction['risk_level'] ?? null) === $directoryRisk;

                return $matchesSearch && $matchesRisk;
            }
        ));

        $directoryFilteredTotal = count($filteredPredictions);
        $directoryPerPage = 10;
        $directoryTotalPages = max(1, (int) ceil($directoryFilteredTotal / $directoryPerPage));
        $directoryPage = min($directoryTotalPages, max(1, (int) $request->query('page', 1)));
        $predictions = array_slice($filteredPredictions, ($directoryPage - 1) * $directoryPerPage, $directoryPerPage);

        /*
        |--------------------------------------------------------------------------
        | 7. File Availability
        |--------------------------------------------------------------------------
        */

        $fileStatus = [
            'metadata' => $metadataLoaded,

            'evaluation' => is_file($evaluationPath)
                && is_readable($evaluationPath)
                && count($evaluation) > 0,

            'confusion_matrix' => is_file($confusionPath)
                && is_readable($confusionPath)
                && count($confusionMatrix) > 0,

            'predictions' => $predictionPath !== null
                && is_readable($predictionPath)
                && $predictedBarangays > 0,
        ];

        /*
        |--------------------------------------------------------------------------
        | 8. Return Predictive Analytics Dashboard
        |--------------------------------------------------------------------------
        */

        return view('admin.predictive-analytics.index', [
            'metadata' => $metadata,

            'modelName' => $modelName,
            'modelType' => $modelType,

            'trainingRows' => $trainingRows,
            'testRows' => $testRows,
            'testTargetMonth' => $testTargetMonth,

            'accuracy' => $accuracy,
            'accuracyPercentage' => $accuracyPercentage,
            'evaluationMacroF1' => $evaluationMacroF1,
            'evaluationBalancedAccuracy' => $evaluationBalancedAccuracy,

            'features' => $features,
            'riskLabelRule' => $riskLabelRule,
            'severityWeighting' => $severityWeighting,
            'modelNotes' => $modelNotes,

            'evaluation' => $evaluation,
            'confusionMatrix' => $confusionMatrix,

            'predictions' => $predictions,
            'predictedBarangays' => $predictedBarangays,
            'directoryTotal' => $predictedBarangays,
            'directoryFilteredTotal' => $directoryFilteredTotal,
            'directoryPage' => $directoryPage,
            'directoryPerPage' => $directoryPerPage,
            'directoryTotalPages' => $directoryTotalPages,
            'directorySearch' => $directorySearch,
            'directoryRisk' => $directoryRisk,
            'predictionMonth' => $predictionMonth,
            'predictionSourceFile' => $predictionSourceFile,
            'riskDistribution' => $riskDistribution,
            'riskPercentages' => $riskPercentages,
            'averageConfidence' => $averageConfidence,

            'fileStatus' => $fileStatus,
            'datasets' => $datasets,
            'datasetKey' => $datasetKey,
            'datasetError' => $datasetError,
            'datasetLabel' => $dataset['label'],
            'datasetType' => $dataset['dataset_type'],
            'inputFeaturePeriod' => $dataset['input_feature_period'],
            'forecastHorizon' => $dataset['forecast_horizon'],
            'modelIdentifier' => $dataset['model_identifier'],
            'isExperimentalDataset' => $dataset['experimental'],
            'historicalDataCutoff' => $dataset['historical_data_cutoff'],
            'deploymentEligibility' => $dataset['deployment_eligibility'],
            'geographicValidationStatus' => $dataset['geographic_validation_status'],
            'nextInputFeaturePeriod' => $dataset['next_input_feature_period'],
            'nextPredictionPeriod' => $dataset['next_prediction_period'],
            'nextForecastReadiness' => $dataset['next_forecast_readiness'],
            'functionalVerificationStatus' => $dataset['functional_verification_status'],
            'predictiveValidationStatus' => $dataset['predictive_validation_status'],
            'generationTimestamp' => $dataset['generation_timestamp'],
            'geographicAreaCount' => $dataset['geographic_area_count'],
            'artifactSha256' => $dataset['artifact_sha256'],
            'operationalForecastAvailable' => $operationalForecastAvailable,
            'operationalUnavailableReason' => $operationalForecastAvailable
                ? null
                : ($selectedOperational['reason'] ?? 'No approved operational forecast is available.'),
            'selectedDatasetOperational' => $selectedOperational['available'],
            'predictiveReadiness' => $predictiveReadiness,
            'forecastHistory' => collect($datasets)->filter(fn (array $item): bool => str_starts_with((string) ($item['key'] ?? ''), 'monthly_'))->sortByDesc('generation_timestamp')->take(20)->values()->all(),
            'operationalReadiness' => $operationalReadiness,
            'forecastStatus' => $selectedOperational['available']
                ? 'Approved operational forecast'
                : (($dataset['experimental'] ?? false) ? 'Experimental research forecast' : 'Historical research forecast'),
        ]);
    }

    public function generateMonthlyForecast(Request $request, MonthlyPredictiveAnalyticsService $service)
    {
        if (!session()->has('admin_user') || strtolower((string) session('admin_user.role')) !== 'admin') {
            return redirect()->route('admin.login');
        }
        try {
            $mode = in_array($request->input('input_mode'), ['research', 'operational'], true) ? $request->input('input_mode') : 'research';
            $result = $service->generate($mode);
        } catch (\Throwable $exception) {
            return back()->withErrors(['forecast' => $exception->getMessage()]);
        }
        $forecastType = $mode === 'operational' ? 'operational' : 'research';

        return redirect()->route('admin.predictive-analytics.index', ['dataset' => 'monthly_'.$result['metadata']['target_month'].'_'.$result['run_id']])
            ->with('status', 'Monthly '.$forecastType.' forecast generated for '.$result['metadata']['target_month'].'. It remains unpublished pending the existing review and publication safeguards.');
    }

    public function reviewForecast(Request $request, string $key, ForecastPublicationService $publication)
    {
        if (!session()->has('admin_user') || strtolower((string) session('admin_user.role')) !== 'admin') return redirect()->route('admin.login');
        try { $publication->review($key, (string) $request->input('decision'), $request->input('notes')); }
        catch (\Throwable $exception) { return back()->withErrors(['forecast' => $exception->getMessage()]); }
        return back()->with('status', 'Forecast review decision recorded.');
    }

    public function publishForecast(string $key, ForecastPublicationService $publication)
    {
        if (!session()->has('admin_user') || strtolower((string) session('admin_user.role')) !== 'admin') return redirect()->route('admin.login');
        try { $publication->publish($key); }
        catch (\Throwable $exception) { return back()->withErrors(['forecast' => $exception->getMessage()]); }
        return back()->with('status', 'Forecast published to the local release registry. Hosted Supabase delivery remains disabled until reviewed migration and release configuration are completed.');
    }

    public function withdrawForecast(Request $request, string $key, ForecastPublicationService $publication)
    {
        if (!session()->has('admin_user') || strtolower((string) session('admin_user.role')) !== 'admin') return redirect()->route('admin.login');
        try { $publication->withdraw($key, (string) $request->input('reason')); }
        catch (\Throwable $exception) { return back()->withErrors(['forecast' => $exception->getMessage()]); }
        return back()->with('status', 'Forecast withdrawn from the local release registry.');
    }

    private function datasetDefinitions(string $directory): array
    {
        // Kept as a compatibility shim for callers from older local tooling.
        return $this->forecastRegistry->all();

        /*
         * Historical inline definitions are retained below only as source
         * context for the migration. Runtime inventory comes from the registry.
         *
        $experimentalDirectory = $directory .
            '/experimental-december-2026';

        return [
            'july' => [
                'label' => 'July 2026 baseline',
                'metadata_path' => $directory .
                    '/citypulse_random_forest_metadata.json',
                'evaluation_path' => $directory .
                    '/CityPulse_random_forest_evaluation.csv',
                'confusion_path' => $directory .
                    '/CityPulse_random_forest_confusion_matrix.csv',
                'prediction_path' => $directory .
                    '/CityPulse_July_2026_barangay_risk_predictions.csv',
                'evaluation_format' => 'csv',
                'prediction_period' => '2026-07',
                'input_feature_period' => '2026-06',
                'forecast_horizon' => '1 month ahead',
                'model_identifier' => 'CityPulse Random Forest - July 2026 baseline',
                'experimental' => false,
                'dataset_type' => 'Baseline',
                'historical_data_cutoff' => '2026-06-30',
                'deployment_eligibility' => 'Baseline only; not approved for official barangay deployment',
                'geographic_validation_status' => 'UNVERIFIED — official PSGC and boundary mapping remains unresolved',
                'next_input_feature_period' => 'Not applicable to the one-month baseline',
                'next_prediction_period' => 'Not applicable to the one-month baseline',
                'next_forecast_readiness' => 'The six-month experimental pipeline requires a separate readiness check.',
            ],
            'december_2026' => [
                'label' => 'December 2026 experimental forecast',
                'metadata_path' => $experimentalDirectory .
                    '/six_month_evaluation.json',
                'evaluation_path' => $experimentalDirectory .
                    '/six_month_evaluation.json',
                'confusion_path' => $experimentalDirectory .
                    '/six_month_confusion_matrix.csv',
                'prediction_path' => $experimentalDirectory .
                    '/experimental_december_2026_predictions.csv',
                'evaluation_format' => 'json',
                'prediction_period' => '2026-12',
                'input_feature_period' => '2026-06',
                'forecast_horizon' => '6 months ahead',
                'model_identifier' => 'CityPulse-RF-six-month-experimental-202612',
                'experimental' => true,
                'dataset_type' => 'Experimental',
                'historical_data_cutoff' => '2026-06-30',
                'deployment_eligibility' => 'Not eligible — experimental forecast and unresolved official PSGC mapping',
                'geographic_validation_status' => 'UNVERIFIED — operational labels are not fully mapped to official boundaries',
                'next_input_feature_period' => '2026-07',
                'next_prediction_period' => '2027-01',
                'next_forecast_readiness' => 'Not ready — verified July 2026 crime inputs are unavailable.',
            ],
        ];
        */
    }

    private function datasetFilesAvailable(array $dataset): bool
    {
        $generatedResearch = ($dataset['dataset_type'] ?? '') === 'Generated research forecast';
        foreach ([
            'metadata_path',
            'prediction_path',
        ] as $key) {
            if (!is_file($dataset[$key]) || !is_readable($dataset[$key])) {
                return false;
            }
        }

        if (!$generatedResearch && $dataset['evaluation_format'] === 'json') {
            if ($this->readJson($dataset['evaluation_path']) === []) {
                return false;
            }
        } elseif (!$generatedResearch && $this->readCsv($dataset['evaluation_path']) === []) {
            return false;
        }

        if (!$generatedResearch && $this->readConfusionCsv($dataset['confusion_path']) === []) {
            return false;
        }

        return $this->forecastRegistry->artifactIsValid($dataset)
            && $this->predictionRowsAreValid(
                $this->readCsv($dataset['prediction_path']),
                $dataset
            );
    }

    private function predictionRowsAreValid(
        array $rows,
        array|string $dataset,
        ?bool $legacyExperimental = null,
        ?string $legacyModelIdentifier = null,
    ): bool {
        if (is_string($dataset)) {
            $dataset = [
                'prediction_period' => $dataset,
                'geographic_area_count' => 80,
                'experimental' => $legacyExperimental ?? false,
                'input_feature_period' => '2026-06',
                'model_identifier' => $legacyModelIdentifier,
            ];
        }

        $expectedMonth = (string) $dataset['prediction_period'];
        $expectedAreaCount = (int) $dataset['geographic_area_count'];

        if ($rows === [] || count($rows) !== $expectedAreaCount) {
            return false;
        }

        $months = [];
        $barangays = [];

        foreach ($rows as $row) {
            $month = trim((string) ($row['prediction_for_month'] ?? ''));
            $risk = ucfirst(strtolower(trim(
                (string) ($row['predicted_risk_level'] ?? '')
            )));

            if (
                trim((string) ($row['barangay'] ?? '')) === '' ||
                $month !== $expectedMonth ||
                !in_array($risk, ['Low', 'Medium', 'High'], true)
            ) {
                return false;
            }

            if (($dataset['experimental'] ?? false) && (
                ($row['input_feature_month'] ?? '') !== $dataset['input_feature_period'] ||
                ($row['model_id'] ?? '') !== $dataset['model_identifier'] ||
                filter_var($row['experimental'] ?? false, FILTER_VALIDATE_BOOLEAN) !== true
            )) {
                return false;
            }

            $probabilityColumns = array_values(array_filter(
                array_keys($row),
                static fn (string $key): bool => str_starts_with($key, 'prob_')
            ));

            foreach ($probabilityColumns as $column) {
                if (! is_numeric($row[$column]) || (float) $row[$column] < 0 || (float) $row[$column] > 1) {
                    return false;
                }
            }

            if ($probabilityColumns !== [] && abs(array_sum(array_map(
                static fn (string $column): float => (float) $row[$column],
                $probabilityColumns
            )) - 1.0) > 0.01) {
                return false;
            }

            $months[$month] = true;
            $barangays[trim((string) $row['barangay'])] = true;
        }

        if (count($months) !== 1 || count($barangays) !== $expectedAreaCount) {
            return false;
        }

        if (isset($dataset['geographic_area_labels'])) {
            $expectedLabels = array_values(array_unique(array_map(
                static fn ($label) => trim((string) $label),
                $dataset['geographic_area_labels']
            )));
            $actualLabels = array_keys($barangays);
            sort($expectedLabels);
            sort($actualLabels);
            return $expectedLabels === $actualLabels;
        }

        return true;
    }

    private function readJson(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            return [];
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            return [];
        }

        $decoded = json_decode($contents, true);

        return json_last_error() === JSON_ERROR_NONE &&
            is_array($decoded)
            ? $decoded
            : [];
    }

    private function evaluationRowsFromJson(array $payload): array
    {
        $rows = [];

        foreach (($payload['metrics']['per_class'] ?? []) as $class => $values) {
            if (!in_array($class, ['Low', 'Medium', 'High'], true)) {
                continue;
            }

            $rows[] = [
                'class' => $class,
                'precision' => $this->toNumber($values['precision'] ?? null),
                'recall' => $this->toNumber($values['recall'] ?? null),
                'f1_score' => $this->toNumber($values['f1-score'] ?? null),
                'support' => $this->toNumber($values['support'] ?? null),
            ];
        }

        return $rows;
    }

    private function readConfusionCsv(string $path): array
    {
        $rows = $this->readCsv($path);

        foreach ($rows as &$row) {
            if (
                ($row['actual_class'] ?? '') === '' &&
                isset($row[''])
            ) {
                $row['actual_class'] = $row[''];
            }
        }

        unset($row);

        return $rows;
    }

    /*
    |--------------------------------------------------------------------------
    | Find Latest Valid Prediction Export
    |--------------------------------------------------------------------------
    */

    private function findLatestPredictionExport(string $directory): array
    {
        $paths = glob(
            $directory . '/*_barangay_risk_predictions.csv'
        );

        if ($paths === false) {
            return [null, []];
        }

        $latestPath = null;
        $latestMonth = null;
        $latestRows = [];

        foreach ($paths as $path) {
            $rows = $this->readCsv($path);

            if ($rows === []) {
                continue;
            }

            $months = [];

            foreach ($rows as $row) {
                $month = trim(
                    (string) ($row['prediction_for_month'] ?? '')
                );

                $risk = ucfirst(strtolower(trim(
                    (string) ($row['predicted_risk_level'] ?? '')
                )));

                if (
                    $month === '' ||
                    !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ||
                    !in_array($risk, ['Low', 'Medium', 'High'], true)
                ) {
                    $months = [];
                    break;
                }

                $months[$month] = true;
            }

            if (count($months) !== 1) {
                continue;
            }

            $month = array_key_first($months);

            if ($latestMonth === null || $month > $latestMonth) {
                $latestPath = $path;
                $latestMonth = $month;
                $latestRows = $rows;
            }
        }

        return [$latestPath, $latestRows];
    }

    /*
    |--------------------------------------------------------------------------
    | Read CSV File
    |--------------------------------------------------------------------------
    */

    private function readCsv(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            return [];
        }

        $handle = fopen($path, 'r');

        if ($handle === false) {
            return [];
        }

        try {
            $headers = fgetcsv($handle);

            if ($headers === false) {
                return [];
            }

            $headers = array_map(
                function ($header, $index) {
                    $header = trim(
                        (string) $header,
                        "\xEF\xBB\xBF \t\n\r\0\x0B"
                    );

                    if ($index === 0 && $header === '') {
                        return 'actual_class';
                    }

                    return $header;
                },
                $headers,
                array_keys($headers)
            );

            $results = [];

            while (($values = fgetcsv($handle)) !== false) {
                if (count($values) !== count($headers)) {
                    continue;
                }

                $row = array_combine($headers, $values);

                if ($row !== false) {
                    $results[] = $row;
                }
            }

            return $results;

        } catch (\Throwable $exception) {
            Log::warning(
                'Predictive Analytics CSV reading failed.',
                [
                    'file' => basename($path),
                    'message' => $exception->getMessage(),
                ]
            );

            return [];

        } finally {
            fclose($handle);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Convert CSV Numeric Values
    |--------------------------------------------------------------------------
    */

    private function toNumber($value): ?float
    {
        if (
            $value === null ||
            $value === '' ||
            !is_numeric($value)
        ) {
            return null;
        }

        $number = (float) $value;

        return is_finite($number) ? $number : null;
    }
}

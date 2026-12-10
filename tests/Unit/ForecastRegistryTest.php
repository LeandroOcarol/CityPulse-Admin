<?php

namespace Tests\Unit;

use App\Services\ForecastRegistry;
use Tests\TestCase;

class ForecastRegistryTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'citypulse-registry-' . bin2hex(random_bytes(5));
        mkdir($this->directory, 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->directory)) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ($iterator as $item) {
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }

            rmdir($this->directory);
        }

        parent::tearDown();
    }

    public function test_synthetic_inventories_scale_without_controller_entries(): void
    {
        foreach ([2, 6, 12, 24] as $count) {
            $registryPath = $this->writeInventory($count);
            $registry = new ForecastRegistry($registryPath, $this->directory);

            $this->assertCount($count, $registry->all());
        }
    }

    public function test_project_registry_contains_the_preserved_forecasts(): void
    {
        $registry = new ForecastRegistry();

        $this->assertSame(['july'], array_keys($registry->all()));
    }

    public function test_invalid_hash_and_path_are_excluded_from_inventory(): void
    {
        $registryPath = $this->writeInventory(2);
        $payload = json_decode((string) file_get_contents($registryPath), true);
        $payload['datasets']['forecast-01']['artifact_sha256'] = str_repeat('0', 64);
        $payload['datasets']['forecast-02']['prediction_path'] = '../outside.csv';
        file_put_contents($registryPath, json_encode($payload, JSON_PRETTY_PRINT));

        $registry = new ForecastRegistry($registryPath, $this->directory);

        $this->assertCount(1, $registry->all());
        $this->assertFalse($registry->artifactIsValid($registry->all()['forecast-01'] ?? []));
    }

    public function test_operational_availability_requires_explicit_current_approval_and_validation(): void
    {
        $registryPath = $this->writeInventory(1);
        $registry = new ForecastRegistry($registryPath, $this->directory);
        $dataset = $registry->all()['forecast-01'];
        $dataset = array_merge($dataset, [
            'approval_status' => 'APPROVED',
            'predictive_validation_status' => 'VERIFIED',
            'geographic_validation_status' => 'VERIFIED',
            'deployment_eligibility' => 'APPROVED',
            'experimental' => false,
        ]);

        $this->assertTrue($registry->operationalAvailability($dataset, '2026-07')['available']);

        foreach ([
            ['prediction_period' => '2026-08'],
            ['approval_status' => 'PENDING'],
            ['geographic_validation_status' => 'UNVERIFIED'],
            ['predictive_validation_status' => 'NOT VERIFIED'],
            ['deployment_eligibility' => 'Not eligible'],
            ['approval_status' => null],
        ] as $change) {
            $candidate = array_merge($dataset, $change);
            $this->assertFalse(
                $registry->operationalAvailability($candidate, '2026-07')['available']
            );
        }

        $missingMetadata = $dataset;
        unset($missingMetadata['approval_status']);
        $this->assertFalse(
            $registry->operationalAvailability($missingMetadata, '2026-07')['available']
        );

        $experimental = array_merge($dataset, ['experimental' => true]);
        $this->assertFalse(
            $registry->operationalAvailability($experimental, '2026-07')['available']
        );
    }

    /** @return string */
    private function writeInventory(int $count): string
    {
        $prediction = "barangay,prediction_for_month,predicted_risk_level,prob_low,prob_medium,prob_high\n" .
            "AREA-01,2026-07,Low,1,0,0\n";
        $predictionPath = $this->directory . DIRECTORY_SEPARATOR . 'predictions.csv';
        file_put_contents($predictionPath, $prediction);

        foreach (['metadata.json', 'evaluation.csv', 'confusion.csv'] as $filename) {
            file_put_contents($this->directory . DIRECTORY_SEPARATOR . $filename, '{}');
        }

        $hash = hash_file('sha256', $predictionPath);
        $datasets = [];

        for ($i = 1; $i <= $count; $i++) {
            $key = sprintf('forecast-%02d', $i);
            $datasets[$key] = [
                'label' => 'Synthetic forecast ' . $i,
                'metadata_path' => 'metadata.json',
                'evaluation_path' => 'evaluation.csv',
                'confusion_path' => 'confusion.csv',
                'prediction_path' => 'predictions.csv',
                'evaluation_format' => 'csv',
                'prediction_period' => '2026-07',
                'input_feature_period' => '2026-06',
                'forecast_horizon' => '1 month ahead',
                'forecast_horizon_months' => 1,
                'model_identifier' => 'synthetic-' . $i,
                'experimental' => false,
                'input_mode' => 'operational',
                'dataset_type' => 'Synthetic',
                'historical_data_cutoff' => '2026-06-30',
                'deployment_eligibility' => 'Not eligible',
                'geographic_validation_status' => 'Synthetic only',
                'geographic_area_count' => 1,
                'geographic_area_labels' => ['AREA-01'],
                'functional_verification_status' => 'NOT VERIFIED',
                'predictive_validation_status' => 'NOT VERIFIED',
                'generation_timestamp' => null,
                'artifact_sha256' => $hash,
                'evidence_fingerprint' => str_repeat('a', 64),
                'geographic_mapping_version' => 'synthetic-v1',
                'training_artifact_path' => 'predictions.csv',
                'candidate_artifact_path' => 'predictions.csv',
                'model_artifact_path' => 'predictions.csv',
                'forecast_artifact_path' => 'predictions.csv',
                'evaluation_artifact_path' => 'predictions.csv',
                'confusion_artifact_path' => 'predictions.csv',
                'training_artifact_sha256' => $hash,
                'candidate_artifact_sha256' => $hash,
                'model_artifact_sha256' => $hash,
                'forecast_artifact_sha256' => $hash,
                'evaluation_artifact_sha256' => $hash,
                'confusion_artifact_sha256' => $hash,
                'next_input_feature_period' => null,
                'next_prediction_period' => null,
                'next_forecast_readiness' => null,
            ];
        }

        $registryPath = $this->directory . DIRECTORY_SEPARATOR . 'registry.json';
        file_put_contents($registryPath, json_encode(['schema_version' => 1, 'datasets' => $datasets], JSON_PRETTY_PRINT));

        return $registryPath;
    }
}

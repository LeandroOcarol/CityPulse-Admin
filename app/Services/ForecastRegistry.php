<?php

namespace App\Services;

use RuntimeException;

/**
 * Reads the trusted, data-only forecast registry.
 *
 * The registry is intentionally separate from controller code. It contains
 * references to already-private artifacts, never executable model uploads.
 */
class ForecastRegistry
{
    private const REGISTRY_PATH = 'resources/data/forecast-registry.json';
    private const ARTIFACT_ROOT = 'app/private/predictive-analytics';

    public function __construct(
        private readonly ?string $registryPath = null,
        private readonly ?string $storageRoot = null,
    ) {
    }

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        $path = $this->registryPath ?? base_path(self::REGISTRY_PATH);

        if (! is_file($path) || ! is_readable($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded) || ! is_array($decoded['datasets'] ?? null)) {
            return [];
        }

        $datasets = [];

        foreach ($decoded['datasets'] as $key => $definition) {
            if (! is_string($key) || ! is_array($definition)) {
                continue;
            }

            $normalized = $this->normalize($key, $definition);

            if ($normalized !== null) {
                $datasets[$key] = $normalized;
            }
        }

        return $datasets;
    }

    public function artifactIsValid(array $dataset): bool
    {
        $path = $dataset['prediction_path'] ?? null;
        $expectedHash = strtolower((string) ($dataset['artifact_sha256'] ?? ''));

        if (! is_string($path) || ! is_file($path) || $expectedHash === '') {
            return false;
        }

        return hash_file('sha256', $path) === $expectedHash;
    }

    /**
     * Determine whether a registered dataset may be presented as operational.
     *
     * Research artifacts remain available through all(); this gate deliberately
     * requires explicit release metadata and never infers approval from a file
     * being present or functionally reproducible.
     *
     * @return array{available: bool, reason: string|null}
     */
    public function operationalAvailability(
        array $dataset,
        ?string $currentPeriod = null,
    ): array {
        foreach ([
            'metadata_path',
            'evaluation_path',
            'confusion_path',
            'prediction_path',
            'artifact_sha256',
        ] as $field) {
            if (! array_key_exists($field, $dataset) || trim((string) $dataset[$field]) === '') {
                return [
                    'available' => false,
                    'reason' => 'Required forecast artifact metadata is missing.',
                ];
            }
        }

        foreach (['metadata_path', 'evaluation_path', 'confusion_path', 'prediction_path'] as $field) {
            if (! is_file((string) $dataset[$field]) || ! is_readable((string) $dataset[$field])) {
                return [
                    'available' => false,
                    'reason' => 'Required forecast artifacts are missing or unavailable.',
                ];
            }
        }

        if (! $this->artifactIsValid($dataset)) {
            return [
                'available' => false,
                'reason' => 'Forecast artifact integrity could not be verified.',
            ];
        }

        if (($dataset['experimental'] ?? false) === true) {
            return [
                'available' => false,
                'reason' => 'Experimental forecasts are restricted to administrator research.',
            ];
        }

        foreach ([
            'approval_status',
            'predictive_validation_status',
            'geographic_validation_status',
            'deployment_eligibility',
            'prediction_period',
            'historical_data_cutoff',
        ] as $field) {
            if (! array_key_exists($field, $dataset) || trim((string) $dataset[$field]) === '') {
                return [
                    'available' => false,
                    'reason' => 'Required forecast eligibility metadata is missing.',
                ];
            }
        }

        $currentPeriod ??= now()->format('Y-m');
        if (
            ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $dataset['prediction_period'])
            || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])-\d{2}$/', (string) $dataset['historical_data_cutoff'])
            || (string) $dataset['prediction_period'] !== $currentPeriod
        ) {
            return [
                'available' => false,
                'reason' => 'No forecast is valid for the current forecast period.',
            ];
        }

        if (strtoupper((string) $dataset['approval_status']) !== 'APPROVED') {
            return [
                'available' => false,
                'reason' => 'Forecast approval has not been verified.',
            ];
        }

        if (strtoupper((string) $dataset['predictive_validation_status']) !== 'VERIFIED') {
            return [
                'available' => false,
                'reason' => 'Predictive validation is not verified.',
            ];
        }

        if (strtoupper((string) $dataset['geographic_validation_status']) !== 'VERIFIED') {
            return [
                'available' => false,
                'reason' => 'Geographic mapping is not verified.',
            ];
        }

        if (strtoupper((string) $dataset['deployment_eligibility']) !== 'APPROVED') {
            return [
                'available' => false,
                'reason' => 'Deployment eligibility has not been approved.',
            ];
        }

        return ['available' => true, 'reason' => null];
    }

    private function normalize(string $key, array $definition): ?array
    {
        $required = [
            'label', 'metadata_path', 'evaluation_path', 'confusion_path',
            'prediction_path', 'evaluation_format', 'prediction_period',
            'input_feature_period', 'forecast_horizon', 'forecast_horizon_months',
            'model_identifier', 'experimental', 'dataset_type',
            'historical_data_cutoff', 'deployment_eligibility',
            'geographic_validation_status', 'geographic_area_count',
            'artifact_sha256',
            'geographic_area_labels',
        ];

        foreach ($required as $field) {
            if (! array_key_exists($field, $definition)) {
                return null;
            }
        }

        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $definition['prediction_period'])) {
            return null;
        }

        if (! preg_match('/^\d{4}-\d{2}$/', (string) $definition['input_feature_period'])) {
            return null;
        }

        if (! is_int($definition['geographic_area_count']) || $definition['geographic_area_count'] < 1) {
            return null;
        }

        $labels = array_values(array_unique(array_filter(array_map(
            static fn ($label) => trim((string) $label),
            is_array($definition['geographic_area_labels']) ? $definition['geographic_area_labels'] : []
        ))));
        if (count($labels) !== $definition['geographic_area_count']) {
            return null;
        }

        $root = realpath($this->storageRoot ?? storage_path(self::ARTIFACT_ROOT));

        if ($root === false) {
            return null;
        }

        $normalized = $definition;
        $normalized['key'] = $key;
        $normalized['geographic_area_labels'] = $labels;

        foreach (['metadata_path', 'evaluation_path', 'confusion_path', 'prediction_path'] as $field) {
            $resolved = $this->resolveArtifactPath($root, (string) $definition[$field]);

            if ($resolved === null) {
                return null;
            }

            $normalized[$field] = $resolved;
        }

        return $normalized;
    }

    private function resolveArtifactPath(string $root, string $relativePath): ?string
    {
        if ($relativePath === '' || str_contains($relativePath, '..')) {
            return null;
        }

        $candidate = realpath($root . DIRECTORY_SEPARATOR . ltrim($relativePath, '/\\'));

        if ($candidate === false || ! is_file($candidate) || ! is_readable($candidate)) {
            return null;
        }

        $rootPrefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

        if (! str_starts_with($candidate, $rootPrefix)) {
            return null;
        }

        if (! in_array(strtolower(pathinfo($candidate, PATHINFO_EXTENSION)), ['csv', 'json'], true)) {
            throw new RuntimeException('Forecast registry references a non-data artifact.');
        }

        return $candidate;
    }
}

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

            // Discontinued experimental runs remain in the source registry for
            // provenance, but never enter active selection or delivery paths.
            if (($definition['archived'] ?? false) === true) {
                continue;
            }

            $normalized = $this->normalize($key, $definition);

            if ($normalized !== null) {
                $datasets[$key] = $normalized;
            }
        }

        $generatedPath = storage_path('app/private/predictive-analytics/monthly-runs/registry.json');
        if (is_file($generatedPath) && is_readable($generatedPath)) {
            $lock = fopen($generatedPath . '.lock', 'c');
            if ($lock !== false && flock($lock, LOCK_SH)) {
                try {
                    $generated = json_decode((string) file_get_contents($generatedPath), true);
                    foreach (($generated['datasets'] ?? []) as $key => $definition) {
                        if (is_string($key) && is_array($definition)) {
                            if (($definition['archived'] ?? false) === true) continue;
                            $normalized = $this->normalize($key, $definition);
                            if ($normalized !== null) $datasets[$key] = $normalized;
                        }
                    }
                } finally { flock($lock, LOCK_UN); fclose($lock); }
            } elseif (is_resource($lock)) fclose($lock);
        }

        return $datasets;
    }

    public function registerGenerated(string $key, array $definition): void
    {
        $path = storage_path('app/private/predictive-analytics/monthly-runs/registry.json');
        if (!is_dir(dirname($path))) mkdir(dirname($path), 0775, true);
        $lock = fopen($path . '.lock', 'c');
        if ($lock === false || ! flock($lock, LOCK_EX)) {
            if (is_resource($lock)) fclose($lock);
            throw new RuntimeException('Forecast registry is temporarily unavailable.');
        }
        try {
            $registry = is_file($path) ? json_decode((string) file_get_contents($path), true) : [];
            if (!is_array($registry)) $registry = [];
            $registry['schema_version'] = 1;
            $registry['datasets'] ??= [];
            foreach (['metadata_path', 'evaluation_path', 'confusion_path', 'prediction_path', 'baseline_artifact_path'] as $field) {
                if (isset($definition[$field])) $definition[$field] = $this->relativeArtifactPath((string) $definition[$field]);
            }
            $registry['datasets'][$key] = $definition;
            $temporary = $path . '.tmp.' . bin2hex(random_bytes(8));
            if (file_put_contents($temporary, json_encode($registry, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) === false || ! rename($temporary, $path)) {
                @unlink($temporary ?? '');
                throw new RuntimeException('Forecast registry could not be updated atomically.');
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function relativeArtifactPath(string $path): string
    {
        $root = rtrim(storage_path(self::ARTIFACT_ROOT), '\\/') . DIRECTORY_SEPARATOR;
        return str_starts_with($path, $root) ? substr($path, strlen($root)) : $path;
    }

    public function updateGenerated(string $key, array $definition): void
    {
        $path = storage_path('app/private/predictive-analytics/monthly-runs/registry.json');
        $lock = fopen($path . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) throw new RuntimeException('Forecast registry is temporarily unavailable.');
        try {
            if (!is_file($path)) throw new RuntimeException('Generated forecast registry is unavailable.');
            $registry = json_decode((string) file_get_contents($path), true);
            if (!is_array($registry) || !isset($registry['datasets'][$key])) throw new RuntimeException('Generated forecast version was not found.');
            $registry['datasets'][$key] = $definition;
            $tmp = $path . '.tmp.' . bin2hex(random_bytes(8));
            if (file_put_contents($tmp, json_encode($registry, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) === false || !rename($tmp, $path)) throw new RuntimeException('Forecast registry could not be updated atomically.');
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    public function artifactIsValid(array $dataset): bool
    {
        $path = $dataset['prediction_path'] ?? null;
        $expectedHash = strtolower((string) ($dataset['artifact_sha256'] ?? ''));

        $root = realpath($this->storageRoot ?? storage_path(self::ARTIFACT_ROOT));
        $resolved = is_string($path) && $root !== false ? $this->resolveArtifactPath($root, $path) : null;
        if ($resolved === null || ! preg_match('/^[0-9a-f]{64}$/', $expectedHash)) {
            return false;
        }

        return hash_equals($expectedHash, strtolower((string) hash_file('sha256', $resolved)));
    }

    /** Validate every recorded private artifact for an operational run. */
    public function operationalArtifactsAreValid(array $dataset): bool
    {
        $fields = [
            'training_artifact_path' => 'training_artifact_sha256',
            'candidate_artifact_path' => 'candidate_artifact_sha256',
            'model_artifact_path' => 'model_artifact_sha256',
            'forecast_artifact_path' => 'forecast_artifact_sha256',
            'evaluation_artifact_path' => 'evaluation_artifact_sha256',
            'confusion_artifact_path' => 'confusion_artifact_sha256',
        ];
        if (array_key_exists('baseline_artifact_path', $dataset)) $fields['baseline_artifact_path'] = 'baseline_artifact_sha256';
        if (array_key_exists('prediction_csv_sha256', $dataset)) $fields['prediction_path'] = 'prediction_csv_sha256';
        $root = realpath($this->storageRoot ?? storage_path(self::ARTIFACT_ROOT));
        if ($root === false) return false;
        foreach ($fields as $pathField => $hashField) {
            $path = (string) ($dataset[$pathField] ?? '');
            $expected = strtolower((string) ($dataset[$hashField] ?? ''));
            if ($path === '' || !preg_match('/^[0-9a-f]{64}$/', $expected)) return false;
            $resolved = realpath($path) ?: realpath($root.DIRECTORY_SEPARATOR.ltrim($path, '/\\'));
            if ($resolved === false || !is_file($resolved) || !is_readable($resolved) || !str_starts_with($resolved, rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) return false;
            if (!hash_equals($expected, strtolower((string) hash_file('sha256', $resolved)))) return false;
        }
        return true;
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

        if (($dataset['input_mode'] ?? null) !== 'operational' || !array_key_exists('experimental', $dataset) || !is_bool($dataset['experimental'])) {
            return ['available' => false, 'reason' => 'Operational source and experimental status must be explicit.'];
        }
        if (!$this->operationalArtifactsAreValid($dataset)) {
            return ['available' => false, 'reason' => 'One or more forecast artifacts are missing, modified, or outside private storage.'];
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

        $candidate = realpath($relativePath) ?: realpath($root . DIRECTORY_SEPARATOR . ltrim($relativePath, '/\\'));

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

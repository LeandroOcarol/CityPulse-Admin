<?php

namespace App\Services;

final class CrimeHeatmapPresentation
{
    public const NORMALIZATION_MAX_WEIGHT = 200;

    public const LOW_COLOR = '#4CAF70';

    public const MODERATE_COLOR = '#F2B744';

    public const HIGH_COLOR = '#DC5144';

    public const CIRCLE_RADIUS_METERS = 150;

    public const CLASSIFICATION_OPACITY = [
        'Lower concentration' => 0.08,
        'Moderate concentration' => 0.20,
        'High concentration' => 0.30,
    ];

    public const CLASSIFICATION_Z_INDEX = [
        'Lower concentration' => 1,
        'Moderate concentration' => 2,
        'High concentration' => 3,
    ];

    public static function normalizeCells(array $cells): array
    {
        return array_values(array_map(
            static function (array $cell): array {
                $weight = max(0, (int) ($cell['incident_count'] ?? 0));

                return array_merge($cell, [
                    'incident_count' => $weight,
                    'normalized_intensity' => min(
                        1,
                        $weight / self::NORMALIZATION_MAX_WEIGHT
                    ),
                ]);
            },
            $cells
        ));
    }

    public static function sanitizeCells(array $rows): array
    {
        $cells = [];

        foreach ($rows as $row) {
            $row = (array) $row;

            if (!self::isFiniteNumber($row['grid_x'] ?? null)
                || !self::isFiniteNumber($row['grid_y'] ?? null)
                || !self::isFiniteNumber($row['latitude'] ?? null)
                || !self::isFiniteNumber($row['longitude'] ?? null)
                || !self::isFiniteNumber($row['incident_count'] ?? null)
                || !is_string($row['period_start'] ?? null)
                || $row['period_start'] === ''
                || !is_string($row['period_end'] ?? null)
                || $row['period_end'] === '') {
                continue;
            }

            $cells[] = [
                'grid_x' => (int) $row['grid_x'],
                'grid_y' => (int) $row['grid_y'],
                'latitude' => (float) $row['latitude'],
                'longitude' => (float) $row['longitude'],
                'incident_count' => max(0, (int) $row['incident_count']),
                'period_start' => $row['period_start'],
                'period_end' => $row['period_end'],
            ];
        }

        return $cells;
    }

    public static function classificationForWeight(int $weight): array
    {
        $ratio = min(
            1,
            max(0, $weight) / self::NORMALIZATION_MAX_WEIGHT
        );

        if ($ratio >= 0.75) {
            return ['label' => 'High concentration', 'color' => self::HIGH_COLOR];
        }

        if ($ratio >= 0.40) {
            return ['label' => 'Moderate concentration', 'color' => self::MODERATE_COLOR];
        }

        return ['label' => 'Lower concentration', 'color' => self::LOW_COLOR];
    }

    public static function circleStyleForWeight(int $weight): array
    {
        $classification = self::classificationForWeight($weight);
        $label = $classification['label'];

        return array_merge($classification, [
            'radius_meters' => self::CIRCLE_RADIUS_METERS,
            'fill_opacity' => self::CLASSIFICATION_OPACITY[$label],
            'z_index' => self::CLASSIFICATION_Z_INDEX[$label],
        ]);
    }

    private static function isFiniteNumber(mixed $value): bool
    {
        return is_numeric($value) && is_finite((float) $value);
    }
}

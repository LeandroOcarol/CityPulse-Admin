<?php

namespace Tests\Unit;

use App\Services\CrimeHeatmapPresentation;
use PHPUnit\Framework\TestCase;

class CrimeHeatmapPresentationTest extends TestCase
{
    public function test_normalization_uses_stable_verified_maximum(): void
    {
        $cells = CrimeHeatmapPresentation::normalizeCells([
            $this->cell(5, 1, 1),
            $this->cell(200, 2, 2),
            $this->cell(250, 3, 3),
        ]);

        self::assertSame(0.025, $cells[0]['normalized_intensity']);
        self::assertEquals(1.0, $cells[1]['normalized_intensity']);
        self::assertEquals(1.0, $cells[2]['normalized_intensity']);
    }

    public function test_invalid_rows_are_not_rendered(): void
    {
        $cells = CrimeHeatmapPresentation::sanitizeCells([
            $this->cell(5, 1, 1),
            ['grid_x' => 'bad', 'grid_y' => 2],
            array_merge($this->cell(10, 3, 3), ['period_end' => null]),
        ]);

        self::assertCount(1, $cells);
        self::assertSame(5, $cells[0]['incident_count']);
    }

    public function test_concentration_classifications_use_the_verified_maximum(): void
    {
        self::assertSame(
            'Lower concentration',
            CrimeHeatmapPresentation::classificationForWeight(5)['label']
        );
        self::assertSame(
            'Moderate concentration',
            CrimeHeatmapPresentation::classificationForWeight(80)['label']
        );
        self::assertSame(
            'High concentration',
            CrimeHeatmapPresentation::classificationForWeight(150)['label']
        );
    }

    public function test_circular_renderer_uses_one_fixed_radius_and_classification_priority(): void
    {
        self::assertSame(
            150,
            CrimeHeatmapPresentation::circleStyleForWeight(5)['radius_meters']
        );
        self::assertSame(
            0.08,
            CrimeHeatmapPresentation::circleStyleForWeight(5)['fill_opacity']
        );
        self::assertSame(
            2,
            CrimeHeatmapPresentation::circleStyleForWeight(80)['z_index']
        );
        self::assertSame(
            0.30,
            CrimeHeatmapPresentation::circleStyleForWeight(150)['fill_opacity']
        );
        self::assertSame(
            3,
            CrimeHeatmapPresentation::circleStyleForWeight(150)['z_index']
        );
    }

    private function cell(int $weight, int $gridX, int $gridY): array
    {
        return [
            'grid_x' => $gridX,
            'grid_y' => $gridY,
            'latitude' => 10.3,
            'longitude' => 123.88,
            'incident_count' => $weight,
            'period_start' => '2025-01-01',
            'period_end' => '2026-06-30',
        ];
    }
}

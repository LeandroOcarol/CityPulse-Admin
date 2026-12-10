<?php

namespace Tests\Unit;

use Tests\TestCase;

class TouristDensityVisualizationTest extends TestCase
{
    private function mapTemplate(): string
    {
        return file_get_contents(
            resource_path('views/admin/tourist-density-map/index.blade.php')
        );
    }

    public function test_density_renderer_uses_stable_sqrt_scaled_circles_and_labels(): void
    {
        $template = $this->mapTemplate();

        self::assertStringContainsString('function densityRadiusMeters(count)', $template);
        self::assertStringContainsString('100 * Math.sqrt(safeCount)', $template);
        self::assertStringContainsString('DENSITY_MIN_RADIUS_METERS = 200', $template);
        self::assertStringContainsString('DENSITY_MAX_RADIUS_METERS = 1000', $template);
        self::assertStringContainsString('new Circle({', $template);
        self::assertStringContainsString('new AdvancedMarkerElement({', $template);
        self::assertStringNotContainsString('new Rectangle({', $template);
    }

    public function test_density_renderer_uses_aggregate_payload_only(): void
    {
        $template = $this->mapTemplate();

        self::assertStringContainsString('area.latitude', $template);
        self::assertStringContainsString('area.longitude', $template);
        self::assertStringContainsString('area.tourist_count', $template);
        self::assertStringNotContainsString('user_id', substr($template, strpos($template, '@push(\'scripts\')')));
        self::assertStringNotContainsString('updated_at', substr($template, strpos($template, '@push(\'scripts\')')));
    }
}

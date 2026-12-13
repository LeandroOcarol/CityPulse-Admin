<?php

namespace Tests\Feature;

use Tests\TestCase;

class SafetyHeatMapPresentationTest extends TestCase
{
    private function render(array $overrides = []): string
    {
        return view('admin.safety-heat-map.index', array_merge([
            'cells' => [],
            'dataStatus' => 'available',
            'dataError' => null,
            'summary' => [],
            'heatmapMetrics' => [
                'mapped_count' => 6041,
                'mapped_areas' => 368,
                'high_concentration_cells' => 2,
                'monthly_average' => null,
            ],
            'mappedCountLabel' => 'Total Incident Weight',
            'historicalPeriod' => 'Jan 1, 2025 – Jun 30, 2026',
            'mapPeriod' => 'Jan 1, 2025 – Jun 30, 2026',
            'coverageLabel' => 'Legacy historical aggregate',
            'dataSourceLabel' => 'Published historical aggregate',
            'verifiedReportingCoverage' => 'Unavailable',
            'analysisType' => 'Historical concentration',
            'period' => 'all',
            'timeframeMetadata' => [],
            'timeframeOptions' => [
                'all' => 'All Historical Data',
                'latest_complete_month' => 'Latest Complete Month',
                'last_3_complete_months' => 'Last 3 Complete Months',
                'last_6_complete_months' => 'Last 6 Complete Months',
            ],
        ], $overrides))->render();
    }

    public function test_legacy_map_can_show_mapped_metrics_without_verified_reporting_coverage(): void
    {
        $html = $this->render();

        self::assertStringContainsString('Total Incident Weight', $html);
        self::assertStringContainsString('6,041', $html);
        self::assertStringContainsString('Mapped Grid Cells', $html);
        self::assertStringContainsString('368', $html);
        self::assertStringContainsString('High Concentration Cells', $html);
        self::assertStringContainsString('>2<', $html);
        self::assertStringContainsString('Verified Reporting Coverage', $html);
        self::assertStringContainsString('Unavailable', $html);
        self::assertStringNotContainsString('Monthly Average', $html);
        self::assertStringNotContainsString('Published cell weight', $html);
        self::assertStringNotContainsString('Eligible grid cells', $html);
        self::assertStringNotContainsString('Verified complete coverage required', $html);
        self::assertStringNotContainsString('Coverage Status', $html);
        self::assertStringNotContainsString('safety-period-tag', $html);
        self::assertStringNotContainsString('safety-map-notice', $html);
        self::assertStringNotContainsString('Visualization Note', $html);
        self::assertStringNotContainsString('public.crime_heatmap_mobile', $html);
        self::assertLessThan(strpos($html, 'safety-map-period-selector'), strpos($html, 'safety-map-summary'));
        self::assertLessThan(strpos($html, 'safety-map-layout'), strpos($html, 'safety-map-period-selector'));
    }

    public function test_temporal_unavailable_state_does_not_use_legacy_map_metrics(): void
    {
        $html = $this->render([
            'cells' => [],
            'dataStatus' => 'unavailable',
            'dataError' => 'Verified reporting coverage is unavailable.',
            'heatmapMetrics' => ['mapped_count' => null, 'mapped_areas' => null, 'high_concentration_cells' => null, 'monthly_average' => null],
            'mappedCountLabel' => 'Total Mapped Crimes',
            'historicalPeriod' => 'Unavailable',
            'coverageLabel' => 'Unavailable',
            'dataSourceLabel' => 'Verified temporal publication',
            'verifiedReportingCoverage' => 'Unavailable',
            'period' => 'latest_complete_month',
        ]);

        self::assertStringContainsString('Total Mapped Crimes', $html);
        self::assertGreaterThanOrEqual(3, substr_count($html, 'Unavailable'));
        self::assertStringNotContainsString('6,041', $html);
        self::assertStringNotContainsString('Jan 1, 2025 – Jun 30, 2026', $html);
    }
}

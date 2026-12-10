<?php

namespace Tests\Unit;

use App\Services\MonthlyPredictiveAnalyticsService;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class MonthlyPredictiveAnalyticsServiceTest extends TestCase
{
    public function test_verified_research_features_generate_a_research_only_monthly_forecast(): void
    {
        $runDirectory = storage_path('framework/testing/monthly-predictive-'.uniqid());
        $registryPath = storage_path('app/private/predictive-analytics/monthly-runs/registry.json');
        config([
            'predictive_analytics.run_directory' => $runDirectory,
            'predictive_analytics.python_executable' => base_path('.venv/Scripts/python.exe'),
            'predictive_analytics.forecast_script' => base_path('scripts/generate_monthly_forecast.py'),
        ]);

        $result = app(MonthlyPredictiveAnalyticsService::class)->generate();

        $this->assertSame('2026-07', $result['metadata']['target_month']);
        $this->assertCount(80, $result['metadata']['predictions']);
        $this->assertSame('RESEARCH_ONLY', $result['definition']['deployment_eligibility']);
        $this->assertFileExists($runDirectory.'/'.$result['run_id'].'/monthly_predictions.csv');

        File::deleteDirectory($runDirectory);
        if (is_file($registryPath)) @unlink($registryPath);
    }
}

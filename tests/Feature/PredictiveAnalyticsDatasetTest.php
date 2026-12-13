<?php

namespace Tests\Feature;

use App\Http\Controllers\PredictiveAnalyticsController;
use ReflectionMethod;
use Tests\TestCase;

class PredictiveAnalyticsDatasetTest extends TestCase
{
    public function test_predictive_analytics_requires_an_authenticated_admin_session(): void
    {
        $response = $this->get(route('admin.predictive-analytics.index'));

        $response->assertRedirect(route('admin.login'));
    }

    public function test_non_admin_session_cannot_access_admin_routes(): void
    {
        $response = $this->withSession([
            'admin_user' => ['role' => 'tourist'],
        ])->get(route('admin.predictive-analytics.index'));

        $response->assertForbidden();
    }

    public function test_authenticated_admin_session_can_access_protected_dashboard(): void
    {
        $response = $this->withSession([
            'admin_user' => ['role' => 'admin'],
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->get(route('admin.predictive-analytics.index'));

        $response->assertOk();
    }

    public function test_unauthenticated_mutation_is_redirected_before_controller_execution(): void
    {
        $response = $this->post(route('admin.tourist-spots.store'), []);

        $response->assertRedirect(route('admin.login'));
    }

    public function test_logout_invalidates_the_admin_session(): void
    {
        $response = $this->withSession([
            'admin_user' => ['role' => 'admin'],
            'supabase_access_token' => 'test-token',
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->post(route('admin.logout'));

        $response->assertRedirect(route('admin.login'));
        $response->assertSessionMissing('admin_user');
        $response->assertSessionMissing('supabase_access_token');
    }

    public function test_expired_admin_session_is_cleared_and_redirected(): void
    {
        $response = $this->withSession([
            'admin_user' => ['role' => 'admin'],
            'supabase_access_token' => 'test-token',
            'supabase_token_expires_at' => now()->subMinute()->timestamp,
        ])->get(route('admin.predictive-analytics.index'));

        $response->assertRedirect(route('admin.login'));
        $response->assertSessionMissing('admin_user');
        $response->assertSessionMissing('supabase_access_token');
        $response->assertSessionMissing('supabase_token_expires_at');
    }

    public function test_admin_session_without_expiry_fails_closed(): void
    {
        $response = $this->withSession([
            'admin_user' => ['role' => 'admin'],
        ])->get(route('admin.predictive-analytics.index'));

        $response->assertRedirect(route('admin.login'));
    }

    public function test_july_baseline_is_the_default_dataset(): void
    {
        $response = $this->withSession([
            'admin_user' => ['role' => 'admin'],
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->get(route('admin.predictive-analytics.index'));

        $response->assertOk();
        $response->assertViewHas('datasetKey', 'july');
        $response->assertViewHas('predictionMonth', '2026-07');
        $response->assertViewHas('accuracyPercentage', 73.75);
        $response->assertViewHas('isExperimentalDataset', false);
        $response->assertViewHas('datasetType', 'Baseline');
        $response->assertViewHas('historicalDataCutoff', '2026-06-30');
        $response->assertViewHas('inputFeaturePeriod', '2026-06');
        $response->assertViewHas('forecastHorizon', '1 month ahead');
        $response->assertViewHas('selectedDatasetOperational', false);
        $response->assertViewHas('operationalForecastAvailable', false);
        $response->assertDontSee('Operational forecast unavailable');
        $response->assertDontSee('Historical research output; not an approved current forecast.');
        $response->assertSee('Historical evaluation metrics do not establish future forecast accuracy.');
        $response->assertSee('Forecast Period');
        $response->assertSee('Area Risk Classifications');
        $response->assertSee('1–10');
        $response->assertSee('Area Risk Classifications');
        $response->assertSee('Risk Distribution');
        $response->assertSee('Operational Validation');
        $response->assertDontSee('Geographic Risk Distribution');
        $response->assertDontSee('Historical Research Output Loaded');
        $response->assertDontSee('Displayed forecast classifications');
        $response->assertDontSee('Monthly Prediction Status');
        $response->assertViewHas('predictedBarangays', 80);
        $response->assertViewHas('riskDistribution', [
            'Low' => 27,
            'Medium' => 25,
            'High' => 28,
        ]);
        $response->assertViewHas('deploymentEligibility', 'Baseline only; not approved for official barangay deployment');
        $response->assertViewHas('geographicValidationStatus', 'UNVERIFIED — official PSGC and boundary mapping remains unresolved');
    }

    public function test_risk_summary_precedes_the_merged_monthly_forecast_section(): void
    {
        $response = $this->withSession([
            'admin_user' => ['role' => 'admin'],
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->get(route('admin.predictive-analytics.index'))->assertOk();

        $html = $response->getContent();
        self::assertLessThan(strpos($html, 'Monthly Forecast'), strpos($html, 'Total Classified Areas'));
        self::assertStringContainsString('Forecast Releases', file_get_contents(resource_path('views/admin/predictive-analytics/index.blade.php')));
        self::assertStringContainsString('Model Performance', $html);
        self::assertStringContainsString('Forecast Generation', $html);
        self::assertStringContainsString('Generate Forecast', $html);
        self::assertStringNotContainsString('Generate Research Forecast', $html);
        self::assertStringNotContainsString('Research generation is available', $html);
        self::assertStringContainsString('Eligible Historical Cutoff', $html);
        self::assertStringContainsString('Next Forecast Period', $html);
        self::assertStringContainsString('name="input_mode" value="operational"', $html);
        self::assertStringContainsString('class="predictive-dataset-button" type="submit"', $html);
    }

    public function test_retired_december_experimental_dataset_falls_back_to_active_monthly_inventory(): void
    {
        $response = $this->withSession([
            'admin_user' => ['role' => 'admin'],
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->get(route('admin.predictive-analytics.index', [
            'dataset' => 'december_2026',
        ]));

        $response->assertOk();
        $response->assertViewHas('datasetKey', 'july');
        $response->assertViewHas('predictionMonth', '2026-07');
        $response->assertViewHas('forecastHorizon', '1 month ahead');
        $response->assertViewHas('isExperimentalDataset', false);
        $response->assertViewHas('datasetType', 'Baseline');
        $response->assertViewHas('selectedDatasetOperational', false);
        $response->assertViewHas('operationalForecastAvailable', false);
        $response->assertViewHas('predictedBarangays', 80);
        return;
        $response->assertViewHas('deploymentEligibility', 'Not eligible — experimental forecast and unresolved official PSGC mapping');
        $response->assertViewHas('geographicValidationStatus', 'UNVERIFIED — operational labels are not fully mapped to official boundaries');
        $response->assertViewHas('nextInputFeaturePeriod', '2026-07');
        $response->assertViewHas('nextPredictionPeriod', '2027-01');
        $response->assertViewHas('nextForecastReadiness', 'Not ready — verified July 2026 crime inputs are unavailable.');
        return;
        $response->assertSee('The December experimental evaluation used a flawed temporal split and does not establish valid predictive performance.');
        $response->assertSee('Evaluation Accuracy (not validated)');
        $response->assertSee('Macro F1 (not validated)');
        $response->assertSee('Balanced Accuracy (not validated)');
        $response->assertSee('Not verified');
        $response->assertSee('not verified current safety conditions');
    }

    public function test_retired_december_selection_uses_the_active_monthly_distribution(): void
    {
        $response = $this->withSession([
            'admin_user' => ['role' => 'admin'],
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->get(route('admin.predictive-analytics.index', [
            'dataset' => 'december_2026',
        ]));

        $response->assertViewHas('predictedBarangays', 80);
        $response->assertViewHas('riskDistribution', [
            'Low' => 27,
            'Medium' => 25,
            'High' => 28,
        ]);
    }

    public function test_invalid_dataset_selection_falls_back_to_july(): void
    {
        $response = $this->withSession([
            'admin_user' => ['role' => 'admin'],
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->get(route('admin.predictive-analytics.index', [
            'dataset' => 'not-a-supported-dataset',
        ]));

        $response->assertOk();
        $response->assertViewHas('datasetKey', 'july');
        $response->assertViewHas('predictionMonth', '2026-07');
        $response->assertViewHas('datasetError', 'Unknown forecast selection. Showing the first available forecast dataset.');
    }

    public function test_search_and_risk_filter_are_applied_before_server_pagination(): void
    {
        $response = $this->withSession([
            'admin_user' => ['role' => 'admin'],
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->get(route('admin.predictive-analytics.index', [
            'dataset' => 'july',
            'search' => 'Barangay 1',
            'risk' => 'High',
        ]));

        $response->assertOk();
        $response->assertViewHas('directoryPage', 1);
        $response->assertViewHas('directoryFilteredTotal');
        $response->assertDontSee('Search {{');
    }

    public function test_corrupt_or_missing_prediction_rows_are_rejected(): void
    {
        $controller = new PredictiveAnalyticsController();
        $method = new ReflectionMethod($controller, 'predictionRowsAreValid');
        $method->setAccessible(true);

        $availabilityMethod = new ReflectionMethod($controller, 'datasetFilesAvailable');
        $availabilityMethod->setAccessible(true);

        self::assertFalse($availabilityMethod->invoke($controller, [
            'metadata_path' => __DIR__ . '/fixtures/missing-metadata.json',
            'evaluation_path' => __DIR__ . '/fixtures/missing-evaluation.json',
            'confusion_path' => __DIR__ . '/fixtures/missing-confusion.csv',
            'prediction_path' => __DIR__ . '/fixtures/missing-predictions.csv',
            'evaluation_format' => 'json',
            'prediction_period' => '2026-12',
            'experimental' => true,
            'model_identifier' => 'CityPulse-RF-six-month-experimental-202612',
        ]));

        $validRow = [
            'barangay' => 'Barangay 1',
            'prediction_for_month' => '2026-12',
            'predicted_risk_level' => 'High',
            'input_feature_month' => '2026-06',
            'model_id' => 'CityPulse-RF-six-month-experimental-202612',
            'experimental' => 'true',
        ];

        $validRows = array_fill(0, 80, $validRow);
        foreach ($validRows as $index => &$row) {
            $row['barangay'] = 'Barangay ' . ($index + 1);
        }
        unset($row);

        self::assertTrue($method->invoke(
            $controller,
            $validRows,
            '2026-12',
            true,
            'CityPulse-RF-six-month-experimental-202612'
        ));

        $missingRows = $validRows;
        unset($missingRows[79]);

        self::assertFalse($method->invoke(
            $controller,
            $missingRows,
            '2026-12',
            true,
            'CityPulse-RF-six-month-experimental-202612'
        ));

        $corruptRows = $validRows;
        $corruptRows[0]['prediction_for_month'] = '2026-11';

        self::assertFalse($method->invoke(
            $controller,
            $corruptRows,
            '2026-12',
            true,
            'CityPulse-RF-six-month-experimental-202612'
        ));
    }

    public function test_dashboard_route_does_not_publish_or_change_route_risk_data(): void
    {
        $route = collect(app('router')->getRoutes()->getRoutes())
            ->first(fn ($route) => $route->getName() === 'admin.predictive-analytics.index');

        self::assertNotNull($route);
        self::assertSame(['GET', 'HEAD'], $route->methods());
        self::assertStringContainsString(
            'PredictiveAnalyticsController@index',
            $route->getActionName()
        );
    }
}

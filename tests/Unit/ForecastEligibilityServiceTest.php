<?php

namespace Tests\Unit;

use App\Services\ForecastEligibilityService;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class ForecastEligibilityServiceTest extends TestCase
{
    private function forecast(array $overrides = []): array
    {
        return array_merge([
            'input_mode' => 'operational', 'experimental' => false,
            'deployment_eligibility' => 'PENDING_REVIEW', 'geographic_validation_status' => 'VERIFIED',
            'evaluation_status' => 'sufficient', 'approval_status' => 'PENDING_REVIEW',
            'prediction_period' => '2026-12', 'generation_timestamp' => '2026-11-30T10:00:00+08:00',
        ], $overrides);
    }

    public function test_research_forecast_is_never_eligible(): void
    {
        $result = app(ForecastEligibilityService::class)->assess($this->forecast(['input_mode' => 'research']));
        $this->assertFalse($result['eligible']);
        $this->assertContains('Only operational forecasts may be published.', $result['reasons']);
    }

    public function test_in_month_issued_forecast_is_eligible_before_month_end(): void
    {
        $result = app(ForecastEligibilityService::class)->assess($this->forecast(['generation_timestamp' => '2026-12-08T10:00:00+08:00']));
        $this->assertTrue($result['eligible']);
    }

    public function test_forecast_issued_after_target_month_is_blocked(): void
    {
        $result = app(ForecastEligibilityService::class)->assess($this->forecast(['generation_timestamp' => '2027-01-01T10:00:00+08:00']), CarbonImmutable::parse('2027-01-02T10:00:00+08:00'));
        $this->assertFalse($result['eligible']);
        $this->assertContains('Forecast issuance cannot occur after the target month ends.', $result['reasons']);
    }

    public function test_verified_prospective_forecast_is_eligible(): void
    {
        $result = app(ForecastEligibilityService::class)->assess($this->forecast(), CarbonImmutable::parse('2026-11-30T12:00:00+08:00'));
        $this->assertTrue($result['eligible']);
        $this->assertSame('eligible', $result['state']);
    }
}

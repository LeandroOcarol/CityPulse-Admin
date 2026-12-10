<?php

namespace Tests\Unit;

use App\Services\HistoricalTimeframeResolutionService;
use App\Services\TemporalCrimeHeatmapService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class SafetyHeatMapSummaryTest extends TestCase
{
    protected function tearDown(): void
    {
        Schema::dropIfExists('historical_import_records');
        Schema::dropIfExists('crime_data');
        Mockery::close();
        parent::tearDown();
    }

    public function test_all_reporting_periods_filter_dated_records_and_calculate_summary_metrics(): void
    {
        $this->createSourceTables();
        DB::table('crime_data')->insert([
            ['crime_id' => 1, 'crime_date' => '2026-01-05'],
            ['crime_id' => 2, 'crime_date' => '2026-02-05'],
            ['crime_id' => 3, 'crime_date' => '2026-03-05'],
            ['crime_id' => 4, 'crime_date' => '2026-07-05'],
        ]);
        DB::table('historical_import_records')->insert([
            ['source_record_key' => 'one', 'crime_id' => 1, 'canonical_area' => 'Area A'],
            ['source_record_key' => 'two', 'crime_id' => 2, 'canonical_area' => 'Area A'],
            ['source_record_key' => 'three', 'crime_id' => 3, 'canonical_area' => 'Area B'],
            ['source_record_key' => 'four', 'crime_id' => 4, 'canonical_area' => 'Area C'],
        ]);

        $ranges = [
            'all' => ['2026-01-01', '2026-06-30', 3, 2, 0.5],
            'latest_complete_month' => ['2026-02-01', '2026-02-28', 1, 1, 1.0],
            'last_3_complete_months' => ['2026-01-01', '2026-03-31', 3, 2, 1.0],
            'last_6_complete_months' => ['2026-01-01', '2026-06-30', 3, 2, 0.5],
        ];
        $timeframes = Mockery::mock(HistoricalTimeframeResolutionService::class);
        $timeframes->shouldReceive('resolve')->andReturnUsing(function (string $period) use ($ranges): array {
            [$start, $end] = $ranges[$period];
            return ['available' => true, 'resolved_start' => $start, 'resolved_end' => $end, 'source_mode' => 'operational'];
        });
        $this->app->instance(HistoricalTimeframeResolutionService::class, $timeframes);

        foreach ($ranges as $period => $expected) {
            $summary = app(TemporalCrimeHeatmapService::class)->summarize($period);
            $this->assertTrue($summary['available'], $period);
            $this->assertSame($expected[2], $summary['recorded_crimes'], $period);
            $this->assertSame($expected[3], $summary['affected_areas'], $period);
            $this->assertSame($expected[4], $summary['monthly_average'], $period);
        }
    }

    public function test_unavailable_coverage_does_not_become_zero_metrics(): void
    {
        $timeframes = Mockery::mock(HistoricalTimeframeResolutionService::class);
        $timeframes->shouldReceive('resolve')->once()->andReturn([
            'available' => false,
            'availability_status' => 'incomplete_reporting',
            'reason' => 'Verified operational reporting coverage is unavailable.',
        ]);
        $this->app->instance(HistoricalTimeframeResolutionService::class, $timeframes);

        $summary = app(TemporalCrimeHeatmapService::class)->summarize('latest_complete_month');

        $this->assertFalse($summary['available']);
        $this->assertArrayNotHasKey('recorded_crimes', $summary);
        $this->assertSame('Verified operational reporting coverage is unavailable.', $summary['reason']);
    }

    public function test_verified_zero_reporting_can_return_actual_zero_metrics(): void
    {
        $this->createSourceTables();
        $timeframes = Mockery::mock(HistoricalTimeframeResolutionService::class);
        $timeframes->shouldReceive('resolve')->once()->andReturn([
            'available' => true,
            'resolved_start' => '2026-05-01',
            'resolved_end' => '2026-05-31',
            'source_mode' => 'operational',
        ]);
        $this->app->instance(HistoricalTimeframeResolutionService::class, $timeframes);

        $summary = app(TemporalCrimeHeatmapService::class)->summarize('latest_complete_month');

        $this->assertTrue($summary['available']);
        $this->assertSame(0, $summary['recorded_crimes']);
        $this->assertSame(0, $summary['affected_areas']);
        $this->assertSame(0.0, $summary['monthly_average']);
    }

    private function createSourceTables(): void
    {
        Schema::create('crime_data', function ($table): void {
            $table->bigInteger('crime_id')->primary();
            $table->date('crime_date');
        });
        Schema::create('historical_import_records', function ($table): void {
            $table->string('source_record_key')->primary();
            $table->bigInteger('crime_id');
            $table->string('canonical_area');
        });
    }
}

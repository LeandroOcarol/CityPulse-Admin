<?php

namespace Tests\Unit;

use App\Services\DashboardActivityService;
use App\Services\DatasetManagementService;
use App\Services\ForecastRegistry;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class DashboardActivityServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Mockery::close();

        parent::tearDown();
    }

    public function test_recent_activity_merges_supported_sources_newest_first_and_limits_to_twenty(): void
    {
        $datasetManagement = Mockery::mock(DatasetManagementService::class);
        $datasetManagement->shouldReceive('inventory')->once()->andReturn([
            [
                'id' => 'dataset-1',
                'source_organization' => 'Cebu City Police Office',
                'uploaded_at' => '2026-12-11 11:52:00',
                'review_status' => 'rejected',
                'reviewed_at' => '2026-12-11 11:55:30',
                'import_status' => 'not_imported',
                'imported_at' => null,
            ],
        ]);
        $this->app->instance(DatasetManagementService::class, $datasetManagement);
        $forecastRegistry = Mockery::mock(ForecastRegistry::class);
        $forecastRegistry->shouldReceive('all')->once()->andReturn([
            'monthly_2026_12' => [
                'prediction_period' => '2026-12',
                'generation_timestamp' => '2026-12-11 11:52:15',
                'publication_status' => 'PUBLISHED',
                'published_at' => '2026-12-11 11:52:30',
                'withdrawn_at' => null,
            ],
        ]);
        $this->app->instance(ForecastRegistry::class, $forecastRegistry);

        Carbon::setTestNow(Carbon::parse('2026-12-11 12:00:00', config('app.timezone')));

        $profiles = Mockery::mock();
        $profiles->shouldReceive('where')->once()->with('role', 'tourist')->andReturnSelf();
        $profiles->shouldReceive('select')->once()->with(['id', 'created_at'])->andReturnSelf();
        $profiles->shouldReceive('orderByDesc')->once()->with('created_at')->andReturnSelf();
        $profiles->shouldReceive('limit')->once()->with(20)->andReturnSelf();
        $profiles->shouldReceive('get')->once()->andReturn(collect([
            (object) ['id' => 'tourist-1', 'created_at' => '2026-12-11 11:59:00'],
        ]));

        $incidents = Mockery::mock();
        $incidents->shouldReceive('leftJoin')->once()->with('incident_types as it', 'it.type_id', '=', 'i.type_id')->andReturnSelf();
        $incidents->shouldReceive('select')->once()->with(['i.incident_id', 'i.created_at', 'i.reviewed_at', 'i.status', 'it.report_category', 'it.incident_name'])->andReturnSelf();
        $incidents->shouldReceive('orderByDesc')->once()->with('i.created_at')->andReturnSelf();
        $incidents->shouldReceive('limit')->once()->with(20)->andReturnSelf();
        $incidents->shouldReceive('get')->once()->andReturn(collect([
            (object) ['incident_id' => 'incident-1', 'created_at' => '2026-12-11 11:58:00', 'report_category' => 'Robbery', 'incident_name' => 'Robbery'],
            (object) ['incident_id' => 'incident-2', 'created_at' => '2026-12-11 11:57:00', 'report_category' => 'Theft', 'incident_name' => 'Theft'],
            (object) ['incident_id' => 'incident-3', 'created_at' => '2026-12-11 11:56:00', 'report_category' => 'Flood', 'incident_name' => 'Flood'],
            (object) ['incident_id' => 'incident-4', 'created_at' => '2026-12-11 11:55:00', 'report_category' => 'Fire', 'incident_name' => 'Fire'],
            (object) ['incident_id' => 'incident-5', 'created_at' => '2026-12-11 11:54:00', 'reviewed_at' => '2026-12-11 11:54:30', 'status' => 'Rejected', 'report_category' => 'Accident', 'incident_name' => 'Accident'],
        ]));

        $reviews = Mockery::mock();
        $reviews->shouldReceive('select')->once()->with(['review_id', 'created_at'])->andReturnSelf();
        $reviews->shouldReceive('orderByDesc')->once()->with('created_at')->andReturnSelf();
        $reviews->shouldReceive('limit')->once()->with(20)->andReturnSelf();
        $reviews->shouldReceive('get')->once()->andReturn(collect([
            (object) ['review_id' => 'review-1', 'created_at' => '2026-12-11 11:53:00'],
        ]));

        DB::shouldReceive('table')->with('profiles')->once()->andReturn($profiles);
        DB::shouldReceive('table')->with('incidents as i')->once()->andReturn($incidents);
        DB::shouldReceive('table')->with('reviews')->once()->andReturn($reviews);

        foreach ([
            'tourist_spots' => ['tourist_id', 'name', 'created_at'],
            'safety_alerts' => ['alert_id', 'title', 'created_at'],
        ] as $table => $columns) {
            $query = Mockery::mock();
            $query->shouldReceive('select')->once()->with($columns)->andReturnSelf();
            $query->shouldReceive('orderByDesc')->once()->with('created_at')->andReturnSelf();
            $query->shouldReceive('limit')->once()->with(20)->andReturnSelf();
            $query->shouldReceive('get')->once()->andReturn($table === 'tourist_spots'
                ? collect([(object) ['tourist_id' => 'spot-1', 'name' => 'Fort San Pedro', 'created_at' => '2026-12-11 11:52:30']])
                : collect([(object) ['alert_id' => 'alert-1', 'title' => 'Safety notice', 'created_at' => '2026-12-11 11:51:00']]));
            DB::shouldReceive('table')->with($table)->once()->andReturn($query);
        }

        $crime = Mockery::mock();
        $crime->shouldReceive('leftJoin')->once()->with('incident_types as it', 'it.type_id', '=', 'c.type_id')->andReturnSelf();
        $crime->shouldReceive('select')->once()->with(['c.crime_id', 'c.created_at', 'it.incident_name'])->andReturnSelf();
        $crime->shouldReceive('where')->once()->andReturnSelf();
        $crime->shouldReceive('orderByDesc')->once()->with('c.created_at')->andReturnSelf();
        $crime->shouldReceive('limit')->once()->with(20)->andReturnSelf();
        $crime->shouldReceive('get')->once()->andReturn(collect([(object) ['crime_id' => 'crime-1', 'created_at' => '2026-12-11 11:50:00', 'incident_name' => 'Robbery']]));
        DB::shouldReceive('table')->with('crime_data as c')->once()->andReturn($crime);
        DB::shouldReceive('connection')->twice()->andThrow(new \RuntimeException('optional source unavailable'));

        $result = app(DashboardActivityService::class)->recent();

        self::assertFalse($result['available']);
        self::assertCount(15, $result['items']);
        self::assertSame('New Tourist Account', $result['items'][0]['title']);
        self::assertSame('New Incident Report', $result['items'][1]['title']);
        self::assertSame('Robbery', $result['items'][1]['description']);
        self::assertSame('Dataset Rejected', $result['items'][4]['title']);
        self::assertSame('Cebu City Police Office', $result['items'][4]['description']);
        self::assertTrue(collect($result['items'])->contains('title', 'Tourist Spot Added'));
        self::assertTrue(collect($result['items'])->contains('title', 'Safety Alert Created'));
        self::assertTrue(collect($result['items'])->contains('title', 'Crime Record Added'));
        self::assertTrue(collect($result['items'])->contains('title', 'Monthly Prediction Generated'));
        self::assertTrue(collect($result['items'])->contains('title', 'Operational Forecast Published'));
        self::assertTrue(collect($result['items'])->contains('title', 'Incident Report Rejected'));
        self::assertArrayNotHasKey('name', $result['items'][0]);
        self::assertArrayNotHasKey('email', $result['items'][0]);
    }

    public function test_invalid_activity_timestamps_are_omitted_and_source_failures_are_reported(): void
    {
        $datasetManagement = Mockery::mock(DatasetManagementService::class);
        $datasetManagement->shouldReceive('inventory')->once()->andReturn([]);
        $this->app->instance(DatasetManagementService::class, $datasetManagement);
        $forecastRegistry = Mockery::mock(ForecastRegistry::class);
        $forecastRegistry->shouldReceive('all')->once()->andReturn([]);
        $this->app->instance(ForecastRegistry::class, $forecastRegistry);

        $profiles = Mockery::mock();
        $profiles->shouldReceive('where')->once()->andReturnSelf();
        $profiles->shouldReceive('select')->once()->andReturnSelf();
        $profiles->shouldReceive('orderByDesc')->once()->andReturnSelf();
        $profiles->shouldReceive('limit')->once()->with(20)->andReturnSelf();
        $profiles->shouldReceive('get')->once()->andThrow(new \RuntimeException('fixture failure'));

        $incidents = Mockery::mock();
        $incidents->shouldReceive('leftJoin')->once()->andReturnSelf();
        $incidents->shouldReceive('select')->once()->andReturnSelf();
        $incidents->shouldReceive('orderByDesc')->once()->andReturnSelf();
        $incidents->shouldReceive('limit')->once()->andReturnSelf();
        $incidents->shouldReceive('get')->once()->andReturn(collect([
            (object) ['incident_id' => 'incident-invalid', 'created_at' => 'not-a-timestamp', 'report_category' => 'Theft', 'incident_name' => 'Theft'],
        ]));

        $reviews = Mockery::mock();
        $reviews->shouldReceive('select')->once()->andReturnSelf();
        $reviews->shouldReceive('orderByDesc')->once()->andReturnSelf();
        $reviews->shouldReceive('limit')->once()->with(20)->andReturnSelf();
        $reviews->shouldReceive('get')->once()->andReturn(collect());

        DB::shouldReceive('table')->with('profiles')->once()->andReturn($profiles);
        DB::shouldReceive('table')->with('incidents as i')->once()->andReturn($incidents);
        DB::shouldReceive('table')->with('reviews')->once()->andReturn($reviews);

        foreach (['tourist_spots', 'safety_alerts'] as $table) {
            $query = Mockery::mock();
            $query->shouldReceive('select')->once()->andReturnSelf();
            $query->shouldReceive('orderByDesc')->once()->andReturnSelf();
            $query->shouldReceive('limit')->once()->with(20)->andReturnSelf();
            $query->shouldReceive('get')->once()->andReturn(collect());
            DB::shouldReceive('table')->with($table)->once()->andReturn($query);
        }

        $crime = Mockery::mock();
        $crime->shouldReceive('leftJoin')->once()->andReturnSelf();
        $crime->shouldReceive('select')->once()->andReturnSelf();
        $crime->shouldReceive('where')->once()->andReturnSelf();
        $crime->shouldReceive('orderByDesc')->once()->andReturnSelf();
        $crime->shouldReceive('limit')->once()->with(20)->andReturnSelf();
        $crime->shouldReceive('get')->once()->andReturn(collect());
        DB::shouldReceive('table')->with('crime_data as c')->once()->andReturn($crime);
        DB::shouldReceive('connection')->twice()->andThrow(new \RuntimeException('optional source unavailable'));

        $result = app(DashboardActivityService::class)->recent();

        self::assertFalse($result['available']);
        self::assertSame([], $result['items']);
    }
}

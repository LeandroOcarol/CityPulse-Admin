<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class AnalyticsVerificationTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_tourist_density_excludes_inactive_tourist_profiles(): void
    {
        $density = Mockery::mock();
        $density->shouldReceive('join')->once()->andReturnSelf();
        $density->shouldReceive('where')->once()->with('p.role', 'tourist')->andReturnSelf();
        $density->shouldReceive('where')->once()->with('p.is_active', true)->andReturnSelf();
        $density->shouldReceive('whereNotNull')->once()->with('ul.location')->andReturnSelf();
        $density->shouldReceive('where')->once()->andReturnSelf();
        $density->shouldReceive('selectRaw')->times(3)->andReturnSelf();
        $density->shouldReceive('groupByRaw')->once()->andReturnSelf();
        $density->shouldReceive('havingRaw')->once()->andReturnSelf();
        $density->shouldReceive('orderByDesc')->once()->andReturnSelf();
        $density->shouldReceive('get')->once()->andReturn(collect());

        $spots = Mockery::mock();
        $spots->shouldReceive('where')->once()->andReturnSelf();
        $spots->shouldReceive('whereNotNull')->once()->andReturnSelf();
        $spots->shouldReceive('select')->once()->andReturnSelf();
        $spots->shouldReceive('selectRaw')->times(2)->andReturnSelf();
        $spots->shouldReceive('orderBy')->once()->andReturnSelf();
        $spots->shouldReceive('get')->once()->andReturn(collect());

        $zones = Mockery::mock();
        $zones->shouldReceive('leftJoin')->once()->andReturnSelf();
        $zones->shouldReceive('whereNotNull')->once()->andReturnSelf();
        $zones->shouldReceive('select')->once()->andReturnSelf();
        $zones->shouldReceive('selectRaw')->times(2)->andReturnSelf();
        $zones->shouldReceive('orderBy')->once()->andReturnSelf();
        $zones->shouldReceive('get')->once()->andReturn(collect());

        DB::shouldReceive('table')->once()->with('user_locations as ul')->andReturn($density);
        DB::shouldReceive('table')->once()->with('tourist_spots')->andReturn($spots);
        DB::shouldReceive('table')->once()->with('geofence_zones as gz')->andReturn($zones);

        $response = $this->withSession([
            'admin_user' => ['role' => 'admin'],
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->get(route('admin.tourist-density-map.index'));

        $response->assertOk();
    }

    public function test_report_exports_return_expected_file_types(): void
    {
        $this->mockIncidentReportQuery();

        $pdf = $this->withSession($this->adminSession())
            ->get(route('admin.reports.export.pdf', $this->reportFilters()));

        $pdf->assertOk();
        self::assertStringStartsWith('%PDF', $pdf->getContent());

        $this->mockIncidentReportQuery();

        $excel = $this->withSession($this->adminSession())
            ->get(route('admin.reports.export.excel', $this->reportFilters()));

        $excel->assertOk();
        self::assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $excel->headers->get('Content-Type')
        );
        self::assertSame('PK', substr($excel->streamedContent(), 0, 2));
    }

    private function adminSession(): array
    {
        return [
            'admin_user' => ['role' => 'admin'],
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ];
    }

    private function reportFilters(): array
    {
        return [
            'category' => 'incident_reports',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
            'visualization' => '1',
        ];
    }

    private function mockIncidentReportQuery(): void
    {
        $query = Mockery::mock();
        $query->shouldReceive('whereBetween')->once()->andReturnSelf();
        $query->shouldReceive('select')->once()->andReturnSelf();
        $query->shouldReceive('orderBy')->once()->andReturnSelf();
        $query->shouldReceive('get')->once()->andReturn(collect([
            (object) [
                'type_id' => 3,
                'status' => 'Approved',
                'created_at' => '2026-11-10 08:00:00+00',
                'reviewed_at' => '2026-11-10 09:00:00+00',
            ],
        ]));

        DB::shouldReceive('table')
            ->once()
            ->with('incidents')
            ->andReturn($query);
    }
}

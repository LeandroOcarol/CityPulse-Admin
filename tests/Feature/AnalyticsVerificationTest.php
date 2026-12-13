<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Mockery;
use PhpOffice\PhpSpreadsheet\IOFactory;
use ReflectionMethod;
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

        $runtime = Mockery::mock();
        $runtime->shouldReceive('table')->once()->with('user_locations as ul')->andReturn($density);
        $runtime->shouldReceive('table')->once()->with('tourist_spots')->andReturn($spots);
        $runtime->shouldReceive('table')->once()->with('geofence_zones as gz')->andReturn($zones);
        DB::shouldReceive('connection')->once()->with('pgsql_runtime')->andReturn($runtime);

        $response = $this->withSession([
            'admin_user' => ['role' => 'admin'],
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->get(route('admin.tourist-density-map.index'));

        $response->assertOk();
    }

    public function test_tourist_density_reports_database_failure_as_unavailable(): void
    {
        DB::shouldReceive('connection')
            ->once()
            ->with('pgsql_runtime')
            ->andThrow(new \RuntimeException('synthetic database outage'));

        $response = $this->withSession([
            'admin_user' => ['role' => 'admin'],
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->get(route('admin.tourist-density-map.index'));

        $response->assertOk()
            ->assertSee('Density Data Unavailable');
    }

    public function test_local_demo_mode_uses_synthetic_aggregates_without_location_queries(): void
    {
        config()->set('tourist_density.demo_mode', true);

        DB::shouldReceive('connection')
            ->once()
            ->with('pgsql_runtime')
            ->andThrow(new \RuntimeException('optional public map data unavailable'));

        $response = $this->withSession($this->adminSession())
            ->get(route('admin.tourist-density-map.index'));

        $response->assertOk()
            ->assertSee('Demonstration Mode — Simulated Data')
            ->assertSee('Simulated Tourist Locations')
            ->assertSee('"tourist_count":8', false)
            ->assertSee('"tourist_count":7', false)
            ->assertDontSee('demo-tourist-', false);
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

    public function test_report_preview_keeps_configuration_visible_when_data_retrieval_fails(): void
    {
        DB::shouldReceive('table')
            ->once()
            ->with('incidents')
            ->andThrow(new \RuntimeException('isolated report database failure'));

        $response = $this->withSession($this->adminSession())
            ->get(route('admin.reports.index', [
                'category' => 'incident_reports',
                'period' => '30_days',
                'visualization' => '1',
            ]));

        $response->assertOk()
            ->assertSee('Report Configuration')
            ->assertSee('Incident Reports')
            ->assertSee('Include Charts')
            ->assertSee('Report Preview')
            ->assertSee('Report unavailable')
            ->assertSee('Unable to retrieve report data. Please try again.')
            ->assertSee('Retry')
            ->assertDontSee('Total Incident Reports');
    }

    public function test_joined_incident_report_query_qualifies_date_filter_and_sorting(): void
    {
        $controller = app(\App\Http\Controllers\ReportController::class);
        $categoriesMethod = new ReflectionMethod($controller, 'categories');
        $categoriesMethod->setAccessible(true);
        $dateMethod = new ReflectionMethod($controller, 'qualifiedDateColumn');
        $dateMethod->setAccessible(true);

        $categories = $categoriesMethod->invoke($controller);
        $dateColumn = $dateMethod->invoke(
            $controller,
            'incident_reports',
            $categories['incident_reports']
        );

        self::assertSame('incidents.created_at', $dateColumn);

        $query = DB::table('incidents')
            ->leftJoin('incident_types as it', 'it.type_id', '=', 'incidents.type_id')
            ->whereBetween($dateColumn, ['2026-11-01 00:00:00+00', '2026-11-30 23:59:59+00'])
            ->orderBy($dateColumn, 'desc')
            ->forPage(2, 10);

        $sql = $query->toSql();

        self::assertSame(2, substr_count($sql, '"incidents"."created_at"'));
        self::assertStringNotContainsString('where "created_at"', $sql);
        self::assertStringContainsString('"incident_types" as "it"', $sql);
        self::assertStringContainsString('offset 10', strtolower($sql));
    }

    public function test_report_declares_all_six_categories(): void
    {
        $method = new ReflectionMethod(
            \App\Http\Controllers\ReportController::class,
            'categories'
        );
        $method->setAccessible(true);

        $categories = $method->invoke(
            app(\App\Http\Controllers\ReportController::class)
        );

        self::assertSame([
            'tourist_accounts',
            'tourist_spots',
            'incident_reports',
            'crime_records',
            'safety_alerts',
            'trip_history',
        ], array_keys($categories));
    }

    public function test_xlsx_contains_filtered_literal_values_and_summary(): void
    {
        $query = Mockery::mock();
        $query->shouldReceive('whereBetween')->once()->andReturnSelf();
        $query->shouldReceive('where')->once()->with('role', 'tourist')->andReturnSelf();
        $query->shouldReceive('select')->once()->andReturnSelf();
        $query->shouldReceive('orderBy')->once()->andReturnSelf();
        $query->shouldReceive('get')->once()->andReturn(collect([
            (object) [
                'created_at' => '2026-11-10 08:00:00+00',
                'is_active' => true,
            ],
        ]));
        DB::shouldReceive('table')->once()->with('profiles')->andReturn($query);

        $response = $this->withSession($this->adminSession())
            ->get(route('admin.reports.export.excel', [
                'category' => 'tourist_accounts',
                'start_date' => '2026-11-01',
                'end_date' => '2026-11-30',
                'visualization' => '0',
            ]));

        $path = tempnam(sys_get_temp_dir(), 'citypulse-report-');
        file_put_contents($path, $response->streamedContent());

        try {
            $workbook = IOFactory::load($path);
            $summary = $workbook->getSheetByName('Report Summary');
            $details = $workbook->getSheetByName('Report Details');

            self::assertSame('Total Tourist Accounts', $summary->getCell('A6')->getValue());
            self::assertSame(1, $summary->getCell('B6')->getValue());
            self::assertSame('Active', $details->getCell('B2')->getValue());
            self::assertSame('Tourist Name', $details->getCell('A1')->getValue());
        } finally {
            @unlink($path);
        }
    }

    public function test_report_uses_authenticated_name_and_writes_incident_dates_as_excel_dates(): void
    {
        $query = Mockery::mock();
        $query->shouldReceive('leftJoin')->once()->andReturnSelf();
        $query->shouldReceive('whereBetween')->once()->andReturnSelf();
        $query->shouldReceive('select')->once()->andReturnSelf();
        $query->shouldReceive('orderBy')->once()->andReturnSelf();
        $query->shouldReceive('get')->once()->andReturn(collect([
            (object) [
                'incident_type_name' => 'Robbery',
                'status' => 'Approved',
                'created_at' => '2026-11-10 08:00:00+00',
                'reviewed_at' => '2026-11-10 09:00:00+00',
            ],
        ]));
        DB::shouldReceive('table')->once()->with('incidents')->andReturn($query);

        $controller = app(\App\Http\Controllers\ReportController::class);
        $nameMethod = new ReflectionMethod($controller, 'administratorDisplayName');
        $nameMethod->setAccessible(true);

        $this->withSession([
            ...$this->adminSession(),
            'admin_user' => [
                ...$this->adminSession()['admin_user'],
                'first_name' => 'Ada',
                'last_name' => 'Lovelace',
            ],
        ]);

        self::assertSame('Ada Lovelace', $nameMethod->invoke($controller));

        $response = $this->withSession([
            ...$this->adminSession(),
            'admin_user' => [
                ...$this->adminSession()['admin_user'],
                'first_name' => 'Ada',
                'last_name' => 'Lovelace',
            ],
        ])->get(route('admin.reports.export.excel', $this->reportFilters()));

        $path = tempnam(sys_get_temp_dir(), 'citypulse-incident-report-');
        file_put_contents($path, $response->streamedContent());

        try {
            $workbook = IOFactory::load($path);
            $summary = $workbook->getSheetByName('Report Summary');
            $details = $workbook->getSheetByName('Report Details');

            self::assertSame('Status Distribution', $summary->getCell('A12')->getValue());
            self::assertSame('Status', $summary->getCell('A13')->getValue());
            self::assertSame(0, $summary->getCell('B14')->getValue());
            self::assertEqualsWithDelta(0, $summary->getCell('C14')->getValue(), 0.000001);
            self::assertSame(1, $summary->getCell('B15')->getValue());
            self::assertEqualsWithDelta(1, $summary->getCell('C15')->getValue(), 0.000001);
            self::assertSame('0.00%', $summary->getCell('C14')->getStyle()->getNumberFormat()->getFormatCode());
            self::assertNotEmpty($summary->getStyle('D14')->getConditionalStyles());
            self::assertSame(
                \PhpOffice\PhpSpreadsheet\Style\Conditional::CONDITION_DATABAR,
                $summary->getStyle('D14')->getConditionalStyles()[0]->getConditionType()
            );
            self::assertSame('n', $details->getCell('C2')->getDataType());
            self::assertSame('n', $details->getCell('D2')->getDataType());
            self::assertStringContainsString('mmm d, yyyy', $details->getCell('C2')->getStyle()->getNumberFormat()->getFormatCode());
        } finally {
            @unlink($path);
        }
    }

    public function test_historical_crime_summary_exports_aggregated_rows_only(): void
    {
        $query = Mockery::mock();
        $query->shouldReceive('leftJoin')->twice()->andReturnSelf();
        $query->shouldReceive('whereBetween')->once()->andReturnSelf();
        $query->shouldReceive('select')->once()->andReturnSelf();
        $query->shouldReceive('orderBy')->once()->andReturnSelf();
        $query->shouldReceive('get')->once()->andReturn(collect([
            (object) ['crime_type_name' => 'Robbery', 'zone_name' => 'Zone A'],
            (object) ['crime_type_name' => 'Robbery', 'zone_name' => 'Zone B'],
            (object) ['crime_type_name' => 'Theft', 'zone_name' => 'Zone A'],
        ]));
        DB::shouldReceive('table')->once()->with('crime_data')->andReturn($query);

        $response = $this->withSession($this->adminSession())
            ->get(route('admin.reports.export.excel', [
                'category' => 'crime_records',
                'start_date' => '2026-11-01',
                'end_date' => '2026-11-30',
                'visualization' => '1',
            ]));

        $path = tempnam(sys_get_temp_dir(), 'citypulse-crime-summary-');
        file_put_contents($path, $response->streamedContent());

        try {
            $workbook = IOFactory::load($path);
            $summary = $workbook->getSheetByName('Report Summary');
            $details = $workbook->getSheetByName('Report Details');

            self::assertSame(3, $summary->getCell('B6')->getValue());
            self::assertSame('Crime Classification', $details->getCell('A1')->getValue());
            self::assertSame(2, $details->getCell('B2')->getValue());
            self::assertSame('Robbery', $details->getCell('A2')->getValue());
            self::assertSame(3, $details->getHighestRow());
        } finally {
            @unlink($path);
        }
    }

    public function test_safety_alert_report_uses_exact_effective_boundaries(): void
    {
        $controller = app(\App\Http\Controllers\ReportController::class);
        $method = new ReflectionMethod(
            \App\Http\Controllers\ReportController::class,
            'effectiveAlertStatus'
        );
        $method->setAccessible(true);
        $now = now()->utc();

        self::assertSame('Scheduled', $method->invoke($controller, (object) [
            'is_active' => true,
            'starts_at' => $now->copy()->addSecond(),
            'ends_at' => null,
        ], $now));
        self::assertSame('Active', $method->invoke($controller, (object) [
            'is_active' => true,
            'starts_at' => $now,
            'ends_at' => $now->copy()->addSecond(),
        ], $now));
        self::assertSame('Expired', $method->invoke($controller, (object) [
            'is_active' => true,
            'starts_at' => $now->copy()->subHour(),
            'ends_at' => $now,
        ], $now));
        self::assertSame('Inactive', $method->invoke($controller, (object) [
            'is_active' => false,
            'starts_at' => $now->copy()->subHour(),
            'ends_at' => null,
        ], $now));
    }

    public function test_xlsx_keeps_formula_like_values_as_literal_strings(): void
    {
        $query = Mockery::mock();
        $query->shouldReceive('whereBetween')->once()->andReturnSelf();
        $query->shouldReceive('select')->once()->andReturnSelf();
        $query->shouldReceive('orderBy')->once()->andReturnSelf();
        $query->shouldReceive('get')->once()->andReturn(collect([
            (object) [
                'name' => '=1+1',
                'category' => 'Tourist',
                'address' => 'Test address',
                'is_active' => true,
                'created_at' => '2026-11-10 08:00:00+00',
            ],
        ]));
        DB::shouldReceive('table')->once()->with('tourist_spots')->andReturn($query);

        $response = $this->withSession($this->adminSession())
            ->get(route('admin.reports.export.excel', [
                'category' => 'tourist_spots',
                'start_date' => '2026-11-01',
                'end_date' => '2026-11-30',
            ]));

        $path = tempnam(sys_get_temp_dir(), 'citypulse-formula-');
        file_put_contents($path, $response->streamedContent());

        try {
            $workbook = IOFactory::load($path);
            $cell = $workbook->getSheetByName('Report Details')->getCell('A2');

            self::assertSame('=1+1', $cell->getValue());
            self::assertSame('s', $cell->getDataType());
        } finally {
            @unlink($path);
        }
    }

    public function test_expired_or_invalid_sessions_are_rejected_by_report_routes(): void
    {
        $session = [
            'admin_user' => [
                'id' => '11111111-1111-4111-8111-111111111111',
                'role' => 'admin',
            ],
            'supabase_token_expires_at' => now()->subSecond()->timestamp,
        ];

        $this->withSession($session)
            ->get(route('admin.reports.index'))
            ->assertRedirect(route('admin.login'));

        $this->withSession([
            'admin_user' => [
                'id' => 'not-a-uuid',
                'role' => 'admin',
            ],
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->get(route('admin.reports.index'))
            ->assertRedirect(route('admin.login'));
    }

    public function test_database_failure_returns_unavailable_export_response(): void
    {
        DB::shouldReceive('table')
            ->once()
            ->with('incidents')
            ->andThrow(new \RuntimeException('isolated database failure'));

        $response = $this->withSession($this->adminSession())
            ->getJson(route('admin.reports.export.excel', [
                'category' => 'incident_reports',
                'start_date' => '2026-11-01',
                'end_date' => '2026-11-30',
            ]));

        $response->assertStatus(503)
            ->assertJson([
                'message' => 'Unable to generate the XLSX report right now.',
            ]);
    }

    public function test_pdf_generation_failure_returns_unavailable_response(): void
    {
        $this->mockIncidentReportQuery();

        \Barryvdh\DomPDF\Facade\Pdf::shouldReceive('loadView')
            ->once()
            ->andThrow(new \RuntimeException('isolated PDF failure'));

        $response = $this->withSession($this->adminSession())
            ->getJson(route('admin.reports.export.pdf', $this->reportFilters()));

        $response->assertStatus(503)
            ->assertJson([
                'message' => 'Unable to generate the PDF report right now.',
            ]);
    }

    private function adminSession(): array
    {
        return [
            'admin_user' => [
                'id' => '11111111-1111-4111-8111-111111111111',
                'role' => 'admin',
            ],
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
        $query->shouldReceive('leftJoin')->once()->andReturnSelf();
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

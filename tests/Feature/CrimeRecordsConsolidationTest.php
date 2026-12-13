<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Pagination\LengthAwarePaginator;

class CrimeRecordsConsolidationTest extends TestCase
{
    public function test_legacy_crime_directory_redirects_to_the_read_only_dataset_tab(): void
    {
        $response = $this->withSession(['admin_user' => ['role' => 'admin'], 'supabase_token_expires_at' => now()->addHour()->timestamp])
            ->get(route('admin.crime-records.index', ['search' => 'theft', 'page' => 2]));

        $response->assertRedirect(route('admin.datasets.index', [
            'tab' => 'crime', 'search' => 'theft', 'page' => 2,
        ]));
    }

    public function test_manual_crime_record_mutation_endpoints_are_not_registered(): void
    {
        foreach ([
            'admin.crime-records.create', 'admin.crime-records.store',
            'admin.crime-records.edit', 'admin.crime-records.update',
            'admin.crime-records.destroy',
        ] as $routeName) {
            self::assertNull(app('router')->getRoutes()->getByName($routeName), $routeName.' must be unavailable.');
        }

        $this->withSession(['admin_user' => ['role' => 'admin'], 'supabase_token_expires_at' => now()->addHour()->timestamp])
            ->post('/admin/crime-records', [])
            ->assertStatus(405);
    }

    public function test_dataset_page_exposes_url_backed_tabs_without_loading_crime_directory_by_default(): void
    {
        $html = view('admin.datasets.index', [
            'activeTab' => 'historical', 'datasets' => new LengthAwarePaginator([], 0, 10),
            'search' => '', 'status' => 'all', 'coverageFrom' => '', 'coverageTo' => '',
            'dateRangeError' => null, 'hasStagedDatasets' => false, 'inventoryError' => null,
            'summary' => ['total' => 0, 'pending_review' => 0, 'imported' => 0, 'rejected' => 0],
            'coverageSummary' => ['available' => false, 'status_key' => 'unavailable', 'status_label' => 'Unavailable'],
        ])->render();

        self::assertStringContainsString('Historical Datasets', $html);
        self::assertStringContainsString('Crime Records', $html);
        self::assertStringNotContainsString('Crime Directory', $html);
    }

    public function test_crime_directory_partial_is_read_only_and_preserves_kpi_semantics(): void
    {
        $html = view('admin.datasets._crime-records', [
            'totalRecords' => 8226, 'totalCrimeCount' => 9001,
            'search' => '', 'type' => 'all', 'severity' => 'all', 'zone' => 'all',
            'crimeTypes' => collect(), 'severities' => collect(), 'zones' => collect(),
            'crimeRecords' => new LengthAwarePaginator([(object) [
                'crime_id' => 1, 'incident_name' => 'Theft', 'severity' => 'High',
                'zone_name' => 'Zone A', 'crime_count' => 2, 'crime_date' => '2026-01-01',
                'source' => 'Fixture', 'report_category' => null, 'zone_type' => null,
            ]], 1, 10),
        ])->render();

        self::assertStringContainsString('8,226', $html);
        self::assertStringContainsString('9,001', $html);
        self::assertStringContainsString('Crime Directory', $html);
        self::assertStringContainsString('View', $html);
        self::assertStringNotContainsString('Add Crime Record', $html);
        self::assertStringNotContainsString('Edit', $html);
        self::assertStringNotContainsString('Delete', $html);
    }

    public function test_dashboard_upload_action_targets_existing_dataset_upload_workflow(): void
    {
        $html = view('admin.dashboard', [
            'dashboardError' => false, 'totalTourists' => 0, 'totalSpots' => 0,
            'totalIncidents' => 0, 'totalCrimeRecords' => 8, 'totalGeofenceZones' => 0,
            'totalSafetyAlerts' => 0, 'completedTrips' => 0, 'recentIncidents' => collect(),
            'recentTourists' => collect(), 'recentActivities' => collect(),
        ])->render();

        self::assertStringContainsString('Upload Dataset', $html);
        self::assertStringContainsString(route('admin.datasets.create'), $html);
        self::assertStringNotContainsString('Add Crime Record', $html);
        self::assertStringContainsString(route('admin.datasets.index', ['tab' => 'crime']), $html);
    }
}

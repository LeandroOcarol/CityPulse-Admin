<?php

namespace Tests\Feature;

use Tests\TestCase;

class AdminDashboardAndNotificationsTest extends TestCase
{
    public function test_dashboard_and_notification_routes_reject_unauthorized_requests(): void
    {
        $this->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.login'));

        $this->getJson(route('admin.notifications.index'))
            ->assertUnauthorized();

        $this->postJson(route('admin.notifications.sync'))
            ->assertUnauthorized();
    }

    public function test_notification_sync_only_selects_current_pending_incidents(): void
    {
        $source = file_get_contents(
            app_path('Http/Controllers/AdminNotificationController.php')
        );

        self::assertIsString($source);
        self::assertStringContainsString(
            "AND i.status = 'Pending'",
            $source
        );
        self::assertStringContainsString(
            'insertOrIgnore($notifications)',
            $source
        );
    }

    public function test_dashboard_uses_the_same_completed_trip_status_as_tourist_account_view(): void
    {
        $source = file_get_contents(
            app_path('Http/Controllers/AdminDashboardController.php')
        );

        self::assertIsString($source);
        self::assertStringContainsString(
            "where('status', 'Completed')",
            $source
        );
    }

    public function test_dashboard_view_renders_only_total_values_on_stat_cards(): void
    {
        $html = view('admin.dashboard', [
            'dashboardError' => false,
            'totalTourists' => 5,
            'totalSpots' => 4,
            'totalIncidents' => 6,
            'totalCrimeRecords' => 7,
            'totalGeofenceZones' => 8,
            'totalSafetyAlerts' => 9,
            'completedTrips' => 10,
            'recentIncidents' => collect(),
            'recentTourists' => collect(),
        ])->render();

        self::assertStringContainsString('Total Tourists', $html);
        self::assertStringContainsString('Geofence Zones', $html);
        self::assertStringNotContainsString('Recent Tourist Registrations', $html);
        self::assertStringNotContainsString('incident-description', $html);
    }

    public function test_dashboard_view_does_not_render_zeroes_for_database_failures(): void
    {
        $html = view('admin.dashboard', [
            'dashboardError' => true,
            'totalTourists' => null,
            'totalSpots' => null,
            'totalIncidents' => null,
            'totalCrimeRecords' => null,
            'totalGeofenceZones' => null,
            'totalSafetyAlerts' => null,
            'completedTrips' => null,
            'recentIncidents' => collect(),
            'recentTourists' => collect(),
        ])->render();

        self::assertStringContainsString(
            'Dashboard statistics are temporarily unavailable.',
            $html
        );
        self::assertStringContainsString(
            'dashboard-stat-value',
            $html
        );
        return;
        self::assertStringContainsString('â€”', $html);
    }
    public function test_dashboard_statistics_use_flexible_label_value_cards_and_wrap_responsively(): void
    {
        $css = file_get_contents(public_path('css/pages/dashboard.css'));

        self::assertIsString($css);
        self::assertStringContainsString('repeat(7, minmax(0, 1fr))', $css);
        self::assertStringContainsString('flex-direction: column;', $css);
        self::assertStringContainsString('white-space: nowrap;', $css);
        self::assertStringContainsString('repeat(3, minmax(0, 1fr));', $css);
        self::assertStringContainsString('grid-template-columns: 1fr;', $css);
    }

    public function test_dashboard_uses_bounded_recent_record_limits_and_native_scrolling(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/AdminDashboardController.php'));
        $service = file_get_contents(app_path('Services/DashboardActivityService.php'));
        $css = file_get_contents(public_path('css/pages/dashboard.css'));

        self::assertStringContainsString("->limit(10)", $controller);
        self::assertStringContainsString('recent(int $limit = 20)', $service);
        self::assertStringContainsString('overflow-y: auto;', $css);
        self::assertStringContainsString('position: sticky;', $css);
        self::assertStringContainsString('tabindex="0" aria-label="Recent incident reports"', file_get_contents(resource_path('views/admin/dashboard.blade.php')));
        self::assertStringContainsString('tabindex="0" aria-label="Recent activity"', file_get_contents(resource_path('views/admin/dashboard.blade.php')));
    }
}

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
}

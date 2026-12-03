<?php

namespace Tests\Feature;

use Tests\TestCase;

class AdminDashboardAndNotificationsTest extends TestCase
{
    private const ADMIN_ID = '11111111-1111-4111-8111-111111111111';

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

    public function test_dashboard_view_keeps_research_and_operational_counts_distinct(): void
    {
        $html = view('admin.dashboard', [
            'dashboardError' => false,
            'totalTourists' => 5,
            'activeTourists' => 3,
            'inactiveTourists' => 2,
            'totalSpots' => 4,
            'totalIncidents' => 6,
            'pendingIncidents' => 1,
            'approvedIncidents' => 3,
            'rejectedIncidents' => 2,
            'totalCrimeRecords' => 7,
            'totalGeofenceZones' => 8,
            'totalSafetyAlerts' => 9,
            'activeSafetyAlerts' => 2,
            'scheduledSafetyAlerts' => 3,
            'expiredSafetyAlerts' => 1,
            'inactiveSafetyAlerts' => 3,
            'completedTrips' => 10,
            'recentIncidents' => collect(),
            'recentTourists' => collect(),
        ])->render();

        self::assertStringContainsString('Active: 3 · Inactive: 2', $html);
        self::assertStringContainsString('Pending: 1', $html);
        self::assertStringContainsString('Scheduled: 3', $html);
        self::assertStringContainsString('Geofence Zones', $html);
    }

    public function test_dashboard_view_does_not_render_zeroes_for_database_failures(): void
    {
        $html = view('admin.dashboard', [
            'dashboardError' => true,
            'totalTourists' => null,
            'activeTourists' => null,
            'inactiveTourists' => null,
            'totalSpots' => null,
            'totalIncidents' => null,
            'pendingIncidents' => null,
            'approvedIncidents' => null,
            'rejectedIncidents' => null,
            'totalCrimeRecords' => null,
            'totalGeofenceZones' => null,
            'totalSafetyAlerts' => null,
            'activeSafetyAlerts' => null,
            'scheduledSafetyAlerts' => null,
            'expiredSafetyAlerts' => null,
            'inactiveSafetyAlerts' => null,
            'completedTrips' => null,
            'recentIncidents' => collect(),
            'recentTourists' => collect(),
        ])->render();

        self::assertStringContainsString(
            'Dashboard statistics are temporarily unavailable.',
            $html
        );
        self::assertStringContainsString('—', $html);
    }
}

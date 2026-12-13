<?php

namespace Tests\Feature;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class SafetyAlertPresentationTest extends TestCase
{
    private function alert(): object
    {
        return (object) [
            'alert_id' => 16,
            'zone_id' => 4,
            'title' => 'Heavy Traffic Advisory',
            'message' => "Use an alternate route.\nExpect delays.",
            'alert_level' => 'Emergency',
            'effective_status' => 'active',
            'is_active' => true,
            'starts_at' => '2026-12-12 00:00:00',
            'ends_at' => null,
            'created_at' => '2026-12-11 12:00:00',
            'created_by' => 'admin-1',
            'creator_first_name' => 'Test',
            'creator_last_name' => 'Admin',
            'zone_name' => 'Downtown Zone',
            'zone_type' => 'High Risk',
            'radius_meters' => 250,
        ];
    }

    public function test_directory_contains_six_diagonal_kpis_and_custom_action_modal(): void
    {
        $alert = $this->alert();
        $alert->effective_status = 'active';

        $html = view('admin.safety-alerts.index', [
            'alerts' => new LengthAwarePaginator(new Collection([$alert]), 1, 8, 1, ['path' => '/admin/safety-alerts']),
            'totalAlerts' => 6,
            'activeAlerts' => 2,
            'inactiveAlerts' => 1,
            'scheduledAlerts' => 1,
            'expiredAlerts' => 2,
            'emergencyAlerts' => 3,
            'zones' => collect([(object) ['zone_id' => 4, 'zone_name' => 'Downtown Zone']]),
            'search' => '',
            'level' => 'all',
            'status' => 'all',
            'zone' => 'all',
        ])->render();

        foreach (['Total Alerts', 'Active', 'Inactive', 'Scheduled', 'Expired', 'Emergency'] as $label) {
            $this->assertStringContainsString($label, $html);
        }

        $this->assertStringContainsString('Delete Safety Alert?', $html);
        $this->assertStringContainsString('Heavy Traffic Advisory', $html);
        $this->assertStringContainsString('data-safety-action="deactivate"', $html);
        $this->assertStringNotContainsString('onsubmit="return confirm(', $html);
    }

    public function test_detail_view_removes_duplicate_status_fields_and_preserves_schedule(): void
    {
        $html = view('admin.safety-alerts.show', [
            'alert' => $this->alert(),
            'errors' => new ViewErrorBag(),
        ])->render();

        $this->assertStringContainsString('Alert Message', $html);
        $this->assertStringContainsString('Created By', $html);
        $this->assertStringContainsString('Geofence Zone', $html);
        $this->assertStringContainsString('No scheduled end', $html);
        $this->assertStringContainsString('Deactivate Safety Alert?', $html);
        $this->assertStringNotContainsString('<span>Alert Level</span>', $html);
        $this->assertStringNotContainsString('<span>Status</span>', $html);
    }
}

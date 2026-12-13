<?php

namespace Tests\Feature;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class IncidentReportPresentationTest extends TestCase
{
    public function test_directory_does_not_render_reporter_email(): void
    {
        $incident = (object) [
            'incident_id' => 'incident-1',
            'title' => 'Robbery Report',
            'incident_name' => 'Robbery',
            'other_type' => null,
            'status' => 'Pending',
            'created_at' => '2026-12-10 10:00:00',
            'first_name' => 'Fictional',
            'last_name' => 'Reporter',
        ];

        $html = view('admin.incident-reports.index', [
            'incidents' => new LengthAwarePaginator(
                new Collection([$incident]),
                1,
                8,
                1,
                ['path' => '/admin/incident-reports']
            ),
            'totalIncidents' => 1,
            'pendingIncidents' => 1,
            'approvedIncidents' => 0,
            'rejectedIncidents' => 0,
            'statisticsAvailable' => true,
            'incidentTypes' => collect(),
            'search' => '',
            'status' => 'all',
            'type' => 'all',
        ])->render();

        $this->assertStringContainsString('Total Reports', $html);
        $this->assertStringContainsString('Approved', $html);
        $this->assertStringContainsString('Rejected', $html);
        $this->assertStringContainsString('Delete Incident Report', $html);
        $this->assertStringContainsString('This action cannot be undone.', $html);
        $this->assertStringContainsString('data-incident-delete-modal', $html);
        $this->assertStringNotContainsString('onsubmit="return confirm(', $html);
        $this->assertStringNotContainsString('reporter@example.com', $html);
        $this->assertStringNotContainsString('Email Address', $html);
    }

    public function test_detail_view_renders_only_masked_reporter_contacts(): void
    {
        $rawEmail = 'fictionalreporter@example.com';
        $rawPhone = '09123456468';

        $incident = (object) [
            'incident_id' => 'incident-1',
            'title' => 'Robbery Report',
            'incident_name' => 'Robbery',
            'other_type' => null,
            'status' => 'Pending',
            'created_at' => '2026-12-10 10:00:00',
            'occurred_at' => null,
            'first_name' => 'Fictional',
            'last_name' => 'Reporter',
            'email' => '••••••••er@example.com',
            'phone_number' => '••••••••468',
            'description' => 'A fictional incident description.',
            'image_url' => null,
            'zone_id' => null,
            'zone_name' => null,
            'zone_type' => null,
            'latitude' => null,
            'longitude' => null,
            'proposed_latitude' => null,
            'proposed_longitude' => null,
            'verified_latitude' => null,
            'verified_longitude' => null,
            'review_version' => 0,
            'reviewed_by' => null,
            'reviewed_at' => null,
        ];

        $html = view('admin.incident-reports.show', [
            'incident' => $incident,
            'revisions' => collect(),
            'incidentV2Enabled' => true,
            'errors' => new ViewErrorBag(),
        ])->render();

        $this->assertStringContainsString('Incident Details', $html);
        $this->assertStringContainsString('••••••••er@example.com', $html);
        $this->assertStringContainsString('••••••••468', $html);
        $this->assertStringNotContainsString($rawEmail, $html);
        $this->assertStringNotContainsString($rawPhone, $html);
        $this->assertStringContainsString('initIncidentLocationMap', $html);
        $this->assertStringNotContainsString('unpkg.com/leaflet', $html);
        $this->assertStringNotContainsString('openstreetmap.org', $html);
    }
}

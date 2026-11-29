<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class IncidentReportWorkflowTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_incident_listing_requires_an_authenticated_admin(): void
    {
        $response = $this->get(route('admin.incident-reports.index'));

        $response->assertRedirect(route('admin.login'));
    }

    public function test_non_admin_cannot_review_an_incident(): void
    {
        $response = $this->withSession([
            'admin_user' => ['role' => 'tourist'],
        ])->patch(route('admin.incident-reports.status', 'incident-1'), [
            'status' => 'Approved',
        ]);

        $response->assertForbidden();
    }

    public function test_pending_incident_can_be_approved_once(): void
    {
        $incidentQuery = Mockery::mock();
        $updateQuery = Mockery::mock();

        $incidentQuery->shouldReceive('where')
            ->once()
            ->with('incident_id', 'incident-1')
            ->andReturnSelf();
        $incidentQuery->shouldReceive('first')
            ->once()
            ->andReturn((object) [
                'incident_id' => 'incident-1',
                'status' => 'Pending',
            ]);

        $updateQuery->shouldReceive('where')
            ->once()
            ->with('incident_id', 'incident-1')
            ->andReturnSelf();
        $updateQuery->shouldReceive('where')
            ->once()
            ->with('status', 'Pending')
            ->andReturnSelf();
        $updateQuery->shouldReceive('update')
            ->once()
            ->with(Mockery::on(function (array $values): bool {
                return $values['status'] === 'Approved'
                    && $values['reviewed_at'] instanceof \Illuminate\Support\Carbon;
            }))
            ->andReturn(1);

        DB::shouldReceive('table')
            ->once()
            ->with('incidents')
            ->andReturn($incidentQuery);
        DB::shouldReceive('table')
            ->once()
            ->with('incidents')
            ->andReturn($updateQuery);

        $response = $this->withSession([
            'admin_user' => ['role' => 'admin'],
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->patch(route('admin.incident-reports.status', 'incident-1'), [
            'status' => 'Approved',
        ]);

        $response->assertRedirect(
            route('admin.incident-reports.show', 'incident-1')
        );
    }

    public function test_reviewed_incident_cannot_be_reviewed_again(): void
    {
        $incidentQuery = Mockery::mock();

        $incidentQuery->shouldReceive('where')
            ->once()
            ->with('incident_id', 'incident-1')
            ->andReturnSelf();
        $incidentQuery->shouldReceive('first')
            ->once()
            ->andReturn((object) [
                'incident_id' => 'incident-1',
                'status' => 'Approved',
            ]);

        DB::shouldReceive('table')
            ->once()
            ->with('incidents')
            ->andReturn($incidentQuery);

        $response = $this->withSession([
            'admin_user' => ['role' => 'admin'],
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->patch(route('admin.incident-reports.status', 'incident-1'), [
            'status' => 'Rejected',
        ]);

        $response->assertStatus(409);
    }

    public function test_incident_image_endpoint_is_protected(): void
    {
        $response = $this->get(
            route('admin.incident-reports.image', 'incident-1')
        );

        $response->assertRedirect(route('admin.login'));
    }
}

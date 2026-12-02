<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class IncidentReportWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The application .env intentionally enables V2 maintenance mode during
        // cutover preparation. These tests must opt into their own mode so the
        // non-maintenance workflow cases remain deterministic.
        config([
            'services.incident_v2.enabled' => false,
            'services.incident_v2.maintenance' => false,
        ]);
    }

    protected function tearDown(): void
    {
        config(['services.incident_v2.enabled' => false, 'services.incident_v2.maintenance' => false]);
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

    public function test_v2_review_uses_bearer_rpc_and_does_not_write_directly(): void
    {
        config(['services.incident_v2.enabled' => true]);
        config(['services.supabase.url' => 'https://example.supabase.co', 'services.supabase.key' => 'publishable']);
        Http::fake(['https://example.supabase.co/*' => Http::response('2', 200)]);

        $query = Mockery::mock();
        $query->shouldReceive('where')->once()->with('incident_id', '7')->andReturnSelf();
        $query->shouldReceive('first')->once()->andReturn((object) ['incident_id' => 7, 'status' => 'Pending', 'review_version' => 0]);
        DB::shouldReceive('table')->once()->with('incidents')->andReturn($query);

        $response = $this->withSession([
            'admin_user' => ['id' => '11111111-1111-4111-8111-111111111111', 'role' => 'admin'],
            'supabase_access_token' => 'user-token',
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->patch(route('admin.incident-reports.status', 7), [
            'status' => 'Approved', 'expected_version' => 0,
            'latitude' => 10.31, 'longitude' => 123.88,
            'confirmed_location' => '1', 'reason' => 'Confirmed on map',
        ]);

        $response->assertRedirect(route('admin.incident-reports.show', 7));
        Http::assertSent(function ($request) {
            return str_ends_with($request->url(), '/rest/v1/rpc/review_incident_v2')
                && $request->header('Authorization')[0] === 'Bearer user-token'
                && $request['p_expected_version'] === 0;
        });
    }

    public function test_v2_correction_requires_reason_and_calls_correction_rpc(): void
    {
        config(['services.incident_v2.enabled' => true]);
        config(['services.supabase.url' => 'https://example.supabase.co', 'services.supabase.key' => 'publishable']);
        Http::fake(['https://example.supabase.co/*' => Http::response('3', 200)]);

        $response = $this->withSession([
            'admin_user' => ['id' => '11111111-1111-4111-8111-111111111111', 'role' => 'admin'],
            'supabase_access_token' => 'user-token', 'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->patch(route('admin.incident-reports.location', 7), [
            'expected_version' => 2, 'latitude' => 10.3, 'longitude' => 123.9,
            'reason' => 'Map pin corrected', 'confirmed_location' => '1',
        ]);

        $response->assertRedirect(route('admin.incident-reports.show', 7));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/rest/v1/rpc/correct_incident_location_v2'));
    }

    public function test_v2_stale_review_is_returned_as_conflict_without_legacy_fallback(): void
    {
        config(['services.incident_v2.enabled' => true]);
        config(['services.supabase.url' => 'https://example.supabase.co', 'services.supabase.key' => 'publishable']);
        Http::fake(['https://example.supabase.co/*' => Http::response(['code' => 'PT409'], 409)]);

        $query = Mockery::mock();
        $query->shouldReceive('where')->once()->with('incident_id', '7')->andReturnSelf();
        $query->shouldReceive('first')->once()->andReturn((object) ['incident_id' => 7, 'status' => 'Pending', 'review_version' => 1]);
        DB::shouldReceive('table')->once()->with('incidents')->andReturn($query);

        $response = $this->withSession([
            'admin_user' => ['id' => '11111111-1111-4111-8111-111111111111', 'role' => 'admin'],
            'supabase_access_token' => 'user-token', 'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->patch(route('admin.incident-reports.status', 7), [
            'status' => 'Rejected', 'expected_version' => 1, 'confirmed_location' => '1',
        ]);

        $response->assertStatus(409)->assertSee('changed');
    }

    public function test_v2_maintenance_mode_blocks_review(): void
    {
        config(['services.incident_v2.enabled' => true, 'services.incident_v2.maintenance' => true]);
        $query = Mockery::mock();
        $query->shouldReceive('where')->once()->with('incident_id', '7')->andReturnSelf();
        $query->shouldReceive('first')->once()->andReturn((object) ['incident_id' => 7, 'status' => 'Pending', 'review_version' => 0]);
        DB::shouldReceive('table')->once()->with('incidents')->andReturn($query);

        $response = $this->withSession([
            'admin_user' => ['id' => '11111111-1111-4111-8111-111111111111', 'role' => 'admin'],
            'supabase_access_token' => 'user-token', 'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->patch(route('admin.incident-reports.status', 7), [
            'status' => 'Rejected', 'expected_version' => 0, 'confirmed_location' => '1',
        ]);

        $response->assertStatus(503);
    }
}

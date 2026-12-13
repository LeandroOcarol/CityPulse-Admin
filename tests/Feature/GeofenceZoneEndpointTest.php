<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class GeofenceZoneEndpointTest extends TestCase
{
    private const ADMIN_ID = '11111111-1111-4111-8111-111111111111';

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function adminSession(): array
    {
        return [
            'admin_user' => [
                'id' => self::ADMIN_ID,
                'role' => 'admin',
            ],
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ];
    }

    private function zoneQuery(): Mockery\MockInterface
    {
        $query = Mockery::mock();
        $query->shouldReceive('leftJoin')->once()->with(
            'tourist_spots as ts',
            'ts.tourist_id',
            '=',
            'geofence_zones.tourist_id'
        )->andReturnSelf();
        $query->shouldReceive('where')->once()->with(
            'geofence_zones.zone_id',
            2
        )->andReturnSelf();
        $query->shouldReceive('whereIn')->once()->with(
            'geofence_zones.zone_type',
            ['Safe', 'Medium Risk', 'High Risk', 'Tourist']
        )->andReturnSelf();
        $query->shouldReceive('select')->once()->andReturnSelf();
        $query->shouldReceive('addSelect')->once()->with(
            'ts.name as tourist_spot_name'
        )->andReturnSelf();
        $query->shouldReceive('selectRaw')->twice()->andReturnSelf();
        $query->shouldReceive('first')->once()->andReturn((object) [
            'zone_id' => 2,
            'tourist_id' => 4,
            'created_by' => null,
            'zone_name' => 'Test Landmark Zone',
            'zone_type' => 'Tourist',
            'radius_meters' => 300,
            'alert_message' => 'Fictional notification',
            'tourist_spot_name' => 'Fictional Tourist Spot',
            'latitude' => 10.3157,
            'longitude' => 123.8854,
        ]);

        return $query;
    }

    public function test_view_endpoint_uses_qualified_joined_zone_query(): void
    {
        DB::shouldReceive('table')->once()->with('geofence_zones')->andReturn($this->zoneQuery());
        $incidentQuery = Mockery::mock();
        $incidentQuery->shouldReceive('where')->once()->with('zone_id', 2)->andReturnSelf();
        $incidentQuery->shouldReceive('exists')->once()->andReturn(false);
        DB::shouldReceive('table')->once()->with('incidents')->andReturn($incidentQuery);

        $response = $this->withSession($this->adminSession())
            ->get(route('admin.geofence-zones.show', 2));

        $response->assertOk()
            ->assertSee('Test Landmark Zone')
            ->assertSee('Fictional Tourist Spot')
            ->assertSee('Fictional notification');
    }

    public function test_edit_endpoint_uses_the_same_qualified_zone_query(): void
    {
        DB::shouldReceive('table')->once()->with('geofence_zones')->andReturn($this->zoneQuery());
        $spotsQuery = Mockery::mock();
        $spotsQuery->shouldReceive('select')->once()->andReturnSelf();
        $spotsQuery->shouldReceive('selectRaw')->twice()->andReturnSelf();
        $spotsQuery->shouldReceive('orderBy')->once()->with('name')->andReturnSelf();
        $spotsQuery->shouldReceive('get')->once()->andReturn(collect([
            (object) [
                'tourist_id' => 4,
                'name' => 'Fictional Tourist Spot',
                'latitude' => 10.3157,
                'longitude' => 123.8854,
            ],
        ]));
        DB::shouldReceive('table')->once()->with('tourist_spots')->andReturn($spotsQuery);

        $response = $this->withSession($this->adminSession())
            ->get(route('admin.geofence-zones.edit', 2));

        $response->assertOk()
            ->assertSee('Edit Geofence Zone')
            ->assertSee('value="10.3157"', false)
            ->assertSee('value="123.8854"', false)
            ->assertSee('value="300"', false)
            ->assertSee('Fictional notification');
    }
}

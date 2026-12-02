<?php

namespace Tests\Feature;

use App\Http\Controllers\TouristSpotController;
use App\Services\TouristSpotOperatingSchedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Mockery;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\File\UploadedFile as SymfonyUploadedFile;
use Tests\TestCase;

class B2AdministrativeWorkflowTest extends TestCase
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

    public function test_b2_routes_require_an_authenticated_admin(): void
    {
        foreach ([
            route('admin.tourist-spots.index'),
            route('admin.safety-alerts.index'),
            route('admin.geofence-zones.index'),
        ] as $url) {
            $this->get($url)->assertRedirect(route('admin.login'));
        }
    }

    public function test_tourist_spot_create_page_renders_for_an_authenticated_admin(): void
    {
        $categoryQuery = Mockery::mock();
        $categoryQuery->shouldReceive('whereNotNull')
            ->once()
            ->with('category')
            ->andReturnSelf();
        $categoryQuery->shouldReceive('where')
            ->once()
            ->with('category', '!=', '')
            ->andReturnSelf();
        $categoryQuery->shouldReceive('distinct')
            ->once()
            ->andReturnSelf();
        $categoryQuery->shouldReceive('orderBy')
            ->once()
            ->with('category')
            ->andReturnSelf();
        $categoryQuery->shouldReceive('pluck')
            ->once()
            ->with('category')
            ->andReturn(collect(['Historical Landmark']));

        DB::shouldReceive('table')
            ->once()
            ->with('tourist_spots')
            ->andReturn($categoryQuery);

        $response = $this->withSession($this->adminSession())
            ->get(route('admin.tourist-spots.create'));

        $response->assertOk()
            ->assertSee('Add Tourist Spot')
            ->assertSee('name="_token"', false)
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('name="latitude"', false)
            ->assertSee('name="longitude"', false)
            ->assertSee('Weekly schedule')
            ->assertSee('Open 24/7')
            ->assertSee('Hours not available')
            ->assertSee('Use the same hours for all open days')
            ->assertSee(
                'action="' . route('admin.tourist-spots.store') . '"',
                false
            );
    }

    public function test_tourist_spot_edit_page_renders_for_an_authenticated_admin(): void
    {
        $spotQuery = Mockery::mock();
        $spotQuery->shouldReceive('select')->once()->andReturnSelf();
        $spotQuery->shouldReceive('selectRaw')->twice()->andReturnSelf();
        $spotQuery->shouldReceive('where')
            ->once()
            ->with('tourist_id', 7)
            ->andReturnSelf();
        $spotQuery->shouldReceive('first')
            ->once()
            ->andReturn((object) [
                'tourist_id' => 7,
                'name' => 'Test Spot',
                'description' => 'Test description',
                'history' => null,
                'image_url' => null,
                'category' => 'Historical Landmark',
                'address' => 'Test address',
                'opening_hours' => null,
                'created_at' => now(),
                'is_active' => true,
                'latitude' => 10.3157,
                'longitude' => 123.8854,
            ]);

        $categoryQuery = Mockery::mock();
        $categoryQuery->shouldReceive('whereNotNull')
            ->once()
            ->with('category')
            ->andReturnSelf();
        $categoryQuery->shouldReceive('where')
            ->once()
            ->with('category', '!=', '')
            ->andReturnSelf();
        $categoryQuery->shouldReceive('distinct')
            ->once()
            ->andReturnSelf();
        $categoryQuery->shouldReceive('orderBy')
            ->once()
            ->with('category')
            ->andReturnSelf();
        $categoryQuery->shouldReceive('pluck')
            ->once()
            ->with('category')
            ->andReturn(collect(['Historical Landmark']));

        DB::shouldReceive('table')
            ->once()
            ->with('tourist_spots')
            ->andReturn($spotQuery);
        DB::shouldReceive('table')
            ->once()
            ->with('tourist_spots')
            ->andReturn($categoryQuery);

        $response = $this->withSession($this->adminSession())
            ->get(route('admin.tourist-spots.edit', 7));

        $response->assertOk()
            ->assertSee('Edit Tourist Spot')
            ->assertSee('name="_token"', false)
            ->assertSee('name="_method"', false)
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('name="latitude"', false)
            ->assertSee('name="longitude"', false)
            ->assertSee('Weekly schedule')
            ->assertSee('Open 24/7')
            ->assertSee('Hours not available');
    }

    public function test_shared_hours_submission_replaces_daily_times_for_every_open_day(): void
    {
        $scheduleService = Mockery::mock(TouristSpotOperatingSchedule::class)->makePartial();
        $scheduleService->shouldReceive('available')->once()->andReturnTrue();
        $this->app->instance(TouristSpotOperatingSchedule::class, $scheduleService);

        $request = Request::create('/', 'POST', [
            'schedule_mode' => 'weekly',
            'same_hours' => '1',
            'shared_opens_at' => '09:00',
            'shared_closes_at' => '16:00',
            'schedule' => collect(range(1, 7))->map(fn (int $day) => [
                'day_of_week' => $day,
                'status' => in_array($day, [2, 4, 6], true) ? 'open' : 'closed',
                'opens_at' => '07:15',
                'closes_at' => '22:45',
            ])->all(),
        ]);

        $method = new ReflectionMethod(TouristSpotController::class, 'scheduleRows');
        $method->setAccessible(true);
        $rows = $method->invoke(new TouristSpotController(), $request);

        self::assertCount(7, $rows);
        foreach ($rows as $row) {
            if ($row['status'] === 'open') {
                self::assertSame('09:00', $row['opens_at']);
                self::assertSame('16:00', $row['closes_at']);
            }
        }
    }

    public function test_existing_structured_schedule_loads_without_legacy_hours_reference(): void
    {
        $spot = (object) [
            'schedule_rows' => collect(range(1, 7))->map(fn (int $day) => [
                'day_of_week' => $day,
                'status' => $day === 1 ? 'closed' : 'open',
                'opens_at' => $day === 1 ? null : '09:00',
                'closes_at' => $day === 1 ? null : '16:00',
                'is_24_hours' => false,
            ])->all(),
        ];

        $html = view('admin.tourist-spots.partials.operating-schedule', [
            'spot' => $spot,
            'scheduleAvailable' => true,
        ])->render();

        self::assertStringContainsString('value="weekly"', $html);
        self::assertStringContainsString('value="09:00"', $html);
        self::assertStringNotContainsString('Existing hours', $html);
        self::assertStringNotContainsString('opening_hours', $html);
    }

    public function test_notification_bell_renders_empty_state_and_toggle_contract(): void
    {
        $html = view('admin.partials.topbar', [
            'notificationUnreadCount' => 0,
            'initialNotifications' => [],
            'notificationLoadSuccessful' => true,
        ])->render();

        self::assertStringContainsString(
            'id="citypulseNotificationButton"',
            $html
        );
        self::assertStringContainsString(
            'id="citypulseNotificationDropdown"',
            $html
        );
        self::assertStringContainsString(
            'No notifications yet',
            $html
        );
        self::assertStringContainsString(
            'button.addEventListener',
            $html
        );
        $css = file_get_contents(public_path('css/components.css'));

        self::assertIsString($css);
        self::assertStringContainsString(
            '.citypulse-notification-wrapper {',
            $css
        );
        self::assertStringNotContainsString(
            '+.citypulse-notification-wrapper {',
            $css
        );
    }

    public function test_invalid_tourist_spot_coordinates_are_rejected(): void
    {
        $response = $this->withSession($this->adminSession())
            ->post(route('admin.tourist-spots.store'), [
                'name' => 'Test Spot',
                'description' => 'Test description',
                'category' => 'Tourist',
                'latitude' => 91,
                'longitude' => 181,
            ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors(['latitude', 'longitude']);
    }

    public function test_tourist_spot_storage_failure_returns_a_validation_error(): void
    {
        Http::fake(fn () => Http::response([], 500));

        $photo = UploadedFile::createFromBase(
            new SymfonyUploadedFile(
                base_path('public/css/pages/tourist-spot-create.css'),
                'spot.jpg',
                'image/jpeg',
                null,
                true
            )
        );

        $method = new ReflectionMethod(
            TouristSpotController::class,
            'uploadSpotPhoto'
        );
        $method->setAccessible(true);

        try {
            $method->invoke(
                new TouristSpotController(),
                $photo,
                'Test Spot'
            );
            self::fail('Expected the Storage upload to fail.');
        } catch (\RuntimeException $exception) {
            self::assertSame(
                'The photo could not be uploaded to Supabase Storage.',
                $exception->getMessage()
            );
        }

        Http::assertSentCount(1);
    }

    public function test_invalid_safety_alert_level_and_dates_are_rejected(): void
    {
        $response = $this->withSession($this->adminSession())
            ->post(route('admin.safety-alerts.store'), [
                'zone_id' => null,
                'title' => 'Test alert',
                'message' => 'Test message',
                'alert_level' => 'Critical',
                'starts_at' => '2026-12-10 12:00',
                'ends_at' => '2026-12-09 12:00',
            ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors([
            'zone_id',
            'alert_level',
            'ends_at',
        ]);
    }

    public function test_invalid_geofence_coordinates_and_radius_are_rejected(): void
    {
        $response = $this->withSession($this->adminSession())
            ->post(route('admin.geofence-zones.store'), [
                'zone_name' => 'Test Zone',
                'zone_type' => 'Tourist',
                'latitude' => 91,
                'longitude' => 181,
                'radius_meters' => 0,
                'alert_message' => 'Test zone',
            ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors([
            'latitude',
            'longitude',
            'radius_meters',
        ]);
    }

    public function test_system_created_geofence_cannot_be_deleted(): void
    {
        $zoneQuery = Mockery::mock();
        $zoneQuery->shouldReceive('where')
            ->once()
            ->with('zone_id', 7)
            ->andReturnSelf();
        $zoneQuery->shouldReceive('whereIn')
            ->once()
            ->with('zone_type', ['Safe', 'Medium Risk', 'High Risk', 'Tourist'])
            ->andReturnSelf();
        $zoneQuery->shouldReceive('first')
            ->once()
            ->andReturn((object) [
                'zone_id' => 7,
                'zone_name' => 'System Zone',
                'tourist_id' => null,
                'created_by' => null,
            ]);

        DB::shouldReceive('table')
            ->once()
            ->with('geofence_zones')
            ->andReturn($zoneQuery);

        $response = $this->withSession($this->adminSession())
            ->delete(route('admin.geofence-zones.destroy', 7));

        $response->assertRedirect(route('admin.geofence-zones.index'));
        $response->assertSessionHasErrors('delete');
    }

    public function test_incident_linked_admin_geofence_cannot_be_deleted(): void
    {
        $zoneQuery = Mockery::mock();
        $incidentQuery = Mockery::mock();

        $zoneQuery->shouldReceive('where')
            ->once()
            ->with('zone_id', 8)
            ->andReturnSelf();
        $zoneQuery->shouldReceive('whereIn')
            ->once()
            ->with('zone_type', ['Safe', 'Medium Risk', 'High Risk', 'Tourist'])
            ->andReturnSelf();
        $zoneQuery->shouldReceive('first')
            ->once()
            ->andReturn((object) [
                'zone_id' => 8,
                'zone_name' => 'Admin Zone',
                'tourist_id' => null,
                'created_by' => self::ADMIN_ID,
            ]);

        $incidentQuery->shouldReceive('where')
            ->once()
            ->with('zone_id', 8)
            ->andReturnSelf();
        $incidentQuery->shouldReceive('exists')
            ->once()
            ->andReturn(true);

        DB::shouldReceive('table')
            ->once()
            ->with('geofence_zones')
            ->andReturn($zoneQuery);
        DB::shouldReceive('table')
            ->once()
            ->with('incidents')
            ->andReturn($incidentQuery);

        $response = $this->withSession($this->adminSession())
            ->delete(route('admin.geofence-zones.destroy', 8));

        $response->assertRedirect(route('admin.geofence-zones.index'));
        $response->assertSessionHasErrors('delete');
    }
}

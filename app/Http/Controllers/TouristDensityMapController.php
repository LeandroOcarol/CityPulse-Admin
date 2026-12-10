<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Services\TouristSpotOperatingSchedule;
use App\Services\TouristDensityAggregator;
use App\Services\TouristDensityDemoDataset;

class TouristDensityMapController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | TOURIST DENSITY CONFIGURATION
    |--------------------------------------------------------------------------
    |
    | GRID_SIZE:
    | 0.02 degrees of latitude is approximately 2.2 km.
    | Longitude distance varies depending on latitude.
    |
    | ACTIVITY_WINDOW_MINUTES:
    | Only tourist locations updated within the last
    | 15 minutes are included.
    |
    | MINIMUM_GROUP_SIZE:
    | An area must contain at least 5 distinct tourists
    | before its aggregated count can be displayed.
    |
    | These are provisional privacy safeguards.
    |
    */

    private const GRID_SIZE = TouristDensityAggregator::GRID_SIZE;

    private const ACTIVITY_WINDOW_MINUTES = TouristDensityAggregator::ACTIVITY_WINDOW_MINUTES;

    private const MINIMUM_GROUP_SIZE = TouristDensityAggregator::MINIMUM_GROUP_SIZE;

    public function index()
    {
        /*
        |--------------------------------------------------------------------------
        | ADMIN AUTHENTICATION
        |--------------------------------------------------------------------------
        */

        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        /*
        |--------------------------------------------------------------------------
        | AGGREGATED TOURIST DENSITY
        |--------------------------------------------------------------------------
        |
        | Individual tourist identities and exact locations
        | must not be sent to the Admin Dashboard.
        |
        | The aggregation happens inside PostgreSQL.
        |
        | Only the center of each geographic grid cell
        | and its aggregate count are returned.
        |
        */

        $gridSize = self::GRID_SIZE;

        $cutoff = Carbon::now('UTC')
            ->subMinutes(self::ACTIVITY_WINDOW_MINUTES);

        // Density is a read-only path and must always use the least-privilege
        // runtime role whose RLS policy enforces location consent.
        $runtime = null;
        $densityError = false;
        $demoMode = (bool) config('tourist_density.demo_mode', false);
        $demoNow = Carbon::now('UTC');

        $densityAreas = $demoMode
            ? app(TouristDensityAggregator::class)->aggregate(
                app(TouristDensityDemoDataset::class)->rows($demoNow),
                $demoNow
            )
            : [];

        /*
        |--------------------------------------------------------------------------
        | GRID COORDINATE EXPRESSIONS
        |--------------------------------------------------------------------------
        */

        $latitudeGridExpression = "
            FLOOR(
                extensions.ST_Y(
                    ul.location::extensions.geometry
                ) / {$gridSize}
            )
        ";

        $longitudeGridExpression = "
            FLOOR(
                extensions.ST_X(
                    ul.location::extensions.geometry
                ) / {$gridSize}
            )
        ";

        $latitudeCenterExpression = "
            (
                ({$latitudeGridExpression} + 0.5)
                * {$gridSize}
            )
        ";

        $longitudeCenterExpression = "
            (
                ({$longitudeGridExpression} + 0.5)
                * {$gridSize}
            )
        ";

        /*
        |--------------------------------------------------------------------------
        | QUERY AGGREGATED DENSITY
        |--------------------------------------------------------------------------
        */

        try {
            $runtime = DB::connection('pgsql_runtime');

            if (! $demoMode) {
                $densityAreas = $runtime->table('user_locations as ul')
            ->join(
                'profiles as p',
                'p.id',
                '=',
                'ul.user_id'
            )
            ->where('p.role', 'tourist')
            ->where('p.is_active', true)
            ->whereNotNull('ul.location')
            ->where(
                'ul.updated_at',
                '>=',
                $cutoff
            )
            ->selectRaw(
                "{$latitudeCenterExpression}
                AS latitude"
            )
            ->selectRaw(
                "{$longitudeCenterExpression}
                AS longitude"
            )
            ->selectRaw(
                'COUNT(DISTINCT ul.user_id)
                AS tourist_count'
            )
            ->groupByRaw(
                "{$latitudeGridExpression},
                {$longitudeGridExpression}"
            )
            ->havingRaw(
                'COUNT(DISTINCT ul.user_id) >= ?',
                [self::MINIMUM_GROUP_SIZE]
            )
            ->orderByDesc('tourist_count')
            ->get()
            ->map(function ($area) {

                return [
                    'latitude' => round(
                        (float) $area->latitude,
                        5
                    ),

                    'longitude' => round(
                        (float) $area->longitude,
                        5
                    ),

                    'tourist_count' => (int)
                        $area->tourist_count,
                ];

            })
            ->values()
                ->all();
            }

        /*
        |--------------------------------------------------------------------------
        | ACTIVE TOURIST SPOTS
        |--------------------------------------------------------------------------
        |
        | These are public destination coordinates,
        | not individual tourist coordinates.
        |
        */

            $touristSpots = $runtime->table('tourist_spots')
            ->where('is_active', true)
            ->whereNotNull('location')
            ->select(
                'tourist_id',
                'name',
                'category',
                'address',
                'opening_hours'
            )
            ->selectRaw(
                'extensions.ST_Y(
                    location::extensions.geometry
                ) AS latitude'
            )
            ->selectRaw(
                'extensions.ST_X(
                    location::extensions.geometry
                ) AS longitude'
            )
            ->orderBy('name')
            ->get();

        $scheduleService = app(TouristSpotOperatingSchedule::class);
        $scheduleRows = $scheduleService->load($touristSpots->pluck('tourist_id')->all());
        $touristSpots = $touristSpots->map(function ($spot) use ($scheduleService, $scheduleRows) {
            $rows = $scheduleRows[$spot->tourist_id] ?? [];
            $spot->schedule_summary = $rows ? $scheduleService->summary($rows) : ($spot->opening_hours ?? null);
            $spot->schedule_status = $rows ? $scheduleService->currentStatus($rows) : 'Hours Unknown';
            return $spot;
        });

        // The identifier is needed only for the server-side schedule lookup;
        // never include it in the browser payload.
        $touristSpots = $touristSpots->map(function ($spot) {
            unset($spot->tourist_id);
            return $spot;
        });

        /*
        |--------------------------------------------------------------------------
        | GEOFENCE ZONES
        |--------------------------------------------------------------------------
        |
        | Preserve existing geographic safety zones.
        | They may still be needed for the future
        | Geofence Zone Management module.
        |
        */

            $geofenceZones = $runtime->table('geofence_zones as gz')
            ->leftJoin(
                'tourist_spots as ts',
                'ts.tourist_id',
                '=',
                'gz.tourist_id'
            )
            ->whereNotNull('gz.center')
            ->select(
                'gz.zone_id',
                'gz.zone_name',
                'gz.zone_type',
                'gz.radius_meters',
                'gz.alert_message',
                'ts.name as tourist_spot_name'
            )
            ->selectRaw(
                'extensions.ST_Y(
                    gz.center::extensions.geometry
                ) AS latitude'
            )
            ->selectRaw(
                'extensions.ST_X(
                    gz.center::extensions.geometry
                ) AS longitude'
            )
            ->orderBy('gz.zone_name')
                ->get();
        } catch (\Throwable $exception) {
            report($exception);

            // An unavailable database is not an empty density result. Keep
            // the page renderable without exposing SQL details or raw data.
            if (! $demoMode) {
                $densityAreas = [];
            }
            $touristSpots = collect();
            $geofenceZones = collect();
            $densityError = ! $demoMode;
        }

        /*
        |--------------------------------------------------------------------------
        | DENSITY SUMMARY
        |--------------------------------------------------------------------------
        |
        | Summary values include only areas that meet
        | the minimum privacy threshold.
        |
        | Suppressed smaller groups are not counted.
        |
        */

        $visibleAreaCount = count($densityAreas);

        $visibleTouristCount = array_sum(
            array_column(
                $densityAreas,
                'tourist_count'
            )
        );

        $highestAreaCount = $visibleAreaCount > 0
            ? max(
                array_column(
                    $densityAreas,
                    'tourist_count'
                )
            )
            : 0;

        /*
        |--------------------------------------------------------------------------
        | RETURN TOURIST DENSITY VIEW
        |--------------------------------------------------------------------------
        */

        return view(
            'admin.tourist-density-map.index',
            [
                'densityAreas' => $densityAreas,

                'visibleAreaCount' => $visibleAreaCount,

                'visibleTouristCount' => $visibleTouristCount,

                'highestAreaCount' => $highestAreaCount,

                'minimumGroupSize' => self::MINIMUM_GROUP_SIZE,

                'activityWindowMinutes' =>
                    self::ACTIVITY_WINDOW_MINUTES,

                'touristSpots' => $touristSpots,

                'geofenceZones' => $geofenceZones,

                'densityError' => $densityError,

                'demoMode' => $demoMode,
            ]
        );
    }
}

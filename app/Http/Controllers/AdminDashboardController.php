<?php

namespace App\Http\Controllers;

use App\Services\DashboardActivityService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AdminDashboardController extends Controller
{
    public function index(DashboardActivityService $activityService)
    {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        $dashboardError = false;

        $incidentSourceAvailable = true;

        try {
            $dashboardCounts = DB::query()
                ->selectSub(
                    DB::table('profiles')
                        ->where('role', 'tourist')
                        ->selectRaw('COUNT(*)'),
                    'total_tourists'
                )
                ->selectSub(DB::table('tourist_spots')->selectRaw('COUNT(*)'), 'total_spots')
                ->selectSub(DB::table('incidents')->selectRaw('COUNT(*)'), 'total_incidents')
                ->selectSub(DB::table('crime_data')->selectRaw('COUNT(*)'), 'total_crime_records')
                ->selectSub(DB::table('geofence_zones')->selectRaw('COUNT(*)'), 'total_geofence_zones')
                ->selectSub(DB::table('safety_alerts')->selectRaw('COUNT(*)'), 'total_safety_alerts')
                ->selectSub(DB::table('trip_history')->where('status', 'Completed')->selectRaw('COUNT(*)'), 'completed_trips')
                ->first();

            $totalTourists = (int) $dashboardCounts->total_tourists;
            $totalSpots = (int) $dashboardCounts->total_spots;
            $totalIncidents = (int) $dashboardCounts->total_incidents;
            $totalCrimeRecords = (int) $dashboardCounts->total_crime_records;
            $totalGeofenceZones = (int) $dashboardCounts->total_geofence_zones;
            $totalSafetyAlerts = (int) $dashboardCounts->total_safety_alerts;
            $completedTrips = (int) $dashboardCounts->completed_trips;
        } catch (\Throwable $exception) {
            report($exception);
            $dashboardError = true;
            foreach ([
                'totalTourists', 'totalSpots', 'totalIncidents', 'totalCrimeRecords',
                'totalGeofenceZones', 'totalSafetyAlerts', 'completedTrips',
            ] as $metric) {
                $$metric = null;
            }
        }

        try {
            $recentIncidents = DB::table('incidents as i')
                ->leftJoin('incident_types as it', 'it.type_id', '=', 'i.type_id')
                ->select(['i.status', 'i.created_at', 'it.report_category', 'it.incident_name'])
                ->orderByDesc('i.created_at')
                ->limit(10)
                ->get()
                ->map(function (object $incident): object {
                    $incident->display_date = $this->formatDate($incident->created_at ?? null);
                    $incidentName = trim((string) ($incident->incident_name ?? ''));
                    $incident->incident_category = $incidentName !== ''
                        && !in_array(strtolower($incidentName), ['official', 'community'], true)
                        ? $incidentName
                        : 'Incident Report';

                    return $incident;
                });
        } catch (\Throwable $exception) {
            report($exception);
            $incidentSourceAvailable = false;
            $recentIncidents = collect();
        }

        $activity = $activityService->recent();

        return view('admin.dashboard', compact(
            'totalTourists',
            'totalSpots',
            'totalIncidents',
            'totalCrimeRecords',
            'totalGeofenceZones',
            'totalSafetyAlerts',
            'completedTrips',
            'recentIncidents',
            'dashboardError',
            'incidentSourceAvailable'
        ) + [
            'recentActivities' => $activity['items'],
            'activitySourcesAvailable' => $activity['available'],
        ]);
    }

    private function formatDate(mixed $value): string
    {
        if ($value === null || trim((string) $value) === '') {
            return 'Unavailable';
        }

        try {
            return Carbon::parse($value)
                ->setTimezone(config('app.timezone'))
                ->format('M d, Y');
        } catch (\Throwable) {
            return 'Unavailable';
        }
    }
}

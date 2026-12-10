<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

class AdminDashboardController extends Controller
{
    public function index()
    {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        $dashboardError = false;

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
                ->selectSub(DB::table('trip_history')->where('status', 'completed')->selectRaw('COUNT(*)'), 'completed_trips')
                ->first();

            $totalTourists = (int) $dashboardCounts->total_tourists;
            $totalSpots = (int) $dashboardCounts->total_spots;
            $totalIncidents = (int) $dashboardCounts->total_incidents;
            $totalCrimeRecords = (int) $dashboardCounts->total_crime_records;
            $totalGeofenceZones = (int) $dashboardCounts->total_geofence_zones;
            $totalSafetyAlerts = (int) $dashboardCounts->total_safety_alerts;
            $completedTrips = (int) $dashboardCounts->completed_trips;
            $recentIncidents = DB::table('incidents')->select(['title', 'description', 'status', 'created_at'])->orderByDesc('created_at')->limit(5)->get();
            $recentTourists = DB::table('profiles')->where('role', 'tourist')->select(['first_name', 'last_name', 'profile_image_url', 'created_at'])->orderByDesc('created_at')->limit(5)->get();
        } catch (\Throwable $exception) {
            report($exception);
            $dashboardError = true;
            $recentIncidents = collect();
            $recentTourists = collect();
            foreach ([
                'totalTourists', 'totalSpots', 'totalIncidents', 'totalCrimeRecords',
                'totalGeofenceZones', 'totalSafetyAlerts', 'completedTrips',
            ] as $metric) {
                $$metric = null;
            }
        }

        return view('admin.dashboard', compact(
            'totalTourists',
            'totalSpots',
            'totalIncidents',
            'totalCrimeRecords',
            'totalGeofenceZones',
            'totalSafetyAlerts',
            'completedTrips',
            'recentIncidents',
            'recentTourists',
            'dashboardError'
        ));
    }
}

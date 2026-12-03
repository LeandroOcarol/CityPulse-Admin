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
            $now = now()->utc()->toDateTimeString();

            $dashboardCounts = DB::query()
                ->selectSub(
                    DB::table('profiles')
                        ->where('role', 'tourist')
                        ->selectRaw('COUNT(*)'),
                    'total_tourists'
                )
                ->selectSub(
                    DB::table('profiles')
                        ->where('role', 'tourist')
                        ->where('is_active', true)
                        ->selectRaw('COUNT(*)'),
                    'active_tourists'
                )
                ->selectSub(
                    DB::table('profiles')
                        ->where('role', 'tourist')
                        ->where('is_active', false)
                        ->selectRaw('COUNT(*)'),
                    'inactive_tourists'
                )
                ->selectSub(DB::table('tourist_spots')->selectRaw('COUNT(*)'), 'total_spots')
                ->selectSub(DB::table('incidents')->selectRaw('COUNT(*)'), 'total_incidents')
                ->selectSub(DB::table('incidents')->where('status', 'Pending')->selectRaw('COUNT(*)'), 'pending_incidents')
                ->selectSub(DB::table('incidents')->where('status', 'Approved')->selectRaw('COUNT(*)'), 'approved_incidents')
                ->selectSub(DB::table('incidents')->where('status', 'Rejected')->selectRaw('COUNT(*)'), 'rejected_incidents')
                ->selectSub(DB::table('crime_data')->selectRaw('COUNT(*)'), 'total_crime_records')
                ->selectSub(DB::table('geofence_zones')->selectRaw('COUNT(*)'), 'total_geofence_zones')
                ->selectSub(DB::table('safety_alerts')->selectRaw('COUNT(*)'), 'total_safety_alerts')
                ->selectSub(DB::table('safety_alerts')->where('is_active', false)->selectRaw('COUNT(*)'), 'inactive_safety_alerts')
                ->selectSub(DB::table('safety_alerts')->where('is_active', true)->where('starts_at', '>', $now)->selectRaw('COUNT(*)'), 'scheduled_safety_alerts')
                ->selectSub(DB::table('safety_alerts')->where('is_active', true)->whereNotNull('ends_at')->where('ends_at', '<=', $now)->selectRaw('COUNT(*)'), 'expired_safety_alerts')
                ->selectSub(DB::table('safety_alerts')->where('is_active', true)->where(function ($query) use ($now) {
                    $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
                })->where(function ($query) use ($now) {
                    $query->whereNull('ends_at')->orWhere('ends_at', '>', $now);
                })->selectRaw('COUNT(*)'), 'active_safety_alerts')
                ->selectSub(DB::table('trip_history')->where('status', 'completed')->selectRaw('COUNT(*)'), 'completed_trips')
                ->first();

            $totalTourists = (int) $dashboardCounts->total_tourists;
            $activeTourists = (int) $dashboardCounts->active_tourists;
            $inactiveTourists = (int) $dashboardCounts->inactive_tourists;
            $totalSpots = (int) $dashboardCounts->total_spots;
            $totalIncidents = (int) $dashboardCounts->total_incidents;
            $pendingIncidents = (int) $dashboardCounts->pending_incidents;
            $approvedIncidents = (int) $dashboardCounts->approved_incidents;
            $rejectedIncidents = (int) $dashboardCounts->rejected_incidents;
            $totalCrimeRecords = (int) $dashboardCounts->total_crime_records;
            $totalGeofenceZones = (int) $dashboardCounts->total_geofence_zones;
            $totalSafetyAlerts = (int) $dashboardCounts->total_safety_alerts;
            $activeSafetyAlerts = (int) $dashboardCounts->active_safety_alerts;
            $scheduledSafetyAlerts = (int) $dashboardCounts->scheduled_safety_alerts;
            $expiredSafetyAlerts = (int) $dashboardCounts->expired_safety_alerts;
            $inactiveSafetyAlerts = (int) $dashboardCounts->inactive_safety_alerts;
            $completedTrips = (int) $dashboardCounts->completed_trips;

            $recentIncidents = DB::table('incidents')->select(['title', 'description', 'status', 'created_at'])->orderByDesc('created_at')->limit(5)->get();
            $recentTourists = DB::table('profiles')->where('role', 'tourist')->select(['first_name', 'last_name', 'profile_image_url', 'created_at'])->orderByDesc('created_at')->limit(5)->get();
        } catch (\Throwable $exception) {
            report($exception);
            $dashboardError = true;
            $recentIncidents = collect();
            $recentTourists = collect();
            foreach ([
                'totalTourists', 'activeTourists', 'inactiveTourists', 'totalSpots',
                'totalIncidents', 'pendingIncidents', 'approvedIncidents',
                'rejectedIncidents', 'totalCrimeRecords', 'totalGeofenceZones',
                'totalSafetyAlerts', 'activeSafetyAlerts', 'scheduledSafetyAlerts',
                'expiredSafetyAlerts', 'inactiveSafetyAlerts', 'completedTrips',
            ] as $metric) {
                $$metric = null;
            }
        }

        return view('admin.dashboard', compact(
            'totalTourists',
            'activeTourists',
            'inactiveTourists',
            'totalSpots',
            'totalIncidents',
            'pendingIncidents',
            'approvedIncidents',
            'rejectedIncidents',
            'totalCrimeRecords',
            'totalGeofenceZones',
            'totalSafetyAlerts',
            'activeSafetyAlerts',
            'scheduledSafetyAlerts',
            'expiredSafetyAlerts',
            'inactiveSafetyAlerts',
            'completedTrips',
            'recentIncidents',
            'recentTourists',
            'dashboardError'
        ));
    }
}

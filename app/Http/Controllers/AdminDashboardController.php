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

        $dashboardCounts = DB::query()
            ->selectSub(
                DB::table('profiles')
                    ->where('role', 'tourist')
                    ->selectRaw('COUNT(*)'),
                'total_tourists'
            )
            ->selectSub(
                DB::table('tourist_spots')
                    ->selectRaw('COUNT(*)'),
                'total_spots'
            )
            ->selectSub(
                DB::table('incidents')
                    ->selectRaw('COUNT(*)'),
                'total_incidents'
            )
            ->selectSub(
                DB::table('crime_data')
                    ->selectRaw('COUNT(*)'),
                'total_crime_records'
            )
            ->selectSub(
                DB::table('safety_alerts')
                    ->selectRaw('COUNT(*)'),
                'total_safety_alerts'
            )
            ->selectSub(
                DB::table('trip_history')
                    ->where('status', 'completed')
                    ->selectRaw('COUNT(*)'),
                'completed_trips'
            )
            ->first();

        $totalTourists = (int) ($dashboardCounts->total_tourists ?? 0);
        $totalSpots = (int) ($dashboardCounts->total_spots ?? 0);
        $totalIncidents = (int) ($dashboardCounts->total_incidents ?? 0);
        $totalCrimeRecords = (int) ($dashboardCounts->total_crime_records ?? 0);
        $totalSafetyAlerts = (int) ($dashboardCounts->total_safety_alerts ?? 0);
        $completedTrips = (int) ($dashboardCounts->completed_trips ?? 0);

        $recentIncidents = DB::table('incidents')
            ->select([
                'title',
                'description',
                'status',
                'created_at',
            ])
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        $recentTourists = DB::table('profiles')
            ->where('role', 'tourist')
            ->select([
                'first_name',
                'last_name',
                'profile_image_url',
                'created_at',
            ])
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        return view('admin.dashboard', compact(
            'totalTourists',
            'totalSpots',
            'totalIncidents',
            'totalCrimeRecords',
            'totalSafetyAlerts',
            'completedTrips',
            'recentIncidents',
            'recentTourists'
        ));
    }
}

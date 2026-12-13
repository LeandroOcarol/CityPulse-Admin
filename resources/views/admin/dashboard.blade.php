@extends('admin.layouts.app')

@section('title', 'CityPulse | Dashboard')
@section('body-class', 'dashboard-page')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/dashboard.css') }}">
@endpush

@section('content')
<div class="dashboard-header">
    <h1>Dashboard</h1>
</div>

<section class="dashboard-actions">
    <a href="{{ route('admin.tourist-spots.create') }}" class="action-button action-button-green">Add Tourist Spot</a>
    <a href="{{ route('admin.datasets.create') }}" class="action-button action-button-orange">Upload Dataset</a>
    <a href="{{ route('admin.safety-alerts.create') }}" class="action-button action-button-green">Create Safety Alert</a>
    <a href="{{ route('admin.reports.index') }}" class="action-button action-button-dark">Generate Report</a>
</section>

@if($dashboardError)
    <div class="dashboard-panel dashboard-empty">Dashboard statistics are temporarily unavailable. Please try again later.</div>
@endif

<section class="dashboard-stats" aria-label="Dashboard statistics">
    @foreach([
        'Total Tourists' => $totalTourists,
        'Tourist Spots' => $totalSpots,
        'Incident Reports' => $totalIncidents,
        'Crime Records' => $totalCrimeRecords,
        'Safety Alerts' => $totalSafetyAlerts,
        'Completed Trips' => $completedTrips,
        'Geofence Zones' => $totalGeofenceZones,
    ] as $label => $value)
        @if ($label === 'Crime Records')<a class="dashboard-stat-card dashboard-stat-card-link" href="{{ route('admin.datasets.index', ['tab' => 'crime']) }}">@else<div class="dashboard-stat-card">@endif
            <div class="dashboard-stat-title">{{ $label }}</div>
            <div class="dashboard-stat-value">
                {{ $value === null ? 'Unavailable' : number_format($value) }}
            </div>
        @if ($label === 'Crime Records')</a>@else</div>@endif
    @endforeach
</section>

<div class="dashboard-main-grid">
    <section class="dashboard-panel">
        <div class="dashboard-panel-header">
            <h2>Recent Incident Reports</h2>
            <a href="{{ route('admin.incident-reports.index') }}" class="panel-link">View All</a>
        </div>

        <div class="dashboard-table-wrapper" tabindex="0" aria-label="Recent incident reports">
            <table class="dashboard-table">
                <thead>
                    <tr>
                        <th>Incident</th>
                        <th>Status</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentIncidents ?? [] as $incident)
                        @php
                            $incidentStatus = strtolower((string) ($incident->status ?? 'pending'));
                            $incidentStatusClass = preg_replace('/[^a-z0-9-]/', '-', $incidentStatus) ?: 'pending';
                        @endphp
                        <tr>
                            <td><div class="incident-title">{{ $incident->incident_category ?? 'Incident Report' }}</div></td>
                            <td><span class="status-badge status-{{ $incidentStatusClass }}">{{ $incident->status ?? 'Pending' }}</span></td>
                            <td>{{ $incident->display_date ?? 'Unavailable' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="dashboard-empty">{{ ($incidentSourceAvailable ?? true) ? 'No incident reports found.' : 'Incident reports are temporarily unavailable.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="dashboard-panel">
        <div class="dashboard-panel-header">
            <h2>Recent Activity</h2>
        </div>

        <div class="activity-list" tabindex="0" aria-label="Recent activity">
            @forelse($recentActivities ?? [] as $activity)
                <div class="activity-item">
                    <span class="activity-dot" aria-hidden="true"></span>
                    <div class="activity-item-content">
                        <strong>{{ $activity['title'] }}</strong>
                        @if(!empty($activity['description']))
                            <span>{{ $activity['description'] }}</span>
                        @endif
                        <time datetime="{{ $activity['timestamp_iso'] }}">{{ $activity['timestamp'] }}</time>
                    </div>
                </div>
            @empty
                <div class="activity-item">
                    <div class="dashboard-empty">
                        {{ ($activitySourcesAvailable ?? true) ? 'No recent activity.' : 'Recent activity is temporarily unavailable.' }}
                    </div>
                </div>
            @endforelse

            @if(!empty($recentActivities) && !($activitySourcesAvailable ?? true))
                <div class="activity-availability-note">Some activity sources are temporarily unavailable.</div>
            @endif
        </div>
    </section>
</div>
@endsection

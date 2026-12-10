<aside class="sidebar" id="citypulseSidebar" aria-label="Primary navigation">

    <div class="sidebar-brand">
        <img
            class="brand-logo"
            src="{{ asset('images/citypulse-logo-symbol.png') }}"
            alt="CityPulse logo"
        >

        <div>
            <div class="brand-name">CityPulse</div>
            <div class="brand-subtitle">Admin Portal</div>
        </div>
    </div>

    <nav class="sidebar-menu">
        <a
            href="{{ route('admin.dashboard') }}"
            class="menu-item {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}"
        >
            Dashboard
        </a>

        <div class="menu-title">MANAGEMENT</div>

        <a href="{{ route('admin.tourist-accounts.index') }}" class="menu-item {{ request()->routeIs('admin.tourist-accounts.*') ? 'active' : '' }}">Tourist Accounts</a>
        <a href="{{ route('admin.tourist-spots.index') }}" class="menu-item {{ request()->routeIs('admin.tourist-spots.*') ? 'active' : '' }}">Tourist Spots</a>
        <a href="{{ route('admin.geofence-zones.index') }}" class="menu-item {{ request()->routeIs('admin.geofence-zones.*') ? 'active' : '' }}">Geofence Zones</a>
        <a href="{{ route('admin.incident-reports.index') }}" class="menu-item {{ request()->routeIs('admin.incident-reports.*') ? 'active' : '' }}">Incident Report</a>
        <a href="{{ route('admin.safety-alerts.index') }}" class="menu-item {{ request()->routeIs('admin.safety-alerts.*') ? 'active' : '' }}">Safety Alerts</a>

        <a href="{{ route('admin.crime-records.index') }}" class="menu-item {{ request()->routeIs('admin.crime-records.*') ? 'active' : '' }}">Crime Record</a>
        <a href="{{ route('admin.ratings-feedback.index') }}" class="menu-item {{ request()->routeIs('admin.ratings-feedback.*') ? 'active' : '' }}">Ratings &amp; Feedback</a>

        <div class="menu-title">ANALYTICS</div>

        <a href="{{ route('admin.safety-heat-map.index') }}" class="menu-item {{ request()->routeIs('admin.safety-heat-map.*') ? 'active' : '' }}">Safety Heat Map</a>
        <a href="{{ route('admin.predictive-analytics.index') }}" class="menu-item {{ request()->routeIs('admin.predictive-analytics.*') ? 'active' : '' }}">Predictive Analytics</a>
        <a href="{{ route('admin.tourist-density-map.index') }}" class="menu-item {{ request()->routeIs('admin.tourist-density-map.*') ? 'active' : '' }}">Tourist Density Map</a>
        <a href="{{ route('admin.datasets.index') }}" class="menu-item {{ request()->routeIs('admin.datasets.*') ? 'active' : '' }}">Dataset Management</a>
        <a href="{{ route('admin.reports.index') }}" class="menu-item {{ request()->routeIs('admin.reports.*') ? 'active' : '' }}">Reports</a>

        <div class="menu-title">SYSTEM</div>

        <a href="#" class="menu-item">Settings</a>

        <form method="POST" action="{{ route('admin.logout') }}">
            @csrf
            <button type="submit" class="menu-item logout-item">Logout</button>
        </form>
    </nav>
</aside>

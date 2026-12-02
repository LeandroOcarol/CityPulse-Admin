
<aside class="sidebar" id="citypulseSidebar" aria-label="Primary navigation">

    <!-- Brand -->

    <div class="sidebar-brand">

        <div class="brand-logo">
            C
        </div>

        <div>
            <div class="brand-name">
                CityPulse
            </div>

            <div class="brand-subtitle">
                Municipal Admin
            </div>
        </div>

    </div>


    <!-- Navigation -->

    <nav class="sidebar-menu">

        <a
            href="{{ route('admin.dashboard') }}"
            class="menu-item {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}"
        >
            <span class="menu-item-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 13h7V3H3v10Zm11 8h7V11h-7v10ZM3 21h7v-4H3v4Zm11-12h7V3h-7v6Z"/></svg></span>
            Dashboard
        </a>


        <a
            href="{{ route('admin.tourist-accounts.index') }}"
            class="menu-item {{ request()->routeIs('admin.tourist-accounts.*') ? 'active' : '' }}"
        >
            <span class="menu-item-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="3"/><path d="M5 21a7 7 0 0 1 14 0M19 8h2M3 8h2"/></svg></span>
            Tourist Accounts
        </a>


        <a
            href="{{ route('admin.tourist-spots.index') }}"
            class="menu-item {{ request()->routeIs('admin.tourist-spots.*') ? 'active' : '' }}"
        >
            <span class="menu-item-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m4 10 8-6 8 6v9H4v-9Z"/><path d="M8 19v-5h8v5M9 10h.01M15 10h.01"/></svg></span>
            Tourist Spots
        </a>


        <a
            href="{{ route('admin.incident-reports.index') }}"
            class="menu-item {{ request()->routeIs('admin.incident-reports.*') ? 'active' : '' }}"
        >
            <span class="menu-item-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5h16v12H4zM8 21h8M12 17v4"/><path d="m8 9 2 2 4-4"/></svg></span>
            Incident Reports
        </a>


        <a
            href="{{ route('admin.crime-records.index') }}"
            class="menu-item {{ request()->routeIs('admin.crime-records.*') ? 'active' : '' }}"
        >
            <span class="menu-item-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 20V5l8-2 8 2v15l-8 2-8-2Z"/><path d="M12 3v19M4 8l8 2 8-2"/></svg></span>
            Crime Records
        </a>


        <a
            href="{{ route('admin.safety-alerts.index') }}"
            class="menu-item {{ request()->routeIs('admin.safety-alerts.*') ? 'active' : '' }}"
        >
            <span class="menu-item-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg></span>
            Safety Alerts
        </a>


        <!-- Analytics -->

        <div class="menu-title">
            Analytics
        </div>


        <a
            href="{{ route('admin.tourist-density-map.index') }}"
            class="menu-item {{ request()->routeIs('admin.tourist-density-map.*') ? 'active' : '' }}"
        >
            <span class="menu-item-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 3v18h18M7 16l3-4 3 2 5-7"/></svg></span>
            Tourist Density Map
        </a>


        <a
            href="{{ route('admin.safety-heat-map.index') }}"
            class="menu-item {{ request()->routeIs('admin.safety-heat-map.*') ? 'active' : '' }}"
        >
            <span class="menu-item-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 21s7-6.1 7-12a7 7 0 1 0-14 0c0 5.9 7 12 7 12Z"/><circle cx="12" cy="9" r="2"/></svg></span>
            Safety Heat Map
        </a>


        <a
            href="{{ route('admin.geofence-zones.index') }}"
            class="menu-item {{ request()->routeIs('admin.geofence-zones.*') ? 'active' : '' }}"
        >
            <span class="menu-item-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="3"/><path d="M12 4v5M20 12h-5M12 20v-5M4 12h5"/></svg></span>
            Geofence Zones
        </a>


        <a
            href="{{ route('admin.predictive-analytics.index') }}"
            class="menu-item {{ request()->routeIs('admin.predictive-analytics.*') ? 'active' : '' }}"
        >
            <span class="menu-item-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 19V5M4 5h15l-3 4 3 4H4"/><path d="M8 16h8"/></svg></span>
            Predictive Analytics
        </a>

        <a
            href="{{ route('admin.datasets.index') }}"
            class="menu-item {{ request()->routeIs('admin.datasets.*') ? 'active' : '' }}"
        >
            <span class="menu-item-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5h16v14H4z"/><path d="M8 9h8M8 13h6M8 17h4"/></svg></span>
            Dataset Management
        </a>


        <!-- System -->

        <div class="menu-title">
            System
        </div>


        <a
            href="{{ route('admin.ratings-feedback.index') }}"
            class="menu-item {{ request()->routeIs('admin.ratings-feedback.*') ? 'active' : '' }}"
        >
            <span class="menu-item-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 19V5M4 19h16"/><path d="m7 15 3-4 3 2 4-6"/></svg></span>
            Ratings & Feedback
        </a>


        <a
            href="{{ route('admin.reports.index') }}"
            class="menu-item {{ request()->routeIs('admin.reports.*') ? 'active' : '' }}"
        >
            <span class="menu-item-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 3h9l3 3v15H6z"/><path d="M14 3v4h4M9 12h6M9 16h6"/></svg></span>
            Reports
        </a>


        <a
            href="#"
            class="menu-item"
        >
            <span class="menu-item-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3a3 3 0 0 1 3 3v1.1a7 7 0 0 1 2 1.4l1-.5a3 3 0 1 1 3 5.2l-1 .6a7 7 0 0 1 0 2.4l1 .6a3 3 0 1 1-3 5.2l-1-.5a7 7 0 0 1-2 1.4V23H9v-1.1a7 7 0 0 1-2-1.4l-1 .5a3 3 0 1 1-3-5.2l1-.6a7 7 0 0 1 0-2.4l-1-.6a3 3 0 1 1 3-5.2l1 .5a7 7 0 0 1 2-1.4V6a3 3 0 0 1 3-3Z"/><circle cx="12" cy="13" r="2.5"/></svg></span>
            Settings
        </a>


        <!-- Logout -->

        <form
            method="POST"
            action="{{ route('admin.logout') }}"
        >
            @csrf

            <button
                type="submit"
                class="menu-item logout-item"
            >
                <span class="menu-item-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M10 5H5v14h5M14 8l4 4-4 4M18 12H9"/></svg></span>
                Logout
            </button>
        </form>

    </nav>

</aside>

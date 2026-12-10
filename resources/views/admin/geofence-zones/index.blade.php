@extends('admin.layouts.app')
@section('title', 'CityPulse | Geofence Zones')
@section('body-class', 'geofence-zones-page')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/pages/geofence-zones.css') }}">
@endpush

@section('content')
<div class="geofence-header">
    <div>
        <h1>Geofence Zones</h1>
    </div>

    <div class="geofence-header-actions">
        <a
            class="geofence-refresh"
            href="{{ route('admin.geofence-zones.index') }}"
        >
            Refresh Zones
        </a>
        <a
            class="geofence-add"
            href="{{ route('admin.geofence-zones.create') }}"
        >
            + Add Zone
        </a>
    </div>
</div>

@if (session('success'))
    <div class="geofence-success" role="status">
        {{ session('success') }}
    </div>
@endif

@if ($errors->has('delete'))
    <div class="geofence-error" role="alert">
        {{ $errors->first('delete') }}
    </div>
@endif

<section class="geofence-summary">
    <div class="geofence-summary-card">
        <span>Total Supported Zones</span>
        <strong>{{ number_format($totalZones) }}</strong>
    </div>
    <div class="geofence-summary-card">
        <span>Medium &amp; High Risk Zones</span>
        <strong>
            {{ number_format($counts['Medium Risk'] + $counts['High Risk']) }}
        </strong>
    </div>
    <div class="geofence-summary-card">
        <span>Mapped Filter Results</span>
        <strong>{{ number_format($mappedZoneCount) }}</strong>
    </div>
</section>

<form
    method="GET"
    action="{{ route('admin.geofence-zones.index') }}"
    class="geofence-filters"
>
    <input
        type="search"
        name="search"
        placeholder="Search zone or tourist spot"
        value="{{ $search }}"
        maxlength="100"
        aria-label="Search geofence zones"
    >

    <select name="type" aria-label="Filter by zone type">
        <option value="all" {{ $selectedType === 'all' ? 'selected' : '' }}>
            All Zone Types
        </option>
        @foreach ($zoneTypes as $zoneType)
            <option
                value="{{ $zoneType }}"
                {{ $selectedType === $zoneType ? 'selected' : '' }}
            >
                {{ $zoneType }}
            </option>
        @endforeach
    </select>

    <button type="submit" class="geofence-filter-button">
        Apply Filter
    </button>
    <a
        href="{{ route('admin.geofence-zones.index') }}"
        class="geofence-filter-reset"
    >
        Clear
    </a>
</form>

<div class="geofence-layout">
    <section class="geofence-map-card">
        <div class="geofence-card-header">
            <h2>Geographic Zone Boundaries</h2>
            <span>
                Click a circle to view zone information.
                You can also select a zone from the directory.
            </span>
        </div>

        <div id="geofenceMap"></div>

        <div class="geofence-map-legend">
            <span class="geofence-legend-item">
                <i class="geofence-legend-dot geofence-legend-medium"></i>
                Medium Risk
            </span>
            <span class="geofence-legend-item">
                <i class="geofence-legend-dot geofence-legend-high"></i>
                High Risk
            </span>
            <span class="geofence-legend-item">
                <i class="geofence-legend-dot geofence-legend-tourist"></i>
                Tourist
            </span>
            <span class="geofence-map-disclaimer">
                Tourist zones do not indicate guaranteed safety.
            </span>
        </div>
    </section>

    <section class="geofence-list-card">
            <div class="geofence-card-header">
                <h2>Zone Directory</h2>
                <span>
                    {{ number_format($filteredZoneCount) }} matching zones
                </span>
            </div>

            <div class="geofence-directory-list" tabindex="0" aria-label="Geofence zone directory">
                @forelse ($zones as $index => $zone)
                    <div class="geofence-directory-row">
                        <div class="geofence-directory-details">
                            <button
                                type="button"
                                class="geofence-zone-item"
                                data-zone-index="{{ $index }}"
                            >
                                <strong>
                                    {{ $zone['zone_name'] ?: 'Unnamed Zone' }}
                                </strong>
                                @if ($zone['tourist_spot_name'])
                                    <span>
                                        {{ $zone['tourist_spot_name'] }}
                                    </span>
                                @endif
                            </button>
                            <div class="geofence-directory-meta">
                                <span class="geofence-zone-badge geofence-zone-badge-{{ \Illuminate\Support\Str::slug($zone['zone_type']) }}">
                                    {{ $zone['zone_type'] }}
                                </span>
                                <span class="geofence-radius-cell">
                                    {{ number_format($zone['radius_meters']) }}&nbsp;m
                                </span>
                            </div>
                            <p class="geofence-alert-message-cell">
                                {{ $zone['alert_message'] ?: '—' }}
                            </p>
                        </div>
                        <div class="geofence-zone-actions">
                            <a
                                class="geofence-edit-link"
                                href="{{ route('admin.geofence-zones.edit', $zone['zone_id']) }}"
                            >
                                Edit Zone
                            </a>

                            @if ($zone['can_delete'])
                                <form
                                    method="POST"
                                    action="{{ route('admin.geofence-zones.destroy', $zone['zone_id']) }}"
                                    class="geofence-delete-form"
                                    onsubmit="return confirm('Permanently delete this geofence zone? This cannot be undone.');"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <button
                                        type="submit"
                                        class="geofence-delete-button"
                                    >
                                        Delete
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="geofence-empty">
                        No geofence zones match the selected filters.
                    </div>
                @endforelse
            </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
    const geofenceZones = @json($zones);

    const zoneColors = {
        'Safe': '#1B8E3E',
        'Medium Risk': '#F59E0B',
        'High Risk': '#D32F2F',
        'Tourist': '#2563EB'
    };

    const defaultCenter = {
        lat: 10.3157,
        lng: 123.8854
    };

    let geofenceMapInstance = null;
    let geofenceInfoWindow = null;

    const zoneCircleLookup = new Map();

    function makeZonePopup(zone) {
        const container = document.createElement('div');
        container.className = 'geofence-popup';

        const title = document.createElement('strong');
        title.textContent = zone.zone_name || 'Unnamed Zone';
        container.appendChild(title);

        const lines = [
            'Zone Type: ' + (zone.zone_type || 'Unknown'),
            'Radius: ' +
                Number(zone.radius_meters).toLocaleString() +
                ' meters',
            zone.tourist_spot_name
                ? 'Tourist Spot: ' + zone.tourist_spot_name
                : null,
            zone.alert_message
                ? 'Alert: ' + zone.alert_message
                : null
        ];

        lines.forEach(function (line) {
            if (!line) {
                return;
            }

            const row = document.createElement('span');
            row.textContent = line;
            container.appendChild(row);
        });

        return container;
    }

    function isValidZone(zone) {
        if (zone.latitude === null || zone.longitude === null) {
            return false;
        }

        const latitude = Number(zone.latitude);
        const longitude = Number(zone.longitude);
        const radius = Number(zone.radius_meters);

        return (
            Number.isFinite(latitude) &&
            Number.isFinite(longitude) &&
            Number.isFinite(radius) &&
            latitude >= -90 &&
            latitude <= 90 &&
            longitude >= -180 &&
            longitude <= 180 &&
            radius > 0
        );
    }

    function focusGeofenceZone(index) {
        const entry = zoneCircleLookup.get(index);

        if (
            !entry ||
            !geofenceMapInstance ||
            !geofenceInfoWindow
        ) {
            return;
        }

        const zone = geofenceZones[index];
        const center = entry.center;
        const bounds = entry.circle.getBounds();

        if (bounds) {
            geofenceMapInstance.fitBounds(bounds, 65);

            google.maps.event.addListenerOnce(
                geofenceMapInstance,
                'idle',
                function () {
                    const zoom = geofenceMapInstance.getZoom();

                    if (zoom !== undefined && zoom > 16) {
                        geofenceMapInstance.setZoom(16);
                    }
                }
            );
        } else {
            geofenceMapInstance.setCenter(center);
            geofenceMapInstance.setZoom(15);
        }

        geofenceInfoWindow.setContent(makeZonePopup(zone));
        geofenceInfoWindow.setPosition(center);

        geofenceInfoWindow.open({
            map: geofenceMapInstance,
            shouldFocus: false
        });
    }

    window.initGeofenceMap = async function () {
        const element = document.getElementById('geofenceMap');

        if (!element) {
            return;
        }

        try {
            const { Map, Circle, InfoWindow } =
                await google.maps.importLibrary('maps');

            const map = new Map(element, {
                center: defaultCenter,
                zoom: 12,
                mapId: 'DEMO_MAP_ID',
                mapTypeControl: false,
                streetViewControl: false,
                fullscreenControl: true,
                zoomControl: true,
                cameraControl: false,
                gestureHandling: 'greedy'
            });

            geofenceMapInstance = map;
            geofenceInfoWindow = new InfoWindow();

            geofenceZones.forEach(function (zone, index) {
                if (!isValidZone(zone)) {
                    return;
                }

                const center = {
                    lat: Number(zone.latitude),
                    lng: Number(zone.longitude)
                };

                const color =
                    zoneColors[zone.zone_type] || '#64748B';

                const circle = new Circle({
                    map: map,
                    center: center,
                    radius: Number(zone.radius_meters),
                    strokeColor: color,
                    strokeOpacity: 0.85,
                    strokeWeight: 2,
                    fillColor: color,
                    fillOpacity: 0.17,
                    clickable: true,
                    editable: false,
                    draggable: false,
                    zIndex: 2
                });

                circle.addListener('click', function (event) {
                    geofenceInfoWindow.setContent(
                        makeZonePopup(zone)
                    );

                    geofenceInfoWindow.setPosition(
                        event.latLng || center
                    );

                    geofenceInfoWindow.open({
                        map: map,
                        shouldFocus: false
                    });
                });

                zoneCircleLookup.set(index, {
                    center: center,
                    circle: circle
                });
            });

            document.querySelectorAll(
                '[data-zone-index]'
            ).forEach(function (button) {
                button.addEventListener('click', function () {
                    const index = Number(
                        button.dataset.zoneIndex
                    );

                    focusGeofenceZone(index);
                });
            });

        } catch (error) {
            console.error('CityPulse Geofence Zones:', error);
            window.showGeofenceMapError();
        }
    };

    window.showGeofenceMapError = function () {
        const element = document.getElementById('geofenceMap');

        if (!element) {
            return;
        }

        element.innerHTML = '';

        const box = document.createElement('div');
        box.className = 'geofence-map-error';

        const title = document.createElement('strong');
        title.textContent = 'Google Maps could not be loaded.';

        const message = document.createElement('span');
        message.textContent =
            'Check the Google Maps API key and internet connection.';

        box.appendChild(title);
        box.appendChild(message);
        element.appendChild(box);
    };
</script>

@if (filled(env('GOOGLE_MAPS_API_KEY')))
    <script
        async
        src="https://maps.googleapis.com/maps/api/js?key={{ env('GOOGLE_MAPS_API_KEY') }}&loading=async&callback=initGeofenceMap&v=weekly"
        onerror="showGeofenceMapError()"
    ></script>
@else
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            window.showGeofenceMapError();
        });
    </script>
@endif
@endpush

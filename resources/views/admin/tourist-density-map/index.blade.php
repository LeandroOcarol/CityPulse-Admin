
@extends('admin.layouts.app')

@section('title', 'CityPulse | Tourist Density Map')
@section('body-class', 'tourist-density-map-page')

@push('styles')
<link
    rel="stylesheet"
    href="{{ asset('css/pages/tourist-density-map.css') }}"
>

@endpush


@section('content')

<div class="live-map-header">
    <div>
        <h1>Tourist Density Map</h1>

    </div>

    <a
        href="{{ route('admin.tourist-density-map.index') }}"
        class="live-map-refresh"
    >
        Refresh Density
    </a>
</div>


<div class="density-privacy-notice">
    <strong>Privacy-Conscious Tourist Monitoring</strong>

    Consenting tourist locations with recent updates are grouped into
    geographic areas.
    Individual names and GPS markers are not displayed.

    An area is published only when at least
    {{ $minimumGroupSize }} distinct tourists have reported
    a location within the past
    {{ $activityWindowMinutes }} minutes.
</div>


<section class="live-map-summary">

    <div class="live-map-summary-card">
        <span>Visible Density Areas</span>
        <strong>{{ number_format($visibleAreaCount) }}</strong>
    </div>

    <div class="live-map-summary-card">
        <span>Tourists in Visible Areas</span>
        <strong>{{ number_format($visibleTouristCount) }}</strong>
    </div>

    <div class="live-map-summary-card">
        <span>Highest Area Count</span>
        <strong>{{ number_format($highestAreaCount) }}</strong>
    </div>

</section>


<div class="density-main-layout">

    <section class="live-map-card">

        <div class="live-map-card-header">
            <div>
                <h2>Tourist Activity Distribution</h2>

                <span class="density-muted">
                    Aggregated consenting-tourist density with tourist destinations
                    and geofence zones
                </span>
            </div>

            <span class="density-time-pill">
                Past {{ $activityWindowMinutes }} min
            </span>
        </div>

        <div id="touristMap" class="live-map"></div>

        <div class="density-map-footer">

            <div class="density-legend">
                <span class="density-legend-item">
                    <i class="density-dot density-dot-low"></i>
                    Lower
                </span>

                <span class="density-legend-item">
                    <i class="density-dot density-dot-medium"></i>
                    Moderate
                </span>

                <span class="density-legend-item">
                    <i class="density-dot density-dot-high"></i>
                    Higher
                </span>

                <span class="density-legend-item">
                    <i class="density-dot density-dot-spot"></i>
                    Tourist Spot
                </span>

                <span class="density-legend-item">
                    <i class="density-dot density-dot-zone"></i>
                    Geofence
                </span>
            </div>

            <span class="density-muted">
                Density colors show activity, not crime risk
            </span>

        </div>

    </section>


    <div class="density-side-column">

        <section class="live-tourist-list-card">

            <div class="live-tourist-list-header">
                <h2>Area Density Summary</h2>

                <span>
                    {{ $visibleAreaCount }} areas
                </span>
            </div>

            <div class="live-tourist-list">

                @if ($densityError)

                    <div class="density-empty-state">
                        <strong>Density Data Unavailable</strong>
                        <p>
                            The consenting-tourist density service is temporarily
                            unavailable. Please try again later.
                        </p>
                    </div>

                @else

                    @forelse ($densityAreas as $index => $area)

                    @php
                        $percentage = $highestAreaCount > 0
                            ? $area['tourist_count']
                                / $highestAreaCount * 100
                            : 0;
                    @endphp

                    <div class="density-area-item">

                        <div class="density-area-heading">
                            <strong>Area {{ $index + 1 }}</strong>

                            <span>
                                {{ number_format($area['tourist_count']) }}
                                tourists
                            </span>
                        </div>

                        <div class="density-bar-background">
                            <div
                                class="density-bar-fill"
                                style="width: {{ $percentage }}%;"
                            ></div>
                        </div>

                    </div>

                @empty

                    <div class="density-empty-state">

                        <div class="density-empty-icon">
                            &#9678;
                        </div>

                        <strong>
                            No Density Data Available
                        </strong>

                        <p>
                            No geographic area currently meets
                            the minimum group-size and recent
                            activity requirements.

                            Density information will appear here
                            when qualifying data is available.
                        </p>

                    </div>

                    @endforelse

                @endif

            </div>

        </section>


        <section class="density-info-card">

            <h2>Density Information</h2>

            <div class="density-info-row">
                <span>Data Source</span>
                <strong>Tourist Location Updates</strong>
            </div>

            <div class="density-info-row">
                <span>Activity Window</span>
                <strong>{{ $activityWindowMinutes }} minutes</strong>
            </div>

            <div class="density-info-row">
                <span>Minimum Group</span>
                <strong>{{ $minimumGroupSize }} tourists</strong>
            </div>

            <div class="density-info-row">
                <span>Aggregation</span>
                <strong>Approx. 2 km Grid</strong>
            </div>

            <div class="density-info-row">
                <span>Privacy</span>
                <strong>Individual Markers Hidden</strong>
            </div>

        </section>

    </div>

</div>

@endsection


@push('scripts')
<script>

const densityAreas = @json($densityAreas);
const touristSpots = @json($touristSpots);
const geofenceZones = @json($geofenceZones);

const minimumGroupSize = @json($minimumGroupSize);

function popupRow(text) {
    const element = document.createElement('span');
    element.textContent = text;
    return element;
}

function popupContainer(title, rows) {
    const container = document.createElement('div');
    container.className = 'density-map-popup';

    const heading = document.createElement('strong');
    heading.textContent = title;
    container.appendChild(heading);

    rows.forEach(function (row) {
        if (row) {
            container.appendChild(popupRow(row));
        }
    });

    return container;
}

function zoneColors(type) {
    const colors = {
        'Safe': '#1B8E3E',
        'Medium Risk': '#F59E0B',
        'High Risk': '#D32F2F',
        'Emergency': '#991B1B'
    };

    return colors[type] || '#2563EB';
}

function densityColor(count, maximum) {
    const ratio = maximum > 0 ? count / maximum : 0;

    if (ratio >= 0.75) return '#DC5144';
    if (ratio >= 0.40) return '#F1B23C';

    return '#48AA6D';
}

function touristSpotMarker() {
    const element = document.createElement('div');
    element.className = 'tourist-spot-map-marker';

    const center = document.createElement('span');
    element.appendChild(center);

    return element;
}

window.initTouristDensityMap = async function () {
    const element = document.getElementById('touristMap');

    if (!element) return;

    try {
        const { Map, InfoWindow, Circle, Rectangle } =
            await google.maps.importLibrary('maps');

        const { AdvancedMarkerElement } =
            await google.maps.importLibrary('marker');

        const defaultCenter = {
            lat: 10.3157,
            lng: 123.8854
        };

        const map = new Map(element, {
            center: defaultCenter,
            zoom: 13,
            mapId: 'DEMO_MAP_ID',
            mapTypeControl: false,
            streetViewControl: false,
            fullscreenControl: true,
            zoomControl: true,
            gestureHandling: 'greedy'
        });

        const infoWindow = new InfoWindow();

        const densityBounds = new google.maps.LatLngBounds();

        let densityCellCount = 0;

        const maximum = Math.max(
            0,
            ...densityAreas.map(
                area => Number(area.tourist_count) || 0
            )
        );

        /*
        |---------------------------------------------------------
        | DENSITY GRID
        |---------------------------------------------------------
        */

        densityAreas.forEach(function (area, index) {
            const latitude = Number(area.latitude);
            const longitude = Number(area.longitude);
            const count = Number(area.tourist_count);

            if (
                !Number.isFinite(latitude) ||
                !Number.isFinite(longitude) ||
                !Number.isFinite(count) ||
                count < minimumGroupSize
            ) {
                return;
            }

            const position = {
                lat: latitude,
                lng: longitude
            };

            const halfSize = 0.01;

            const areaBounds = {
                north: latitude + halfSize,
                south: latitude - halfSize,
                east: longitude + halfSize,
                west: longitude - halfSize
            };

            const color = densityColor(count, maximum);

            const rectangle = new Rectangle({
                map: map,
                bounds: areaBounds,
                strokeColor: color,
                strokeOpacity: 0.7,
                strokeWeight: 1,
                fillColor: color,
                fillOpacity: 0.35,
                clickable: true,
                zIndex: 2
            });

            rectangle.addListener('click', function (event) {
                infoWindow.setContent(
                    popupContainer(
                        'Activity Area ' + (index + 1),
                        [
                            'Recent tourists: ' +
                                count.toLocaleString(),
                            'Aggregated geographic area',
                            'No individual locations shown'
                        ]
                    )
                );

                infoWindow.setPosition(
                    event.latLng || position
                );

                infoWindow.open({
                    map: map,
                    shouldFocus: false
                });
            });

            densityBounds.extend({
                lat: areaBounds.north,
                lng: areaBounds.east
            });

            densityBounds.extend({
                lat: areaBounds.south,
                lng: areaBounds.west
            });

            densityCellCount++;
        });

        /*
        |---------------------------------------------------------
        | TOURIST SPOTS
        |---------------------------------------------------------
        */

        touristSpots.forEach(function (spot) {
            if (
                spot.latitude === null ||
                spot.longitude === null
            ) {
                return;
            }

            const latitude = Number(spot.latitude);
            const longitude = Number(spot.longitude);

            if (
                !Number.isFinite(latitude) ||
                !Number.isFinite(longitude)
            ) {
                return;
            }

            const marker = new AdvancedMarkerElement({
                map: map,
                position: {
                    lat: latitude,
                    lng: longitude
                },
                title: spot.name || 'Tourist Spot',
                content: touristSpotMarker(),
                gmpClickable: true,
                zIndex: 5
            });

            marker.addEventListener('gmp-click', function () {
                infoWindow.setContent(
                    popupContainer(
                        spot.name || 'Tourist Spot',
                        [
                            spot.category
                                ? 'Category: ' + spot.category
                                : null,
                            spot.address
                                ? 'Address: ' + spot.address
                                : null,
                            (spot.schedule_status || spot.schedule_summary)
                                ? (spot.schedule_status || 'Hours') + ': ' + (spot.schedule_summary || spot.opening_hours)
                                : null
                        ]
                    )
                );

                infoWindow.open({
                    map: map,
                    anchor: marker,
                    shouldFocus: false
                });
            });
        });

        /*
        |---------------------------------------------------------
        | GEOFENCE ZONES
        |---------------------------------------------------------
        */

        geofenceZones.forEach(function (zone) {
            if (
                zone.latitude === null ||
                zone.longitude === null
            ) {
                return;
            }

            const latitude = Number(zone.latitude);
            const longitude = Number(zone.longitude);
            const radius = Number(zone.radius_meters);

            if (
                !Number.isFinite(latitude) ||
                !Number.isFinite(longitude) ||
                !Number.isFinite(radius) ||
                radius <= 0
            ) {
                return;
            }

            const center = {
                lat: latitude,
                lng: longitude
            };

            const color = zoneColors(zone.zone_type);

            const circle = new Circle({
                map: map,
                center: center,
                radius: radius,
                strokeColor: color,
                strokeOpacity: 0.75,
                strokeWeight: 2,
                fillColor: color,
                fillOpacity: 0.12,
                clickable: true,
                zIndex: 1
            });

            circle.addListener('click', function (event) {
                infoWindow.setContent(
                    popupContainer(
                        zone.zone_name || 'Geofence Zone',
                        [
                            'Type: ' +
                                (zone.zone_type || 'Unknown'),
                            'Radius: ' +
                                radius.toLocaleString() +
                                ' meters',
                            zone.tourist_spot_name
                                ? 'Tourist Spot: ' +
                                  zone.tourist_spot_name
                                : null,
                            zone.alert_message
                                ? 'Alert: ' + zone.alert_message
                                : null
                        ]
                    )
                );

                infoWindow.setPosition(
                    event.latLng || center
                );

                infoWindow.open({
                    map: map,
                    shouldFocus: false
                });
            });
        });

        /*
        |---------------------------------------------------------
        | MAP CAMERA
        |
        | Fit to density data only.
        | Tourist spots and geofences must not force the
        | camera to zoom out when density is empty.
        |---------------------------------------------------------
        */

        if (densityCellCount === 1) {
            map.setCenter(densityBounds.getCenter());
            map.setZoom(13);
        } else if (densityCellCount > 1) {
            map.fitBounds(densityBounds, 55);

            google.maps.event.addListenerOnce(
                map,
                'idle',
                function () {
                    const zoom = map.getZoom();

                    if (
                        zoom !== undefined &&
                        zoom > 14
                    ) {
                        map.setZoom(14);
                    }
                }
            );
        } else {
            map.setCenter(defaultCenter);
            map.setZoom(13);
        }

    } catch (error) {
        console.error('CityPulse Density Map:', error);
        window.handleTouristMapError();
    }
};

window.handleTouristMapError = function () {
    const element = document.getElementById('touristMap');

    if (!element) return;

    element.innerHTML = '';

    const container = document.createElement('div');
    container.className = 'live-map-error';

    const title = document.createElement('strong');
    title.textContent = 'Google Maps could not be loaded.';

    const message = document.createElement('span');
    message.textContent =
        'Check the Google Maps API key and network connection.';

    container.appendChild(title);
    container.appendChild(message);

    element.appendChild(container);
};

</script>

@if (filled(env('GOOGLE_MAPS_API_KEY')))
    <script
        async
        src="https://maps.googleapis.com/maps/api/js?key={{ env('GOOGLE_MAPS_API_KEY') }}&loading=async&callback=initTouristDensityMap&v=weekly&libraries=marker"
        onerror="handleTouristMapError()"
    ></script>
@else
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            window.handleTouristMapError();
        });
    </script>
@endif

@endpush

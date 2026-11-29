@extends('admin.layouts.app')

@section('title', 'CityPulse | Safety Heat Map')
@section('body-class', 'safety-heat-map-page')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/pages/safety-heat-map.css') }}">
@endpush

@section('content')

<div class="safety-map-header">
    <div>
        <h1>Safety Heat Map</h1>

    </div>

    <form
        method="GET"
        action="{{ route('admin.safety-heat-map.index') }}"
        class="safety-map-filter"
    >
        <select name="period">
            <option
                value="all"
                {{ $period === 'all' ? 'selected' : '' }}
            >
                All Available Records
            </option>

            <option
                value="30days"
                {{ $period === '30days' ? 'selected' : '' }}
            >
                Last 30 Days
            </option>

            <option
                value="90days"
                {{ $period === '90days' ? 'selected' : '' }}
            >
                Last 90 Days
            </option>

            <option
                value="year"
                {{ $period === 'year' ? 'selected' : '' }}
            >
                Current Year
            </option>
        </select>

        <button type="submit">Apply Filter</button>

        <button
            type="button"
            class="safety-map-reset"
            onclick="window.resetSafetyMapView()"
        >
            Reset Map
        </button>
    </form>
</div>

<div class="safety-map-notice">
    <strong>Historical Crime Concentration</strong>

    This module shows recorded crime concentrations
    within a provisional Cebu-area geographic window.

    It does not yet use a verified Cebu City administrative
    boundary. Neighboring areas may be included and some
    parts of the city may be excluded.

    Historical concentrations are not predictions of
    future crime or guarantees of safety.
</div>

<section class="safety-map-summary">
    <div class="safety-map-summary-card">
        <span>Mapped Crime Records</span>
        <strong>{{ number_format($totalRecords) }}</strong>
    </div>

    <div class="safety-map-summary-card">
        <span>Recorded Incidents</span>
        <strong>{{ number_format($totalIncidents) }}</strong>
    </div>

    <div class="safety-map-summary-card">
        <span>Crime Concentration Areas</span>
        <strong>{{ number_format($hotspotCount) }}</strong>
    </div>

    <div class="safety-map-summary-card">
        <span>High-Severity Incidents</span>
        <strong>{{ number_format($highSeverityCount) }}</strong>
    </div>
</section>

<div class="safety-map-layout">

    <section class="safety-map-panel">

        <div class="safety-map-panel-header">
            <div>
                <h2>Historical Crime Heat Map</h2>

                <div class="safety-muted">
                    Grouped geographic concentrations of
                    recorded crime incidents
                </div>
            </div>

            <span class="safety-period-tag">
                {{ $periodLabel }}
            </span>
        </div>

        <div id="safetyHeatMap"></div>

        <div class="safety-map-footer">
            <div class="safety-map-legend">
                <span class="safety-legend-item">
                    <i class="safety-legend-dot safety-legend-low"></i>
                    Lower Concentration
                </span>

                <span class="safety-legend-item">
                    <i class="safety-legend-dot safety-legend-moderate"></i>
                    Moderate
                </span>

                <span class="safety-legend-item">
                    <i class="safety-legend-dot safety-legend-high"></i>
                    Higher Concentration
                </span>
            </div>

            <div class="safety-muted">
                Blended colors show relative historical incident
                density, not predictive risk classifications.
                At street-level zoom, separate hotspots may remain visible
                because locations are grouped into approximately 1 km cells. The map is limited to zoom level 14 because it is intended for city- and district-level analysis.
            </div>
        </div>

    </section>

    <div class="safety-side-column">

        <section class="safety-side-card">
            <h2>Crime Concentration Summary</h2>

            <div class="safety-hotspot-list">
                @forelse ($hotspots as $index => $hotspot)
                    @php
                        $count = $hotspot['incident_count'];

                        $ratio = $maximumIncidentCount > 0
                            ? $count / $maximumIncidentCount
                            : 0;

                        $color = $ratio >= 0.75
                            ? '#DC5144'
                            : (
                                $ratio >= 0.40
                                ? '#F2B744'
                                : '#4CAF70'
                            );
                    @endphp

                    <div class="safety-hotspot-item">
                        <div class="safety-hotspot-heading">
                            <strong>Area {{ $index + 1 }}</strong>

                            <span>
                                {{ number_format($count) }}
                                incidents
                            </span>
                        </div>

                        <div class="safety-hotspot-bar">
                            <div
                                class="safety-hotspot-progress"
                                style="
                                    width: {{ $ratio * 100 }}%;
                                    background: {{ $color }};
                                "
                            ></div>
                        </div>

                        <div class="safety-hotspot-description">
                            {{ number_format($hotspot['record_count']) }}
                            source records
                        </div>
                    </div>
                @empty
                    <div class="safety-map-empty">
                        No mapped crime records were found
                        in this geographic window and period.
                    </div>
                @endforelse
            </div>
        </section>

        <section class="safety-side-card">
            <h2>Map Information</h2>

            <div class="safety-side-information">
                <div class="safety-info-row">
                    <span>Data Source</span>
                    <strong>Supabase Crime Records</strong>
                </div>

                <div class="safety-info-row">
                    <span>Selected Period</span>
                    <strong>{{ $periodLabel }}</strong>
                </div>

                <div class="safety-info-row">
                    <span>Area Filter</span>
                    <strong>{{ $coverageLabel }}</strong>
                </div>

                <div class="safety-info-row">
                    <span>Grid Size</span>
                    <strong>Approx. 1 km</strong>
                </div>

                <div class="safety-info-row">
                    <span>Mapped Records Excluded</span>
                    <strong>
                        {{ number_format($excludedRecordCount) }}
                    </strong>
                </div>

                <div class="safety-info-row">
                    <span>Analysis</span>
                    <strong>Historical, Not Predictive</strong>
                </div>
            </div>
        </section>

    </div>
</div>

@endsection

@push('scripts')
{{-- deck.gl provides a supported Google Maps heatmap replacement. --}}
<script src="https://unpkg.com/deck.gl@8.9.22/dist.min.js"></script>
<script src="https://unpkg.com/@deck.gl/google-maps@8.9.22/dist.min.js"></script>
<script>
    const crimeHotspots = @json($hotspots);
    const highestIncidentCount = @json($maximumIncidentCount);
    const CEBU_CENTER = { lat: 10.3157, lng: 123.8854 };
    const DEFAULT_ZOOM = 12;
    const MAX_HEATMAP_ZOOM = 14;
    let safetyMapInstance = null;
    let safetyHeatOverlay = null;

    function makeSafetyPopup(title, lines) {
        const container = document.createElement('div');
        container.className = 'safety-map-popup';
        const heading = document.createElement('strong');
        heading.textContent = title;
        container.appendChild(heading);
        lines.forEach(function (line) {
            const span = document.createElement('span');
            span.textContent = line;
            container.appendChild(span);
        });
        return container;
    }

    window.resetSafetyMapView = function () {
        if (!safetyMapInstance) return;
        safetyMapInstance.setCenter(CEBU_CENTER);
        safetyMapInstance.setZoom(DEFAULT_ZOOM);
    };

    window.initSafetyHeatMap = async function () {
        const element = document.getElementById('safetyHeatMap');
        if (!element) return;

        try {
            if (!window.deck || !deck.GoogleMapsOverlay || !deck.HeatmapLayer) {
                throw new Error('deck.gl heatmap libraries did not load');
            }

            const { Map, InfoWindow, Circle } = await google.maps.importLibrary('maps');
            const map = new Map(element, {
                center: CEBU_CENTER,
                zoom: DEFAULT_ZOOM,
                maxZoom: MAX_HEATMAP_ZOOM,
                mapId: 'DEMO_MAP_ID',
                mapTypeControl: false,
                streetViewControl: false,
                fullscreenControl: true,
                zoomControl: true,
                gestureHandling: 'greedy'
            });
            safetyMapInstance = map;
            const infoWindow = new InfoWindow();

            const validHotspots = crimeHotspots.filter(function (hotspot) {
                return hotspot !== null &&
                    Number.isFinite(Number(hotspot.latitude)) &&
                    Number.isFinite(Number(hotspot.longitude)) &&
                    Number.isFinite(Number(hotspot.incident_count)) &&
                    Number(hotspot.incident_count) > 0;
            });

            // Use a modestly wider on-screen radius as users zoom in.
            // The underlying ~1 km aggregation and incident counts do not change.
            // Separate cells may still appear as distinct hotspots at street zoom;
            // deliberately avoid exaggerating their geographic footprint.
            function heatRadiusForZoom(zoom) {
                const level = Number.isFinite(Number(zoom))
                    ? Number(zoom)
                    : DEFAULT_ZOOM;
                return Math.round(Math.max(36, Math.min(90, 44 + (level - 12) * 7)));
            }

            function makeHeatLayer(zoom) {
                return new deck.HeatmapLayer({
                    id: 'citypulse-historical-crime-density',
                    data: validHotspots,
                    getPosition: d => [Number(d.longitude), Number(d.latitude)],
                    getWeight: d => Number(d.incident_count),
                    aggregation: 'SUM',
                    radiusPixels: heatRadiusForZoom(zoom),
                    intensity: 1,
                    threshold: 0.05,
                    opacity: 0.8,
                    colorRange: [
                        [55, 157, 91, 110],
                        [94, 192, 103, 155],
                        [231, 216, 73, 185],
                        [246, 175, 61, 210],
                        [230, 101, 60, 230],
                        [189, 42, 48, 245]
                    ]
                });
            }

            safetyHeatOverlay = new deck.GoogleMapsOverlay({
                layers: [makeHeatLayer(map.getZoom())]
            });
            safetyHeatOverlay.setMap(map);

            // Refresh only the heatmap layer when the Google Map zoom changes.
            // The invisible click targets, summaries and data remain unchanged.
            let lastRadius = heatRadiusForZoom(map.getZoom());
            map.addListener('zoom_changed', function () {
                const nextRadius = heatRadiusForZoom(map.getZoom());
                if (nextRadius === lastRadius || !safetyHeatOverlay) return;
                lastRadius = nextRadius;
                safetyHeatOverlay.setProps({
                    layers: [makeHeatLayer(map.getZoom())]
                });
            });

            // Invisible click targets preserve the incident detail popups.
            // They are intentionally NOT visible circular heatmap marks.
            validHotspots.forEach(function (hotspot, index) {
                const center = {
                    lat: Number(hotspot.latitude),
                    lng: Number(hotspot.longitude)
                };
                const hitTarget = new Circle({
                    map: map,
                    center: center,
                    radius: 350,
                    strokeOpacity: 0,
                    fillOpacity: 0,
                    clickable: true,
                    zIndex: 3
                });
                hitTarget.addListener('click', function (event) {
                    infoWindow.setContent(makeSafetyPopup(
                        'Crime Concentration Area ' + (index + 1),
                        [
                            'Recorded incidents: ' + Number(hotspot.incident_count).toLocaleString(),
                            'Source records: ' + Number(hotspot.record_count).toLocaleString(),
                            'High-severity incidents: ' + Number(hotspot.high_severity_count).toLocaleString(),
                            'Historical data only'
                        ]
                    ));
                    infoWindow.setPosition(event.latLng || center);
                    infoWindow.open({ map: map, shouldFocus: false });
                });
            });
        } catch (error) {
            console.error('CityPulse Safety Heat Map:', error);
            window.safetyHeatMapError();
        }
    };

    window.safetyHeatMapError = function () {
        const element = document.getElementById('safetyHeatMap');
        if (!element) return;
        element.innerHTML = '';
        const container = document.createElement('div');
        container.className = 'safety-map-error';
        const heading = document.createElement('strong');
        heading.textContent = 'Safety heatmap could not be loaded.';
        const message = document.createElement('span');
        message.textContent = 'Check your connection, Google Maps key, and browser console.';
        container.appendChild(heading);
        container.appendChild(message);
        element.appendChild(container);
    };
</script>

@if (filled(env('GOOGLE_MAPS_API_KEY')))
    <script
        async
        src="https://maps.googleapis.com/maps/api/js?key={{ env('GOOGLE_MAPS_API_KEY') }}&loading=async&callback=initSafetyHeatMap&v=weekly"
        onerror="safetyHeatMapError()"
    ></script>
@else
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            window.safetyHeatMapError();
        });
    </script>
@endif
@endpush

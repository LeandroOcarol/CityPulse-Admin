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
        <div class="safety-muted">
            Historical crime concentration · {{ $historicalPeriod }}
        </div>
    </div>

    <button
        type="button"
        class="safety-map-reset"
        onclick="window.resetSafetyMapView()"
    >
        Reset Map
    </button>
</div>

<div class="safety-map-notice">
    <strong>Historical crime concentration</strong>

    This visualization shows recorded historical concentrations only. It is
    not predicted risk and does not guarantee safety. The shared mobile
    dataset covers {{ $historicalPeriod }}.
</div>

<section class="safety-map-summary">
    <div class="safety-map-summary-card">
        <span>Heatmap Cells</span>
        <strong>{{ number_format($totalCells) }}</strong>
    </div>

    <div class="safety-map-summary-card">
        <span>Total Incident Weight</span>
        <strong>{{ number_format($totalIncidentWeight) }}</strong>
    </div>

    <div class="safety-map-summary-card">
        <span>Maximum Cell Weight</span>
        <strong>{{ number_format($maximumIncidentCount) }}</strong>
    </div>

    <div class="safety-map-summary-card">
        <span>Coverage</span>
        <strong>{{ $coverageLabel }}</strong>
    </div>
</section>

<div class="safety-map-layout">
    <section class="safety-map-panel">
        <div class="safety-map-panel-header">
            <div>
                <h2>Historical Crime Concentration Map</h2>
                <div class="safety-muted">
                    Circular overlays preserve each shared aggregate cell
                </div>
            </div>

            <span class="safety-period-tag">
                {{ $historicalPeriod }}
            </span>
        </div>

        <div
            id="safetyHeatMap"
            data-status="{{ $dataStatus }}"
            @if ($dataError) data-error="{{ $dataError }}" @endif
        ></div>

        <div class="safety-map-footer">
            <div class="safety-map-legend">
                <span class="safety-legend-item">
                    <i class="safety-legend-dot safety-legend-low"></i>
                    Lower concentration
                </span>

                <span class="safety-legend-item">
                    <i class="safety-legend-dot safety-legend-moderate"></i>
                    Moderate concentration
                </span>

                <span class="safety-legend-item">
                    <i class="safety-legend-dot safety-legend-high"></i>
                    High concentration
                </span>
            </div>

            <div class="safety-muted">
                Uncolored areas do not necessarily indicate safety. Low crime
                concentrations are represented by lighter circular overlays.
            </div>
        </div>
    </section>

    <div class="safety-side-column">
        <section class="safety-side-card">
            <h2>Map Information</h2>

            <div class="safety-side-information">
                <div class="safety-info-row">
                    <span>Data Source</span>
                    <strong>public.crime_heatmap_mobile</strong>
                </div>

                <div class="safety-info-row">
                    <span>Historical Period</span>
                    <strong>{{ $historicalPeriod }}</strong>
                </div>

                <div class="safety-info-row">
                    <span>Coverage</span>
                    <strong>{{ $coverageLabel }}</strong>
                </div>

                <div class="safety-info-row">
                    <span>Normalization</span>
                    <strong>Stable maximum: 200</strong>
                </div>

                <div class="safety-info-row">
                    <span>Classification</span>
                    <strong>40% / 75% of maximum</strong>
                </div>

                <div class="safety-info-row">
                    <span>Analysis</span>
                    <strong>Historical, not predictive</strong>
                </div>
            </div>
        </section>

        <section class="safety-side-card">
            <h2>Visualization Note</h2>
            <div class="safety-map-empty safety-map-note">
                Circular overlays remain fixed while panning and zooming. Their
                colors and concentration classifications are based only on the
                shared cell weights.
            </div>
        </section>
    </div>
</div>

@endsection

@push('scripts')
<script>
    const crimeHeatmapCells = @json($cells);
    const heatmapDataStatus = @json($dataStatus);
    const NORMALIZATION_MAX_WEIGHT = 200;
    const LOWER_CONCENTRATION_COLOR = '#4CAF70';
    const MODERATE_CONCENTRATION_COLOR = '#F2B744';
    const HIGH_CONCENTRATION_COLOR = '#DC5144';
    const CIRCLE_RADIUS_METERS = 150;
    const CLASSIFICATION_OPACITY = {
        'Lower concentration': 0.08,
        'Moderate concentration': 0.20,
        'High concentration': 0.30
    };
    const CLASSIFICATION_Z_INDEX = {
        'Lower concentration': 1,
        'Moderate concentration': 2,
        'High concentration': 3
    };
    const CEBU_CENTER = { lat: 10.3157, lng: 123.8854 };
    const DEFAULT_ZOOM = 12;

    let safetyMapInstance = null;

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

    function getSafetyClassification(count) {
        const ratio = Math.min(
            1,
            Math.max(0, Number(count)) / NORMALIZATION_MAX_WEIGHT
        );

        if (ratio >= 0.75) {
            return {
                label: 'High concentration',
                color: HIGH_CONCENTRATION_COLOR
            };
        }

        if (ratio >= 0.40) {
            return {
                label: 'Moderate concentration',
                color: MODERATE_CONCENTRATION_COLOR
            };
        }

        return {
            label: 'Lower concentration',
            color: LOWER_CONCENTRATION_COLOR
        };
    }

    function validCells(cells) {
        return cells.filter(function (cell) {
            return Number.isFinite(Number(cell.latitude)) &&
                Number.isFinite(Number(cell.longitude)) &&
                Number.isFinite(Number(cell.incident_count)) &&
                Number(cell.incident_count) > 0;
        });
    }

    function showHeatmapEmptyState(message) {
        const element = document.getElementById('safetyHeatMap');
        if (!element) return;
        element.innerHTML = '';
        const container = document.createElement('div');
        container.className = 'safety-map-error';
        const heading = document.createElement('strong');
        heading.textContent = message;
        container.appendChild(heading);
        element.appendChild(container);
    }

    window.resetSafetyMapView = function () {
        if (!safetyMapInstance) return;
        safetyMapInstance.setCenter(CEBU_CENTER);
        safetyMapInstance.setZoom(DEFAULT_ZOOM);
    };

    window.initSafetyHeatMap = async function () {
        const element = document.getElementById('safetyHeatMap');
        if (!element) return;

        if (heatmapDataStatus === 'unavailable') {
            showHeatmapEmptyState(
                element.dataset.error || 'Historical heatmap data is unavailable.'
            );
            return;
        }

        const valid = validCells(crimeHeatmapCells);
        if (heatmapDataStatus === 'empty' || valid.length === 0) {
            showHeatmapEmptyState(
                'No qualifying historical concentrations are available.'
            );
            return;
        }

        try {
            const { Map, Circle, InfoWindow } =
                await google.maps.importLibrary('maps');
            const map = new Map(element, {
                center: CEBU_CENTER,
                zoom: DEFAULT_ZOOM,
                mapId: 'DEMO_MAP_ID',
                mapTypeControl: false,
                streetViewControl: false,
                fullscreenControl: true,
                zoomControl: true,
                gestureHandling: 'greedy'
            });

            safetyMapInstance = map;
            const infoWindow = new InfoWindow();

            // One circle per aggregate cell. The fixed radius is smaller than
            // the approximately 250 m adjacent-cell spacing in the view.
            valid.forEach(function (cell, index) {
                const center = {
                    lat: Number(cell.latitude),
                    lng: Number(cell.longitude)
                };
                const count = Number(cell.incident_count);
                const classification = getSafetyClassification(count);

                const clickableArea = new Circle({
                    map: map,
                    center: center,
                    radius: CIRCLE_RADIUS_METERS,
                    strokeColor: classification.color,
                    strokeOpacity: 0.35,
                    strokeWeight: 1,
                    fillColor: classification.color,
                    fillOpacity: CLASSIFICATION_OPACITY[classification.label],
                    clickable: true,
                    zIndex: CLASSIFICATION_Z_INDEX[classification.label]
                });

                clickableArea.addListener('click', function (event) {
                    infoWindow.setContent(makeSafetyPopup(
                        'Crime Concentration Area ' + (index + 1),
                        [
                            'Incident weight: ' + count.toLocaleString(),
                            'Classification: ' + classification.label,
                            'Aggregate cell: ' + cell.grid_x + ', ' + cell.grid_y,
                            'Historical period: ' + cell.period_start + ' to ' + cell.period_end,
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
        showHeatmapEmptyState('Google Maps could not be loaded.');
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

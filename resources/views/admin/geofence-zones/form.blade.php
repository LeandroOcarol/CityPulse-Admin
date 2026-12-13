@extends('admin.layouts.app')
@section('title', $mode === 'edit' ? 'CityPulse | Edit Geofence Zone' : 'CityPulse | Add Geofence Zone')
@section('body-class', 'geofence-editor-page')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/pages/geofence-zone-form.css') }}">
@endpush

@section('content')
@php
    $isEditing = $mode === 'edit';

    $zoneName = old(
        'zone_name',
        $zone->zone_name ?? ''
    );

    $existingZoneType = old(
        'zone_type',
        $zone->zone_type ?? 'Tourist'
    );

    $zonePurpose = $existingZoneType === 'Tourist'
        ? 'tourist'
        : 'monitoring';

    $monitoringClassification = in_array(
        $existingZoneType,
        ['Safe', 'Medium Risk', 'High Risk'],
        true
    ) ? $existingZoneType : 'Medium Risk';

    $latitude = old(
        'latitude',
        $zone->latitude ?? 10.3157
    );

    $longitude = old(
        'longitude',
        $zone->longitude ?? 123.8854
    );

    $radius = old(
        'radius_meters',
        $zone->radius_meters ?? 300
    );

    $alertMessage = old(
        'alert_message',
        $zone->alert_message ?? ''
    );

    $touristId = old(
        'tourist_id',
        $zone->tourist_id ?? ''
    );
@endphp

<div class="zone-editor-header">
    <div>
        <h1>
            {{ $isEditing ? 'Edit Geofence Zone' : 'Add Geofence Zone' }}
        </h1>

    </div>

    <a
        href="{{ route('admin.geofence-zones.index') }}"
        class="zone-editor-back"
    >
        Back to Geofence Zones
    </a>
</div>

<div class="zone-editor-notice">
    Selecting an associated tourist spot automatically
    fills the coordinates and moves the geofence preview
    to that destination. You can still adjust the center
    manually before saving.
</div>

@if ($errors->any())
    <div class="zone-editor-alert" role="alert">
        <strong>Please correct the following:</strong>
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form
    id="zoneEditorForm"
    method="POST"
    action="{{ $isEditing
        ? route('admin.geofence-zones.update', $zone->zone_id)
        : route('admin.geofence-zones.store') }}"
>
    @csrf

    @if ($isEditing)
        @method('PUT')
    @endif

    <input
        type="hidden"
        name="zone_type"
        id="zone_type"
        value="{{ $existingZoneType }}"
    >

    <div class="zone-editor-layout">
        <section class="zone-editor-card">
            <div class="zone-editor-card-header">
                <h2>Zone Configuration</h2>

                <p>
                    Choose the geofence's purpose,
                    location, radius, and notification.
                </p>
            </div>

            <div class="zone-editor-fields">
                <div class="zone-editor-section-title">
                    Zone Purpose
                </div>

                <div class="zone-editor-field">
                    <label for="zone_purpose">
                        Geofence Purpose *
                    </label>

                    <select id="zone_purpose" required>
                        <option
                            value="tourist"
                            {{ $zonePurpose === 'tourist' ? 'selected' : '' }}
                        >
                            Tourist Landmark Zone
                        </option>

                        <option
                            value="monitoring"
                            {{ $zonePurpose === 'monitoring' ? 'selected' : '' }}
                        >
                            Safety Monitoring Zone
                        </option>
                    </select>

                    <small>
                        Landmark zones provide tourist information.
                        Monitoring zones provide safety notifications.
                    </small>
                </div>

                <div
                    id="touristPurposeNote"
                    class="zone-editor-purpose-note"
                >
                    <strong>Tourist Landmark Zone</strong>

                    Blue boundaries identify tourist landmarks.
                    They do not mean the location is safe
                    or dangerous.
                </div>

                <div
                    id="monitoringPurposeNote"
                    class="zone-editor-purpose-note monitoring zone-editor-hidden"
                >
                    <strong>Safety Monitoring Zone</strong>

                    Used for location-based safety notifications.
                    Monitoring classifications configured here
                    are not automatically generated AI predictions.
                </div>

                <div class="zone-editor-section-title">
                    Zone Details
                </div>

                <div class="zone-editor-field">
                    <label for="zone_name">
                        Zone Name *
                    </label>

                    <input
                        type="text"
                        name="zone_name"
                        id="zone_name"
                        value="{{ $zoneName }}"
                        maxlength="150"
                        required
                    >

                    @error('zone_name')
                        <span class="zone-editor-error">
                            {{ $message }}
                        </span>
                    @enderror
                </div>

                <div
                    class="zone-editor-field"
                    id="touristSpotField"
                >
                    <label for="tourist_id">
                        Associated Tourist Spot (Optional)
                    </label>

                    <select
                        name="tourist_id"
                        id="tourist_id"
                    >
                        <option value="">
                            No associated tourist spot
                        </option>

                        @foreach ($touristSpots as $spot)
                            <option
                                value="{{ $spot['tourist_id'] }}"
                                {{ (string) $touristId === (string) $spot['tourist_id'] ? 'selected' : '' }}
                            >
                                {{ $spot['name'] }}
                            </option>
                        @endforeach
                    </select>

                    <small>
                        Select the exact destination this
                        geofence belongs to. Its saved coordinates
                        will automatically fill the latitude
                        and longitude fields.
                        Leave blank for an independent geofence.
                    </small>

                    <div
                        id="touristCoordinateStatus"
                        class="zone-editor-coordinate-status"
                        role="status"
                        aria-live="polite"
                    ></div>
                </div>

                <div
                    class="zone-editor-field zone-editor-hidden"
                    id="monitoringClassificationField"
                >
                    <label for="monitoring_classification">
                        Monitoring Classification *
                    </label>

                    <select id="monitoring_classification">
                        <option
                            value="Safe"
                            {{ $monitoringClassification === 'Safe' ? 'selected' : '' }}
                        >
                            Safe / Low-Risk Monitoring
                        </option>

                        <option
                            value="Medium Risk"
                            {{ $monitoringClassification === 'Medium Risk' ? 'selected' : '' }}
                        >
                            Medium Risk
                        </option>

                        <option
                            value="High Risk"
                            {{ $monitoringClassification === 'High Risk' ? 'selected' : '' }}
                        >
                            High Risk
                        </option>
                    </select>

                    <small>
                        This is an administrator-configured
                        classification, not a Random Forest
                        prediction. Use relevant safety information.
                    </small>
                </div>

                <div class="zone-editor-section-title">
                    Geographic Boundary
                </div>

                <div class="zone-editor-coordinates">
                    <div class="zone-editor-field">
                        <label for="latitude">
                            Latitude *
                        </label>

                        <input
                            type="number"
                            step="any"
                            min="-90"
                            max="90"
                            name="latitude"
                            id="latitude"
                            value="{{ $latitude }}"
                            required
                        >

                        @error('latitude')
                            <span class="zone-editor-error">
                                {{ $message }}
                            </span>
                        @enderror
                    </div>

                    <div class="zone-editor-field">
                        <label for="longitude">
                            Longitude *
                        </label>

                        <input
                            type="number"
                            step="any"
                            min="-180"
                            max="180"
                            name="longitude"
                            id="longitude"
                            value="{{ $longitude }}"
                            required
                        >

                        @error('longitude')
                            <span class="zone-editor-error">
                                {{ $message }}
                            </span>
                        @enderror
                    </div>
                </div>

                <div class="zone-editor-field">
                    <small>
                        The coordinates update when you
                        select an associated tourist spot.
                        You can also click the map or enter
                        coordinates manually.
                        Coordinates use WGS 84 / SRID 4326.
                    </small>
                </div>

                <div class="zone-editor-field">
                    <label for="radius_meters">
                        Radius (meters) *
                    </label>

                    <input
                        type="number"
                        name="radius_meters"
                        id="radius_meters"
                        value="{{ $radius }}"
                        min="1"
                        max="50000"
                        step="1"
                        required
                    >

                    <small>
                        The circular boundary is previewed
                        on the map. Allowed range:
                        1–50,000 meters.
                    </small>

                    @error('radius_meters')
                        <span class="zone-editor-error">
                            {{ $message }}
                        </span>
                    @enderror
                </div>

                <div class="zone-editor-section-title">
                    Geofence Notification
                </div>

                <div class="zone-editor-field">
                    <label
                        for="alert_message"
                        id="alertMessageLabel"
                    >
                        Landmark Notification Message *
                    </label>

                    <textarea
                        name="alert_message"
                        id="alert_message"
                        maxlength="1000"
                        required
                    >{{ $alertMessage }}</textarea>

                    <small id="alertMessageHelp">
                        Enter a landmark information message.
                        Predictive safety warnings are separate.
                    </small>

                    @error('alert_message')
                        <span class="zone-editor-error">
                            {{ $message }}
                        </span>
                    @enderror
                </div>
            </div>

            <div class="zone-editor-actions">
                <a
                    class="zone-editor-cancel"
                    href="{{ route('admin.geofence-zones.index') }}"
                >
                    Cancel
                </a>

                <button
                    type="submit"
                    class="zone-editor-save"
                >
                    {{ $isEditing ? 'Save Changes' : 'Create Zone' }}
                </button>
            </div>
        </section>

        <section class="zone-editor-card">
            <div class="zone-editor-card-header">
                <h2>Geofence Map Preview</h2>

                <p>
                    Selecting a tourist spot centers the
                    map on that destination. You can click
                    elsewhere to adjust the zone center.
                </p>
            </div>

            <div id="zoneEditorMap"></div>

            <div class="zone-editor-map-note">
                <strong>Map Legend:</strong>
                Blue = Tourist Landmark;
                Green = Safe Monitoring;
                Amber = Medium Risk Monitoring;
                Red = High Risk Monitoring.

                <p>
                    Map boundaries are previews.
                    Coordinates and radius are saved
                    only when you submit the form.
                </p>
            </div>
        </section>
    </div>
</form>
@endsection

@push('scripts')
<script>
(function () {
    'use strict';

    /*
    |--------------------------------------------------------------------------
    | TOURIST SPOT COORDINATES FROM SUPABASE
    |--------------------------------------------------------------------------
    */

    const touristSpots = @json($touristSpots);

    const form = document.getElementById('zoneEditorForm');
    const purposeInput = document.getElementById('zone_purpose');
    const typeInput = document.getElementById('zone_type');

    const touristInput = document.getElementById('tourist_id');

    const monitoringInput =
        document.getElementById('monitoring_classification');

    const touristField =
        document.getElementById('touristSpotField');

    const monitoringField =
        document.getElementById('monitoringClassificationField');

    const touristNote =
        document.getElementById('touristPurposeNote');

    const monitoringNote =
        document.getElementById('monitoringPurposeNote');

    const alertLabel =
        document.getElementById('alertMessageLabel');

    const alertHelp =
        document.getElementById('alertMessageHelp');

    const coordinateStatus =
        document.getElementById('touristCoordinateStatus');

    const latitudeInput =
        document.getElementById('latitude');

    const longitudeInput =
        document.getElementById('longitude');

    const radiusInput =
        document.getElementById('radius_meters');

    const mapElement =
        document.getElementById('zoneEditorMap');

    const colors = {
        'Tourist': '#2563EB',
        'Safe': '#1B8E3E',
        'Medium Risk': '#F59E0B',
        'High Risk': '#D32F2F'
    };

    let map = null;
    let circle = null;
    let marker = null;

    /*
    |--------------------------------------------------------------------------
    | ZONE PURPOSE
    |--------------------------------------------------------------------------
    */

    function isTouristZone() {
        return purposeInput.value === 'tourist';
    }

    function updateZonePurpose() {
        const tourist = isTouristZone();

        touristField.classList.toggle(
            'zone-editor-hidden',
            !tourist
        );

        monitoringField.classList.toggle(
            'zone-editor-hidden',
            tourist
        );

        touristNote.classList.toggle(
            'zone-editor-hidden',
            !tourist
        );

        monitoringNote.classList.toggle(
            'zone-editor-hidden',
            tourist
        );

        touristInput.required = false;
        touristInput.disabled = !tourist;

        monitoringInput.required = !tourist;
        monitoringInput.disabled = tourist;

        if (tourist) {
            typeInput.value = 'Tourist';

            alertLabel.textContent =
                'Landmark Notification Message *';

            alertHelp.textContent =
                'Enter a historical or destination message. Predictive risk warnings are handled separately.';
        } else {
            typeInput.value = monitoringInput.value;

            alertLabel.textContent =
                'Safety Monitoring Message *';

            alertHelp.textContent =
                'Enter a clear safety notification supported by relevant information.';
        }

        refreshPreview(false);
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATION HELPERS
    |--------------------------------------------------------------------------
    */

    function isValidCoordinates(lat, lng) {
        return (
            Number.isFinite(lat) &&
            Number.isFinite(lng) &&
            lat >= -90 &&
            lat <= 90 &&
            lng >= -180 &&
            lng <= 180
        );
    }

    function getValidCenter() {
        if (
            latitudeInput.value === '' ||
            longitudeInput.value === ''
        ) {
            return null;
        }

        const lat = Number(latitudeInput.value);
        const lng = Number(longitudeInput.value);

        if (!isValidCoordinates(lat, lng)) {
            return null;
        }

        return {
            lat: lat,
            lng: lng
        };
    }

    function getValidRadius() {
        const radius = Number(radiusInput.value);

        return (
            Number.isInteger(radius) &&
            radius >= 1 &&
            radius <= 50000
        ) ? radius : null;
    }

    /*
    |--------------------------------------------------------------------------
    | MAP PREVIEW
    |--------------------------------------------------------------------------
    */

    function refreshPreview(recenter) {
        if (!map || !circle) {
            return;
        }

        const center = getValidCenter();
        const radius = getValidRadius();

        if (!center || radius === null) {
            circle.setVisible(false);

            if (marker) {
                marker.position = null;
            }

            return;
        }

        const color =
            colors[typeInput.value] || '#64748B';

        circle.setVisible(true);
        circle.setCenter(center);
        circle.setRadius(radius);

        circle.setOptions({
            strokeColor: color,
            fillColor: color
        });

        if (marker) {
            marker.position = center;
        }

        if (recenter) {
            map.panTo(center);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | AUTO-FILL SELECTED TOURIST SPOT COORDINATES
    |--------------------------------------------------------------------------
    */

    function fillTouristSpotCoordinates() {
        coordinateStatus.textContent = '';
        coordinateStatus.classList.remove('error');

        const selectedId = touristInput.value;

        if (!selectedId) {
            return;
        }

        const spot = touristSpots.find(function (item) {
            return String(item.tourist_id) ===
                String(selectedId);
        });

        if (!spot) {
            coordinateStatus.textContent =
                'The selected tourist spot could not be found.';

            coordinateStatus.classList.add('error');
            return;
        }

        if (
            spot.latitude === null ||
            spot.longitude === null
        ) {
            coordinateStatus.textContent =
                'This tourist spot has no saved coordinates. Please select its position manually on the map.';

            coordinateStatus.classList.add('error');
            return;
        }

        const lat = Number(spot.latitude);
        const lng = Number(spot.longitude);

        if (!isValidCoordinates(lat, lng)) {
            coordinateStatus.textContent =
                'This tourist spot has invalid saved coordinates. Please select its position manually.';

            coordinateStatus.classList.add('error');
            return;
        }

        latitudeInput.value = String(lat);
        longitudeInput.value = String(lng);

        coordinateStatus.textContent =
            'Coordinates loaded from ' + spot.name + '.';

        refreshPreview(true);

        if (map) {
            map.panTo({
                lat: lat,
                lng: lng
            });

            if (map.getZoom() < 15) {
                map.setZoom(15);
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | FORM EVENT HANDLERS
    |--------------------------------------------------------------------------
    */

    purposeInput.addEventListener(
        'change',
        updateZonePurpose
    );

    monitoringInput.addEventListener(
        'change',
        updateZonePurpose
    );

    touristInput.addEventListener(
        'change',
        fillTouristSpotCoordinates
    );

    latitudeInput.addEventListener(
        'input',
        function () {
            refreshPreview(true);
        }
    );

    longitudeInput.addEventListener(
        'input',
        function () {
            refreshPreview(true);
        }
    );

    radiusInput.addEventListener(
        'input',
        function () {
            refreshPreview(false);
        }
    );

    form.addEventListener('submit', function () {
        updateZonePurpose();
        form.querySelectorAll('button[type="submit"]').forEach(function (button) {
            button.disabled = true;
            button.setAttribute('aria-disabled', 'true');
        });
    });

    // Do not overwrite an existing edited zone's
    // saved center when the page first loads.
    updateZonePurpose();

    /*
    |--------------------------------------------------------------------------
    | GOOGLE MAPS INITIALIZATION
    |--------------------------------------------------------------------------
    */

    window.initZoneEditorMap = async function () {
        if (!mapElement) {
            return;
        }

        try {
            const { Map, Circle } =
                await google.maps.importLibrary('maps');

            const center = getValidCenter() || {
                lat: 10.3157,
                lng: 123.8854
            };

            map = new Map(mapElement, {
                center: center,
                zoom: 13,
                mapId: 'DEMO_MAP_ID',
                mapTypeControl: false,
                streetViewControl: false,
                fullscreenControl: true,
                zoomControl: true,
                cameraControl: false,
                gestureHandling: 'greedy'
            });

            const color =
                colors[typeInput.value] || '#64748B';

            circle = new Circle({
                map: map,
                center: center,
                radius: getValidRadius() || 300,
                strokeColor: color,
                strokeOpacity: .9,
                strokeWeight: 2,
                fillColor: color,
                fillOpacity: .17,
                editable: false,
                draggable: false
            });

            const { AdvancedMarkerElement } =
                await google.maps.importLibrary('marker');

            marker = new AdvancedMarkerElement({
                map: map,
                position: center
            });

            map.addListener('click', function (event) {
                if (!event.latLng) {
                    return;
                }

                latitudeInput.value =
                    event.latLng.lat().toFixed(7);

                longitudeInput.value =
                    event.latLng.lng().toFixed(7);

                coordinateStatus.textContent =
                    'Coordinates adjusted manually on the map.';

                coordinateStatus.classList.remove('error');

                refreshPreview(false);
            });

            refreshPreview(false);

        } catch (error) {
            console.error(
                'CityPulse Geofence Editor:',
                error
            );

            window.showZoneEditorMapError();
        }
    };

    /*
    |--------------------------------------------------------------------------
    | MAP ERROR HANDLING
    |--------------------------------------------------------------------------
    */

    window.showZoneEditorMapError = function () {
        if (!mapElement) {
            return;
        }

        mapElement.replaceChildren();

        const box = document.createElement('div');
        box.className = 'zone-editor-map-error';

        const heading = document.createElement('strong');
        heading.textContent =
            'Google Maps could not be loaded.';

        const details = document.createElement('span');
        details.textContent =
            'You may still enter valid coordinates manually.';

        box.append(heading, details);
        mapElement.appendChild(box);
    };
})();
</script>

@if (filled(env('GOOGLE_MAPS_API_KEY')))
    <script
        async
        src="https://maps.googleapis.com/maps/api/js?key={{ env('GOOGLE_MAPS_API_KEY') }}&loading=async&callback=initZoneEditorMap&v=weekly"
        onerror="showZoneEditorMapError()"
    ></script>
@else
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            window.showZoneEditorMapError();
        });
    </script>
@endif
@endpush

@extends('admin.layouts.app')

@section('title', 'CityPulse | Incident Report')
@section('body-class', 'incident-report-show-page')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/incident-report-show.css') }}">
    @if($incidentV2Enabled ?? false)
        <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    @endif
@endpush

@section('content')
    @php
        $incidentType = $incident->incident_name
            ?? $incident->other_type
            ?? 'Other';

        $reporterName = trim(
            ($incident->first_name ?? '') . ' ' .
            ($incident->last_name ?? '')
        );

        if ($reporterName === '') {
            $reporterName = $incident->email ?? 'Unknown';
        }

        $statusClass = strtolower($incident->status ?? 'pending');

        $incidentImageUrl = route(
            'admin.incident-reports.image',
            $incident->incident_id
        );
    @endphp

    <div class="incident-show-header">
        <div>
            <a
                href="{{ route('admin.incident-reports.index') }}"
                class="incident-show-back"
            >
                Back to Incident Reports
            </a>

            <h1>Incident Report</h1>
        </div>

        @if(!$incidentV2Enabled)
            <form method="POST" action="{{ route('admin.incident-reports.destroy', $incident->incident_id) }}" class="incident-show-delete-form" onsubmit="return confirm('Are you sure you want to permanently delete this incident report?');">
                @csrf
                @method('DELETE')
                <button type="submit" class="incident-show-delete">Delete Report</button>
            </form>
        @endif
    </div>

    @if(session('success'))
        <div class="incident-show-success">
            {{ session('success') }}
        </div>
    @endif

    <section class="incident-show-overview">
        <div class="incident-show-overview-main">
            <div>
                <h2>{{ $incident->title }}</h2>

                <div class="incident-show-meta">
                    <span class="incident-show-status incident-show-status-{{ $statusClass }}">
                        {{ $incident->status }}
                    </span>

                    <span class="incident-show-category">
                        {{ $incidentType }}
                    </span>
                </div>
            </div>

            <div class="incident-show-id">
                <span>Incident ID</span>
                <strong>#{{ $incident->incident_id }}</strong>
            </div>
        </div>
    </section>

    @if($incident->status === 'Pending')
        <section class="incident-review-card">
            <div class="incident-review-content">
                <div>
                    <h2>Review Report</h2>
                    <p>Approve or reject this submitted incident report.</p>
                </div>

                @if($incidentV2Enabled)
                    <form method="POST" action="{{ route('admin.incident-reports.status', $incident->incident_id) }}" class="incident-review-form">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="expected_version" value="{{ $incident->review_version }}">
                        <label>Confirmed latitude <input name="latitude" type="number" step="any" value="{{ old('latitude', $incident->proposed_latitude ?? $incident->latitude) }}" required></label>
                        <label>Confirmed longitude <input name="longitude" type="number" step="any" value="{{ old('longitude', $incident->proposed_longitude ?? $incident->longitude) }}" required></label>
                        <label>Reason (required if the point changes) <textarea name="reason" maxlength="1000">{{ old('reason') }}</textarea></label>
                        <label><input type="checkbox" name="confirmed_location" value="1" required> I verified this point on the map.</label>
                        <button type="submit" name="status" value="Approved" class="incident-approve-button">Approve</button>
                        <button type="submit" name="status" value="Rejected" class="incident-reject-button">Reject</button>
                    </form>
                @else
                <div class="incident-review-actions">
                    <form
                        method="POST"
                        action="{{ route('admin.incident-reports.status', $incident->incident_id) }}"
                    >
                        @csrf
                        @method('PATCH')

                        <input type="hidden" name="status" value="Approved">

                        <button
                            type="submit"
                            class="incident-approve-button"
                            onclick="return confirm('Approve this incident report?');"
                        >
                            Approve
                        </button>
                    </form>

                    <form
                        method="POST"
                        action="{{ route('admin.incident-reports.status', $incident->incident_id) }}"
                    >
                        @csrf
                        @method('PATCH')

                        <input type="hidden" name="status" value="Rejected">

                        <button
                            type="submit"
                            class="incident-reject-button"
                            onclick="return confirm('Reject this incident report?');"
                        >
                            Reject
                        </button>
                    </form>
                </div>
                @endif
            </div>
        </section>
    @endif

    <div class="incident-show-grid">
        <div class="incident-show-column">

            <section class="incident-show-card">
                <div class="incident-show-card-header">
                    <h2>Report Information</h2>
                </div>

                <div class="incident-show-card-body">
                    <div class="incident-show-row">
                        <span class="incident-show-label">Incident Type</span>
                        <span class="incident-show-value">{{ $incidentType }}</span>
                    </div>

                    <div class="incident-show-row">
                        <span class="incident-show-label">Category</span>
                        <span class="incident-show-value">
                            {{ $incident->report_category ?? '—' }}
                        </span>
                    </div>

                    <div class="incident-show-row">
                        <span class="incident-show-label">Status</span>
                        <span class="incident-show-value">
                            {{ $incident->status }}
                        </span>
                    </div>

                    <div class="incident-show-row">
                        <span class="incident-show-label">Submitted</span>
                        <span class="incident-show-value">
                            @if(!empty($incident->created_at))
                                {{ \Carbon\Carbon::parse($incident->created_at)->format('F d, Y h:i A') }}
                            @else
                                —
                            @endif
                        </span>
                    </div>

                    @if($incidentV2Enabled)
                        <div class="incident-show-row"><span class="incident-show-label">Occurred</span><span class="incident-show-value">{{ $incident->occurred_at ? \Carbon\Carbon::parse($incident->occurred_at)->format('F d, Y h:i A') : 'Not provided' }}</span></div>
                        <div class="incident-show-row"><span class="incident-show-label">Review version</span><span class="incident-show-value">{{ $incident->review_version }}</span></div>
                    @endif

                    <div class="incident-show-row">
                        <span class="incident-show-label">Reviewed</span>
                        <span class="incident-show-value">
                            @if(!empty($incident->reviewed_at))
                                {{ \Carbon\Carbon::parse($incident->reviewed_at)->format('F d, Y h:i A') }}
                            @else
                                Not reviewed
                            @endif
                        </span>
                    </div>
                </div>
            </section>

            <section class="incident-show-card">
                <div class="incident-show-card-header">
                    <h2>Reporter</h2>
                </div>

                <div class="incident-show-card-body">
                    <div class="incident-show-row">
                        <span class="incident-show-label">Name</span>
                        <span class="incident-show-value">
                            {{ $reporterName }}
                        </span>
                    </div>

                    <div class="incident-show-row">
                        <span class="incident-show-label">Email</span>
                        <span class="incident-show-value">
                            {{ $incident->email ?? '—' }}
                        </span>
                    </div>

                    <div class="incident-show-row">
                        <span class="incident-show-label">Phone</span>
                        <span class="incident-show-value">
                            {{ $incident->phone_number ?? '—' }}
                        </span>
                    </div>
                </div>
            </section>

            <section class="incident-show-card">
                <div class="incident-show-card-header">
                    <h2>Location</h2>
                </div>

                @if($incidentV2Enabled)
                    <div id="incident-location-map" style="height:280px;margin:1rem 0" aria-label="Select incident location on map"></div>
                    <p>Select a point on the map. The coordinates will be copied into the review or correction form.</p>
                @endif

                <div class="incident-show-card-body">
                    <div class="incident-show-row">
                        <span class="incident-show-label">Zone</span>
                        <span class="incident-show-value">
                            {{ $incident->zone_name ?? 'Unassigned' }}
                        </span>
                    </div>

                    <div class="incident-show-row">
                        <span class="incident-show-label">Zone Type</span>
                        <span class="incident-show-value">
                            {{ $incident->zone_type ?? '—' }}
                        </span>
                    </div>

                    <div class="incident-show-row">
                        <span class="incident-show-label">Latitude</span>
                        <span class="incident-show-value">
                            @if($incident->latitude !== null)
                                {{ number_format($incident->latitude, 6) }}
                            @else
                                —
                            @endif
                        </span>
                    </div>

                    <div class="incident-show-row">
                        <span class="incident-show-label">Longitude</span>
                        <span class="incident-show-value">
                            @if($incident->longitude !== null)
                                {{ number_format($incident->longitude, 6) }}
                            @else
                                —
                            @endif
                        </span>
                    </div>

                    @if($incidentV2Enabled)
                        <div class="incident-show-row"><span class="incident-show-label">Original reported</span><span class="incident-show-value">{{ $incident->latitude !== null && $incident->longitude !== null ? number_format($incident->latitude, 6).', '.number_format($incident->longitude, 6) : 'Missing — select and confirm a point' }}</span></div>
                        <div class="incident-show-row"><span class="incident-show-label">Proposed</span><span class="incident-show-value">{{ $incident->proposed_latitude !== null && $incident->proposed_longitude !== null ? number_format($incident->proposed_latitude, 6).', '.number_format($incident->proposed_longitude, 6) : 'None' }}</span></div>
                        <div class="incident-show-row"><span class="incident-show-label">Verified</span><span class="incident-show-value">{{ $incident->verified_latitude !== null && $incident->verified_longitude !== null ? number_format($incident->verified_latitude, 6).', '.number_format($incident->verified_longitude, 6) : 'Not verified' }}</span></div>
                    @endif
                </div>
            </section>

            @if($incidentV2Enabled)
                @if(in_array($incident->status, ['Pending', 'Approved'], true) && $incident->zone_id === null)
                    <section class="incident-show-card">
                        <div class="incident-show-card-header"><h2>Correct incident location</h2></div>
                        <div class="incident-show-card-body">
                            <form method="POST" action="{{ route('admin.incident-reports.location', $incident->incident_id) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="expected_version" value="{{ $incident->review_version }}">
                                <label>Latitude <input name="latitude" type="number" step="any" min="-90" max="90" required></label>
                                <label>Longitude <input name="longitude" type="number" step="any" min="-180" max="180" required></label>
                                <label>Mandatory correction reason <textarea name="reason" maxlength="1000" required></textarea></label>
                                <label><input type="checkbox" name="confirmed_location" value="1" required> I selected and verified this point on the map.</label>
                                <button type="submit">Save correction</button>
                            </form>
                        </div>
                    </section>
                @endif
                <section class="incident-show-card">
                    <div class="incident-show-card-header"><h2>Location revision history</h2></div>
                    <div class="incident-show-card-body">
                        @forelse($revisions as $revision)
                            <div class="incident-show-row"><span class="incident-show-label">v{{ $revision->review_version }} · {{ $revision->action }}</span><span class="incident-show-value">{{ $revision->reason }}<br>{{ $revision->recorded_at ?? '' }}</span></div>
                        @empty
                            <p>No location revisions yet.</p>
                        @endforelse
                    </div>
                </section>
            @endif

        </div>

        <div class="incident-show-column">

            <section class="incident-show-card incident-description-card">
                <div class="incident-show-card-header">
                    <h2>Description</h2>
                </div>

                <div class="incident-show-text">
                    <p>{{ $incident->description ?? '—' }}</p>
                </div>
            </section>

            <section class="incident-show-card incident-image-card">
                <div class="incident-show-card-header">
                    <h2>Incident Image</h2>
                </div>

                @if(!empty($incident->image_url))
                    <div class="incident-image-container">
                        <a
                            href="{{ route('admin.incident-reports.image', $incident->incident_id) }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="incident-image-link"
                            title="Open full-size incident image"
                        >
                            <img
                                src="{{ route('admin.incident-reports.image', $incident->incident_id) }}"
                                alt="Incident report image"
                                class="incident-image"
                                loading="lazy"
                                onerror="this.hidden=true; this.closest('.incident-image-container').querySelector('.incident-image-error').hidden=false;"
                            >
                        </a>

                        <p class="incident-image-error" hidden>
                            Incident image unavailable.
                        </p>

                        <p class="incident-image-hint">
                            Click the image to view it at full size.
                        </p>
                    </div>
                @else
                    <div class="incident-show-text">
                        <p>No image was attached to this incident report.</p>
                    </div>
                @endif
            </section>

        </div>
    </div>
    @if($incidentV2Enabled)
        <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const initial = [{{ $incident->latitude ?? 10.3157 }}, {{ $incident->longitude ?? 123.8854 }}];
                const map = L.map('incident-location-map').setView(initial, 13);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
                let marker = L.marker(initial, { draggable: true }).addTo(map);
                const setPoint = function (latlng) {
                    marker.setLatLng(latlng);
                    document.querySelectorAll('input[name="latitude"]').forEach(el => el.value = latlng.lat.toFixed(6));
                    document.querySelectorAll('input[name="longitude"]').forEach(el => el.value = latlng.lng.toFixed(6));
                };
                map.on('click', e => setPoint(e.latlng));
                marker.on('dragend', e => setPoint(e.target.getLatLng()));
            });
        </script>
    @endif
@endsection

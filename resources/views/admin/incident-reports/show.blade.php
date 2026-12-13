@extends('admin.layouts.app')

@section('title', 'CityPulse | Incident Report')
@section('body-class', 'incident-report-show-page')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/incident-report-show.css') }}">
@endpush

@section('content')
    @php
        $incidentType = $incident->incident_name ?? $incident->other_type ?? 'Other';
        $reporterName = trim(($incident->first_name ?? '') . ' ' . ($incident->last_name ?? ''));
        $reporterName = $reporterName !== '' ? $reporterName : 'Unknown';
        $statusClass = strtolower($incident->status ?? 'pending');
        $reportedLatitude = $incident->latitude;
        $reportedLongitude = $incident->longitude;
        $proposedLatitude = $incident->proposed_latitude ?? null;
        $proposedLongitude = $incident->proposed_longitude ?? null;
        $verifiedLatitude = $incident->verified_latitude ?? null;
        $verifiedLongitude = $incident->verified_longitude ?? null;
        $approvalLatitude = $verifiedLatitude ?? $proposedLatitude ?? $reportedLatitude;
        $approvalLongitude = $verifiedLongitude ?? $proposedLongitude ?? $reportedLongitude;
        $hasVerifiedLocation = $verifiedLatitude !== null && $verifiedLongitude !== null;
        $occurredDisplay = \App\Services\IncidentTimestampFormatter::dateTime($incident->occurred_at ?? null);
        $occurredParts = $occurredDisplay ? explode(' ', $occurredDisplay) : [];
        $occurredDate = count($occurredParts) >= 3 ? implode(' ', array_slice($occurredParts, 0, 3)) : null;
        $occurredTime = count($occurredParts) >= 5 ? implode(' ', array_slice($occurredParts, 3)) : null;
        $correctionAvailable = ($incidentV2Enabled ?? false)
            && in_array($incident->status, ['Pending', 'Approved'], true)
            && $incident->zone_id === null;
    @endphp

    <div class="incident-show-header">
        <div>
            <a href="{{ route('admin.incident-reports.index') }}" class="incident-show-back">Back to Incident Reports</a>
            <h1>Incident Report</h1>
        </div>
        @if(!$incidentV2Enabled)
            <form method="POST" action="{{ route('admin.incident-reports.destroy', $incident->incident_id) }}" class="incident-show-delete-form" onsubmit="return confirm('Are you sure you want to permanently delete this incident report?');">
                @csrf @method('DELETE')
                <button type="submit" class="incident-show-delete">Delete Report</button>
            </form>
        @endif
    </div>

    @if(session('success'))
        <div class="incident-show-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="incident-show-errors" role="alert">
            <strong>Please review the workflow information.</strong>
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <section class="incident-show-overview">
        <div class="incident-show-overview-main">
            <div>
                <h2>{{ $incident->title }}</h2>
                <div class="incident-show-meta">
                    <span class="incident-show-status incident-show-status-{{ $statusClass }}">{{ $incident->status }}</span>
                    <span class="incident-show-category">{{ $incidentType }}</span>
                </div>
            </div>
            <div class="incident-show-id"><span>Incident ID</span><strong>#{{ $incident->incident_id }}</strong></div>
        </div>
    </section>

    <div class="incident-show-information-grid">
        <section class="incident-show-card">
            <div class="incident-show-card-header"><h2>Report Information</h2></div>
            <div class="incident-show-card-body incident-show-detail-grid">
                <div><span class="incident-show-label">Incident Type</span><span class="incident-show-value">{{ $incidentType }}</span></div>
                <div><span class="incident-show-label">Date Occurred</span><span class="incident-show-value">{{ $occurredDate ?? 'Not provided' }}</span></div>
                <div><span class="incident-show-label">Time Occurred</span><span class="incident-show-value">{{ $occurredTime ?? 'Not provided' }}</span></div>
                <div><span class="incident-show-label">Date Submitted</span><span class="incident-show-value">{{ \App\Services\IncidentTimestampFormatter::dateTime($incident->created_at) ?? '—' }}</span></div>
            </div>
        </section>
        <section class="incident-show-card">
            <div class="incident-show-card-header"><h2>Reporter Information</h2></div>
            <div class="incident-show-card-body incident-show-detail-grid">
                <div><span class="incident-show-label">Full Name</span><span class="incident-show-value">{{ $reporterName }}</span></div>
                <div><span class="incident-show-label">Email Address</span><span class="incident-show-value">{{ $incident->email ?? 'Unavailable' }}</span></div>
                <div><span class="incident-show-label">Contact Number</span><span class="incident-show-value">{{ $incident->phone_number ?? 'Not provided' }}</span></div>
            </div>
        </section>
    </div>

    <section class="incident-show-card incident-details-card">
        <div class="incident-show-card-header"><h2>Incident Details</h2></div>
        <div class="incident-details-grid">
            <div class="incident-details-description">
                <h3>Description</h3>
                <div class="incident-show-text"><p>{{ $incident->description ?? '—' }}</p></div>
            </div>
            <div class="incident-details-image">
                <h3>Incident Image</h3>
            @if(!empty($incident->image_url))
                <div class="incident-image-container">
                    <a href="{{ route('admin.incident-reports.image', $incident->incident_id) }}" target="_blank" rel="noopener noreferrer" class="incident-image-link" title="Open full-size incident image">
                        <img src="{{ route('admin.incident-reports.image', $incident->incident_id) }}" alt="Incident report image" class="incident-image" loading="lazy" onerror="this.hidden=true; this.closest('.incident-image-container').querySelector('.incident-image-error').hidden=false; this.closest('.incident-image-container').querySelector('.incident-image-hint').hidden=true;">
                    </a>
                    <p class="incident-image-error" hidden>Incident image unavailable.</p>
                    <p class="incident-image-hint">Click the image to view it at full size.</p>
                </div>
            @else
                <div class="incident-show-text"><p>No image was attached to this incident report.</p></div>
            @endif
            </div>
        </div>
    </section>

    <section class="incident-show-card incident-location-card">
        <div class="incident-show-card-header incident-location-header">
            <div><h2>Incident Location</h2><p class="incident-location-status {{ $hasVerifiedLocation ? 'is-verified' : '' }}">{{ $hasVerifiedLocation ? 'Location verified by an administrator.' : 'Location has not been verified.' }}</p></div>
            @if($correctionAvailable)<button type="button" class="incident-correction-toggle" aria-expanded="false" aria-controls="incident-correction-panel">Correct Location</button>@endif
        </div>
        @if($incidentV2Enabled)<div id="incident-location-map" class="incident-location-map" aria-label="Incident location map"></div>@endif
        <div class="incident-location-details">
            <div><span class="incident-show-label">Latitude</span><span class="incident-show-value">{{ $reportedLatitude !== null ? number_format($reportedLatitude, 6) : '—' }}</span></div>
            <div><span class="incident-show-label">Longitude</span><span class="incident-show-value">{{ $reportedLongitude !== null ? number_format($reportedLongitude, 6) : '—' }}</span></div>
            <div><span class="incident-show-label">Associated Zone</span><span class="incident-show-value">{{ $incident->zone_name ?? 'Unassigned' }}</span></div>
            <div><span class="incident-show-label">Zone Type</span><span class="incident-show-value">{{ $incident->zone_type ?? '—' }}</span></div>
        </div>
        @if($incidentV2Enabled)
            <div class="incident-location-legend" aria-label="Location marker legend">
                <span><i class="incident-marker-dot reported"></i>Reported</span>
                @if($proposedLatitude !== null && $proposedLongitude !== null)<span><i class="incident-marker-dot proposed"></i>Proposed</span>@endif
                @if($hasVerifiedLocation)<span><i class="incident-marker-dot verified"></i>Verified</span>@endif
            </div>
        @endif
        @if($correctionAvailable)
            <div id="incident-correction-panel" class="incident-correction-panel" hidden>
                <form method="POST" action="{{ route('admin.incident-reports.location', $incident->incident_id) }}" class="incident-correction-form">
                    @csrf @method('PATCH')
                    <input type="hidden" name="expected_version" value="{{ $incident->review_version }}">
                    <div class="incident-correction-fields">
                        <label>Latitude<input name="latitude" type="number" step="any" min="-90" max="90" value="{{ old('latitude', $proposedLatitude ?? $reportedLatitude) }}" required></label>
                        <label>Longitude<input name="longitude" type="number" step="any" min="-180" max="180" value="{{ old('longitude', $proposedLongitude ?? $reportedLongitude) }}" required></label>
                    </div>
                    <label>Reason for correction<textarea name="reason" maxlength="1000" required>{{ old('reason') }}</textarea></label>
                    <label class="incident-checkbox-label"><input type="checkbox" name="confirmed_location" value="1" required> I have verified the corrected point on the map.</label>
                    <div class="incident-correction-actions"><button type="button" class="incident-correction-cancel">Cancel</button><button type="submit" class="incident-correction-save">Save Correction</button></div>
                </form>
            </div>
        @endif
    </section>

    @if($incident->status === 'Pending')
        <section class="incident-review-card">
            <div class="incident-review-content">
                <div><h2>Review Report</h2><p>Review the incident information and its reported location before making a decision.</p></div>
                <div class="incident-review-actions">
                    @if($incidentV2Enabled)
                        <form method="POST" action="{{ route('admin.incident-reports.status', $incident->incident_id) }}" class="incident-review-form" data-review-form>
                            @csrf @method('PATCH')
                            <input type="hidden" name="expected_version" value="{{ $incident->review_version }}"><input type="hidden" name="latitude" value="{{ $approvalLatitude }}"><input type="hidden" name="longitude" value="{{ $approvalLongitude }}"><input type="hidden" name="reason" value=""><input type="hidden" name="status" value="Approved"><input type="hidden" name="confirmed_location" value="1">
                            <button type="button" class="incident-reject-button" data-dialog-open="reject">Reject</button><button type="button" class="incident-approve-button" data-dialog-open="approve">Approve</button>
                        </form>
                        <form method="POST" action="{{ route('admin.incident-reports.status', $incident->incident_id) }}" class="incident-hidden-review-form" data-reject-form>@csrf @method('PATCH')<input type="hidden" name="expected_version" value="{{ $incident->review_version }}"><input type="hidden" name="status" value="Rejected"><input type="hidden" name="confirmed_location" value="1"></form>
                    @else
                        <form method="POST" action="{{ route('admin.incident-reports.status', $incident->incident_id) }}" data-legacy-review-form>@csrf @method('PATCH')<input type="hidden" name="status" value="Rejected"><button type="submit" class="incident-reject-button" data-confirm-message="Reject this incident report?">Reject</button></form>
                        <form method="POST" action="{{ route('admin.incident-reports.status', $incident->incident_id) }}" data-legacy-review-form>@csrf @method('PATCH')<input type="hidden" name="status" value="Approved"><button type="submit" class="incident-approve-button" data-confirm-message="Approve this incident report?">Approve</button></form>
                    @endif
                </div>
            </div>
        </section>
    @else
        <div class="incident-reviewed-message">This incident report has already been reviewed and cannot be approved or rejected again.</div>
    @endif

    @if($incidentV2Enabled)
        <details class="incident-history-card">
            <summary><span>Review &amp; Location History</span><span class="incident-history-chevron" aria-hidden="true">⌄</span></summary>
            <div class="incident-history-body">
                <div class="incident-history-summary">
                    <div><span class="incident-show-label">Reviewed By</span><span class="incident-show-value">{{ $incident->reviewed_by ?? 'Not reviewed' }}</span></div>
                    <div><span class="incident-show-label">Reviewed Date</span><span class="incident-show-value">{{ \App\Services\IncidentTimestampFormatter::dateTime($incident->reviewed_at) ?? 'Not reviewed' }}</span></div>
                    <div><span class="incident-show-label">Original Reported Location</span><span class="incident-show-value">{{ $reportedLatitude !== null && $reportedLongitude !== null ? number_format($reportedLatitude, 6).', '.number_format($reportedLongitude, 6) : 'Not available' }}</span></div>
                    @if($proposedLatitude !== null && $proposedLongitude !== null)<div><span class="incident-show-label">Proposed Location</span><span class="incident-show-value">{{ number_format($proposedLatitude, 6).', '.number_format($proposedLongitude, 6) }}</span></div>@endif
                </div>
                <div class="incident-history-revisions">
                    @forelse($revisions as $revision)
                        <article class="incident-history-entry">
                            <div><strong>{{ $revision->action }}</strong><span>{{ \App\Services\IncidentTimestampFormatter::dateTime($revision->recorded_at) ?? 'Unknown time' }}</span></div>
                            <p>Previous: {{ $revision->old_latitude ?? 'Not available' }}{{ isset($revision->old_latitude, $revision->old_longitude) ? ', '.$revision->old_longitude : '' }}</p>
                            <p>Corrected: {{ $revision->new_latitude ?? 'Not available' }}{{ isset($revision->new_latitude, $revision->new_longitude) ? ', '.$revision->new_longitude : '' }}</p>
                            <p>Administrator: {{ $revision->reviewed_by ?? 'Not available' }}</p><p>Reason: {{ $revision->reason ?: 'Not provided' }}</p>
                        </article>
                    @empty
                        <p class="incident-history-empty">No location revisions yet.</p>
                    @endforelse
                </div>
            </div>
        </details>
    @endif

    @if($incidentV2Enabled)
        <div class="incident-confirmation-modal" data-dialog="approve" hidden role="dialog" aria-modal="true" aria-labelledby="approve-dialog-title"><div class="incident-confirmation-content"><h2 id="approve-dialog-title">Approve Incident Report?</h2><p>By confirming, you acknowledge that you have reviewed the incident report and verified its location on the map.</p><div><button type="button" class="incident-dialog-cancel">Cancel</button><button type="button" class="incident-dialog-confirm incident-dialog-confirm-green">Confirm Approval</button></div></div></div>
        <div class="incident-confirmation-modal" data-dialog="reject" hidden role="dialog" aria-modal="true" aria-labelledby="reject-dialog-title"><div class="incident-confirmation-content"><h2 id="reject-dialog-title">Reject Incident Report?</h2><p>Are you sure you want to reject this incident report?</p><label class="incident-checkbox-label"><input type="checkbox" data-rejection-ack> I confirm this rejection decision; this does not verify the incident location.</label><div><button type="button" class="incident-dialog-cancel">Cancel</button><button type="button" class="incident-dialog-confirm incident-dialog-confirm-red" disabled>Confirm Rejection</button></div></div></div>
    @endif

    @if($incidentV2Enabled)
        <script>
            window.showIncidentMapError = function () {
                const mapElement = document.getElementById('incident-location-map');
                if (mapElement) {
                    mapElement.innerHTML = '<div class="incident-map-error" role="status"><strong>Google Maps could not be loaded.</strong><span>Check the Google Maps API key and internet connection.</span></div>';
                }
            };

            window.showIncidentMapUnavailable = function () {
                const mapElement = document.getElementById('incident-location-map');
                if (mapElement) {
                    mapElement.innerHTML = '<div class="incident-map-error" role="status"><strong>Incident location unavailable.</strong><span>No valid coordinates were recorded for this report.</span></div>';
                }
            };

            window.initIncidentLocationMap = async function () {
                const mapElement = document.getElementById('incident-location-map');
                if (!mapElement) return;

                const points = {
                    reported: @json($reportedLatitude !== null && $reportedLongitude !== null ? ['lat' => (float) $reportedLatitude, 'lng' => (float) $reportedLongitude] : null),
                    proposed: @json($proposedLatitude !== null && $proposedLongitude !== null ? ['lat' => (float) $proposedLatitude, 'lng' => (float) $proposedLongitude] : null),
                    verified: @json($hasVerifiedLocation ? ['lat' => (float) $verifiedLatitude, 'lng' => (float) $verifiedLongitude] : null),
                };

                const initial = points.verified || points.proposed || points.reported;
                if (!initial) {
                    window.showIncidentMapUnavailable();
                    return;
                }

                try {
                    const { Map } = await google.maps.importLibrary('maps');
                    const { AdvancedMarkerElement } = await google.maps.importLibrary('marker');
                    const map = new Map(mapElement, {
                        center: initial,
                        zoom: 15,
                        mapId: 'DEMO_MAP_ID',
                        mapTypeControl: false,
                        streetViewControl: false,
                        fullscreenControl: true,
                        zoomControl: true,
                        cameraControl: false,
                        gestureHandling: 'greedy',
                    });

                    const colors = { reported: '#2563eb', proposed: '#f59e0b', verified: '#198b46' };
                    const labels = { reported: 'Reported location', proposed: 'Proposed location', verified: 'Verified location' };
                    Object.entries(points).forEach(([kind, point]) => {
                        if (!point) return;
                        const markerContent = document.createElement('div');
                        markerContent.style.width = '16px';
                        markerContent.style.height = '16px';
                        markerContent.style.borderRadius = '50%';
                        markerContent.style.backgroundColor = colors[kind];
                        markerContent.style.border = '2px solid #ffffff';
                        markerContent.style.boxShadow = '0 1px 4px rgba(0, 0, 0, .35)';
                        markerContent.setAttribute('aria-label', labels[kind]);
                        new AdvancedMarkerElement({
                            map,
                            position: point,
                            title: labels[kind],
                            content: markerContent,
                        });
                    });

                    const correctionPanel = document.getElementById('incident-correction-panel');
                    const toggle = document.querySelector('.incident-correction-toggle');
                    const cancel = document.querySelector('.incident-correction-cancel');
                    const setPoint = point => {
                        if (!correctionPanel) return;
                        correctionPanel.querySelector('input[name="latitude"]').value = point.lat().toFixed(6);
                        correctionPanel.querySelector('input[name="longitude"]').value = point.lng().toFixed(6);
                    };

                    map.addListener('click', event => setPoint(event.latLng));
                    if (toggle && correctionPanel) {
                        toggle.addEventListener('click', () => {
                            const open = correctionPanel.hidden;
                            correctionPanel.hidden = !open;
                            toggle.setAttribute('aria-expanded', String(open));
                            if (open) google.maps.event.trigger(map, 'resize');
                        });
                    }
                    if (cancel && correctionPanel) {
                        cancel.addEventListener('click', () => {
                            correctionPanel.hidden = true;
                            toggle?.setAttribute('aria-expanded', 'false');
                        });
                    }
                    const correctionHasErrors = @json($errors->has('latitude') || $errors->has('longitude') || $errors->has('reason'));
                    if (correctionHasErrors && toggle && correctionPanel) {
                        correctionPanel.hidden = false;
                        toggle.setAttribute('aria-expanded', 'true');
                    }
                } catch (error) {
                    window.showIncidentMapError();
                }
            };

            document.addEventListener('DOMContentLoaded', function () {
                const closeDialogs = () => document.querySelectorAll('.incident-confirmation-modal').forEach(dialog => dialog.hidden = true);
                const openDialog = name => { const dialog = document.querySelector('[data-dialog="' + name + '"]'); if (dialog) dialog.hidden = false; };
                document.querySelectorAll('[data-dialog-open]').forEach(button => button.addEventListener('click', () => openDialog(button.dataset.dialogOpen)));
                document.querySelectorAll('.incident-dialog-cancel').forEach(button => button.addEventListener('click', closeDialogs));
                const approveForm = document.querySelector('[data-review-form]');
                const rejectForm = document.querySelector('[data-reject-form]');
                const approveDialog = document.querySelector('[data-dialog="approve"]');
                const rejectDialog = document.querySelector('[data-dialog="reject"]');
                approveDialog?.querySelector('.incident-dialog-confirm')?.addEventListener('click', () => { closeDialogs(); approveForm?.querySelectorAll('button').forEach(button => button.disabled = true); approveForm?.submit(); });
                const rejectionAck = rejectDialog?.querySelector('[data-rejection-ack]');
                rejectionAck?.addEventListener('change', () => rejectDialog.querySelector('.incident-dialog-confirm').disabled = !rejectionAck.checked);
                rejectDialog?.querySelector('.incident-dialog-confirm')?.addEventListener('click', () => { closeDialogs(); rejectForm?.querySelectorAll('button').forEach(button => button.disabled = true); rejectForm?.submit(); });
                document.querySelectorAll('[data-legacy-review-form]').forEach(form => form.addEventListener('submit', event => { const button = event.submitter; if (button?.dataset.confirmMessage && !confirm(button.dataset.confirmMessage)) event.preventDefault(); else if (button) button.disabled = true; }));
            });
        </script>
        @if(filled(env('GOOGLE_MAPS_API_KEY')))
            <script async src="https://maps.googleapis.com/maps/api/js?key={{ env('GOOGLE_MAPS_API_KEY') }}&loading=async&callback=initIncidentLocationMap&v=weekly" onerror="showIncidentMapError()"></script>
        @else
            <script>document.addEventListener('DOMContentLoaded', () => window.showIncidentMapError());</script>
        @endif
    @endif
@endsection

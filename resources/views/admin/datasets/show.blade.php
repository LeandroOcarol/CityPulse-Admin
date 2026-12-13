@extends('admin.layouts.app')

@section('title', 'Dataset Review | CityPulse Admin')
@section('body-class', 'dataset-management-page dataset-review-page')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/dataset-management.css') }}">
@endpush

@section('content')
    @php
        $validation = $dataset['validation'] ?? [];
        $schema = $validation['schema'] ?? [];
        $processing = $dataset['processing_summary'] ?? [];
        $import = $dataset['import_summary'] ?? [];
        $formatDate = static fn ($value) => $value
            ? \Illuminate\Support\Carbon::parse($value)->format('M j, Y g:i A')
            : 'Unavailable';
        $formatRange = static function ($start, $end): string {
            $from = $start ? \Illuminate\Support\Carbon::parse($start) : null;
            $to = $end ? \Illuminate\Support\Carbon::parse($end) : null;
            if (!$from && !$to) return 'Unavailable';
            if (!$from) return 'Start unavailable – '.$to->format('M j, Y');
            if (!$to) return $from->format('M j, Y').' – End unavailable';
            if ($from->isSameMonth($to) && $from->isSameYear($to)) {
                return $from->format('M j').'–'.$to->format('j, Y');
            }
            return $from->format('M j, Y').'–'.$to->format('M j, Y');
        };
        $humanize = static function ($value): string {
            if ($value === null || trim((string) $value) === '') return 'Unavailable';
            return ucwords(strtolower(str_replace(['_', '-'], ' ', (string) $value)));
        };
        $submissionType = [
            'ccpo_institutional_submission' => 'CCPO Submission',
            'admin_local_staging' => 'Admin Local Staging',
        ][$dataset['source_type'] ?? ''] ?? $humanize($dataset['source_type'] ?? null);
        $validationStatus = $dataset['validation_status'] ?? ($validation['status'] ?? null);
        $reviewStatus = $dataset['review_status'] ?? null;
        $validationActionAllowed = in_array($dataset['status'] ?? '', ['received', 'uploaded', 'validating', 'validation_failed'], true);
        $approvalAllowed = ($dataset['status'] ?? '') === 'ready_for_import'
            && $reviewStatus !== 'rejected';
        $rejectAllowed = $reviewStatus !== 'approved'
            && ($dataset['import_status'] ?? '') !== 'completed'
            && !in_array($dataset['processing_status'] ?? '', ['queued', 'completed'], true);
        $processAllowed = $reviewStatus === 'approved'
            && ($dataset['processing_status'] ?? '') !== 'completed'
            && ($dataset['import_status'] ?? '') !== 'completed';
        $importAllowed = $reviewStatus === 'approved'
            && ($dataset['processing_status'] ?? '') === 'completed'
            && ($dataset['import_status'] ?? '') !== 'completed';
        $headers = $schema['headers'] ?? $schema['detected_headers'] ?? [];
        $mappedFields = $schema['mapped_fields'] ?? [];
        $preview = $validation['preview'] ?? [];
        $classificationLabels = [
            'INDEX CRIME' => 'Index Crime',
            'NON-INDEX CRIME' => 'Non-Index Crime',
            'OTHER QUASI-OFFENSE' => 'Other Quasi-Offense',
        ];
    @endphp

    <section class="page-header dataset-header dataset-review-header">
        <div>
            <a class="dataset-back-link" href="{{ route('admin.datasets.index', request()->only(['search', 'status', 'coverage_from', 'coverage_to', 'page'])) }}">Back to Dataset Management</a>
            <h1>Dataset Review</h1>
        </div>
    </section>

    @if (session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <section class="dataset-stat-grid dataset-review-stat-grid" aria-label="Validation summary">
        @foreach ([['Records Inspected', $validation['record_count'] ?? null], ['Valid Records', $validation['valid_record_count'] ?? null], ['Invalid Records', $validation['invalid_record_count'] ?? null], ['Geographic Areas', $validation['geographic_area_count'] ?? null]] as [$label, $value])
            <div class="admin-card dataset-stat"><span>{{ $label }}</span><strong>{{ $value === null ? 'Unavailable' : number_format((int) $value) }}</strong></div>
        @endforeach
    </section>

    <section class="admin-card dataset-card dataset-information-card">
        <div class="dataset-section-heading"><h2>Dataset Information</h2></div>
        <div class="dataset-information-grid">
            <div class="dataset-information-primary">
                <span class="dataset-information-label">Filename</span>
                <strong>{{ $dataset['original_filename'] ?? 'Unavailable' }}</strong>
            </div>
            <div><span class="dataset-information-label">Source Organization</span><strong>{{ $dataset['source_organization'] ?? 'Unavailable' }}</strong></div>
            <div><span class="dataset-information-label">Submission Type</span><strong>{{ $submissionType }}</strong></div>
        </div>
        <div class="dataset-audit-grid">
            <div><span class="dataset-information-label">Submitted</span><strong>{{ $formatDate($dataset['uploaded_at'] ?? null) }}</strong></div>
            <div><span class="dataset-information-label">Reviewed</span><strong>{{ $formatDate($dataset['reviewed_at'] ?? null) }}</strong></div>
        </div>
        <details class="dataset-technical-details">
            <summary>Technical Details</summary>
            <dl class="dataset-meta">
                <dt>SHA-256 fingerprint</dt><dd>{{ $dataset['artifact_sha256'] ?? 'Unavailable' }}</dd>
                <dt>Dataset identifier</dt><dd>{{ $dataset['id'] ?? 'Unavailable' }}</dd>
                <dt>Reviewer identifier</dt><dd>{{ $dataset['reviewed_by'] ?? 'Unavailable' }}</dd>
                <dt>File format</dt><dd>{{ strtoupper((string) ($dataset['file_format'] ?? 'Unavailable')) }}</dd>
                <dt>Detected headers</dt><dd>{{ $headers ? implode(', ', $headers) : ($mappedFields ? implode(', ', $mappedFields) : 'Unavailable') }}</dd>
            </dl>
        </details>
    </section>

    <section class="admin-card dataset-card">
        <div class="dataset-section-heading"><h2>Validation Result</h2></div>
        <div class="dataset-review-status-line">
            <span class="dataset-status dataset-status-{{ $validationStatus ?? 'unavailable' }}">Validation: {{ $validationStatus === 'ready_for_import' ? 'Validation Passed' : $humanize($validationStatus) }}</span>
            <span class="dataset-status dataset-review-status-{{ $reviewStatus ?? 'pending_review' }}">Review: {{ $humanize($reviewStatus) }}</span>
        </div>
        <dl class="dataset-meta dataset-review-meta">
            <dt>Declared Coverage</dt><dd>{{ $formatRange($dataset['declared_coverage_start'] ?? null, $dataset['declared_coverage_end'] ?? null) }}</dd>
            <dt>Observed Coverage</dt><dd>{{ $formatRange($validation['historical_start'] ?? null, $validation['historical_end'] ?? null) }}</dd>
            <dt>Detected Headers</dt><dd>{{ $schema['header_count'] ?? count($headers) ?: 0 }}</dd>
            <dt>Exact Duplicate Candidates</dt><dd>{{ number_format((int) ($validation['duplicate_candidate_count'] ?? 0)) }}</dd>
            <dt>Repeated Blotter Groups</dt><dd>{{ number_format((int) ($validation['repeated_blotter_group_count'] ?? 0)) }}</dd>
            <dt>Coverage Basis</dt><dd>{{ $humanize($validation['coverage_semantics'] ?? null) }}</dd>
        </dl>
        @if (!empty($validation['errors']))
            <div class="dataset-message dataset-message-error"><strong>Validation Errors</strong><ul>@foreach ($validation['errors'] as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        @if (!empty($validation['warnings']))
            <div class="dataset-message dataset-message-warning"><strong>Review Warnings</strong><ul>@foreach ($validation['warnings'] as $warning)<li>{{ str_contains(strtolower($warning), 'absent area-month') ? 'Missing area-month records are not treated as confirmed zero incidents.' : $warning }}</li>@endforeach</ul></div>
        @endif
    </section>

    <section class="admin-card dataset-card dataset-preview-card">
        <div class="dataset-section-heading">
            <h2>Dataset Preview</h2>
            <p class="form-help">Showing {{ count($preview) }} preview records{{ isset($validation['record_count']) && count($preview) < (int) $validation['record_count'] ? ' (limited preview)' : '' }}</p>
        </div>
        <div class="dataset-table-wrap">
            <table class="dataset-table">
                <thead><tr><th>Row</th><th>Incident Date</th><th>Area</th><th>Classification</th><th>Result</th></tr></thead>
                <tbody>
                    @forelse ($preview as $row)
                        @php
                            $rawClassification = (string) ($row['classification'] ?? '');
                            $result = strtolower((string) ($row['status'] ?? ''));
                        @endphp
                        <tr>
                            <td>{{ $row['row'] ?? 'Unavailable' }}</td>
                            <td>{{ !empty($row['incident_date']) ? \Illuminate\Support\Carbon::parse($row['incident_date'])->format('M j, Y') : 'Unavailable' }}</td>
                            <td>{{ $row['area'] ?? 'Unavailable' }}</td>
                            <td>{{ $classificationLabels[strtoupper($rawClassification)] ?? $humanize($rawClassification) }}</td>
                            <td><span class="dataset-result dataset-result-{{ $result === 'valid' ? 'valid' : 'invalid' }}">{{ $humanize($result) }}@if (!empty($row['duplicate_candidate'])) · duplicate candidate @endif</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No preview rows are available.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="admin-card dataset-card dataset-review-actions-card">
        <div class="dataset-section-heading"><h2>Dataset Review</h2></div>
        @if ($reviewStatus === 'rejected')
            <div class="dataset-rejected-review">
                <span class="dataset-status dataset-review-status-rejected">Rejected</span>
                <div><span class="dataset-information-label">Recorded Rejection Reason</span><strong>{{ $dataset['failure_reason'] ?? 'Unavailable' }}</strong></div>
            </div>
        @else
            <div class="dataset-review-actions">
                @if ($validationActionAllowed)
                    <form method="POST" action="{{ route('admin.datasets.validate', $dataset['id']) }}">@csrf<button class="btn btn-secondary" type="submit">Validate Dataset</button></form>
                @endif
                @if ($approvalAllowed)
                    <form method="POST" action="{{ route('admin.datasets.approve', $dataset['id']) }}">
                        @csrf
                        <label class="dataset-confirmation"><input type="checkbox" name="coverage_confirmed" value="1" required> Reporting coverage is complete</label>
                        <button class="btn btn-primary" type="submit">Approve Dataset</button>
                    </form>
                @endif
                @if ($rejectAllowed)
                    <form class="dataset-rejection-form" method="POST" action="{{ route('admin.datasets.reject', $dataset['id']) }}">
                        @csrf
                        <label for="rejection_reason">Rejection Reason</label>
                        <textarea id="rejection_reason" name="reason" maxlength="1000" placeholder="Enter reason for rejecting this dataset..." required>{{ old('reason') }}</textarea>
                        <button class="btn btn-danger" type="submit">Reject Dataset</button>
                    </form>
                @endif
                @if (!$validationActionAllowed && !$approvalAllowed && !$rejectAllowed)
                    <p class="form-help">No review actions are available for the current dataset state.</p>
                @endif
            </div>
        @endif
    </section>

    @if (($dataset['processing_status'] ?? null) !== 'not_started' || $processing !== [])
        <section class="admin-card dataset-card">
            <div class="dataset-section-heading"><h2>Data Processing</h2></div>
            <dl class="dataset-meta">
                <dt>Processing Status</dt><dd>{{ $humanize($dataset['processing_status'] ?? null) }}</dd>
                <dt>Processed Records</dt><dd>{{ isset($processing['normalized_record_count']) ? number_format((int) $processing['normalized_record_count']) : 'Unavailable' }}</dd>
                <dt>Rejected or Excluded Records</dt><dd>{{ isset($processing['invalid_record_count']) ? number_format((int) $processing['invalid_record_count']) : 'Unavailable' }}</dd>
                <dt>Observed Coverage</dt><dd>{{ $formatRange($processing['observed_start'] ?? null, $processing['observed_end'] ?? null) }}</dd>
            </dl>
            @if ($processAllowed)
                <form class="dataset-single-action" method="POST" action="{{ route('admin.datasets.process', $dataset['id']) }}">@csrf<button class="btn btn-primary" type="submit">Process Dataset</button></form>
            @endif
        </section>
    @endif

    @if (($dataset['processing_status'] ?? null) === 'completed' || $import !== [] || ($dataset['import_status'] ?? null) === 'completed')
        <section class="admin-card dataset-card">
            <div class="dataset-section-heading"><h2>Import</h2></div>
            <dl class="dataset-meta">
                <dt>Import Status</dt><dd>{{ $humanize($dataset['import_status'] ?? null) }}</dd>
                <dt>Imported Records</dt><dd>{{ isset($import['imported']) ? number_format((int) $import['imported']) : 'Unavailable' }}</dd>
                <dt>Import Date</dt><dd>{{ $formatDate($dataset['imported_at'] ?? null) }}</dd>
                <dt>Import Batch</dt><dd>{{ $dataset['import_batch_id'] ?? 'Unavailable' }}</dd>
            </dl>
            @if ($importAllowed)
                <form class="dataset-single-action" method="POST" action="{{ route('admin.datasets.import', $dataset['id']) }}">@csrf<button class="btn btn-primary" type="submit">Import Historical Records</button></form>
            @endif
        </section>
    @endif

    @if (($dataset['source_type'] ?? '') === 'admin_local_staging')
        <section class="admin-card dataset-card dataset-discard-card">
            <form method="POST" action="{{ route('admin.datasets.discard', $dataset['id']) }}" onsubmit="return confirm('Discard this staged dataset?')">@csrf @method('DELETE')<button class="btn btn-danger" type="submit">Discard Staging Record</button></form>
        </section>
    @endif
@endsection

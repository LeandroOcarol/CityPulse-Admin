@extends('admin.layouts.app')

@section('title', 'Dataset Management | CityPulse Admin')
@section('body-class', 'dataset-management-page')

@push('styles')<link rel="stylesheet" href="/css/pages/dataset-management.css">@endpush

@section('content')
<section class="page-header dataset-header">
    <div><h1>Dataset Management</h1></div>
    @if (($activeTab ?? 'historical') === 'historical')<a class="btn btn-primary" href="{{ route('admin.datasets.create') }}">Upload New Dataset</a>@endif
</section>

<nav class="dataset-tabs" aria-label="Dataset management sections">
    <a class="dataset-tab {{ ($activeTab ?? 'historical') === 'historical' ? 'active' : '' }}" href="{{ route('admin.datasets.index', ['tab' => 'historical']) }}">Historical Datasets</a>
    <a class="dataset-tab {{ ($activeTab ?? 'historical') === 'crime' ? 'active' : '' }}" href="{{ route('admin.datasets.index', array_merge(['tab' => 'crime'], request()->except('tab', 'page'))) }}">Crime Records</a>
</nav>

@if (($activeTab ?? 'historical') === 'crime')
    @include('admin.datasets._crime-records')
@else

@if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
@if (!empty($dateRangeError))<div class="alert alert-danger">{{ $dateRangeError }}</div>@endif
@if (!empty($inventoryError))<div class="alert alert-danger">{{ $inventoryError }}</div>@endif

<section class="dataset-stat-grid dataset-summary-grid" aria-label="Dataset summary">
    @foreach ([['label' => 'Total Datasets', 'key' => 'total'], ['label' => 'Pending Review', 'key' => 'pending_review'], ['label' => 'Imported', 'key' => 'imported'], ['label' => 'Rejected', 'key' => 'rejected']] as $stat)
        <div class="admin-card dataset-stat"><span>{{ $stat['label'] }}</span><strong>{{ number_format((int) ($summary[$stat['key']] ?? 0)) }}</strong></div>
    @endforeach
</section>

<section class="admin-card dataset-card dataset-coverage-card">
    <div class="dataset-section-heading"><h2>Historical Data Coverage</h2></div>
    @if (!empty($coverageSummary['retrieval_error']))
        <p class="dataset-coverage-status dataset-coverage-status-error">Historical coverage could not be loaded. Please try again.</p>
    @else
        <div class="dataset-coverage-grid">
            <div><span>Existing Baseline</span><strong>{{ $coverageSummary['baseline_label'] ?? 'Not registered' }}</strong></div>
            <div><span>Verified Operational Coverage</span><strong>{{ ($coverageSummary['verified_cutoff'] ?? null) ? 'Through '.$coverageSummary['verified_cutoff'] : 'Unavailable' }}</strong></div>
            <div><span>Latest Verified Cutoff</span><strong>{{ $coverageSummary['verified_cutoff'] ?? 'Not established' }}</strong></div>
            <div><span>Coverage Status</span><strong class="dataset-coverage-state dataset-coverage-state-{{ $coverageSummary['status_key'] ?? 'unavailable' }}">{{ $coverageSummary['status_label'] ?? 'Unavailable' }}</strong></div>
        </div>
        <p class="dataset-coverage-notice">Missing reporting months are not treated as zero incidents.</p>
        <details class="dataset-coverage-details">
            <summary><span class="dataset-coverage-summary-label">View coverage details <i class="dataset-coverage-chevron" aria-hidden="true"></i></span><span class="dataset-coverage-summary-open">Hide coverage details <i class="dataset-coverage-chevron" aria-hidden="true"></i></span></summary>
            <div class="dataset-coverage-detail-body">
                @if (!empty($coverageSummary['readiness']))<p class="form-help">{{ $coverageSummary['readiness'] }}</p>@endif
                @if (!empty($coverageSummary['coverage_years']))
                    <div class="dataset-coverage-years">
                        @foreach ($coverageSummary['coverage_years'] as $year)
                            <div class="dataset-coverage-year"><strong>{{ $year['year'] }}</strong><div class="dataset-month-grid">@foreach ($year['months'] as $month)<span class="dataset-month dataset-month-{{ $month['status'] }}" title="{{ $month['month'] }}: {{ str_replace('_', ' ', $month['status']) }}" aria-label="{{ $month['month'] }}: {{ str_replace('_', ' ', $month['status']) }}">{{ $month['label'] }}</span>@endforeach</div></div>
                        @endforeach
                    </div>
                    <div class="dataset-coverage-legend" aria-label="Coverage legend"><span><i class="dataset-month-swatch dataset-month-baseline"></i>Baseline evidence</span><span><i class="dataset-month-swatch dataset-month-verified"></i>Verified reporting</span><span><i class="dataset-month-swatch dataset-month-verified_zero"></i>Verified zero reporting</span><span><i class="dataset-month-swatch dataset-month-incomplete"></i>Incomplete</span><span><i class="dataset-month-swatch dataset-month-unknown"></i>Unknown or unavailable</span></div>
                @else
                    <p class="form-help">No month-level coverage evidence is registered.</p>
                @endif
                @if (($coverageSummary['can_confirm_zero_reporting'] ?? false) === true)
                    <div class="dataset-zero-reporting-action"><strong>Confirm Zero Reporting</strong><p>Use only when authoritative reporting evidence confirms complete geographic and monthly coverage with no eligible incidents.</p><form method="POST" action="{{ route('admin.datasets.coverage.zero') }}"><input type="hidden" name="_token" value="{{ csrf_token() }}"><label>Reporting month<input type="date" name="month" required></label><label>Source organization<input type="text" name="source_organization" maxlength="120" required></label><label>Evidence reference<input type="text" name="evidence_reference" maxlength="500" required></label><label class="dataset-checkbox"><input type="checkbox" name="geographic_coverage_confirmed" value="1" required> Geographic coverage confirmed</label><label>Submission identifier (optional)<input type="text" name="submission_identifier" maxlength="200"></label><label>Notes (optional)<textarea name="notes" maxlength="1000"></textarea></label><button class="btn btn-secondary" type="submit">Confirm Zero Reporting</button></form></div>
                @endif
            </div>
        </details>
    @endif
</section>

<section class="admin-card dataset-card">
    <div class="dataset-section-heading"><h2>Historical Datasets</h2></div>
    <form class="dataset-filters dataset-filter-primary" method="GET" action="{{ route('admin.datasets.index') }}">
        <label for="datasetSearch">Search <input id="datasetSearch" type="search" name="search" value="{{ $search }}" placeholder="Filename or source..."></label>
        <label>Status<select name="status"><option value="all">All statuses</option>@foreach (['received', 'uploaded', 'validating', 'validation_failed', 'ready_for_import', 'approved', 'processing_completed', 'import_completed', 'rejected', 'discarded'] as $option)<option value="{{ $option }}" @selected($status === $option)>{{ str_replace('_', ' ', ucfirst($option)) }}</option>@endforeach</select></label>
        <button class="btn btn-secondary" type="submit">Filter</button>
        @if(($search ?? '') !== '' || ($status ?? 'all') !== 'all' || ($coverageFrom ?? '') !== '' || ($coverageTo ?? '') !== '')<a class="btn btn-secondary" href="{{ route('admin.datasets.index') }}">Clear Filters</a>@endif
    </form>
    <details class="dataset-filter-details" @if(($coverageFrom ?? '') !== '' || ($coverageTo ?? '') !== '') open @endif><summary>Coverage date filters @if(($coverageFrom ?? '') !== '' || ($coverageTo ?? '') !== '')<span>Active</span>@endif</summary><form class="dataset-filters dataset-filter-dates" method="GET" action="{{ route('admin.datasets.index') }}"><input type="hidden" name="search" value="{{ $search }}"><input type="hidden" name="status" value="{{ $status }}"><label>Coverage from<input type="date" name="coverage_from" value="{{ $coverageFrom ?? '' }}"></label><label>Coverage to<input type="date" name="coverage_to" value="{{ $coverageTo ?? '' }}"></label><button class="btn btn-secondary" type="submit">Apply dates</button></form></details>

    @if ($datasets->isEmpty())
        @if ($hasStagedDatasets)<div class="dataset-empty dataset-empty-filtered"><h2>No matching datasets</h2><p>No historical datasets match the current filters.</p><a class="btn btn-secondary" href="{{ route('admin.datasets.index') }}">Clear Filters</a></div>@else<div class="dataset-empty"><span class="dataset-empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 7.5 12 4l8 3.5v9L12 20l-8-3.5v-9Z"/><path d="m4 7.5 8 3.5 8-3.5M12 11v9"/></svg></span><h2>No historical datasets</h2><p>Upload an XLSX or CSV file to begin a private dataset validation review.</p><a class="btn btn-secondary" href="{{ route('admin.datasets.create') }}">Upload Dataset</a></div>@endif
    @else
        <div class="dataset-table-wrap"><table class="dataset-table"><thead><tr><th>Dataset</th><th>Coverage</th><th>Records</th><th>Areas</th><th>Status</th><th>Uploaded</th><th></th></tr></thead><tbody>@foreach ($datasets as $dataset)@php($validation = $dataset['validation'] ?? []) @php($formatRange = static function ($start, $end) { $format = static fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value) : null; $from = $format($start); $to = $format($end); if (!$from && !$to) return 'Unavailable'; if (!$from) return 'Start unavailable – '.$to->format('M j, Y'); if (!$to) return $from->format('M j, Y').' – End unavailable'; return $from->isSameMonth($to) && $from->isSameYear($to) ? $from->format('M j').'–'.$to->format('j, Y') : $from->format('M j, Y').'–'.$to->format('M j, Y'); })<tr><td><strong>{{ $dataset['original_filename'] }}</strong><span>{{ $dataset['source_organization'] }}</span></td><td><small>Declared: {{ $formatRange($dataset['declared_coverage_start'] ?? null, $dataset['declared_coverage_end'] ?? null) }}</small><small>Observed: {{ $formatRange($validation['historical_start'] ?? null, $validation['historical_end'] ?? null) }}</small></td><td>{{ number_format((int) ($validation['record_count'] ?? 0)) }}</td><td>{{ number_format((int) ($validation['geographic_area_count'] ?? 0)) }}</td><td><span class="dataset-status dataset-status-{{ $dataset['status'] ?? 'uploaded' }}">{{ str_replace('_', ' ', ucfirst($dataset['status'] ?? 'uploaded')) }}</span></td><td>{{ isset($dataset['uploaded_at']) ? \Illuminate\Support\Carbon::parse($dataset['uploaded_at'])->format('M j, Y g:i A') : 'Unavailable' }}</td><td><a class="text-link" href="{{ route('admin.datasets.show', $dataset['id']) }}">Review</a></td></tr>@endforeach</tbody></table></div>{{ $datasets->links() }}
    @endif
</section>
@endif
@endsection

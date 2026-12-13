@extends('ccpo.layouts.app')
@section('title', 'Submission History | CityPulse')
@section('body-class', 'ccpo-submissions-page')
@section('content')
<section class="ccpo-page-header">
    <div><h1>Submission History</h1></div>
    <a class="ccpo-button ccpo-button-primary" href="{{ route('ccpo.submissions.create') }}">Submit New Dataset</a>
</section>

@if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
@if (!$submissionsAvailable)<div class="ccpo-alert ccpo-alert-error" role="alert">{{ $submissionError }}</div>@endif

<section class="ccpo-card ccpo-submissions-card">
    <div class="ccpo-card-heading">
        <h2>Submitted Datasets</h2>
    </div>

    <form class="ccpo-submission-filters" method="GET" action="{{ route('ccpo.submissions.index') }}">
        <label>
            Search
            <input type="search" name="search" value="{{ $search }}" placeholder="Search filename...">
        </label>
        <label>
            Validation Status
            <select name="validation_status">
                <option value="all" @selected($validationStatus === 'all')>All Statuses</option>
                @foreach ($validationStatuses as $status)
                    <option value="{{ $status }}" @selected($validationStatus === $status)>{{ str_replace('_', ' ', ucfirst($status)) }}</option>
                @endforeach
            </select>
        </label>
        <label>
            Review Status
            <select name="review_status">
                <option value="all" @selected($reviewStatus === 'all')>All Statuses</option>
                @foreach ($reviewStatuses as $status)
                    <option value="{{ $status }}" @selected($reviewStatus === $status)>{{ str_replace('_', ' ', ucfirst($status)) }}</option>
                @endforeach
            </select>
        </label>
    </form>

    @if ($submissionsAvailable && $datasets->isNotEmpty())
        <div class="ccpo-table-wrap">
            <table class="ccpo-table">
                <thead><tr><th>Filename</th><th>Reporting Coverage</th><th>Validation</th><th>Review</th><th>Submitted</th></tr></thead>
                <tbody>
                @foreach ($datasets as $dataset)
                    @php
                        $formatDate = static fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->timezone('Asia/Manila') : null;
                        $coverageStart = $formatDate($dataset['declared_coverage_start'] ?? null);
                        $coverageEnd = $formatDate($dataset['declared_coverage_end'] ?? null);
                        $coverage = 'Unavailable';
                        if ($coverageStart && $coverageEnd) {
                            $coverage = $coverageStart->isSameMonth($coverageEnd) && $coverageStart->isSameYear($coverageEnd)
                                ? $coverageStart->format('M j').' – '.$coverageEnd->format('j, Y')
                                : $coverageStart->format('M j, Y').' – '.$coverageEnd->format('M j, Y');
                        } elseif ($coverageStart) {
                            $coverage = $coverageStart->format('M j, Y').' – End unavailable';
                        } elseif ($coverageEnd) {
                            $coverage = 'Start unavailable – '.$coverageEnd->format('M j, Y');
                        }
                        $validationStatusValue = (string) ($dataset['validation_status'] ?? 'unknown');
                        $reviewStatusValue = (string) ($dataset['review_status'] ?? 'unknown');
                    @endphp
                    <tr>
                        <td><strong>{{ $dataset['original_filename'] ?? 'Unnamed file' }}</strong></td>
                        <td>{{ $coverage }}</td>
                        <td><span class="ccpo-status ccpo-status-{{ \Illuminate\Support\Str::slug($validationStatusValue) }}">{{ str_replace('_', ' ', ucfirst($validationStatusValue)) }}</span></td>
                        <td><span class="ccpo-status ccpo-status-{{ \Illuminate\Support\Str::slug($reviewStatusValue) }}">{{ str_replace('_', ' ', ucfirst($reviewStatusValue)) }}</span></td>
                        <td>{{ !empty($dataset['uploaded_at']) ? \Illuminate\Support\Carbon::parse($dataset['uploaded_at'])->timezone('Asia/Manila')->format('M j, Y g:i A') : 'Not available' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <div class="ccpo-pagination" aria-label="Submission history pagination">
            <div>Showing <strong>{{ $datasets->firstItem() }}</strong>–<strong>{{ $datasets->lastItem() }}</strong> of <strong>{{ $datasets->total() }}</strong> submissions</div>
            <div class="ccpo-pagination-links">
                @if ($datasets->onFirstPage())
                    <span class="ccpo-pagination-disabled">Previous</span>
                @else
                    <a href="{{ $datasets->previousPageUrl() }}">Previous</a>
                @endif
                @for ($page = 1; $page <= $datasets->lastPage(); $page++)
                    @if ($page === $datasets->currentPage())
                        <span class="ccpo-pagination-current" aria-current="page">{{ $page }}</span>
                    @else
                        <a href="{{ $datasets->url($page) }}">{{ $page }}</a>
                    @endif
                @endfor
                @if ($datasets->hasMorePages())
                    <a href="{{ $datasets->nextPageUrl() }}">Next</a>
                @else
                    <span class="ccpo-pagination-disabled">Next</span>
                @endif
            </div>
        </div>
    @elseif ($submissionsAvailable)
        <div class="ccpo-empty-state">
            <span class="ccpo-empty-icon" aria-hidden="true">&#128196;</span>
            @if ($hasFilters)
                <h3>No matching submissions</h3>
                <p>No submitted datasets match the selected filters.</p>
                <a class="ccpo-text-link" href="{{ route('ccpo.submissions.index') }}">Clear Filters</a>
            @else
                <h3>No submissions yet</h3>
                <p>Your uploaded datasets will appear here.</p>
            @endif
        </div>
    @endif
</section>
<script>
    document.querySelectorAll('.ccpo-submission-filters select').forEach((select) => {
        select.addEventListener('change', () => select.form.submit());
    });
</script>
@endsection

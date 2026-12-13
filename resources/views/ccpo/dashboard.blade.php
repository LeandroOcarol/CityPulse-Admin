@extends('ccpo.layouts.app')
@section('title', 'Dashboard | CityPulse')
@section('content')
<section class="ccpo-page-header">
    <div><h1>Dashboard</h1></div>
    <a class="ccpo-button ccpo-button-primary" href="{{ route('ccpo.submissions.create') }}">Submit New Dataset</a>
</section>

@if (!$submissionsAvailable)
    <div class="ccpo-alert ccpo-alert-error" role="alert">{{ $submissionError }}</div>
@endif

<section class="ccpo-stat-grid" aria-label="Submission summary">
    @foreach ([['label' => 'Total Submissions', 'key' => 'total'], ['label' => 'Pending Review', 'key' => 'pending_review'], ['label' => 'Approved', 'key' => 'approved'], ['label' => 'Rejected', 'key' => 'rejected']] as $stat)
        <div class="ccpo-stat-card">
            <span>{{ $stat['label'] }}</span>
            <strong>{{ $submissionsAvailable ? number_format($submissionStats[$stat['key']]) : 'Unavailable' }}</strong>
        </div>
    @endforeach
</section>

<section class="ccpo-card ccpo-recent-card">
    <div class="ccpo-card-heading">
        <div><h2>Recent Submissions</h2></div>
        <a class="ccpo-text-link" href="{{ route('ccpo.submissions.index') }}">View All</a>
    </div>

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
                        $validationStatus = (string) ($dataset['validation_status'] ?? 'unknown');
                        $reviewStatus = (string) ($dataset['review_status'] ?? 'unknown');
                    @endphp
                    <tr>
                        <td><strong>{{ $dataset['original_filename'] ?? 'Unnamed file' }}</strong></td>
                        <td>{{ $coverage }}</td>
                        <td><span class="ccpo-status ccpo-status-{{ \Illuminate\Support\Str::slug($validationStatus) }}">{{ str_replace('_', ' ', ucfirst($validationStatus)) }}</span></td>
                        <td><span class="ccpo-status ccpo-status-{{ \Illuminate\Support\Str::slug($reviewStatus) }}">{{ str_replace('_', ' ', ucfirst($reviewStatus)) }}</span></td>
                        <td>{{ !empty($dataset['uploaded_at']) ? \Illuminate\Support\Carbon::parse($dataset['uploaded_at'])->timezone('Asia/Manila')->format('M j, Y g:i A') : 'Not available' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @elseif ($submissionsAvailable)
        <div class="ccpo-empty-state"><span class="ccpo-empty-icon" aria-hidden="true">&#128196;</span><h3>No submissions yet</h3><p>Your uploaded datasets will appear here.</p><a class="ccpo-text-link" href="{{ route('ccpo.submissions.create') }}">Submit New Dataset</a></div>
    @endif
</section>
@endsection

@extends('ccpo.layouts.app')
@section('title', 'Dashboard | CityPulse')
@section('content')
<section class="ccpo-page-header"><div><p class="eyebrow">Institutional workspace</p><h1>Dashboard</h1><p class="page-subtitle">Manage historical crime dataset submissions.</p></div><a class="ccpo-button ccpo-button-primary" href="{{ route('ccpo.submissions.create') }}">Submit New Dataset</a></section>

@if (!$submissionsAvailable)
    <div class="ccpo-alert ccpo-alert-error" role="alert">{{ $submissionError }}</div>
@endif

<section class="ccpo-stat-grid" aria-label="Submission summary">
    @foreach ([['label' => 'Total Submissions', 'key' => 'total'], ['label' => 'Pending Review', 'key' => 'pending_review'], ['label' => 'Approved', 'key' => 'approved'], ['label' => 'Rejected', 'key' => 'rejected']] as $stat)
        <div class="ccpo-stat-card"><span>{{ $stat['label'] }}</span><strong>{{ $submissionsAvailable ? number_format($submissionStats[$stat['key']]) : 'Unavailable' }}</strong></div>
    @endforeach
</section>

<section class="ccpo-card ccpo-recent-card">
    <div class="ccpo-card-heading"><div><h2>Recent Submissions</h2><p>Latest files submitted by this institutional account.</p></div><a class="ccpo-text-link" href="{{ route('ccpo.submissions.index') }}">View All</a></div>
    @if ($submissionsAvailable && $datasets->isNotEmpty())
        <div class="ccpo-table-wrap"><table class="ccpo-table"><thead><tr><th>Filename</th><th>Reporting Coverage</th><th>Validation</th><th>Review</th><th>Submitted</th></tr></thead><tbody>
        @foreach ($datasets as $dataset)
            <tr><td><strong>{{ $dataset['original_filename'] ?? 'Unnamed file' }}</strong><span>{{ $dataset['source_organization'] ?? 'Not provided' }}</span></td><td>{{ $dataset['declared_coverage_start'] ?? 'Not declared' }} – {{ $dataset['declared_coverage_end'] ?? 'Not declared' }}</td><td><span class="ccpo-status ccpo-status-{{ \Illuminate\Support\Str::slug((string) ($dataset['validation_status'] ?? 'unknown')) }}">{{ str_replace('_', ' ', ucfirst($dataset['validation_status'] ?? 'unknown')) }}</span></td><td><span class="ccpo-status ccpo-status-{{ \Illuminate\Support\Str::slug((string) ($dataset['review_status'] ?? 'unknown')) }}">{{ str_replace('_', ' ', ucfirst($dataset['review_status'] ?? 'unknown')) }}</span></td><td>{{ !empty($dataset['uploaded_at']) ? \Illuminate\Support\Carbon::parse($dataset['uploaded_at'])->format('M j, Y') : 'Not available' }}</td></tr>
        @endforeach
        </tbody></table></div>
    @elseif ($submissionsAvailable)
        <div class="ccpo-empty-state"><span class="ccpo-empty-icon" aria-hidden="true">&#128196;</span><h3>No submissions yet</h3><p>Your uploaded datasets will appear here.</p><a class="ccpo-text-link" href="{{ route('ccpo.submissions.create') }}">Submit New Dataset</a></div>
    @endif
</section>

<section class="ccpo-notice"><h2>Submission workflow</h2><p>Submitted datasets remain private while they undergo validation and administrative review. Submission does not automatically modify crime records, update heatmaps, or publish predictions.</p></section>
@endsection

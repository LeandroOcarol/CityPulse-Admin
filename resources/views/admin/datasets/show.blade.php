@extends('admin.layouts.app')

@section('title', 'Dataset Review | CityPulse Admin')
@push('styles')<link rel="stylesheet" href="/css/pages/dataset-management.css">@endpush

@section('content')
@php($validation = $dataset['validation'] ?? [])
<section class="page-header dataset-header"><div><p class="eyebrow">Dataset review</p><h1>{{ $dataset['original_filename'] }}</h1><p class="page-subtitle">{{ $dataset['source_organization'] }} · SHA-256 {{ $dataset['artifact_sha256'] }}</p></div><a class="btn btn-secondary" href="{{ route('admin.datasets.index') }}">Back to inventory</a></section>
@if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
<section class="dataset-stat-grid">
    @foreach ([['Records inspected', $validation['record_count'] ?? 0], ['Valid records', $validation['valid_record_count'] ?? 0], ['Invalid records', $validation['invalid_record_count'] ?? 0], ['Geographic areas', $validation['geographic_area_count'] ?? 0]] as [$label, $value])<div class="admin-card dataset-stat"><span>{{ $label }}</span><strong>{{ number_format((int) $value) }}</strong></div>@endforeach
</section>
<section class="admin-card dataset-card"><div class="dataset-review-heading"><div><h2>Validation result</h2><span class="dataset-status dataset-status-{{ $dataset['status'] }}">{{ str_replace('_', ' ', ucfirst($dataset['status'])) }}</span></div><form method="POST" action="{{ route('admin.datasets.discard', $dataset['id']) }}" onsubmit="return confirm('Discard this staged dataset?')">@csrf @method('DELETE')<button class="btn btn-danger" type="submit">Discard staging record</button></form></div>
    <dl class="dataset-meta"><dt>Coverage</dt><dd>{{ $validation['historical_start'] ?? '—' }} – {{ $validation['historical_end'] ?? '—' }}</dd><dt>Detected schema</dt><dd>{{ $validation['schema']['header_count'] ?? 0 }} headers; {{ implode(', ', $validation['schema']['mapped_fields'] ?? []) ?: 'No required mappings' }}</dd><dt>Exact duplicate candidates</dt><dd>{{ number_format((int) ($validation['duplicate_candidate_count'] ?? 0)) }}</dd><dt>Repeated blotter groups</dt><dd>{{ number_format((int) ($validation['repeated_blotter_group_count'] ?? 0)) }}</dd><dt>Coverage semantics</dt><dd>{{ $validation['coverage_semantics'] ?? 'observed_records_only' }}</dd></dl>
    @if (!empty($validation['errors']))<div class="dataset-message dataset-message-error"><strong>Validation errors</strong><ul>@foreach ($validation['errors'] as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if (!empty($validation['warnings']))<div class="dataset-message dataset-message-warning"><strong>Review warnings</strong><ul>@foreach ($validation['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach</ul></div>@endif
    <h2>Bounded preview</h2><div class="dataset-table-wrap"><table class="dataset-table"><thead><tr><th>Row</th><th>Incident date</th><th>Area</th><th>Classification</th><th>Result</th></tr></thead><tbody>@forelse ($validation['preview'] ?? [] as $row)<tr><td>{{ $row['row'] }}</td><td>{{ $row['incident_date'] ?? '—' }}</td><td>{{ $row['area'] }}</td><td>{{ $row['classification'] }}</td><td>{{ $row['status'] }}{{ $row['duplicate_candidate'] ? ' · duplicate candidate' : '' }}</td></tr>@empty<tr><td colspan="5">No preview rows are available.</td></tr>@endforelse</tbody></table></div>
</section>
@endsection

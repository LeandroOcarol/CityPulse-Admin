@extends('admin.layouts.app')

@section('title', 'Dataset Management | CityPulse Admin')

@push('styles')
    <link rel="stylesheet" href="/css/pages/dataset-management.css">
@endpush

@section('content')
<section class="page-header dataset-header">
    <div>
        <p class="eyebrow">Research data staging</p>
        <h1>Dataset Management</h1>
        <p class="page-subtitle">Review private historical crime datasets before any future import or modeling workflow.</p>
    </div>
    <a class="btn btn-primary" href="{{ route('admin.datasets.create') }}">Upload New Dataset</a>
</section>

@if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif

<section class="admin-card dataset-card">
    <form class="dataset-filters" method="GET" action="{{ route('admin.datasets.index') }}">
        <label>Search <input type="search" name="search" value="{{ $search }}" placeholder="Filename, source, or coverage"></label>
        <label>Status
            <select name="status">
                <option value="all">All statuses</option>
                @foreach (['uploaded', 'validating', 'validation_failed', 'ready_for_import', 'discarded'] as $option)
                    <option value="{{ $option }}" @selected($status === $option)>{{ str_replace('_', ' ', ucfirst($option)) }}</option>
                @endforeach
            </select>
        </label>
        <button class="btn btn-secondary" type="submit">Filter</button>
    </form>

    @if ($datasets->isEmpty())
        <div class="dataset-empty"><h2>No staged datasets</h2><p>Upload an XLSX or CSV to begin a bounded, private validation review.</p></div>
    @else
        <div class="dataset-table-wrap">
            <table class="dataset-table">
                <thead><tr><th>Dataset</th><th>Coverage</th><th>Records</th><th>Areas</th><th>Status</th><th>Uploaded</th><th></th></tr></thead>
                <tbody>
                @foreach ($datasets as $dataset)
                    @php($validation = $dataset['validation'] ?? [])
                    <tr>
                        <td><strong>{{ $dataset['original_filename'] }}</strong><span>{{ $dataset['source_organization'] }}</span></td>
                        <td>{{ $validation['historical_start'] ?? '—' }} – {{ $validation['historical_end'] ?? '—' }}</td>
                        <td>{{ number_format((int) ($validation['record_count'] ?? 0)) }}</td>
                        <td>{{ number_format((int) ($validation['geographic_area_count'] ?? 0)) }}</td>
                        <td><span class="dataset-status dataset-status-{{ $dataset['status'] ?? 'uploaded' }}">{{ str_replace('_', ' ', ucfirst($dataset['status'] ?? 'uploaded')) }}</span></td>
                        <td>{{ isset($dataset['uploaded_at']) ? \Illuminate\Support\Carbon::parse($dataset['uploaded_at'])->format('M j, Y g:i A') : '—' }}</td>
                        <td><a class="text-link" href="{{ route('admin.datasets.show', $dataset['id']) }}">Review</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        {{ $datasets->links() }}
    @endif
</section>
@endsection

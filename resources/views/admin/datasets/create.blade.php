@extends('admin.layouts.app')

@section('title', 'Upload Dataset | CityPulse Admin')
@section('body-class', 'dataset-management-page')
@push('styles')<link rel="stylesheet" href="/css/pages/dataset-management.css">@endpush

@section('content')
<section class="page-header dataset-header"><div><p class="eyebrow">Private local staging</p><h1>Upload New Dataset</h1><p class="page-subtitle">Files are fingerprinted and validated locally. This step never imports rows into operational tables.</p></div></section>
<section class="admin-card dataset-form-card">
    @if ($errors->any())<div class="alert alert-danger"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form method="POST" action="{{ route('admin.datasets.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="form-group"><label for="source_organization">Source organization</label><input id="source_organization" name="source_organization" value="{{ old('source_organization') }}" maxlength="120" required><p class="form-help">Use the organization that supplied the historical file.</p></div>
        <div class="form-group"><label for="declared_coverage_start">Declared coverage start</label><input id="declared_coverage_start" name="declared_coverage_start" type="date" value="{{ old('declared_coverage_start') }}"><p class="form-help">Optional declaration for review; observed record dates are validated separately.</p></div>
        <div class="form-group"><label for="declared_coverage_end">Declared coverage end</label><input id="declared_coverage_end" name="declared_coverage_end" type="date" value="{{ old('declared_coverage_end') }}"><p class="form-help">The Admin must explicitly confirm reporting completeness before approval.</p></div>
        <div class="form-group"><label for="dataset">Dataset file</label><input id="dataset" name="dataset" type="file" accept=".csv,.xlsx" required><p class="form-help">Accepted formats: CSV or XLSX. Maximum size: {{ number_format($maxUploadKilobytes / 1024, 1) }} MB. Original files remain private.</p></div>
        <div class="dataset-note"><strong>Validation scope</strong><p>Required fields are mapped by header name. Dates, geographic areas, classifications, duplicates, repeated blotter identifiers, and coverage are reported without exposing narratives or personal details.</p></div>
        <div class="form-actions"><a class="btn btn-secondary" href="{{ route('admin.datasets.index') }}">Cancel</a><button class="btn btn-primary" type="submit">Stage and Validate</button></div>
    </form>
</section>
@endsection

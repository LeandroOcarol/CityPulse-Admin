@extends('admin.layouts.app')

@section('title', 'Upload Dataset | CityPulse Admin')
@section('body-class', 'dataset-management-page dataset-upload-page')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/pages/dataset-management.css') }}">
@endpush

@section('content')
<section class="page-header dataset-header dataset-upload-header">
    <div>
        <a class="dataset-back-link" href="{{ route('admin.datasets.index') }}">Back to Dataset Management</a>
        <h1>Upload New Dataset</h1>
    </div>
</section>

<section class="admin-card dataset-form-card">
    <div class="dataset-section-heading">
        <h2>Dataset Information</h2>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <form method="POST" action="{{ route('admin.datasets.store') }}" enctype="multipart/form-data">
        @csrf

        <div class="form-group">
            <label for="source_organization">Source Organization</label>
            <input id="source_organization" name="source_organization" value="{{ old('source_organization') }}" maxlength="120" placeholder="Enter source organization" required>
            <p class="form-help">Use the organization that supplied the historical file.</p>
        </div>

        <div class="dataset-coverage-inputs">
            <div class="form-group">
                <label for="declared_coverage_start">Declared Coverage Start</label>
                <input id="declared_coverage_start" name="declared_coverage_start" type="date" value="{{ old('declared_coverage_start') }}">
            </div>
            <div class="form-group">
                <label for="declared_coverage_end">Declared Coverage End</label>
                <input id="declared_coverage_end" name="declared_coverage_end" type="date" value="{{ old('declared_coverage_end') }}">
            </div>
            <p class="form-help">Declared coverage is reviewed separately from observed incident dates.</p>
        </div>

        <div class="form-group">
            <label for="dataset">Dataset File</label>
            <div class="dataset-file-picker">
                <svg class="dataset-file-icon" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 3.5h8l4 4V20.5H6z"/><path d="M14 3.5v4h4M8.5 12h7M8.5 15.5h7"/></svg>
                <div class="dataset-file-picker-copy">
                    <strong>Select a dataset file</strong>
                    <span id="dataset-file-name">No file selected</span>
                </div>
                <label class="dataset-file-button" for="dataset">Choose File</label>
                <input id="dataset" name="dataset" type="file" accept=".csv,.xlsx" required>
            </div>
            <p class="form-help">Supported formats: CSV or XLSX. Maximum size: {{ number_format($maxUploadKilobytes / 1024, 1) }} MB.</p>
        </div>

        <div class="dataset-note dataset-validation-note">
            <strong>Dataset Validation</strong>
            <p>Required fields, dates, geographic areas, crime classifications, duplicate records, repeated blotter identifiers, and reporting coverage are checked before review.</p>
            <p>Original files remain private. Uploading does not import records into the operational database.</p>
        </div>

        <div class="form-actions">
            <a class="btn btn-secondary" href="{{ route('admin.datasets.index') }}">Cancel</a>
            <button class="btn btn-primary" type="submit">Upload and Validate</button>
        </div>
    </form>
</section>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const input = document.getElementById('dataset');
    const name = document.getElementById('dataset-file-name');
    if (!input || !name) return;
    input.addEventListener('change', function () {
        name.textContent = input.files && input.files.length ? input.files[0].name : 'No file selected';
    });
});
</script>
@endpush

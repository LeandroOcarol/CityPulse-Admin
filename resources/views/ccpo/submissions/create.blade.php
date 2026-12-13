@extends('ccpo.layouts.app')
@section('title', 'Dataset Management | CityPulse')
@section('body-class', 'ccpo-dataset-create-page')
@section('content')
<section class="ccpo-page-header">
    <div><h1>Dataset Management</h1></div>
</section>

<section class="ccpo-card ccpo-form-card">
    <div class="ccpo-card-heading ccpo-form-card-heading">
        <h2>Submit New Dataset</h2>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <form method="POST" action="{{ route('ccpo.submissions.store') }}" enctype="multipart/form-data">
        @csrf

        <div class="form-group">
            <label for="source_organization">Source Organization</label>
            <div class="ccpo-readonly-field">
                <svg class="ccpo-lock-icon" aria-hidden="true" viewBox="0 0 24 24" focusable="false">
                    <rect x="5" y="10" width="14" height="10" rx="2"></rect>
                    <path d="M8 10V7a4 4 0 0 1 8 0v3"></path>
                    <path d="M12 14v3"></path>
                </svg>
                <input id="source_organization" type="text" value="{{ $sourceOrganization ?: 'Unavailable' }}" readonly aria-readonly="true">
            </div>
            <p class="form-help">This organization is assigned to the authenticated CCPO account.</p>
        </div>

        <div class="ccpo-form-grid">
            <div class="form-group">
                <label for="coverage_start">Reporting Coverage Start</label>
                <input type="date" id="coverage_start" name="coverage_start" value="{{ old('coverage_start') }}">
            </div>
            <div class="form-group">
                <label for="coverage_end">Reporting Coverage End</label>
                <input type="date" id="coverage_end" name="coverage_end" value="{{ old('coverage_end') }}">
            </div>
        </div>

        <div class="form-group">
            <label for="dataset">Dataset File</label>
            <label class="ccpo-upload-area" for="dataset">
                <span class="ccpo-upload-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 16V4"></path><path d="m7 9 5-5 5 5"></path><path d="M5 14v5h14v-5"></path></svg></span>
                <strong>Choose Dataset File</strong>
                <span>CSV or XLSX · Maximum {{ number_format($maxUploadKilobytes / 1024, 0) }} MB</span>
                <span id="ccpo-file-name" class="ccpo-file-name">No file selected</span>
            </label>
            <input class="ccpo-file-input" type="file" id="dataset" name="dataset" accept=".csv,.xlsx" required>
        </div>

        <div class="ccpo-info-notice">
            <strong><span class="ccpo-info-icon" aria-hidden="true">i</span>Submission Review</strong>
            <p>Submitted files remain private and require validation and administrative approval before import or use in analytics.</p>
        </div>

        <div class="ccpo-form-actions">
            <button class="ccpo-button ccpo-button-primary" type="submit" id="ccpo-submit-button">Submit for Validation</button>
        </div>
    </form>
</section>

<script>
    const ccpoFileInput = document.getElementById('dataset');
    const ccpoFileName = document.getElementById('ccpo-file-name');
    const ccpoForm = document.querySelector('.ccpo-form-card form');
    const ccpoSubmitButton = document.getElementById('ccpo-submit-button');

    ccpoFileInput?.addEventListener('change', () => {
        ccpoFileName.textContent = ccpoFileInput.files?.[0]?.name || 'No file selected';
    });

    ccpoForm?.addEventListener('submit', () => {
        if (ccpoSubmitButton && ccpoForm.checkValidity() && !ccpoSubmitButton.disabled) {
            ccpoSubmitButton.disabled = true;
            ccpoSubmitButton.setAttribute('aria-busy', 'true');
            ccpoSubmitButton.textContent = 'Submitting...';
        }
    });
</script>
@endsection

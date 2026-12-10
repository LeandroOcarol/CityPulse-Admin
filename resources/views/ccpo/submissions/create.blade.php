@extends('ccpo.layouts.app')
@section('title', 'Dataset Management | CityPulse')
@section('content')
<section class="ccpo-page-header"><div><p class="eyebrow">Private data intake</p><h1>Dataset Management</h1><p class="page-subtitle">Submit historical crime records for review.</p></div></section>
<section class="ccpo-card ccpo-form-card">
<div class="ccpo-card-heading"><div><h2>Submit Historical Crime Dataset</h2><p>Upload the original file supplied by your institution.</p></div></div>
@if($errors->any())<div class="alert alert-danger"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form method="POST" action="{{ route('ccpo.submissions.store') }}" enctype="multipart/form-data">@csrf
<div class="form-group"><label for="source_organization">Source organization</label><input id="source_organization" name="source_organization" value="{{ old('source_organization', 'Cebu City Police Office') }}" maxlength="120" required></div>
<div class="ccpo-form-grid"><div class="form-group"><label for="coverage_start">Declared coverage start</label><input type="date" id="coverage_start" name="coverage_start" value="{{ old('coverage_start') }}"></div><div class="form-group"><label for="coverage_end">Declared coverage end</label><input type="date" id="coverage_end" name="coverage_end" value="{{ old('coverage_end') }}"></div></div>
<div class="form-group"><label for="dataset">Dataset file</label><label class="ccpo-upload-area" for="dataset"><span class="ccpo-upload-icon" aria-hidden="true">&#8682;</span><strong>Choose dataset file</strong><span>CSV or XLSX · Maximum 50 MB</span><span id="ccpo-file-name" class="ccpo-file-name">No file selected</span></label><input class="ccpo-file-input" type="file" id="dataset" name="dataset" accept=".csv,.xlsx" required><p class="form-help">Accepted formats: CSV or XLSX. Original files remain private.</p></div>
<div class="ccpo-info-notice"><strong>What happens next?</strong><p>The original file remains private, undergoes validation, and requires administrative review before import or use in analytics.</p></div><button class="ccpo-button ccpo-button-primary" type="submit" id="ccpo-submit-button">Submit for Validation</button>
</form></section>
<script>
    const ccpoFileInput = document.getElementById('dataset');
    const ccpoFileName = document.getElementById('ccpo-file-name');
    const ccpoForm = document.querySelector('.ccpo-form-card form');
    const ccpoSubmitButton = document.getElementById('ccpo-submit-button');
    ccpoFileInput?.addEventListener('change', () => { ccpoFileName.textContent = ccpoFileInput.files?.[0]?.name || 'No file selected'; });
    ccpoForm?.addEventListener('submit', () => { if (ccpoSubmitButton) { ccpoSubmitButton.disabled = true; ccpoSubmitButton.textContent = 'Submitting…'; } });
</script>
@endsection

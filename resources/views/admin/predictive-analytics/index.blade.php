
@extends('admin.layouts.app')

@section('title', 'CityPulse | Predictive Analytics')
@section('body-class', 'predictive-analytics-page')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/pages/predictive-analytics.css') }}">
@endpush

@section('content')

@php
    $hasPredictions =
        ($fileStatus['predictions'] ?? false)
        && ($predictedBarangays ?? 0) > 0;

    $isOperationalForecast = (bool) ($selectedDatasetOperational ?? false);

    $totalBarangays = $hasPredictions
        ? $predictedBarangays
        : 0;

    $highRisk = $hasPredictions
        ? ($riskDistribution['High'] ?? 0)
        : 0;

    $mediumRisk = $hasPredictions
        ? ($riskDistribution['Medium'] ?? 0)
        : 0;

    $lowRisk = $hasPredictions
        ? ($riskDistribution['Low'] ?? 0)
        : 0;

    $riskLevels = ['High', 'Medium', 'Low'];

    $displayMonth = $hasPredictions
        ? ($predictionMonth ?? null)
        : null;

    $formattedMonth = $displayMonth
        ? date_create_from_format('!Y-m', $displayMonth)->format('F Y')
        : 'Unavailable';

    $formattedCutoff = !empty($historicalDataCutoff)
        ? date_create($historicalDataCutoff)->format('M j, Y')
        : 'Unavailable';

    $formattedFeatureMonth = !empty($inputFeaturePeriod)
        ? date_create_from_format('!Y-m', $inputFeaturePeriod)->format('M Y')
        : 'Unavailable';

    $operationalCutoff = $operationalReadiness['historical_cutoff'] ?? null;
    $operationalTarget = null;
    if (is_string($operationalCutoff) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $operationalCutoff) === 1) {
        $operationalTargetDate = date_create($operationalCutoff);
        if ($operationalTargetDate !== false) {
            $operationalTarget = $operationalTargetDate->modify('first day of next month')->format('Y-m');
        }
    }

    $formattedOperationalCutoff = $operationalCutoff && $operationalTarget !== null
        ? date_create($operationalCutoff)->format('M j, Y')
        : 'Unavailable';
    $formattedOperationalTarget = $operationalTarget
        ? date_create_from_format('!Y-m', $operationalTarget)->format('F Y')
        : 'Unavailable';
    $operationalGenerationReady = (bool) ($operationalReadiness['ready'] ?? false)
        && empty($operationalReadiness['requirements']);
    $operationalGenerationRequirements = collect($operationalReadiness['requirements'] ?? [])
        ->map(static function (string $requirement): string {
            return str_contains(strtolower($requirement), 'eligible historical cutoff')
                ? 'Verified historical reporting coverage is required to generate a forecast.'
                : $requirement;
        })
        ->unique()
        ->values()
        ->all();
    $operationalGenerationMessage = $operationalGenerationReady
        ? 'Ready for generation.'
        : (empty($operationalGenerationRequirements)
            ? 'Operational generation is unavailable.'
            : implode(' ', $operationalGenerationRequirements));
@endphp

<!-- Page Header -->

<div class="predictive-header">

    <div>
        <h1>Predictive Analytics</h1>
    </div>
</div>

@if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
@if ($errors->has('forecast'))<div class="alert alert-danger">{{ $errors->first('forecast') }}</div>@endif

<!-- Risk Summary -->
<div class="predictive-page-stack">
<section class="predictive-summary" aria-label="Risk summary">
    <div class="predictive-summary-card"><span>Total Classified Areas</span><strong>{{ $hasPredictions ? number_format($totalBarangays) : 'N/A' }}</strong></div>
    <div class="predictive-summary-card high"><span>High Risk Areas</span><strong>{{ $hasPredictions ? number_format($highRisk) : 'N/A' }}</strong></div>
    <div class="predictive-summary-card medium"><span>Medium Risk Areas</span><strong>{{ $hasPredictions ? number_format($mediumRisk) : 'N/A' }}</strong></div>
    <div class="predictive-summary-card low"><span>Low Risk Areas</span><strong>{{ $hasPredictions ? number_format($lowRisk) : 'N/A' }}</strong></div>
</section>

<section class="predictive-card">
    <div class="predictive-card-header"><h2>Monthly Forecast</h2></div>
    <div class="predictive-card-body">
        <div class="predictive-forecast-selection">
            <form class="predictive-dataset-form" method="GET" action="{{ route('admin.predictive-analytics.index') }}">
                <label for="forecastDataset">Forecast Period
                    <select id="forecastDataset" name="dataset">
                        @foreach ($datasets as $key => $forecastDataset)
                            @php
                                $optionLabel = trim((string) ($forecastDataset['label'] ?? 'Forecast'));
                                $optionType = trim((string) ($forecastDataset['dataset_type'] ?? ''));
                                $hasTypeInLabel = $optionType !== '' && stripos($optionLabel, $optionType) !== false;
                            @endphp
                            <option value="{{ $key }}" @selected(($datasetKey ?? '') === $key)>{{ $optionLabel }}{{ $optionType !== '' && ! $hasTypeInLabel ? ' - '.$optionType : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="predictive-dataset-button" type="submit">Display Forecast</button>
            </form>
            <div class="predictive-info-grid predictive-status-grid">
                <div class="predictive-info-row"><span>Forecast Period</span><strong>{{ $formattedMonth }}</strong></div>
                <div class="predictive-info-row"><span>Historical Data Cutoff</span><strong>{{ $formattedCutoff }}</strong></div>
                <div class="predictive-info-row"><span>Forecast Horizon</span><strong>{{ $forecastHorizon ?? 'Unavailable' }}</strong></div>
                <div class="predictive-info-row"><span>Forecast Status</span><strong>{{ $forecastStatus ?? 'Unavailable' }}</strong></div>
            </div>
        </div>

        <div class="predictive-generation-section">
            <h3>Forecast Generation</h3>
            <div class="predictive-info-grid predictive-generation-grid">
                <div class="predictive-info-row"><span>Eligible Historical Cutoff</span><strong>{{ $formattedOperationalCutoff }}</strong></div>
                <div class="predictive-info-row"><span>Next Forecast Period</span><strong>{{ $formattedOperationalTarget }}</strong></div>
            </div>
            <div class="predictive-generation-footer">
                <p class="predictive-readiness-note {{ $operationalGenerationReady ? 'ready' : 'blocked' }}">{{ $operationalGenerationMessage }}</p>
                <form method="POST" action="{{ route('admin.predictive-analytics.generate-monthly') }}" class="predictive-generation-form">
                    @csrf
                    <input type="hidden" name="input_mode" value="operational">
                    <button class="predictive-dataset-button" type="submit" @disabled(! $operationalGenerationReady)>Generate Forecast</button>
                </form>
            </div>
        </div>
    </div>
    @if (!empty($forecastHistory))
    <div class="predictive-card-header"><div><h2>Forecast Releases &amp; Review</h2><span>Previously generated results and their current workflow status</span></div></div>
    <div class="predictive-card-body dataset-table-wrap">
        <table class="dataset-table"><thead><tr><th>Input mode</th><th>Feature month</th><th>Target month</th><th>Historical cutoff</th><th>Model</th><th>Generated</th><th>Evaluation</th><th>Status</th></tr></thead><tbody>
        @foreach ($forecastHistory as $history)
            @if (($history['input_mode'] ?? 'research') === 'operational')
                <div class="dataset-research-notice">Operational version: {{ $history['evaluation_status'] ?? 'unavailable' }}; review {{ $history['review_status'] ?? ($history['approval_status'] ?? 'pending') }}; publication {{ $history['publication_status'] ?? 'unpublished' }}.</div>
                @if (($history['approval_status'] ?? 'PENDING_REVIEW') === 'PENDING_REVIEW')
                    <form method="POST" action="{{ route('admin.predictive-analytics.review', ['key' => $history['key']]) }}">@csrf <input type="hidden" name="decision" value="approve"><button class="btn btn-primary" type="submit">Approve Forecast</button></form>
                    <form method="POST" action="{{ route('admin.predictive-analytics.review', ['key' => $history['key']]) }}">@csrf <input type="hidden" name="decision" value="reject"><input name="notes" required placeholder="Rejection reason"><button class="btn" type="submit">Reject Forecast</button></form>
                @elseif (($history['approval_status'] ?? null) === 'APPROVED' && ($history['publication_status'] ?? 'UNPUBLISHED') !== 'PUBLISHED')
                    <form method="POST" action="{{ route('admin.predictive-analytics.publish', ['key' => $history['key']]) }}" onsubmit="return confirm('Publish this eligible forecast?');">@csrf <button class="btn btn-primary" type="submit">Publish Forecast</button></form>
                @elseif (($history['publication_status'] ?? null) === 'PUBLISHED')
                    <form method="POST" action="{{ route('admin.predictive-analytics.withdraw', ['key' => $history['key']]) }}" onsubmit="return confirm('Withdraw this forecast?');">@csrf <input name="reason" required placeholder="Withdrawal reason"><button class="btn" type="submit">Withdraw Forecast</button></form>
                @endif
            @endif
            <tr><td>{{ $history['prediction_period'] }}</td><td>{{ $history['historical_data_cutoff'] }}</td><td>{{ $history['model_identifier'] }}</td><td>{{ $history['generation_timestamp'] ?? '—' }}</td><td>{{ $history['deployment_eligibility'] }}</td></tr>
        @endforeach
        </tbody></table>
    </div>
    @endif
</section>

<div class="predictive-grid">

    <!-- Risk Distribution -->

    <section class="predictive-card">

        <div class="predictive-card-header">

            <h2>Risk Distribution</h2>

            <span>
                Selected forecast: {{ $formattedMonth }}
            </span>

        </div>

        <div class="predictive-card-body">

            @if($hasPredictions)

                @foreach($riskLevels as $level)

                    @php
                        $count = $riskDistribution[$level] ?? 0;
                        $percentage =
                            $riskPercentages[$level] ?? 0;
                    @endphp

                    <div class="predictive-risk-row">

                        <div class="predictive-risk-heading">

                            <strong>{{ $level }} Risk</strong>

                            <span>
                                {{ $count }} areas
                                ({{ number_format($percentage, 2) }}%)
                            </span>

                        </div>

                        <div class="predictive-risk-track">

                            <div
                                class="predictive-risk-fill {{ strtolower($level) }}"
                                style="width: {{ max(0, min(100, $percentage)) }}%;"
                            ></div>

                        </div>

                    </div>

                @endforeach

                <p class="predictive-description">
                    These classifications represent
                    predicted monthly geographic risk,
                    not confirmed future incidents.
                </p>

            @else

                <div class="predictive-placeholder">

                    <strong>Risk Distribution Unavailable</strong>

                    No valid prediction export
                    could be loaded.

                </div>

            @endif

        </div>

    </section>

    <!-- Prediction Overview -->

    <section class="predictive-card">

        <div class="predictive-card-header">

            <h2>Model Performance</h2>


        </div>

        <div class="predictive-card-body">

            <div class="predictive-info-row">
                <span>Model</span>
                <strong>{{ $modelName ?? $modelType ?? 'Random Forest' }}</strong>
            </div>

            <div class="predictive-info-row">
                <span>Evaluation Accuracy</span>
                <strong>
                    {{ ($isExperimentalDataset ?? false)
                        ? 'Not verified'
                        : ($accuracyPercentage !== null
                        ? number_format($accuracyPercentage, 2) . '%'
                        : 'N/A') }}
                </strong>
            </div>

            <div class="predictive-info-row">
                <span>Macro F1</span>
                <strong>
                    {{ ($isExperimentalDataset ?? false)
                        ? 'Not verified'
                        : ($evaluationMacroF1 !== null
                        ? number_format($evaluationMacroF1 * 100, 2) . '%'
                        : 'N/A') }}
                </strong>
            </div>

            <div class="predictive-info-row">
                <span>Balanced Accuracy</span>
                <strong>
                    {{ ($isExperimentalDataset ?? false)
                        ? 'Not verified'
                        : ($evaluationBalancedAccuracy !== null
                        ? number_format($evaluationBalancedAccuracy * 100, 2) . '%'
                        : 'N/A') }}
                </strong>
            </div>

            <div class="predictive-info-row"><span>Operational Validation</span><strong>{{ $isOperationalForecast ? 'Verified' : 'Not verified' }}</strong></div>

            <details class="predictive-model-details"><summary>Model Details</summary><div class="predictive-info-row"><span>Geographic coverage</span><strong>{{ $isOperationalForecast ? 'Approved Cebu City coverage' : 'Research labels; mapping unverified' }}</strong></div><div class="predictive-info-row"><span>Geographic validation</span><strong>{{ $geographicValidationStatus ?? 'Unavailable' }}</strong></div><div class="predictive-info-row"><span>Predictive validation</span><strong>{{ $predictiveValidationStatus ?? 'Unavailable' }}</strong></div><div class="predictive-info-row"><span>Deployment eligibility</span><strong>{{ $deploymentEligibility ?? 'Unavailable' }}</strong></div><div class="predictive-info-row"><span>Dataset type</span><strong>{{ $datasetType ?? 'Unavailable' }}</strong></div><div class="predictive-info-row"><span>Input feature month</span><strong>{{ $formattedFeatureMonth }}</strong></div><div class="predictive-info-row"><span>Model version</span><strong>{{ $modelIdentifier ?? 'Unavailable' }}</strong></div><div class="predictive-info-row"><span>Prediction source</span><strong>Historical Crime Statistics</strong></div><div class="predictive-info-row"><span>Prediction export</span><strong>{{ $predictionSourceFile ?? 'Unavailable' }}</strong></div><div class="predictive-info-row"><span>Functional verification</span><strong>{{ $functionalVerificationStatus ?? 'Unavailable' }}</strong></div><div class="predictive-info-row"><span>Geographic area count</span><strong>{{ $geographicAreaCount ?? 'Unavailable' }}</strong></div></details>

            <div class="predictive-overview-note">
                <strong>Interpretation</strong>
                <span>
                    Forecast values are estimates, not observed crime incidents. Historical evaluation metrics do not establish future forecast accuracy.
                    @if($isExperimentalDataset ?? false)
                        Experimental predictions are not verified current safety conditions. The December experimental evaluation used a flawed temporal split and does not establish valid predictive performance.
                    @endif
                    Geographic validation: {{ $geographicValidationStatus }}. Unapproved predictions are not deployed to Supabase or Android Safe Route.
                </span>
            </div>

        </div>

    </section>

    <!-- Area Risk Classification Directory -->

    <section class="predictive-card predictive-full-width">

        <div class="predictive-card-header">

            <div><h2>Area Risk Classifications</h2><span>{{ number_format($directoryTotal ?? $totalBarangays) }} records in selected forecast</span></div>


        </div>

        <div class="predictive-card-body">

            @if($hasPredictions)

                <!-- Search and Filter -->

                <form method="GET" action="{{ route('admin.predictive-analytics.index') }}" class="predictive-toolbar">
                    <input type="hidden" name="dataset" value="{{ $datasetKey }}">

                    <input
                        type="search"
                        id="predictiveBarangaySearch"
                        class="predictive-search"
                        name="search"
                        value="{{ $directorySearch ?? '' }}"
                        placeholder="Search areas..."
                        aria-label="Search areas"
                    >

                    <select
                        id="predictiveRiskFilter"
                        class="predictive-filter"
                        name="risk"
                        aria-label="Filter by risk level"
                    >

                        <option value="all" @selected(($directoryRisk ?? 'all') === 'all')>All Risk Levels</option>

                        <option value="High" @selected(($directoryRisk ?? 'all') === 'High')>High Risk</option>

                        <option value="Medium" @selected(($directoryRisk ?? 'all') === 'Medium')>Medium Risk</option>

                        <option value="Low" @selected(($directoryRisk ?? 'all') === 'Low')>Low Risk</option>

                    </select>

                    <button class="predictive-outline-button" type="submit">Filter</button>
                </form>

                <!-- Scrollable Table -->

                <div
                    class="predictive-table-wrapper"
                    id="predictiveTableScroll"
                    role="region"
                    aria-label="Area risk classifications"
                >

                    <table
                        class="predictive-table"
                        id="predictiveBarangayTable"
                    >

                        <thead>
                            <tr>
                                <th>Area</th>
                                <th>Predicted Risk</th>
                                <th>Confidence</th>
                                <th>Historical Crimes</th>
                                <th>Weighted Crime Score</th>
                                <th>3-Month Crime Total</th>
                                <th>Prediction Period</th>
                            </tr>
                        </thead>

                        <tbody>

                            @foreach($predictions as $prediction)

                                <tr
                                    class="predictive-barangay-row"
                                    data-barangay="{{ strtolower($prediction['barangay']) }}"
                                    data-risk="{{ $prediction['risk_level'] }}"
                                >

                                    <td>
                                        <strong>
                                            {{ $prediction['barangay'] }}
                                        </strong>
                                    </td>

                                    <td>

                                        <span
                                            class="predictive-risk-badge {{ strtolower($prediction['risk_level']) }}"
                                        >
                                            {{ $prediction['risk_level'] }}
                                        </span>

                                    </td>

                                    <td>
                                        {{ $prediction['confidence_percentage'] !== null
                                            ? number_format($prediction['confidence_percentage'], 2) . '%'
                                            : 'N/A' }}
                                    </td>

                                    <td>
                                        {{ number_format(
                                            $prediction['current_total_crimes']
                                        ) }}
                                    </td>

                                    <td>
                                        {{ $prediction['current_weighted_score'] !== null
                                            ? number_format($prediction['current_weighted_score'], 0)
                                            : 'N/A' }}
                                    </td>

                                    <td>
                                        {{ $prediction['rolling_3m_total_crimes'] !== null
                                            ? number_format($prediction['rolling_3m_total_crimes'], 0)
                                            : 'N/A' }}
                                    </td>

                                    <td>{{ date_create_from_format('!Y-m', $prediction['prediction_for_month'])->format('M Y') }}</td>

                                </tr>

                            @endforeach

                        </tbody>

                    </table>

                </div>

                <!-- Empty Filter Result -->

                <div
                    class="predictive-empty"
                    id="predictiveEmptyResult"
                    @if (($directoryFilteredTotal ?? $totalBarangays) > 0) hidden @endif
                >
                    No areas match your search or selected risk level.
                </div>

                <!-- Results Counter -->

                <div class="predictive-directory-summary">
                    @php
                        $filteredTotal = $directoryFilteredTotal ?? $totalBarangays;
                        $pageNumber = $directoryPage ?? 1;
                        $perPage = $directoryPerPage ?? 10;
                        $firstRecord = $filteredTotal > 0 ? (($pageNumber - 1) * $perPage) + 1 : 0;
                        $lastRecord = $filteredTotal > 0 ? min($filteredTotal, $pageNumber * $perPage) : 0;
                    @endphp
                    Showing <strong>{{ $firstRecord }}–{{ $lastRecord }}</strong> of <strong>{{ $filteredTotal }}</strong>
                    records.

                </div>

                <div class="predictive-pagination" aria-label="Classification pagination">
                    @php
                        $paginationQuery = array_filter([
                            'dataset' => $datasetKey,
                            'search' => $directorySearch ?? '',
                            'risk' => ($directoryRisk ?? 'all') !== 'all' ? ($directoryRisk ?? 'all') : null,
                        ], static fn ($value) => $value !== null && $value !== '');
                    @endphp
                    <a class="predictive-page-button {{ ($directoryPage ?? 1) <= 1 ? 'disabled' : '' }}" href="{{ ($directoryPage ?? 1) > 1 ? route('admin.predictive-analytics.index', array_merge($paginationQuery, ['page' => ($directoryPage ?? 1) - 1])) : '#' }}" aria-disabled="{{ ($directoryPage ?? 1) <= 1 ? 'true' : 'false' }}">Previous</a>
                    <span>Page {{ $directoryPage ?? 1 }} / {{ $directoryTotalPages ?? 1 }}</span>
                    <a class="predictive-page-button {{ ($directoryPage ?? 1) >= ($directoryTotalPages ?? 1) ? 'disabled' : '' }}" href="{{ ($directoryPage ?? 1) < ($directoryTotalPages ?? 1) ? route('admin.predictive-analytics.index', array_merge($paginationQuery, ['page' => ($directoryPage ?? 1) + 1])) : '#' }}" aria-disabled="{{ ($directoryPage ?? 1) >= ($directoryTotalPages ?? 1) ? 'true' : 'false' }}">Next</a>

                </div>

            @else

                <div class="predictive-placeholder">

                    <strong>
                        {{ $isOperationalForecast ? 'Operational Area Predictions' : 'Research Area Classifications' }} Unavailable
                    </strong>

                    Verify the latest prediction CSV
                    in Laravel private storage.

                </div>

            @endif

        </div>

    </section>


</div>

    </div>

@endsection

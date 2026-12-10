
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
        ? \Carbon\Carbon::createFromFormat(
            '!Y-m',
            $displayMonth
        )->format('F Y')
        : 'Unavailable';
@endphp

<!-- Page Header -->

<div class="predictive-header">

    <div>
        <h1>Predictive Analytics</h1>
        <p class="page-subtitle">Review registered historical and experimental forecast outputs without publishing them for operational use.</p>

    </div>

    @if($isOperationalForecast)
        <span class="predictive-status">Approved Operational Forecast</span>
    @elseif($hasPredictions)
        @if($isExperimentalDataset ?? false)
            <span class="predictive-status warning">
                Experimental Forecast Loaded
            </span>
        @else
            <span class="predictive-status warning">
                Historical Research Output Loaded
            </span>
        @endif
    @else
        <span class="predictive-status warning">
            Prediction Data Unavailable
        </span>
    @endif

</div>

@if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
@if ($errors->has('forecast'))<div class="alert alert-danger">{{ $errors->first('forecast') }}</div>@endif

<!-- Risk Summary -->
<section class="predictive-summary" aria-label="Risk summary">
    <div class="predictive-summary-card"><span>Total Classified Areas</span><strong>{{ $hasPredictions ? number_format($totalBarangays) : 'N/A' }}</strong><small>Displayed forecast classifications</small></div>
    <div class="predictive-summary-card high"><span>High Risk Areas</span><strong>{{ $hasPredictions ? number_format($highRisk) : 'N/A' }}</strong><small>Predicted elevated risk</small></div>
    <div class="predictive-summary-card medium"><span>Medium Risk Areas</span><strong>{{ $hasPredictions ? number_format($mediumRisk) : 'N/A' }}</strong><small>Predicted moderate risk</small></div>
    <div class="predictive-summary-card low"><span>Low Risk Areas</span><strong>{{ $hasPredictions ? number_format($lowRisk) : 'N/A' }}</strong><small>Predicted lower risk</small></div>
</section>

<section class="predictive-card">
    <div class="predictive-card-header"><div><h2>Monthly Forecast</h2><span>Selected forecast metadata and generation readiness</span></div></div>
    <div class="predictive-card-body">
        <form class="predictive-dataset-form" method="GET" action="{{ route('admin.predictive-analytics.index') }}"><label for="forecastDataset">Forecast dataset<select id="forecastDataset" name="dataset">@foreach ($datasets as $key => $forecastDataset)<option value="{{ $key }}" @selected(($datasetKey ?? '') === $key)>{{ $forecastDataset['label'] }} · {{ $forecastDataset['dataset_type'] }}</option>@endforeach</select></label><button class="predictive-dataset-button" type="submit">Display Dataset</button></form>
        <div class="predictive-info-grid predictive-status-grid">
            <div class="predictive-info-row"><span>Selected forecast month</span><strong>{{ $formattedMonth }}</strong></div>
            <div class="predictive-info-row"><span>Historical input cutoff</span><strong>{{ $predictiveReadiness['historical_cutoff'] ?? 'Unavailable' }}</strong></div>
            <div class="predictive-info-row"><span>Input feature month</span><strong>{{ $inputFeaturePeriod ?? 'Unavailable' }}</strong></div>
            <div class="predictive-info-row"><span>Forecast horizon</span><strong>{{ $forecastHorizon ?? 'Unavailable' }}</strong></div>
            <div class="predictive-info-row"><span>Dataset type</span><strong>{{ $datasetType ?? 'Unavailable' }}</strong></div>
            <div class="predictive-info-row"><span>Operational readiness</span><strong>{{ ($predictiveReadiness['operational_eligible'] ?? false) ? 'Eligible' : 'Research-only / blocked' }}</strong></div>
        </div>
        @if (!empty($predictiveReadiness['requirements']))
            <p class="dataset-research-notice">Generation requirements: {{ implode(' ', $predictiveReadiness['requirements']) }}</p>
        @else
            <p class="dataset-research-notice">Generation uses the trusted local Random Forest pipeline. Results are not automatically published.</p>
            <form method="POST" action="{{ route('admin.predictive-analytics.generate-monthly') }}">
                @csrf
                <input type="hidden" name="input_mode" value="research">
                <button class="btn btn-primary" type="submit">Generate Research Forecast</button>
            </form>
            @if (empty($operationalReadiness['requirements']))
                <form method="POST" action="{{ route('admin.predictive-analytics.generate-monthly') }}">
                    @csrf
                    <input type="hidden" name="input_mode" value="operational">
                    <button class="btn btn-primary" type="submit">Generate Monthly Forecast</button>
                </form>
            @else
                <p class="dataset-research-notice">Operational generation blocked: {{ implode(' ', $operationalReadiness['requirements']) }}</p>
            @endif
        @endif
        <p class="dataset-research-notice">A generated result remains research-only until reporting coverage, geographic mappings, temporal evaluation, and administrative approval are verified.</p>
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

    <!-- Geographic Risk Distribution -->

    <section class="predictive-card">

        <div class="predictive-card-header">

            <h2>Geographic Risk Distribution</h2>

            <span>
                Distribution of predicted risk
                levels for {{ $formattedMonth }}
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
                                {{ $count }} {{ $isOperationalForecast ? 'operational areas' : 'research areas' }}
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

            <h2>Model Performance &amp; Validation</h2>


        </div>

        <div class="predictive-card-body">

            <div class="predictive-info-row">
                <span>Geographic Coverage</span>
                <strong>{{ $isOperationalForecast ? 'Approved Cebu City coverage' : 'Research labels; mapping unverified' }}</strong>
            </div>

            <div class="predictive-info-row"><span>Geographic validation</span><strong>{{ $geographicValidationStatus ?? 'Unavailable' }}</strong></div>
            <div class="predictive-info-row"><span>Predictive validation</span><strong>{{ $predictiveValidationStatus ?? 'Unavailable' }}</strong></div>
            <div class="predictive-info-row"><span>Deployment eligibility</span><strong>{{ $deploymentEligibility ?? 'Unavailable' }}</strong></div>

            <div class="predictive-info-row">
                <span>Classification Method</span>
                <strong>Random Forest Classifier</strong>
            </div>

            <div class="predictive-info-row">
                <span>{{ ($isExperimentalDataset ?? false)
                    ? 'Evaluation Accuracy (not validated)'
                    : ($isOperationalForecast ? 'Evaluation Accuracy' : 'Research Evaluation Accuracy') }}</span>
                <strong>
                    {{ ($isExperimentalDataset ?? false)
                        ? 'Not verified'
                        : ($accuracyPercentage !== null
                        ? number_format($accuracyPercentage, 2) . '%'
                        : 'N/A') }}
                </strong>
            </div>

            <div class="predictive-info-row">
                <span>{{ ($isExperimentalDataset ?? false) ? 'Macro F1 (not validated)' : 'Macro F1' }}</span>
                <strong>
                    {{ ($isExperimentalDataset ?? false)
                        ? 'Not verified'
                        : ($evaluationMacroF1 !== null
                        ? number_format($evaluationMacroF1 * 100, 2) . '%'
                        : 'N/A') }}
                </strong>
            </div>

            <div class="predictive-info-row">
                <span>{{ ($isExperimentalDataset ?? false) ? 'Balanced Accuracy (not validated)' : 'Balanced Accuracy' }}</span>
                <strong>
                    {{ ($isExperimentalDataset ?? false)
                        ? 'Not verified'
                        : ($evaluationBalancedAccuracy !== null
                        ? number_format($evaluationBalancedAccuracy * 100, 2) . '%'
                        : 'N/A') }}
                </strong>
            </div>

            <details class="predictive-model-details"><summary>View Model Details</summary><div class="predictive-info-row"><span>Prediction source</span><strong>Historical Crime Statistics</strong></div><div class="predictive-info-row"><span>Prediction export</span><strong>{{ $predictionSourceFile ?? 'Unavailable' }}</strong></div><div class="predictive-info-row"><span>Functional verification</span><strong>{{ $functionalVerificationStatus ?? 'Unavailable' }}</strong></div><div class="predictive-info-row"><span>Geographic area count</span><strong>{{ $geographicAreaCount ?? 'Unavailable' }}</strong></div></details>

            <div class="predictive-overview-note">
                <strong>Research interpretation</strong>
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

            <h2>{{ $isOperationalForecast ? 'Operational Area Risk Predictions' : 'Research Area Risk Classifications' }}</h2>


        </div>

        <div class="predictive-card-body">

            @if($hasPredictions)

                <!-- Search and Filter -->

                <div class="predictive-toolbar">

                    <input
                        type="search"
                        id="predictiveBarangaySearch"
                        class="predictive-search"
                        placeholder="Search {{ $isOperationalForecast ? 'operational' : 'research' }} areas..."
                        aria-label="Search {{ $isOperationalForecast ? 'operational' : 'research' }} areas"
                    >

                    <select
                        id="predictiveRiskFilter"
                        class="predictive-filter"
                        aria-label="Filter by risk level"
                    >

                        <option value="all">
                            All Risk Levels
                        </option>

                        <option value="High">
                            High Risk
                        </option>

                        <option value="Medium">
                            Medium Risk
                        </option>

                        <option value="Low">
                            Low Risk
                        </option>

                    </select>

                </div>

                <p class="predictive-scroll-hint">
                    Scroll inside the table to view all {{ $isOperationalForecast ? 'operational area predictions' : 'research area classifications' }}.
                </p>

                <!-- Scrollable Table -->

                <div
                    class="predictive-table-wrapper"
                    id="predictiveTableScroll"
                    tabindex="0"
                    role="region"
                    aria-label="Scrollable {{ $isOperationalForecast ? 'operational area risk predictions' : 'research area risk classifications' }}"
                >

                    <table
                        class="predictive-table"
                        id="predictiveBarangayTable"
                    >

                        <thead>
                            <tr>
                                <th>{{ $isOperationalForecast ? 'Operational Area' : 'Research Area' }}</th>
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

                                    <td>
                                        {{ $prediction['prediction_for_month'] }}
                                    </td>

                                </tr>

                            @endforeach

                        </tbody>

                    </table>

                </div>

                <!-- Empty Filter Result -->

                <div
                    class="predictive-empty"
                    id="predictiveEmptyResult"
                    hidden
                >
                    No {{ $isOperationalForecast ? 'operational areas' : 'research areas' }} match your search
                    or selected risk level.
                </div>

                <!-- Results Counter -->

                <div class="predictive-directory-summary">

                    Showing

                    <strong id="predictiveVisibleCount">
                        {{ $totalBarangays }}
                    </strong>

                    of

                    <strong>
                        {{ $totalBarangays }}
                    </strong>

                    {{ $isOperationalForecast ? 'operational area predictions' : 'research area classifications' }}.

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

<!-- Search and Risk Filter -->

<script>
document.addEventListener('DOMContentLoaded', function () {

    const searchInput = document.getElementById(
        'predictiveBarangaySearch'
    );

    const riskFilter = document.getElementById(
        'predictiveRiskFilter'
    );

    const visibleCount = document.getElementById(
        'predictiveVisibleCount'
    );

    const emptyResult = document.getElementById(
        'predictiveEmptyResult'
    );

    const scrollContainer = document.getElementById(
        'predictiveTableScroll'
    );

    const rows = document.querySelectorAll(
        '.predictive-barangay-row'
    );

    if (!searchInput || !riskFilter) {
        return;
    }

    function filterPredictions() {

        const searchValue = searchInput.value
            .trim()
            .toLowerCase();

        const selectedRisk = riskFilter.value;

        let visible = 0;

        rows.forEach(function (row) {

            const barangay = (
                row.dataset.barangay || ''
            ).toLowerCase();

            const risk = row.dataset.risk || '';

            const matchesSearch =
                barangay.includes(searchValue);

            const matchesRisk =
                selectedRisk === 'all' ||
                risk === selectedRisk;

            const shouldShow =
                matchesSearch && matchesRisk;

            row.hidden = !shouldShow;

            row.style.display =
                shouldShow ? '' : 'none';

            if (shouldShow) {
                visible++;
            }

        });

        if (visibleCount) {
            visibleCount.textContent = visible;
        }

        if (emptyResult) {
            emptyResult.hidden = visible !== 0;
        }

        // Return to the first visible result.
        if (scrollContainer) {
            scrollContainer.scrollTop = 0;
        }
    }

    searchInput.addEventListener(
        'input',
        filterPredictions
    );

    riskFilter.addEventListener(
        'change',
        filterPredictions
    );

});
</script>

@endsection

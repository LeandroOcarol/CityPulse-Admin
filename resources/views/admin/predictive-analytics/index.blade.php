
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

@if(!($operationalForecastAvailable ?? false))
    <div class="predictive-notice">
        <strong>Operational forecast unavailable</strong>
        <p>
            {{ $operationalUnavailableReason ?? 'No approved operational forecast is available.' }}
        </p>
        <p>
            Historical and experimental artifacts remain available for administrator research only.
            They are not approved geographic safety predictions and are not published to Android.
        </p>
    </div>
@endif

<!-- Dataset Selector -->

<section class="predictive-card predictive-full-width">

    <div class="predictive-card-header">

        <h2>Forecast Dataset</h2>


    </div>

    <div class="predictive-card-body">

        @if($datasetError ?? null)
            <div class="predictive-placeholder">
                <strong>Dataset selection notice</strong>
                {{ $datasetError }}
            </div>
        @endif

        <form
            method="GET"
            action="{{ url()->current() }}"
            class="predictive-dataset-form"
        >

            <label for="predictiveDataset">Dataset</label>

            <select
                id="predictiveDataset"
                name="dataset"
                aria-label="Select predictive analytics dataset"
            >
                @foreach($datasets as $key => $availableDataset)
                    <option
                        value="{{ $key }}"
                        @selected(($datasetKey ?? 'july') === $key)
                    >
                        {{ $availableDataset['label'] }}
                        · {{ $availableDataset['dataset_type'] }}
                        · {{ $availableDataset['model_identifier'] }}
                    </option>
                @endforeach
            </select>

            <button type="submit" class="predictive-dataset-button">
                Display Dataset
            </button>

        </form>

    </div>

</section>

<!-- Monthly Prediction Status -->

<section class="predictive-card predictive-full-width">

    <div class="predictive-card-header">

        <h2>Monthly Prediction Status</h2>


    </div>

    <div class="predictive-card-body">

        <div class="predictive-info-grid predictive-status-grid">

            <div class="predictive-info-row">
                <span>Forecast Month</span>
                <strong>{{ $predictionMonth ?? 'Unavailable' }}</strong>
            </div>

            <div class="predictive-info-row">
                <span>Input Feature Month</span>
                <strong>{{ $inputFeaturePeriod }}</strong>
            </div>

            <div class="predictive-info-row">
                <span>Forecast Horizon</span>
                <strong>{{ $forecastHorizon }}</strong>
            </div>

            <div class="predictive-info-row">
                <span>Dataset Type</span>
                <strong>{{ $datasetType }}</strong>
            </div>

            <div class="predictive-info-row">
                <span>{{ ($isExperimentalDataset ?? false) ? 'Historical Evaluation (not validated)' : 'Historical Test Accuracy' }}</span>
                <strong>
                    {{ $accuracyPercentage !== null
                        ? (($isExperimentalDataset ?? false) ? 'Not verified' : number_format($accuracyPercentage, 2) . '%')
                        : 'Unavailable' }}
                </strong>
            </div>

            <div class="predictive-info-row">
                <span>Deployment Eligibility</span>
                <strong>{{ $deploymentEligibility }}</strong>
            </div>

            <div class="predictive-info-row">
                <span>Geographic Validation</span>
                <strong>{{ $geographicValidationStatus }}</strong>
            </div>

            <div class="predictive-info-row">
                <span>Geographic Areas</span>
                <strong>{{ number_format($geographicAreaCount ?? 0) }}</strong>
            </div>

            <div class="predictive-info-row">
                <span>Functional Verification</span>
                <strong>{{ $functionalVerificationStatus ?? 'Unavailable' }}</strong>
            </div>

            <div class="predictive-info-row">
                <span>Predictive Validation</span>
                <strong>{{ $predictiveValidationStatus ?? 'Unavailable' }}</strong>
            </div>

        </div>

        @if(($isExperimentalDataset ?? false) && $nextInputFeaturePeriod && $nextPredictionPeriod)
            <div class="predictive-readiness-note">
                <strong>Next forecast readiness</strong>
                <span>
                    {{ $nextInputFeaturePeriod }} input required for
                    {{ $nextPredictionPeriod }}.
                    {{ $nextForecastReadiness }}
                </span>
            </div>
        @endif

    </div>

</section>

<!-- Historical Notice -->

<div class="predictive-notice">

    <strong>{{ $datasetLabel }}</strong>
    <p class="predictive-notice-status">
        {{ $isOperationalForecast
            ? 'Approved operational forecast.'
            : (($isExperimentalDataset ?? false)
                ? 'Experimental / non-deployable; not verified current safety conditions.'
                : 'Historical research output; not an approved current forecast.') }}
    </p>
    <p>
        Forecasts are estimates, not observed crime incidents.
        Historical evaluation figures are not future forecast accuracy; the December experimental evaluation used a flawed temporal split and is not valid predictive validation.
        Official geographic mapping remains unverified.
        Experimental predictions are not deployed to Supabase or
        Android Safe Route.
    </p>

</div>

<!-- Risk Summary -->

<section class="predictive-summary">

    <div class="predictive-summary-card">

        <span>Total Classified Areas</span>

        <strong>
            {{ $hasPredictions
                ? number_format($totalBarangays)
                : 'N/A' }}
        </strong>

        <small>Estimated forecast classifications</small>

    </div>

    <div class="predictive-summary-card high">

        <span>High Risk Areas</span>

        <strong>
            {{ $hasPredictions
                ? number_format($highRisk)
                : 'N/A' }}
        </strong>

        <small>Elevated predicted geographic risk</small>

    </div>

    <div class="predictive-summary-card medium">

        <span>Medium Risk Areas</span>

        <strong>
            {{ $hasPredictions
                ? number_format($mediumRisk)
                : 'N/A' }}
        </strong>

        <small>Moderate predicted geographic risk</small>

    </div>

    <div class="predictive-summary-card low">

        <span>Low Risk Areas</span>

        <strong>
            {{ $hasPredictions
                ? number_format($lowRisk)
                : 'N/A' }}
        </strong>

        <small>Lower predicted geographic risk</small>

    </div>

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
                                {{ $count }} operational areas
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

            <h2>Prediction Overview</h2>


        </div>

        <div class="predictive-card-body">

            <div class="predictive-info-row">
                <span>Geographic Coverage</span>
                <strong>{{ $isOperationalForecast ? 'Approved Cebu City coverage' : 'Research labels; mapping unverified' }}</strong>
            </div>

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

            <div class="predictive-info-row">
                <span>Prediction Categories</span>
                <strong>Low, Medium, High</strong>
            </div>

            <div class="predictive-info-row">
                <span>Total Prediction Records</span>
                <strong>
                    {{ $hasPredictions
                        ? number_format($totalBarangays)
                        : 'N/A' }}
                </strong>
            </div>

            <div class="predictive-info-row">
                <span>Prediction Source</span>
                <strong>Historical Crime Statistics</strong>
            </div>

            <div class="predictive-info-row">
                <span>Prediction Export</span>
                <strong>{{ $predictionSourceFile ?? 'Unavailable' }}</strong>
            </div>

        </div>

    </section>

    <!-- Operational Area Risk Prediction Directory -->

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
                        placeholder="Search operational areas..."
                        aria-label="Search operational areas"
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
                    Scroll inside the table to view all operational area predictions.
                </p>

                <!-- Scrollable Table -->

                <div
                    class="predictive-table-wrapper"
                    id="predictiveTableScroll"
                    tabindex="0"
                    role="region"
                    aria-label="Scrollable operational area risk predictions"
                >

                    <table
                        class="predictive-table"
                        id="predictiveBarangayTable"
                    >

                        <thead>
                            <tr>
                                <th>Operational Area</th>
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
                    No operational areas match your search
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

                    operational area predictions.

                </div>

            @else

                <div class="predictive-placeholder">

                    <strong>
                        Operational Area Predictions Unavailable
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

@extends('admin.layouts.app')

@section('title', 'CityPulse | Reports')
@section('body-class', 'reports-page')

@push('styles')
    <link rel="stylesheet" href="/css/pages/reports.css">
@endpush

@section('content')
    @php
        $categoryOrder = ['tourist_accounts', 'tourist_spots', 'incident_reports', 'safety_alerts', 'crime_records', 'trip_history'];
        $reportQuery = ['category' => $selectedCategory, 'period' => $period, 'start_date' => $startDate, 'end_date' => $endDate, 'visualization' => $visualization ? 1 : 0];
    @endphp
    <div class="reports-header"><h1>Reports</h1></div>
    @if ($errors->any())
        <div class="reports-card reports-validation-card"><div class="reports-card-body">@foreach ($errors->all() as $error)<p class="reports-validation-message">{{ $error }}</p>@endforeach</div></div>
    @endif
    <form id="report-filter-form" method="GET" action="{{ route('admin.reports.index') }}" class="reports-stack">
        <section class="reports-card" aria-labelledby="report-configuration-title">
            <div class="reports-card-header"><h2 id="report-configuration-title">Report Configuration</h2></div>
            <div class="reports-card-body">
                <div class="report-category-grid">
                    @foreach ($categoryOrder as $key)
                        @php($reportCategory = $reportCategories[$key])
                        <label class="report-category-card {{ $selectedCategory === $key ? 'active' : '' }}"><input type="radio" name="category" value="{{ $key }}" {{ $selectedCategory === $key ? 'checked' : '' }}><span>{{ $reportCategory['title'] }}</span></label>
                    @endforeach
                </div>
                <div class="reports-filter-row">
                    <div class="report-filter-group"><label for="period">Time Period</label><select id="period" name="period">@foreach (['7_days' => 'Past 7 Days', '30_days' => 'Past 30 Days', 'quarterly' => 'Quarterly', 'annual' => 'Annual', 'custom' => 'Custom Range'] as $key => $label)<option value="{{ $key }}" {{ $period === $key ? 'selected' : '' }}>{{ $label }}</option>@endforeach</select></div>
                    <div class="report-filter-group"><label for="start_date">Start Date</label><input id="start_date" type="date" name="start_date" value="{{ $startDate }}"></div>
                    <div class="report-filter-group"><label for="end_date">End Date</label><input id="end_date" type="date" name="end_date" value="{{ $endDate }}"></div>
                </div>
                <div class="reports-config-actions"><label class="report-switch-label"><input type="checkbox" name="visualization" value="1" {{ $visualization ? 'checked' : '' }}><span>Include Charts</span></label><button type="submit" class="btn btn-primary reports-generate-button">Generate Report</button></div>
            </div>
        </section>
        <section class="reports-card reports-preview-card" aria-labelledby="report-preview-title">
            <div class="reports-card-header reports-preview-header"><h2 id="report-preview-title">Report Preview</h2>@unless ($reportUnavailable)<div class="reports-export-actions" aria-label="Report exports"><a class="reports-export-button reports-export-pdf" href="{{ route('admin.reports.export.pdf', $reportQuery) }}">PDF</a><a class="reports-export-button reports-export-excel" href="{{ route('admin.reports.export.excel', $reportQuery) }}">Excel</a><a class="reports-export-button reports-export-print" target="_blank" rel="noopener" href="{{ route('admin.reports.print', $reportQuery) }}">Print</a></div>@endunless</div>
            <div class="reports-card-body">
                <div class="reports-period-summary"><strong>{{ $selectedTitle }}</strong><span>{{ $periodLabel }}: {{ $fromDisplay }} – {{ $toDisplay }}</span></div>
                @if (!empty($coverageNote))<p class="reports-coverage-note">{{ $coverageNote }}</p>@endif
                @if ($reportUnavailable)
                    <div class="reports-unavailable-state"><h3>Report unavailable</h3><p>Unable to retrieve report data. Please try again.</p><a class="btn btn-secondary" href="{{ route('admin.reports.index', $reportQuery) }}">Retry</a></div>
                @else
                <div class="report-summary-grid">@foreach ($summary as $item)<div class="report-summary-card"><span class="report-summary-label">{{ $item['label'] }}</span><strong class="report-summary-value">{{ $coverageUnverified ? 'Unavailable' : number_format($item['value']) }}</strong></div>@endforeach</div>
                @if ($visualization && !$coverageUnverified)
                    <div class="reports-visualization"><h3>{{ $visualizationTitle }}</h3>
                        @if ($visualizationMode === 'donut')
                            @php($offset = 0)
                            @php($segments = [])
                            @foreach ($visualizationItems as $item)
                                @php($share = $visualizationTotal > 0 ? $item['percentage'] : 0)
                                @php($color = match ($item['label']) { 'Pending' => '#d89b18', 'Approved', 'Active', 'Completed' => '#198b46', 'Rejected', 'Expired' => '#c94a4a', 'Inactive' => '#8b9a91', default => '#648f76' })
                                @php($segments[] = $color . ' ' . $offset . '% ' . ($offset + $share) . '%')
                                @php($offset += $share)
                            @endforeach
                            <div class="reports-donut-layout"><div class="reports-donut" style="--donut: {{ $visualizationTotal > 0 ? implode(', ', $segments) : '#dfe7e1 0 100%' }}" role="img" aria-label="{{ $visualizationTitle }}"><span>{{ number_format($visualizationTotal) }}</span><small>{{ $visualizationCenterLabel }}</small></div><div class="reports-chart-legend">@foreach ($visualizationItems as $item)<div><span class="reports-legend-dot reports-legend-{{ strtolower(str_replace(' ', '-', $item['label'])) }}"></span><span>{{ $item['label'] }}</span><strong>{{ number_format($item['value']) }} ({{ number_format($item['percentage'], 2) }}%)</strong></div>@endforeach</div></div>
                        @else
                            @foreach ($visualizationItems as $item)<div class="reports-visualization-item"><div class="reports-visualization-label"><span>{{ $item['label'] }}</span><strong>{{ number_format($item['value']) }} ({{ number_format($item['percentage'], 2) }}%)</strong></div><div class="reports-progress-track"><div class="reports-progress-fill" style="width: {{ $item['percentage'] }}%"></div></div></div>@endforeach
                        @endif
                    </div>
                @endif
                @php($statusIndex = match ($selectedCategory) { 'tourist_accounts' => 1, 'tourist_spots' => 3, 'incident_reports' => 1, 'safety_alerts' => 2, 'trip_history' => 2, default => null })
                <div class="reports-details"><h3>Report Details</h3><div class="reports-table-scroll"><table class="reports-data-table"><thead><tr>@foreach ($headers as $header)<th>{{ $header }}</th>@endforeach</tr></thead><tbody>@forelse ($previewRows as $row)<tr>@foreach ($row as $index => $value)<td>@if ($index === $statusIndex)<span class="reports-status-pill reports-status-{{ strtolower(str_replace(' ', '-', $value)) }}">{{ $value }}</span>@else{{ $value }}@endif</td>@endforeach</tr>@empty<tr><td colspan="{{ count($headers) }}" class="reports-empty-cell">No records found for the selected period.</td></tr>@endforelse</tbody></table></div>
                    <div class="reports-pagination"><div class="reports-pagination-info">Showing <strong>{{ $recordCount ? (($page - 1) * $perPage) + 1 : 0 }}</strong> – <strong>{{ min($page * $perPage, $recordCount ?? 0) }}</strong> of <strong>{{ number_format($recordCount ?? 0) }}</strong></div><div class="reports-pagination-controls">@if ($page > 1)<a href="{{ route('admin.reports.index', array_merge($reportQuery, ['page' => $page - 1])) }}" class="reports-page-button">Previous</a>@else<span class="reports-page-button disabled">Previous</span>@endif<span class="reports-page-current">{{ $page }} / {{ $totalPages }}</span>@if ($page < $totalPages)<a href="{{ route('admin.reports.index', array_merge($reportQuery, ['page' => $page + 1])) }}" class="reports-page-button">Next</a>@else<span class="reports-page-button disabled">Next</span>@endif</div></div>
                </div>
                @endif
            </div>
        </section>
    </form>
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('#report-filter-form input[name="category"]').forEach(function (input) {
            input.addEventListener('change', function () {
                document.querySelectorAll('#report-filter-form .report-category-card').forEach(function (card) {
                    card.classList.toggle('active', card.querySelector('input') === input);
                });
            });
        });
    </script>
@endpush

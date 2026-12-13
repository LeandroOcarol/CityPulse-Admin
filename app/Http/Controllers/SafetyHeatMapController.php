<?php

namespace App\Http\Controllers;

use App\Services\CrimeHeatmapPresentation;
use App\Services\HistoricalTimeframeResolutionService;
use App\Services\TemporalCrimeHeatmapService;
use App\Services\TemporalHeatmapPublicationService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SafetyHeatMapController extends Controller
{
    public function generateTemporalRelease(Request $request, TemporalHeatmapPublicationService $publication)
    {
        try { $result = $publication->generate((string) $request->input('period')); return back()->with('status', 'Temporal heatmap release generated: '.$result['release_id']); }
        catch (\Throwable $exception) { return back()->withErrors(['temporal_release' => $exception->getMessage()]); }
    }

    public function reviewTemporalRelease(string $releaseId, TemporalHeatmapPublicationService $publication)
    {
        try { $publication->review($releaseId); return back()->with('status', 'Temporal heatmap release reviewed.'); }
        catch (\Throwable $exception) { return back()->withErrors(['temporal_release' => $exception->getMessage()]); }
    }

    public function publishTemporalRelease(string $releaseId, TemporalHeatmapPublicationService $publication)
    {
        try { $publication->publish($releaseId); return back()->with('status', 'Temporal heatmap release published.'); }
        catch (\Throwable $exception) { return back()->withErrors(['temporal_release' => $exception->getMessage()]); }
    }

    public function withdrawTemporalRelease(Request $request, string $releaseId, TemporalHeatmapPublicationService $publication)
    {
        try { $publication->withdraw($releaseId, (string) $request->input('reason')); return back()->with('status', 'Temporal heatmap release withdrawn.'); }
        catch (\Throwable $exception) { return back()->withErrors(['temporal_release' => $exception->getMessage()]); }
    }

    public function index(Request $request)
    {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        $period = (string) $request->query('period', config('temporal_heatmap.default_period', 'all'));
        $timeframe = app(HistoricalTimeframeResolutionService::class);
        if (!in_array($period, HistoricalTimeframeResolutionService::PERIODS, true)) return redirect()->route('admin.safety-heat-map.index')->withErrors(['period' => 'Unsupported historical timeframe.']);
        $cells = [];
        $dataStatus = 'available';
        $dataError = null;
        try {
            $summary = app(TemporalCrimeHeatmapService::class)->summarize($period);
        } catch (QueryException $exception) {
            Log::error('Historical crime summary unavailable.', ['message' => $exception->getMessage()]);
            $summary = [
                'available' => false,
                'reason' => 'Verified historical crime summary data is unavailable.',
                'metadata' => [],
            ];
        }

        try {
            if ($period !== 'all') {
                $temporal = app(TemporalCrimeHeatmapService::class)->aggregate($period);
                $cells = $temporal['cells'];
                $metadata = $temporal['metadata'];
                $dataStatus = ($metadata['availability_status'] ?? 'available') === 'available' && count($cells) > 0 ? 'available' : (($metadata['availability_status'] ?? '') === 'available' ? 'empty' : 'unavailable');
                $dataError = $metadata['reason'] ?? null;
                return $this->render($cells, $dataStatus, $dataError, $period, $metadata, $summary, $this->formatPeriod($metadata), $this->formatPeriod($metadata));
            }
            $cells = DB::table('crime_heatmap_mobile')
                ->select([
                    'grid_x',
                    'grid_y',
                    'latitude',
                    'longitude',
                    'incident_count',
                    'period_start',
                    'period_end',
                ])
                ->orderBy('grid_x')
                ->orderBy('grid_y')
                ->get()
                ->map(static fn ($row): array => (array) $row)
                ->all();

            $cells = CrimeHeatmapPresentation::sanitizeCells($cells);
        } catch (QueryException $exception) {
            Log::error('Crime heatmap mobile dataset unavailable.', [
                'message' => $exception->getMessage(),
            ]);

            $dataStatus = 'unavailable';
            $dataError = 'The shared historical heatmap data is unavailable.';
        }

        if ($dataStatus === 'available' && count($cells) === 0) {
            $dataStatus = 'empty';
        }

        $cells = CrimeHeatmapPresentation::normalizeCells($cells);

        $metadata = $summary['metadata'] ?? $timeframe->resolve('all');
        $legacyPeriod = $this->periodBoundary($cells, 'period_start');
        $legacyEnd = $this->periodBoundary($cells, 'period_end');
        $legacyPeriod = $legacyPeriod !== null && $legacyEnd !== null
            ? $this->formatPeriod(['resolved_start' => $legacyPeriod, 'resolved_end' => $legacyEnd])
            : 'Unavailable';
        $metadata['source_mode'] = 'published_aggregate';
        $metadata['availability_status'] = $metadata['availability_status'] ?? ($dataStatus === 'available' ? 'available' : $dataStatus);

        return $this->render($cells, $dataStatus, $dataError, 'all', $metadata, $summary, $this->formatPeriod($metadata), $legacyPeriod);
    }

    private function render(array $cells, string $dataStatus, ?string $dataError, string $period, array $metadata = [], array $summary = [], string $reportingPeriod = 'Unavailable', string $mapPeriod = 'Unavailable')
    {
        $completeMonths = $period !== 'all' && ($metadata['available'] ?? false) && ($metadata['coverage_status'] ?? null) === 'complete'
            ? $this->completeMonths($metadata['resolved_start'] ?? null, $metadata['resolved_end'] ?? null)
            : null;
        $metrics = $dataStatus === 'unavailable'
            ? [
                'mapped_count' => null,
                'mapped_areas' => null,
                'high_concentration_cells' => null,
                'monthly_average' => null,
                'complete_months' => null,
            ]
            : CrimeHeatmapPresentation::metrics($cells, $completeMonths);
        $mapCoverage = $period === 'all' ? $mapPeriod : $reportingPeriod;
        $operationalCoverage = $period !== 'all' && ($metadata['available'] ?? false) && ($metadata['coverage_status'] ?? null) === 'complete'
            ? $reportingPeriod
            : 'Unavailable';

        return view(
            'admin.safety-heat-map.index',
            [
                'cells' => $cells,
                'dataStatus' => $dataStatus,
                'dataError' => $dataError,
                'summary' => $summary,
                'heatmapMetrics' => $metrics,
                'mappedCountLabel' => $period === 'all' ? 'Total Incident Weight' : 'Total Mapped Crimes',
                'historicalPeriod' => $mapCoverage,
                'mapPeriod' => $mapCoverage,
                'coverageLabel' => $period === 'all' ? 'Legacy historical aggregate' : (($metadata['available'] ?? false) ? 'Verified operational coverage' : 'Unavailable'),
                'dataSourceLabel' => $period === 'all' ? 'Published historical aggregate' : 'Verified temporal publication',
                'verifiedReportingCoverage' => $operationalCoverage,
                'analysisType' => 'Historical concentration',
                'period' => $period,
                'timeframeMetadata' => $metadata,
                'timeframeOptions' => [
                    'all' => 'All Historical Data',
                    'latest_complete_month' => 'Latest Complete Month',
                    'last_3_complete_months' => 'Last 3 Complete Months',
                    'last_6_complete_months' => 'Last 6 Complete Months',
                ],
            ]
        );
    }

    private function formatPeriod(array $metadata): string
    {
        if (empty($metadata['resolved_start']) || empty($metadata['resolved_end'])) {
            return 'Unavailable';
        }

        try {
            $start = \Carbon\CarbonImmutable::parse($metadata['resolved_start'], 'Asia/Manila')->format('M j, Y');
            $end = \Carbon\CarbonImmutable::parse($metadata['resolved_end'], 'Asia/Manila')->format('M j, Y');

            return $start.' – '.$end;
        } catch (\Throwable) {
            return 'Unavailable';
        }
    }

    private function completeMonths(?string $start, ?string $end): ?int
    {
        if ($start === null || $end === null) {
            return null;
        }

        try {
            return \Carbon\CarbonImmutable::parse($start, 'Asia/Manila')
                ->startOfMonth()
                ->diffInMonths(\Carbon\CarbonImmutable::parse($end, 'Asia/Manila')->startOfMonth()) + 1;
        } catch (\Throwable) {
            return null;
        }
    }

    private function periodBoundary(array $cells, string $field): ?string
    {
        $values = array_values(array_filter(
            array_column($cells, $field),
            static fn ($value): bool => is_string($value) && $value !== ''
        ));

        if (count($values) === 0) {
            return null;
        }

        sort($values);

        return $field === 'period_start'
            ? $values[0]
            : $values[count($values) - 1];
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\CrimeHeatmapPresentation;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SafetyHeatMapController extends Controller
{
    public function index(Request $request)
    {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        $cells = [];
        $dataStatus = 'available';
        $dataError = null;

        try {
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

        $periodStart = $this->periodBoundary($cells, 'period_start');
        $periodEnd = $this->periodBoundary($cells, 'period_end');
        $historicalPeriod = $periodStart !== null && $periodEnd !== null
            ? $periodStart.' to '.$periodEnd
            : 'Unavailable';

        $totalIncidentWeight = array_sum(
            array_column($cells, 'incident_count')
        );

        $maximumIncidentCount = count($cells) > 0
            ? max(array_column($cells, 'incident_count'))
            : 0;

        return view(
            'admin.safety-heat-map.index',
            [
                'cells' => $cells,
                'dataStatus' => $dataStatus,
                'dataError' => $dataError,
                'historicalPeriod' => $historicalPeriod,
                'totalCells' => count($cells),
                'totalIncidentWeight' => $totalIncidentWeight,
                'maximumIncidentCount' => $maximumIncidentCount,
                'coverageLabel' => 'Shared mobile heatmap coverage',
            ]
        );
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

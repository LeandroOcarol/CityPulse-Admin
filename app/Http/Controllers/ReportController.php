<?php

namespace App\Http\Controllers;

use App\Services\DatasetManagementService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\ConditionalFormatting\ConditionalDataBar;
use PhpOffice\PhpSpreadsheet\Style\ConditionalFormatting\ConditionalFormatValueObject;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReportController extends Controller
{
    private const REPORT_TIMEZONE = 'Asia/Manila';
    private const DATABASE_TIMEZONE = 'UTC';

    private function categories(): array
    {
        return [
            'tourist_accounts' => [
                'title' => 'Tourist Accounts',
                'description' => 'User growth, demographics, and account status.',
                'table' => 'profiles',
                'date' => 'created_at',
                'headers' => [
                    'Tourist Name',
                    'Account Status',
                    'Registration Date',
                ],
                'columns' => [
                    'first_name',
                    'last_name',
                    'is_active',
                    'created_at',
                ],
            ],

            'tourist_spots' => [
                'title' => 'Tourist Spots',
                'description' => 'Tourist destinations and active location records.',
                'table' => 'tourist_spots',
                'date' => 'created_at',
                'headers' => [
                    'Spot Name',
                    'Category',
                    'Address',
                    'Status',
                ],
                'columns' => [
                    'name',
                    'category',
                    'address',
                    'is_active',
                ],
            ],

            'incident_reports' => [
                'title' => 'Incident Reports',
                'description' => 'Incident submissions and review status.',
                'table' => 'incidents',
                'date' => 'created_at',
                'headers' => [
                    'Incident Type',
                    'Status',
                    'Submitted At',
                    'Reviewed At',
                ],
                'columns' => [
                    'incident_type_name',
                    'status',
                    'created_at',
                    'reviewed_at',
                ],
            ],

            'crime_records' => [
                'title' => 'Historical Crime Summary',
                'description' => 'Historical crime data and severity information.',
                'table' => 'crime_data',
                'date' => 'crime_date',
                'headers' => [
                    'Crime Classification',
                    'Total Records',
                    'Percentage',
                ],
                'columns' => [
                    'crime_type_name',
                    'severity',
                    'zone_name',
                    'crime_count',
                    'crime_date',
                    'source',
                ],
            ],

            'safety_alerts' => [
                'title' => 'Safety Alerts',
                'description' => 'Active and historical safety alert records.',
                'table' => 'safety_alerts',
                'date' => 'created_at',
                'headers' => [
                    'Title',
                    'Severity',
                    'Status',
                    'Issued At',
                ],
                'columns' => [
                    'title',
                    'alert_level',
                    'effective_status',
                    'created_at',
                ],
            ],

            'trip_history' => [
                'title' => 'Trip History',
                'description' => 'Tourist journeys and completed trip activity.',
                'table' => 'trip_history',
                'date' => 'started_at',
                'headers' => [
                    'Started At',
                    'Completed At',
                    'Status',
                    'Distance (m)',
                    'Duration (sec)',
                ],
                'columns' => [
                    'started_at',
                    'completed_at',
                    'status',
                    'distance_meters',
                    'duration_seconds',
                ],
            ],
        ];
    }

    private function qualifiedDateColumn(string $category, array $config): string
    {
        return match ($category) {
            'incident_reports' => 'incidents.created_at',
            'crime_records' => 'crime_data.crime_date',
            'tourist_spots' => 'tourist_spots.created_at',
            'tourist_accounts' => 'profiles.created_at',
            'safety_alerts' => 'safety_alerts.created_at',
            'trip_history' => 'trip_history.started_at',
            default => $config['table'] . '.' . $config['date'],
        };
    }

    private function authorized(): bool
    {
        $admin = session('admin_user', []);
        $expiresAt = session('supabase_token_expires_at');

        return strtolower(trim((string) data_get($admin, 'role', ''))) === 'admin'
            && Str::isUuid((string) data_get($admin, 'id', ''))
            && is_numeric($expiresAt)
            && (int) $expiresAt > now()->timestamp;
    }

    private function administratorDisplayName(): ?string
    {
        $admin = session('admin_user', []);
        $name = trim(implode(' ', array_filter([
            data_get($admin, 'first_name'),
            data_get($admin, 'last_name'),
        ], fn ($part) => is_string($part) && trim($part) !== '')));

        if ($name !== '') {
            return $name;
        }

        foreach (['name', 'display_name'] as $key) {
            $fallback = trim((string) data_get($admin, $key, ''));

            if ($fallback !== '') {
                return $fallback;
            }
        }

        return null;
    }

    private function isActive($value): bool
    {
        return in_array(
            $value,
            [true, 1, '1', 't'],
            true
        );
    }

    /**
     * Convert a timestamp from the database to
     * Philippine Standard Time for display.
     *
     * Timestamp values are assumed to represent UTC
     * unless they already contain an explicit offset.
     */
    private function formatReportTimestamp($value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return Carbon::parse(
            (string) $value,
            self::DATABASE_TIMEZONE
        )
            ->setTimezone(self::REPORT_TIMEZONE)
            ->format('M d, Y h:i A') . ' PHT';
    }

    /**
     * Format a crime calendar date without shifting
     * it to a different day.
     */
    private function formatCrimeDate($value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return Carbon::parse(
            (string) $value,
            self::REPORT_TIMEZONE
        )->format('M d, Y');
    }

    private function formatReportValue(
        string $column,
        $value
    ): string {
        if ($value === null) {
            return '—';
        }

        if ($column === 'is_active') {
            return $this->isActive($value)
                ? 'Active'
                : 'Inactive';
        }

        $timestampColumns = [
            'created_at',
            'reviewed_at',
            'starts_at',
            'ends_at',
            'started_at',
            'completed_at',
        ];

        if (in_array($column, $timestampColumns, true)) {
            return $this->formatReportTimestamp($value);
        }

        if ($column === 'crime_date') {
            return $this->formatCrimeDate($value);
        }

        return (string) $value;
    }

    private function effectiveAlertStatus(object $alert, Carbon $now): string
    {
        if (!$this->isActive($alert->is_active ?? false)) {
            return 'Inactive';
        }

        if ($alert->starts_at !== null
            && $now->lt(Carbon::parse($alert->starts_at)->utc())) {
            return 'Scheduled';
        }

        if ($alert->ends_at !== null
            && $now->gte(Carbon::parse($alert->ends_at)->utc())) {
            return 'Expired';
        }

        return 'Active';
    }

    private function formatReportRow(object $record, string $category, Carbon $reportNow): array
    {
        return match ($category) {
            'tourist_accounts' => [
                trim((string) ($record->first_name ?? '') . ' ' . (string) ($record->last_name ?? '')) ?: 'Unavailable',
                $this->isActive($record->is_active ?? false) ? 'Active' : 'Inactive',
                $this->formatReportTimestamp($record->created_at ?? null),
            ],
            'tourist_spots' => [
                (string) ($record->name ?? 'Unavailable'),
                (string) ($record->category ?? 'Unavailable'),
                (string) ($record->address ?? 'Unavailable'),
                $this->isActive($record->is_active ?? false) ? 'Active' : 'Inactive',
            ],
            'incident_reports' => [
                (string) ($record->incident_type_name ?? 'Unmapped incident type'),
                (string) ($record->status ?? 'Unavailable'),
                $this->formatReportTimestamp($record->created_at ?? null),
                $this->formatReportTimestamp($record->reviewed_at ?? null),
            ],
            'crime_records' => [
                (string) ($record->crime_type_name ?? 'Unmapped crime type'),
                (string) ($record->severity ?? 'Unavailable'),
                (string) ($record->zone_name ?? 'Unassigned'),
                (string) ($record->crime_count ?? '0'),
                $this->formatCrimeDate($record->crime_date ?? null),
                (string) ($record->source ?? 'Unavailable'),
            ],
            'safety_alerts' => [
                (string) ($record->title ?? 'Unavailable'),
                (string) ($record->alert_level ?? 'Unavailable'),
                $this->effectiveAlertStatus($record, $reportNow),
                $this->formatReportTimestamp($record->created_at ?? null),
            ],
            default => array_map(
                fn ($column) => $this->formatReportValue($column, $record->{$column} ?? null),
                $this->categories()[$category]['columns']
            ),
        };
    }

    private function prepareReport(Request $request, bool $paginate = false): array
    {
        $categories = $this->categories();

        $validated = $request->validate([
            'category' => [
                'nullable',
                Rule::in(array_keys($categories)),
            ],
            'period' => [
                'nullable',
                Rule::in([
                    '7_days',
                    '30_days',
                    'quarterly',
                    'annual',
                    'custom',
                ]),
            ],
            'start_date' => [
                'nullable',
                'date_format:Y-m-d',
            ],
            'end_date' => [
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:start_date',
            ],
            'visualization' => [
                'nullable',
                'boolean',
            ],
        ]);

        $category = $validated['category']
            ?? 'incident_reports';

        $period = $validated['period']
            ?? '30_days';

        $startDate = $validated['start_date']
            ?? null;

        $endDate = $validated['end_date']
            ?? null;

        $hasFilters = $request->hasAny([
            'category',
            'period',
            'start_date',
            'end_date',
        ]);

        $visualization = $hasFilters
            ? $request->boolean('visualization')
            : true;

        if (($startDate === null) !== ($endDate === null)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'start_date' =>
                    'Enter both a start date and an end date for a custom range.',
            ]);
        }

        // All report periods are interpreted using
        // Philippine calendar dates.
        $today = Carbon::today(self::REPORT_TIMEZONE);

        if ($period === 'custom' && ($startDate === null || $endDate === null)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'start_date' => 'Enter both a start date and an end date for a custom range.',
            ]);
        }

        if ($startDate !== null && $endDate !== null) {
            $from = Carbon::parse(
                $startDate,
                self::REPORT_TIMEZONE
            )->startOfDay();

            $to = Carbon::parse(
                $endDate,
                self::REPORT_TIMEZONE
            )->endOfDay();

            $periodLabel = 'Custom Date Range';
        } else {
            $to = $today->copy()->endOfDay();

            $from = match ($period) {
                '7_days' => $today->copy()
                    ->subDays(6)
                    ->startOfDay(),

                '30_days' => $today->copy()
                    ->subDays(29)
                    ->startOfDay(),

                'quarterly' => $today->copy()
                    ->firstOfQuarter()
                    ->startOfDay(),

                'annual' => $today->copy()
                    ->startOfYear()
                    ->startOfDay(),

                'custom' => $today->copy()->startOfDay(),
            };

            $periodLabel = match ($period) {
                '7_days' => 'Past 7 Days',
                '30_days' => 'Past 30 Days',
                'quarterly' => 'Current Quarter to Date',
                'annual' => 'Current Year to Date',
                'custom' => 'Custom Date Range',
            };
        }

        $config = $categories[$category];
        $dateColumn = $this->qualifiedDateColumn($category, $config);
        $orderColumn = $category === 'tourist_spots'
            ? 'tourist_spots.name'
            : $dateColumn;
        $orderDirection = $category === 'tourist_spots'
            ? 'asc'
            : 'desc';

        /*
         * Crime dates are calendar dates.
         * They should not be timezone-shifted.
         *
         * Other categories use UTC timestamp
         * boundaries corresponding to the
         * selected Philippine calendar dates.
         */
        if ($category === 'crime_records') {
            $query = DB::table($config['table'])
                ->whereBetween($dateColumn, [
                    $from->format('Y-m-d'),
                    $to->format('Y-m-d'),
                ]);
        } else {
            $utcFrom = $from->copy()
                ->setTimezone(self::DATABASE_TIMEZONE)
                ->format('Y-m-d H:i:sP');

            $utcTo = $to->copy()
                ->setTimezone(self::DATABASE_TIMEZONE)
                ->format('Y-m-d H:i:sP');

            $query = DB::table($config['table'])
                ->whereBetween($dateColumn, [
                    $utcFrom,
                    $utcTo,
                ]);
        }

        if ($category === 'tourist_accounts') {
            $query->where('role', 'tourist');
        }

        if ($category === 'incident_reports') {
            $query->leftJoin('incident_types as it', 'it.type_id', '=', 'incidents.type_id');
        }

        if ($category === 'crime_records') {
            $query->leftJoin('incident_types as it', 'it.type_id', '=', 'crime_data.type_id')
                ->leftJoin('geofence_zones as gz', 'gz.zone_id', '=', 'crime_data.zone_id');
        }

        $selectColumns = $category === 'safety_alerts'
            ? ['title', 'alert_level', 'is_active', 'created_at', 'starts_at', 'ends_at']
            : $config['columns'];

        if ($category === 'incident_reports') {
            $selectColumns = [
                'incidents.status',
                'incidents.created_at',
                'incidents.reviewed_at',
                'it.incident_name as incident_type_name',
            ];
        }

        if ($category === 'crime_records') {
            $selectColumns = [
                'crime_data.severity',
                'crime_data.crime_count',
                'crime_data.crime_date',
                'crime_data.source',
                'it.incident_name as crime_type_name',
                'gz.zone_name',
            ];
        }

        $summaryRecords = $query
            ->select($selectColumns)
            ->orderBy($orderColumn, $orderDirection)
            ->get();

        $page = max(1, (int) $request->input('page', 1));
        $crimeRows = $category === 'crime_records'
            ? $this->buildCrimeRows($summaryRecords)
            : [];
        $recordCount = $category === 'crime_records'
            ? count($crimeRows)
            : $summaryRecords->count();

        if ($category === 'crime_records') {
            $records = collect($paginate
                ? array_slice($crimeRows, ($page - 1) * 10, 10)
                : $crimeRows);
        } else {
            $records = $paginate
                ? $query
                    ->select($selectColumns)
                    ->orderBy($orderColumn, $orderDirection)
                    ->forPage($page, 10)
                    ->get()
                : $summaryRecords;
        }

        /*
         * All formatted rows are shared by:
         * - Browser preview
         * - PDF export
         * - Excel export
         */
        $reportNow = now()->utc();

        $rows = $category === 'crime_records'
            ? $records->map(fn ($record) => [
                $record['classification'],
                $record['total'],
                number_format($record['percentage'], 2) . '%',
            ])->all()
            : $records
                ->map(fn ($record) => $this->formatReportRow($record, $category, $reportNow))
                ->all();

        $summary = $this->buildSummary(
            $category,
            $summaryRecords,
            $reportNow
        );
        $visualizationData = $this->buildVisualization(
            $category,
            $summary,
            $crimeRows
        );
        $coverageNote = $category === 'crime_records'
            ? $this->historicalCrimeCoverageNote($to, $summaryRecords->isNotEmpty())
            : null;

        return [
            'reportCategories' => collect($categories)
                ->map(fn ($item) => [
                    'title' => $item['title'],
                    'description' => $item['description'],
                ])
                ->all(),

            'selectedCategory' => $category,
            'selectedTitle' => $config['title'],

            'period' => $period,
            'periodLabel' => $periodLabel,

            'startDate' => $startDate,
            'endDate' => $endDate,

            'fromDisplay' => $from->format('M d, Y'),
            'toDisplay' => $to->format('M d, Y'),

            'reportTimezone' => self::REPORT_TIMEZONE,
            'generatedAt' => now(self::REPORT_TIMEZONE)->format('M d, Y h:i A') . ' PHT',
            'generatedBy' => $this->administratorDisplayName(),

            'visualization' => $visualization,
            'visualizationTitle' => $visualizationData['title'],
            'visualizationMode' => $visualizationData['mode'],
            'visualizationItems' => $visualizationData['items'],
            'visualizationTotal' => $visualizationData['total'],
            'visualizationCenterLabel' => $visualizationData['centerLabel'],

            'summary' => $summary,

            'headers' => $config['headers'],
            'rows' => $rows,

            'recordCount' => $recordCount,
            'page' => $page,
            'perPage' => 10,
            'totalPages' => max(1, (int) ceil($recordCount / 10)),
            'reportUnavailable' => false,
            'exportRecords' => $category === 'crime_records'
                ? []
                : $summaryRecords->all(),
            'aggregatedRows' => $crimeRows,
            'coverageNote' => $coverageNote,
            'coverageUnverified' => $category === 'crime_records'
                && $coverageNote !== null
                && $recordCount === 0,
        ];
    }

    private function buildSummary(
        string $category,
        $records,
        ?Carbon $reportNow = null
    ): array {
        $total = $records->count();

        $metric = fn ($label, $value) => [
            'label' => $label,
            'value' => (int) $value,
        ];

        return match ($category) {
            'tourist_accounts' => array_merge(
                [$metric('Total Tourist Accounts', $total)],
                $this->statusMetrics(
                    $records->map(fn ($r) => $this->isActive($r->is_active) ? 'Active' : 'Inactive')->all(),
                    ['Active', 'Inactive']
                )
            ),
            'tourist_spots' => array_merge(
                [$metric('Total Tourist Spots Added', $total)],
                $this->statusMetrics(
                    $records->map(fn ($r) => $this->isActive($r->is_active) ? 'Active' : 'Inactive')->all(),
                    ['Active', 'Inactive']
                )
            ),
            'incident_reports' => array_merge(
                [$metric('Total Incident Reports', $total)],
                $this->statusMetrics(
                    $records->map(fn ($r) => trim((string) ($r->status ?? 'Unavailable')) ?: 'Unavailable')->all(),
                    ['Pending', 'Approved', 'Rejected']
                )
            ),
            'crime_records' => [
                $metric('Total Crime Records', $total),
                $metric('Crime Classifications', $records->map(fn ($r) => $this->crimeClassification($r))->unique()->count()),
                $metric('Geographic Areas', $records->map(fn ($r) => trim((string) ($r->zone_name ?? '')) ?: 'Unassigned')->unique()->count()),
            ],
            'safety_alerts' => array_merge(
                [$metric('Total Safety Alerts', $total)],
                $this->statusMetrics(
                    $records->map(fn ($r) => $this->effectiveAlertStatus($r, $reportNow ?? now()->utc()))->all(),
                    ['Active', 'Scheduled', 'Expired', 'Inactive']
                )
            ),
            'trip_history' => array_merge(
                [$metric('Total Trips Started', $total)],
                $this->statusMetrics(
                    $records->map(fn ($r) => trim((string) ($r->status ?? 'Unavailable')) ?: 'Unavailable')->all(),
                    ['Completed']
                )
            ),
        };
    }

    private function statusMetrics(array $statuses, array $preferred): array
    {
        $counts = collect($statuses)->countBy();
        $labels = array_values(array_unique(array_merge(
            $preferred,
            $counts->keys()->sort()->values()->all()
        )));

        return array_map(
            fn ($label) => [
                'label' => $label,
                'value' => (int) $counts->get($label, 0),
            ],
            $labels
        );
    }

    private function crimeClassification(object $record): string
    {
        return trim((string) ($record->crime_type_name ?? '')) ?: 'Unclassified';
    }

    private function buildCrimeRows($records): array
    {
        $total = $records->count();

        return $records
            ->groupBy(fn ($record) => $this->crimeClassification($record))
            ->map(fn ($group, $classification) => [
                'classification' => $classification,
                'total' => $group->count(),
                'percentage' => $total > 0 ? ($group->count() / $total) * 100 : 0,
            ])
            ->sort(function ($left, $right) {
                return $right['total'] <=> $left['total']
                    ?: strcasecmp($left['classification'], $right['classification']);
            })
            ->values()
            ->all();
    }

    private function buildVisualization(string $category, array $summary, array $crimeRows): array
    {
        if ($category === 'crime_records') {
            return [
                'title' => 'Crime Classification Distribution',
                'mode' => 'bars',
                'total' => (int) ($summary[0]['value'] ?? 0),
                'centerLabel' => 'Total Records',
                'items' => array_map(fn ($row) => [
                    'label' => $row['classification'],
                    'value' => $row['total'],
                    'percentage' => $row['percentage'],
                ], $crimeRows),
            ];
        }

        $items = array_slice($summary, 1);
        $title = match ($category) {
            'tourist_accounts' => 'Account Status Distribution',
            'tourist_spots' => 'Tourist Spot Status Distribution',
            'incident_reports' => 'Incident Status Distribution',
            'safety_alerts' => 'Alert Status Distribution',
            'trip_history' => 'Trip Status Distribution',
            default => 'Report Visualization',
        };

        $total = (int) ($summary[0]['value'] ?? 0);

        return [
            'title' => $title,
            'mode' => 'donut',
            'total' => $total,
            'centerLabel' => match ($category) {
                'tourist_accounts' => 'Total Accounts',
                'tourist_spots' => 'Total Spots',
                'incident_reports' => 'Total Reports',
                'safety_alerts' => 'Total Alerts',
                'trip_history' => 'Total Trips',
                default => 'Total Reports',
            },
            'items' => array_map(fn ($item) => [
                'label' => $item['label'],
                'value' => (int) $item['value'],
                'percentage' => $total > 0 ? ((int) $item['value'] / $total) * 100 : 0,
            ], $items),
        ];
    }

    private function historicalCrimeCoverageNote(Carbon $to, bool $hasRecords): ?string
    {
        try {
            $cutoff = app(DatasetManagementService::class)->latestContiguousEligibleCutoff();
        } catch (\Throwable) {
            $cutoff = null;
        }

        if ($cutoff !== null && Carbon::parse($cutoff, self::REPORT_TIMEZONE)->endOfDay()->gte($to)) {
            return null;
        }

        return $hasRecords
            ? 'Available historical records are shown; verified complete reporting coverage for this period is unavailable.'
            : 'No matching records were found, and verified complete reporting coverage for this period is unavailable.';
    }

    private function summaryColor(string $label): string
    {
        return match (strtolower($label)) {
            'pending' => 'D89B18',
            'approved', 'active', 'completed' => '198B46',
            'rejected', 'expired' => 'C94A4A',
            default => '25824D',
        };
    }

    private function excelDateForCell(
        string $category,
        ?object $record,
        int $columnIndex
    ): ?float {
        if ($record === null) {
            return null;
        }

        $column = match ($category) {
            'tourist_accounts' => $columnIndex === 2 ? 'created_at' : null,
            'incident_reports' => match ($columnIndex) {
                2 => 'created_at',
                3 => 'reviewed_at',
                default => null,
            },
            'safety_alerts' => $columnIndex === 3 ? 'created_at' : null,
            'trip_history' => match ($columnIndex) {
                0 => 'started_at',
                1 => 'completed_at',
                default => null,
            },
            default => null,
        };

        $value = $column === null ? null : ($record->{$column} ?? null);

        if ($value === null || $value === '') {
            return null;
        }

        try {
            return ExcelDate::PHPToExcel(
                Carbon::parse((string) $value, self::DATABASE_TIMEZONE)
                    ->setTimezone(self::REPORT_TIMEZONE)
                    ->toDateTime()
            );
        } catch (\Throwable) {
            return null;
        }
    }

    public function index(Request $request)
    {
        if (!$this->authorized()) {
            return redirect()->route('admin.login');
        }

        try {
            $report = $this->prepareReport($request, true);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            Log::error('CityPulse report operation failed', [
                'operation' => 'preview',
                'category' => $request->input('category'),
                'exception' => get_class($exception),
                'message' => $exception->getMessage(),
            ]);

            return view(
                'admin.reports.index',
                $this->unavailableReportData($request)
            );
        }

        $report['previewRows'] = $report['rows'];

        return view(
            'admin.reports.index',
            $report
        );
    }

    public function print(Request $request)
    {
        if (!$this->authorized()) {
            return redirect()->route('admin.login');
        }

        try {
            $report = $this->prepareReport($request);
            $report['generatedBy'] = $this->administratorDisplayName();

            return view('admin.reports.print', $report);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            return $this->reportUnavailable($exception, 'print');
        }
    }

    public function exportPdf(Request $request)
    {
        if (!$this->authorized()) {
            return redirect()->route('admin.login');
        }

        try {
            $report = $this->prepareReport($request);

        $filename = 'citypulse-' .
            Str::slug($report['selectedTitle']) .
            '-' .
            now(self::REPORT_TIMEZONE)->format('Ymd-His') .
            '.pdf';

            $pdf = Pdf::loadView(
                'admin.reports.pdf',
                $report
            )->setPaper(
                'a4',
                in_array($report['selectedCategory'], ['crime_records', 'tourist_spots'], true)
                    ? 'landscape'
                    : 'portrait'
            );

            $pdf->getDomPDF()->render();
            $canvas = $pdf->getDomPDF()->getCanvas();
            $font = $pdf->getDomPDF()->getFontMetrics()->getFont('DejaVu Sans');
            $footerY = $canvas->get_height() - 24;
            $canvas->page_text(
                40,
                $footerY,
                'CityPulse | For Administrative Use',
                $font,
                7,
                [0.46, 0.52, 0.48]
            );
            $canvas->page_text(
                $canvas->get_width() - 92,
                $footerY,
                'Page {PAGE_NUM} of {PAGE_COUNT}',
                $font,
                7,
                [0.46, 0.52, 0.48]
            );

            return response($pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            ]);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            return $this->exportUnavailable($exception, 'PDF');
        }
    }

    public function exportExcel(Request $request)
    {
        if (!$this->authorized()) {
            return redirect()->route('admin.login');
        }

        try {
            $report = $this->prepareReport($request);

        $spreadsheet = new Spreadsheet();

        /*
         * SHEET 1: REPORT SUMMARY
         */
        $summarySheet = $spreadsheet->getActiveSheet();
        $summarySheet->setTitle('Report Summary');

        $summarySheet->setCellValue(
            'A1',
            'CITYPULSE'
        );

        $summarySheet->setCellValue(
            'A2',
            $report['selectedTitle']
        );

        $summarySheet->setCellValue(
            'A3',
            'Reporting Period'
        );

        $summarySheet->setCellValue(
            'B3',
            $report['fromDisplay'] .
            ' - ' .
            $report['toDisplay']
        );

        $summarySheet->setCellValue(
            'A4',
            'Timezone'
        );

        $summarySheet->setCellValue(
            'B4',
            'Philippine Standard Time (UTC+8)'
        );

        $summarySheet->setCellValue(
            'A5',
            'Metric'
        );

        $summarySheet->setCellValue(
            'B5',
            'Value'
        );

        $rowNumber = 6;

        foreach ($report['summary'] as $item) {
            $summarySheet->setCellValue(
                'A' . $rowNumber,
                $item['label']
            );

            $summarySheet->setCellValue(
                'B' . $rowNumber,
                $report['coverageUnverified'] ? 'Unavailable' : $item['value']
            );

            $rowNumber++;
        }

        $summarySheet->getStyle('A1:B2')
            ->getFont()
            ->setBold(true);

        $summarySheet->getStyle('A5:B5')
            ->getFont()
            ->setBold(true);

        $summarySheet->getStyle('A5:B5')
            ->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()
            ->setRGB('DDECE2');

        $summarySheet->getColumnDimension('A')
            ->setWidth(35);

        $summarySheet->getColumnDimension('B')
            ->setWidth(42);

        /*
         * Optional visual summary
         */
        if ($report['visualization'] && !$report['coverageUnverified']) {
            $visualSummary = $report['selectedCategory'] === 'crime_records'
                ? array_map(fn ($row) => [
                    'label' => $row['classification'],
                    'value' => $row['total'],
                    'percentage' => $row['percentage'] / 100,
                ], $report['aggregatedRows'])
                : $report['summary'];

            if ($report['selectedCategory'] === 'incident_reports') {
                $visualSummary = array_values(array_filter(
                    $visualSummary,
                    fn ($item) => $item['label'] !== 'Total Incident Reports'
                ));
            }

            $rowNumber += 2;

            $summarySheet->setCellValue(
                'A' . $rowNumber,
                $report['selectedCategory'] === 'incident_reports'
                    ? 'Status Distribution'
                    : ($report['selectedCategory'] === 'crime_records'
                        ? 'Crime Classification Distribution'
                        : 'Visual Summary')
            );

            $summarySheet->getStyle(
                'A' . $rowNumber
            )->getFont()->setBold(true);

            $rowNumber++;

            if (in_array($report['selectedCategory'], ['incident_reports', 'crime_records'], true)) {
                $summarySheet->fromArray(
                    $report['selectedCategory'] === 'incident_reports'
                        ? ['Status', 'Count', 'Percentage', 'Distribution']
                        : ['Crime Classification', 'Total Records', 'Percentage', 'Distribution'],
                    null,
                    'A' . $rowNumber
                );
                $summarySheet->getStyle('A' . $rowNumber . ':D' . $rowNumber)
                    ->getFont()
                    ->setBold(true);
                $summarySheet->getStyle('A' . $rowNumber . ':D' . $rowNumber)
                    ->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()
                    ->setRGB('DDECE2');
                $rowNumber++;

                $incidentTotalItem = collect($report['summary'])
                    ->firstWhere('label', 'Total Incident Reports');
                $incidentTotal = (int) data_get($incidentTotalItem, 'value', 0);

                foreach ($visualSummary as $item) {
                    $percentage = $report['selectedCategory'] === 'incident_reports'
                        ? ($incidentTotal > 0 ? ((int) $item['value'] / $incidentTotal) : 0)
                        : (float) $item['percentage'];

                    $summarySheet->setCellValue('A' . $rowNumber, $item['label']);
                    $summarySheet->setCellValue('B' . $rowNumber, (int) $item['value']);
                    $summarySheet->setCellValue('C' . $rowNumber, $percentage);
                    $summarySheet->setCellValue('D' . $rowNumber, $percentage);
                    $summarySheet->getStyle('C' . $rowNumber . ':D' . $rowNumber)
                        ->getNumberFormat()
                        ->setFormatCode('0.00%');

                    $dataBar = new ConditionalDataBar();
                    $dataBar->setShowValue(true)
                        ->setColor($this->summaryColor($item['label']))
                        ->setMinimumConditionalFormatValueObject(
                            new ConditionalFormatValueObject('num', 0)
                        )
                        ->setMaximumConditionalFormatValueObject(
                            new ConditionalFormatValueObject('num', 1)
                        );
                    $rule = new Conditional();
                    $rule->setConditionType(Conditional::CONDITION_DATABAR)
                        ->setDataBar($dataBar);
                    $summarySheet->getStyle('D' . $rowNumber)
                        ->setConditionalStyles([$rule]);

                    $rowNumber++;
                }

                $summarySheet->getColumnDimension('A')->setWidth(35);
                $summarySheet->getColumnDimension('B')->setWidth(14);
                $summarySheet->getColumnDimension('C')->setWidth(15);
                $summarySheet->getColumnDimension('D')->setWidth(24);
            } else {
                $maximum = max(
                    1,
                    ...array_column(
                        $visualSummary,
                        'value'
                    )
                );

                foreach ($visualSummary as $item) {
                    $length = $item['value'] === 0
                        ? 0
                        : max(
                            1,
                            (int) round(
                                ($item['value'] / $maximum) * 25
                            )
                        );

                    $summarySheet->setCellValue(
                        'A' . $rowNumber,
                        $item['label']
                    );

                    $summarySheet->setCellValue('B' . $rowNumber, $length > 0 ? str_repeat('|', $length) : '');
                    $summarySheet->getStyle('B' . $rowNumber)
                        ->getFont()
                        ->getColor()
                        ->setRGB($this->summaryColor($item['label']));

                    $rowNumber++;
                }
            }
        }

        /*
         * SHEET 2: REPORT DETAILS
         */
        $detailSheet = $spreadsheet->createSheet();
        $detailSheet->setTitle('Report Details');

        $detailSheet->fromArray(
            $report['headers'],
            null,
            'A1'
        );

        /*
         * Export database values as explicit strings.
         * This also prevents user-supplied values
         * from being interpreted as Excel formulas.
         */
        $exportRows = $report['selectedCategory'] === 'crime_records'
            ? array_map(fn ($row) => [
                $row['classification'],
                (int) $row['total'],
                ((float) $row['percentage']) / 100,
            ], $report['aggregatedRows'])
            : $report['rows'];

        if ($exportRows) {
            foreach ($exportRows as $rowIndex => $values) {
                foreach ($values as $columnIndex => $value) {
                    $cell = Coordinate::stringFromColumnIndex(
                        $columnIndex + 1
                    ) . ($rowIndex + 2);

                    if ($report['selectedCategory'] === 'crime_records') {
                        $detailSheet->setCellValue($cell, $value);

                        if ($columnIndex === 2) {
                            $detailSheet->getStyle($cell)
                                ->getNumberFormat()
                                ->setFormatCode('0.00%');
                        }

                        continue;
                    }

                    $rawRecord = $report['exportRecords'][$rowIndex] ?? null;
                    $excelDate = $this->excelDateForCell(
                        $report['selectedCategory'],
                        $rawRecord,
                        $columnIndex
                    );

                    if ($excelDate !== null) {
                        $detailSheet->setCellValue($cell, $excelDate);
                        $detailSheet->getStyle($cell)
                            ->getNumberFormat()
                            ->setFormatCode('mmm d, yyyy h:mm AM/PM');
                    } elseif ($value === '—') {
                        $detailSheet->setCellValue($cell, null);
                    } else {
                        $detailSheet->setCellValueExplicit(
                            $cell,
                            (string) $value,
                            DataType::TYPE_STRING
                        );
                    }
                }
            }
        }

        $lastColumn = $detailSheet->getHighestColumn();

        $detailSheet->getStyle(
            'A1:' . $lastColumn . '1'
        )
            ->getFont()
            ->setBold(true);

        $detailSheet->getStyle(
            'A1:' . $lastColumn . '1'
        )
            ->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()
            ->setRGB('DDECE2');

        $detailSheet->freezePane('A2');

        $detailSheet->setAutoFilter(
            'A1:' .
            $lastColumn .
            max(2, $detailSheet->getHighestRow())
        );

        $columnCount = count($report['headers']);

        for ($columnIndex = 1; $columnIndex <= $columnCount; $columnIndex++) {
            $column = Coordinate::stringFromColumnIndex(
                $columnIndex
            );

            $detailSheet->getColumnDimension($column)
                ->setAutoSize(true);
        }

        $spreadsheet->setActiveSheetIndex(0);

        $filename = 'citypulse-' .
            Str::slug($report['selectedTitle']) .
            '-' .
            now(self::REPORT_TIMEZONE)->format('Ymd-His') .
            '.xlsx';

            $stream = fopen('php://temp', 'w+b');
            $writer = new Xlsx($spreadsheet);
            $writer->save($stream);
            rewind($stream);
            $xlsx = stream_get_contents($stream);
            fclose($stream);
            $spreadsheet->disconnectWorksheets();

            return response()->streamDownload(
                function () use ($xlsx) {
                    echo $xlsx;
                },
                $filename,
                [
                    'Content-Type' =>
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]
            );
        } catch (\Illuminate\Validation\ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            return $this->exportUnavailable($exception, 'XLSX');
        }
    }

    private function reportUnavailable(\Throwable $exception, string $operation)
    {
        Log::error('CityPulse report operation failed', [
            'operation' => $operation,
            'category' => request()->input('category'),
            'exception' => get_class($exception),
        ]);

        return response()->view(
            'admin.reports.unavailable',
            ['operation' => $operation],
            503
        );
    }

    private function unavailableReportData(Request $request): array
    {
        $categories = $this->categories();
        $category = array_key_exists($request->input('category'), $categories)
            ? $request->input('category')
            : 'incident_reports';
        $period = (string) $request->input('period', '30_days');

        return [
            'reportCategories' => collect($categories)->map(fn ($item) => [
                'title' => $item['title'],
                'description' => $item['description'],
            ])->all(),
            'selectedCategory' => $category,
            'selectedTitle' => $categories[$category]['title'],
            'period' => $period,
            'periodLabel' => $period === 'custom' ? 'Custom Date Range' : 'Selected Reporting Period',
            'startDate' => $request->input('start_date'),
            'endDate' => $request->input('end_date'),
            'fromDisplay' => 'Unavailable',
            'toDisplay' => 'Unavailable',
            'reportTimezone' => self::REPORT_TIMEZONE,
            'generatedAt' => now(self::REPORT_TIMEZONE)->format('M d, Y h:i A') . ' PHT',
            'generatedBy' => $this->administratorDisplayName(),
            'visualization' => $request->boolean('visualization', true),
            'summary' => [],
            'headers' => $categories[$category]['headers'],
            'rows' => [],
            'previewRows' => [],
            'recordCount' => null,
            'page' => 1,
            'perPage' => 10,
            'totalPages' => 1,
            'reportUnavailable' => true,
        ];
    }

    private function exportUnavailable(\Throwable $exception, string $format)
    {
        Log::error('CityPulse report export failed', [
            'format' => $format,
            'category' => request()->input('category'),
            'exception' => get_class($exception),
        ]);

        return response()->json([
            'message' => "Unable to generate the {$format} report right now.",
        ], 503);
    }
}

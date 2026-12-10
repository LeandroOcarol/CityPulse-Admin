<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class HistoricalTimeframeResolutionService
{
    public const PERIODS = ['all', 'latest_complete_month', 'last_3_complete_months', 'last_6_complete_months'];

    public function __construct(private readonly DatasetManagementService $datasets) {}

    public function resolve(?string $period = null): array
    {
        $period = $period ?: 'all';
        if (!in_array($period, self::PERIODS, true)) throw new RuntimeException('Unsupported historical timeframe.');
        $connection = (string) config('dataset_management.metadata_connection') ?: config('database.default');
        $cutoff = $this->datasets->latestContiguousEligibleCutoff();
        if ($cutoff === null) {
            return ['available' => false, 'period' => $period, 'source_mode' => 'operational', 'availability_status' => 'incomplete_reporting', 'reason' => 'Verified operational reporting coverage is unavailable.'];
        }
        $end = CarbonImmutable::parse($cutoff, 'Asia/Manila')->endOfMonth();
        $baselines = Schema::connection($connection)->hasTable('historical_coverage_baselines')
            ? DB::connection($connection)->table('historical_coverage_baselines')->where('coverage_type', 'operational')->where('verified', true)->get()
            : collect();
        $baseline = $baselines->first();
        if ($baselines->count() > 1) {
            $active = Schema::connection($connection)->hasColumn('historical_coverage_baselines', 'is_active')
                ? $baselines->filter(fn ($row) => (bool) ($row->is_active ?? false)) : collect();
            if ($active->count() !== 1) return ['available' => false, 'period' => $period, 'source_mode' => 'operational', 'availability_status' => 'ambiguous_baseline', 'reason' => 'Multiple verified operational baselines exist without one explicit active selection.'];
            $baseline = $active->first();
        }
        if ($baseline === null) return ['available' => false, 'period' => $period, 'source_mode' => 'operational', 'availability_status' => 'missing_baseline', 'reason' => 'No verified operational baseline is registered.'];
        $startDate = CarbonImmutable::createFromFormat('!Y-m-d', (string) $baseline->coverage_start, 'Asia/Manila');
        $endDate = CarbonImmutable::createFromFormat('!Y-m-d', (string) $baseline->coverage_end, 'Asia/Manila');
        if ($startDate === false || $endDate === false || $startDate->format('Y-m-d') !== (string) $baseline->coverage_start || $endDate->format('Y-m-d') !== (string) $baseline->coverage_end || !$startDate->isStartOfMonth() || !$endDate->isLastOfMonth() || $endDate->lt($startDate)) return ['available' => false, 'period' => $period, 'source_mode' => 'operational', 'availability_status' => 'invalid_baseline_dates', 'reason' => 'The operational baseline must use complete, valid calendar months.'];
        $start = $startDate->startOfMonth();
        if ($period === 'latest_complete_month') $start = $end->startOfMonth();
        if ($period === 'last_3_complete_months') $start = $end->subMonths(2)->startOfMonth();
        if ($period === 'last_6_complete_months') $start = $end->subMonths(5)->startOfMonth();
        if ($start->lt($startDate->startOfMonth())) return ['available' => false, 'period' => $period, 'source_mode' => 'operational', 'availability_status' => 'insufficient_coverage', 'reason' => 'The requested consecutive timeframe exceeds verified historical coverage.'];
        return ['available' => true, 'period' => $period, 'resolved_start' => $start->toDateString(), 'resolved_end' => $end->toDateString(), 'latest_eligible_cutoff' => $end->toDateString(), 'source_mode' => 'operational', 'coverage_status' => 'complete', 'spatial_coverage_status' => 'requires_coordinate_records', 'availability_status' => 'available', 'missing_periods' => []];
    }
}

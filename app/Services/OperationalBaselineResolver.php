<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Resolves one evidence-backed operational baseline for all forecast inputs. */
class OperationalBaselineResolver
{
    public function resolve(?string $connection = null): object
    {
        $connection ??= (string) config('dataset_management.metadata_connection') ?: (string) config('database.default');
        if (!Schema::connection($connection)->hasTable('historical_coverage_baselines')) throw new RuntimeException('The operational baseline table is unavailable.');

        $rows = DB::connection($connection)->table('historical_coverage_baselines')
            ->where('coverage_type', 'operational')->where('verified', true)->get();
        if ($rows->isEmpty()) throw new RuntimeException('No verified operational historical baseline is registered.');
        if ($rows->count() > 1 || (Schema::connection($connection)->hasColumn('historical_coverage_baselines', 'is_active') && (bool) ($rows->first()->is_active ?? false) === false)) {
            if (!Schema::connection($connection)->hasColumn('historical_coverage_baselines', 'is_active')) throw new RuntimeException('Multiple verified operational baselines exist without an active selection.');
            $rows = $rows->filter(static fn ($row): bool => (bool) ($row->is_active ?? false));
            if ($rows->count() !== 1) throw new RuntimeException('Multiple verified operational baselines exist without exactly one active selection.');
        }
        $baseline = $rows->first();
        $start = $this->monthBoundary($baseline->coverage_start, true);
        $end = $this->monthBoundary($baseline->coverage_end, false);
        if ($end->lt($start) || $end->gte(CarbonImmutable::now('Asia/Manila')->startOfMonth())) throw new RuntimeException('The operational baseline must end before the current incomplete month.');
        foreach (['baseline_key','evidence_reference','verified_by','verified_at','feature_methodology_version','geographic_mapping_fingerprint','classification_mapping_fingerprint','feature_dataset_fingerprint'] as $field) {
            if (trim((string) ($baseline->{$field} ?? '')) === '') throw new RuntimeException('The operational baseline lacks required verification evidence: '.$field.'.');
        }
        if (!$this->verifyArtifacts($baseline)) throw new RuntimeException('The registered operational baseline artifacts are missing, modified, or incompatible.');
        return $baseline;
    }

    public function assertCutoff(string $cutoff, object $baseline, ?string $connection = null): string
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $cutoff, 'Asia/Manila');
        if ($date === false || $date->format('Y-m-d') !== $cutoff || !$date->isLastOfMonth()) throw new RuntimeException('Historical cutoff must be the last day of a calendar month.');
        $end = $this->monthBoundary($baseline->coverage_end, false);
        if ($date->lt($end)) throw new RuntimeException('The requested cutoff precedes the verified operational baseline.');
        $connection ??= (string) config('dataset_management.metadata_connection') ?: (string) config('database.default');
        $service = app(DatasetManagementService::class);
        $eligible = $service->latestContiguousEligibleCutoff();
        if ($eligible === null || $date->gt(CarbonImmutable::parse($eligible, 'Asia/Manila'))) throw new RuntimeException('The requested cutoff exceeds the authoritative contiguous eligible reporting cutoff.');
        return $date->toDateString();
    }

    private function monthBoundary(mixed $value, bool $start): CarbonImmutable
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', (string) $value, 'Asia/Manila');
        if ($date === false || $date->format('Y-m-d') !== (string) $value || ($start ? !$date->isStartOfMonth() : !$date->isLastOfMonth())) throw new RuntimeException('The operational baseline must use valid complete calendar-month boundaries.');
        return $date;
    }

    private function verifyArtifacts(object $baseline): bool
    {
        $path = (string) ($baseline->baseline_artifact_path ?? '');
        $expected = strtolower((string) ($baseline->baseline_artifact_sha256 ?? ''));
        $root = realpath(storage_path('app/private/predictive-analytics'));
        if ($path === '' || $root === false || !preg_match('/^[0-9a-f]{64}$/', $expected)) return false;
        $resolved = realpath(str_starts_with($path, $root) ? $path : $root.DIRECTORY_SEPARATOR.ltrim($path, '/\\'));
        return $resolved !== false && is_file($resolved) && is_readable($resolved) && str_starts_with($resolved, rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR) && hash_equals($expected, strtolower((string) hash_file('sha256', $resolved)));
    }
}

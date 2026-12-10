<?php

namespace Tests\Unit;

use App\Services\HistoricalDatasetProcessingService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class HistoricalDatasetProcessingServiceTest extends TestCase
{
    public function test_raw_csv_is_normalized_with_months_and_stable_keys(): void
    {
        $path = storage_path('framework/testing/'.Str::uuid().'.csv');
        File::put($path, "blotterNo,dateCommitted,barangay,crimeType\nB-001,2026-07-02,LAHUG,INDEX CRIME\nB-002,2026-11-30,ERMita,NON-INDEX CRIME\n");

        $result = app(HistoricalDatasetProcessingService::class)->process($path);

        $this->assertSame('processed', $result['status']);
        $this->assertSame(['2026-07', '2026-11'], $result['observed_months']);
        $this->assertSame('blotter:B-001', $result['rows'][0]['source_record_key']);
        $this->assertSame('ERMita', $result['rows'][1]['area']);
        $this->assertSame(0, $result['ambiguous_identity_count']);
        @unlink($path);
    }

    public function test_rows_without_source_identifier_are_marked_ambiguous(): void
    {
        $path = storage_path('framework/testing/'.Str::uuid().'.csv');
        File::put($path, "date,area,classification\n2026-07-02,LAHUG,INDEX CRIME\n");

        $result = app(HistoricalDatasetProcessingService::class)->process($path);

        $this->assertSame('processed', $result['status']);
        $this->assertTrue($result['rows'][0]['ambiguous_identity']);
        $this->assertNull($result['rows'][0]['source_record_key']);
        $this->assertSame(1, $result['ambiguous_identity_count']);
        @unlink($path);
    }

    public function test_unresolved_required_mapping_fails_closed(): void
    {
        $path = storage_path('framework/testing/'.Str::uuid().'.csv');
        File::put($path, "date,area\n2026-07-02,LAHUG\n");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('classification mapping is unresolved');
        app(HistoricalDatasetProcessingService::class)->process($path);
        @unlink($path);
    }

    public function test_ambiguous_and_relative_dates_are_not_permissively_parsed(): void
    {
        $path = storage_path('framework/testing/'.Str::uuid().'.csv');
        File::put($path, "blotterNo,date,area,classification\n0007,2026-07-08,LAHUG,INDEX CRIME\n0008,tomorrow,LAHUG,INDEX CRIME\n");

        $result = app(HistoricalDatasetProcessingService::class)->process($path);

        $this->assertSame('processing_failed', $result['status']);
        $this->assertSame(1, $result['normalized_record_count']);
        $this->assertSame(1, $result['invalid_record_count']);
        $this->assertSame('blotter:0007', $result['rows'][0]['source_record_key']);
        @unlink($path);
    }

    public function test_duplicate_required_headers_fail_closed(): void
    {
        $path = storage_path('framework/testing/'.Str::uuid().'.csv');
        File::put($path, "date,date,area,classification\n2026-07-02,2026-07-02,LAHUG,INDEX CRIME\n");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('duplicate or conflicting incident_date headers');
        app(HistoricalDatasetProcessingService::class)->process($path);
        @unlink($path);
    }

    public function test_header_only_dataset_is_rejected(): void
    {
        $path = storage_path('framework/testing/'.Str::uuid().'.csv');
        File::put($path, "date,area,classification\n");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('headers but no data rows');
        app(HistoricalDatasetProcessingService::class)->process($path);
        @unlink($path);
    }

    public function test_original_fingerprint_mismatch_is_rejected(): void
    {
        $path = storage_path('framework/testing/'.Str::uuid().'.csv');
        File::put($path, "date,area,classification\n2026-07-02,LAHUG,INDEX CRIME\n");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('fingerprint does not match');
        app(HistoricalDatasetProcessingService::class)->process($path, [], str_repeat('0', 64));
        @unlink($path);
    }
}

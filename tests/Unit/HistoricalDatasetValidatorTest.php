<?php

namespace Tests\Unit;

use App\Services\HistoricalDatasetValidator;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class HistoricalDatasetValidatorTest extends TestCase
{
    public function test_csv_validation_maps_headers_and_reports_duplicates_without_discarding_rows(): void
    {
        $path = storage_path('framework/testing/dataset-validation.csv');
        File::ensureDirectoryExists(dirname($path));
        file_put_contents($path, "dateCommitted,barangay,crimeType,blotterNo\n2026-01-01,LAHUG,INDEX CRIME,B-1\n2026-01-01,LAHUG,INDEX CRIME,B-1\n2026-01-02,BUSAY,UNKNOWN,B-2\n");

        $result = app(HistoricalDatasetValidator::class)->validate($path);

        $this->assertSame('validation_failed', $result['status']);
        $this->assertSame(3, $result['record_count']);
        $this->assertSame(1, $result['duplicate_candidate_count']);
        $this->assertSame(1, $result['repeated_blotter_group_count']);
        $this->assertSame(2, $result['geographic_area_count']);
        $this->assertNotEmpty($result['errors']);
        @unlink($path);
    }

    public function test_valid_csv_supports_variable_headers_and_observed_coverage_semantics(): void
    {
        $path = storage_path('framework/testing/dataset-validation-valid.csv');
        File::ensureDirectoryExists(dirname($path));
        file_put_contents($path, "Area,Date,Classification\nSANTO NINO,2026-01-01,NON-INDEX CRIME\nBUSAY,2026-03-04,VEHICULAR/TRAFFIC INCIDENT\n");

        $result = app(HistoricalDatasetValidator::class)->validate($path);

        $this->assertSame('ready_for_import', $result['status']);
        $this->assertSame(['SANTO NINO', 'BUSAY'], $result['geographic_areas']);
        $this->assertSame('observed_records_only', $result['coverage_semantics']);
        $this->assertSame('2026-01-01', $result['historical_start']);
        $this->assertSame('2026-03-04', $result['historical_end']);
        @unlink($path);
    }
}

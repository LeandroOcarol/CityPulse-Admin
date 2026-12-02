<?php

namespace Tests\Unit;

use App\Services\HistoricalDatasetValidator;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class HistoricalDatasetValidatorScalabilityTest extends TestCase
{
    public function test_bounded_synthetic_sizes_are_validated_without_fixed_record_assumptions(): void
    {
        $measurements = [];
        foreach ([8226, 20000, 50000, 100000] as $count) {
            $path = storage_path("framework/testing/dataset-scale-{$count}.csv");
            File::ensureDirectoryExists(dirname($path));
            $handle = fopen($path, 'wb');
            fputcsv($handle, ['dateCommitted', 'barangay', 'crimeType']);
            for ($index = 0; $index < $count; $index++) {
                fputcsv($handle, ['2026-01-01', 'AREA-'.($index % 80), 'INDEX CRIME']);
            }
            fclose($handle);

            $started = microtime(true);
            $result = app(HistoricalDatasetValidator::class)->validate($path);
            $measurements[$count] = [
                'seconds' => round(microtime(true) - $started, 3),
                'peak_memory_mb' => round(memory_get_peak_usage(true) / 1048576, 2),
            ];

            $this->assertSame('ready_for_import', $result['status']);
            $this->assertSame($count, $result['record_count']);
            @unlink($path);
        }

        fwrite(STDERR, 'Dataset validation measurements: '.json_encode($measurements).PHP_EOL);
    }
}

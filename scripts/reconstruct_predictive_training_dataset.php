<?php

declare(strict_types=1);

// The source workbook is large enough that PhpSpreadsheet needs more than the
// PHP CLI default memory limit. This only affects the preprocessing process.
ini_set('memory_limit', '512M');

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

require dirname(__DIR__) . '/vendor/autoload.php';

function parseDateValue(mixed $value): ?DateTimeImmutable
{
    if ($value === null || $value === '') {
        return null;
    }

    if (is_numeric($value)) {
        return DateTimeImmutable::createFromMutable(ExcelDate::excelToDateTimeObject((float) $value));
    }

    return new DateTimeImmutable((string) $value);
}

function shiftMonth(string $month, int $offset): string
{
    $date = new DateTimeImmutable($month . '-01');

    return $date->modify(sprintf('%+d month', $offset))->format('Y-m');
}

function emptyAggregate(): array
{
    return ['total' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];
}

function weightedScore(array $aggregate): int
{
    return ($aggregate['high'] * 3) + ($aggregate['medium'] * 2) + $aggregate['low'];
}

function riskLabel(int $weightedScore): string
{
    return $weightedScore <= 2 ? 'Low' : ($weightedScore <= 11 ? 'Medium' : 'High');
}

function classifyCrimeType(string $crimeType): string
{
    return match ($crimeType) {
        'INDEX CRIME' => 'high',
        'NON-INDEX CRIME' => 'medium',
        default => 'low',
    };
}

$options = getopt('', ['source:', 'output:', 'june-output:']);
$source = $options['source'] ?? dirname(__DIR__) . '/storage/app/private/predictive-analytics/Crime-Data-Jan-1-2025-Jun-30-20261.xlsx';
$output = $options['output'] ?? dirname(__DIR__) . '/storage/app/private/predictive-analytics/reconstruction-audit/CityPulse_random_forest_training_dataset_rebuilt.csv';
$juneOutput = $options['june-output'] ?? dirname(__DIR__) . '/storage/app/private/predictive-analytics/reconstruction-audit/June_2026_candidate_features_rebuilt.csv';

$reader = IOFactory::createReaderForFile($source);
$reader->setReadDataOnly(true);
$reader->setReadEmptyCells(false);
$reader->setLoadSheetsOnly(['Details']);
$workbook = $reader->load($source);
$sheet = $workbook->getSheetByName('Details');

if ($sheet === null) {
    throw new RuntimeException('Details worksheet was not found.');
}

$aggregates = [];
$areas = [];
$sourceRows = 0;
$duplicateRows = [];

for ($row = 4; $row <= $sheet->getHighestRow(); $row++) {
    $values = [];
    for ($column = 1; $column <= 96; $column++) {
        $coordinate = Coordinate::stringFromColumnIndex($column) . $row;
        $values[] = $sheet->getCell($coordinate)->getValue();
    }

    $sourceRows++;
    $duplicateKey = sha1(json_encode($values, JSON_THROW_ON_ERROR));
    $duplicateRows[$duplicateKey] = ($duplicateRows[$duplicateKey] ?? 0) + 1;

    $area = trim((string) $values[9]);
    $incidentDate = parseDateValue($values[14]);
    if ($area === '' || $incidentDate === null) {
        continue;
    }

    $month = $incidentDate->format('Y-m');
    $key = $area . '|' . $month;
    $severity = classifyCrimeType(trim((string) $values[22]));
    $aggregates[$key] ??= emptyAggregate();
    $aggregates[$key]['total']++;
    $aggregates[$key][$severity]++;
    $areas[$area] = true;
}

$getAggregate = static function (array $aggregates, string $area, string $month): array {
    return $aggregates[$area . '|' . $month] ?? emptyAggregate();
};

$trainingFields = [
    'barangay', 'feature_month', 'month_number', 'current_total_crimes',
    'current_high_crimes', 'current_medium_crimes', 'current_low_crimes',
    'current_weighted_score', 'rolling_3m_total_crimes',
    'rolling_3m_weighted_score', 'target_month', 'target_weighted_score',
    'target_risk_level',
];

$writeRows = static function (string $path, array $fields, array $rows): void {
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0775, true);
    }

    $handle = fopen($path, 'wb');
    fputcsv($handle, $fields, ',', '"', '\\');
    foreach ($rows as $row) {
        fputcsv($handle, $row, ',', '"', '\\');
    }
    fclose($handle);
};

$trainingRows = [];
$juneRows = [];
$sortedAreas = array_keys($areas);
sort($sortedAreas, SORT_STRING);

foreach ($sortedAreas as $area) {
    for ($monthIndex = 0; $monthIndex < 17; $monthIndex++) {
        $featureMonth = $monthIndex < 12
            ? sprintf('2025-%02d', $monthIndex + 1)
            : sprintf('2026-%02d', $monthIndex - 11);
        $current = $getAggregate($aggregates, $area, $featureMonth);
        $rollingTotal = 0;
        $rollingScore = 0;
        for ($offset = 0; $offset <= 2; $offset++) {
            $rolling = $getAggregate($aggregates, $area, shiftMonth($featureMonth, -$offset));
            $rollingTotal += $rolling['total'];
            $rollingScore += weightedScore($rolling);
        }
        $targetMonth = shiftMonth($featureMonth, 1);
        $target = $getAggregate($aggregates, $area, $targetMonth);
        $trainingRows[] = [
            $area, $featureMonth, (int) substr($featureMonth, 5, 2), $current['total'], $current['high'],
            $current['medium'], $current['low'], weightedScore($current), $rollingTotal,
            $rollingScore, $targetMonth, weightedScore($target), riskLabel(weightedScore($target)),
        ];
    }

    $featureMonth = '2026-06';
    $current = $getAggregate($aggregates, $area, $featureMonth);
    $rollingTotal = 0;
    $rollingScore = 0;
    for ($offset = 0; $offset <= 2; $offset++) {
        $rolling = $getAggregate($aggregates, $area, shiftMonth($featureMonth, -$offset));
        $rollingTotal += $rolling['total'];
        $rollingScore += weightedScore($rolling);
    }
    $juneRows[] = [
        $area, $featureMonth, 6, $current['total'], $current['high'], $current['medium'],
        $current['low'], weightedScore($current), $rollingTotal, $rollingScore,
    ];
}

$writeRows($output, $trainingFields, $trainingRows);
$writeRows($juneOutput, array_slice($trainingFields, 0, 10), $juneRows);

$duplicateExtraRows = 0;
foreach ($duplicateRows as $count) {
    if ($count > 1) {
        $duplicateExtraRows += $count - 1;
    }
}

fwrite(STDOUT, json_encode([
    'source_rows' => $sourceRows,
    'source_areas' => count($areas),
    'training_rows' => count($trainingRows),
    'june_rows' => count($juneRows),
    'duplicate_extra_rows' => $duplicateExtraRows,
    'training_output' => $output,
    'june_output' => $juneOutput,
], JSON_PRETTY_PRINT) . PHP_EOL);

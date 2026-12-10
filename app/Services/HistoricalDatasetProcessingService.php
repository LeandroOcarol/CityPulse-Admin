<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Illuminate\Support\Str;
use RuntimeException;

class HistoricalDatasetProcessingService
{
    private const ALIASES = [
        'incident_date' => ['datecommitted', 'incidentdate', 'crime_date', 'crimedate', 'date'],
        'area' => ['barangay', 'area', 'geographicarea', 'geographic_area', 'locationarea', 'location_area'],
        'classification' => ['crimetype', 'crime_type', 'classification', 'crimecategory', 'crime_category', 'reportcategory', 'report_category'],
        'blotter' => ['blotterno', 'blotter_no', 'blotternumber', 'blotter_number', 'blotter'],
    ];

    public function process(string $path, array $validation = [], ?string $expectedSha256 = null): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('The original dataset is unavailable or unreadable.');
        }
        if ($expectedSha256 !== null && !hash_equals(strtolower($expectedSha256), strtolower((string) hash_file('sha256', $path)))) {
            throw new RuntimeException('The original dataset fingerprint does not match its submission metadata.');
        }
        $rows = $this->readRows($path);
        if ($rows === []) {
            throw new RuntimeException('The dataset contains no readable rows.');
        }

        $headers = array_shift($rows);
        if ($rows === []) {
            throw new RuntimeException('The dataset contains headers but no data rows.');
        }
        $map = $this->mapHeaders($headers);
        foreach (['incident_date', 'area', 'classification'] as $required) {
            if (!array_key_exists($required, $map)) {
                throw new RuntimeException('Processing cannot continue because the required '.$required.' mapping is unresolved.');
            }
        }

        $normalized = [];
        $invalid = [];
        foreach ($rows as $offset => $row) {
            $values = array_pad($row, count($headers), null);
            $date = $this->parseDate($values[$map['incident_date']] ?? null);
            $area = trim((string) ($values[$map['area']] ?? ''));
            $classification = Str::of((string) ($values[$map['classification']] ?? ''))->upper()->replaceMatches('/\s+/', ' ')->trim()->value();
            $blotter = array_key_exists('blotter', $map) ? trim((string) ($values[$map['blotter']] ?? '')) : '';
            $errors = [];
            if ($date === null) $errors[] = 'Invalid incident date.';
            if ($area === '') $errors[] = 'Missing geographic area.';
            if ($classification === '') $errors[] = 'Missing crime classification.';
            if ($errors !== []) {
                $invalid[] = ['row' => $offset + 2, 'errors' => $errors];
                continue;
            }
            $fingerprint = hash('sha256', implode('|', [$date, Str::upper($area), $classification]));
            $normalized[] = [
                'source_row' => $offset + 2,
                'incident_date' => $date,
                'area' => $area,
                'classification' => $classification,
                'source_record_key' => $blotter === '' ? null : 'blotter:'.$blotter,
                'candidate_fingerprint' => $fingerprint,
                'ambiguous_identity' => $blotter === '',
            ];
        }

        $months = [];
        foreach ($normalized as $row) {
            $months[substr($row['incident_date'], 0, 7)] = true;
        }
        ksort($months);
        return [
            'status' => $invalid === [] ? 'processed' : 'processing_failed',
            'record_count' => count($rows),
            'normalized_record_count' => count($normalized),
            'invalid_record_count' => count($invalid),
            'ambiguous_identity_count' => count(array_filter($normalized, fn (array $row) => $row['ambiguous_identity'])),
            'observed_start' => $normalized === [] ? null : min(array_column($normalized, 'incident_date')),
            'observed_end' => $normalized === [] ? null : max(array_column($normalized, 'incident_date')),
            'observed_months' => array_keys($months),
            'invalid_rows' => array_slice($invalid, 0, 200),
            'rows' => $normalized,
            'pipeline' => 'HistoricalDatasetProcessingService/raw-header-adapter-v1',
            'validation_status' => $validation['status'] ?? null,
        ];
    }

    private function readRows(string $path): array
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($extension === 'csv') {
            $handle = fopen($path, 'rb');
            if ($handle === false) throw new RuntimeException('The CSV file could not be opened.');
            $rows = [];
            $maxRows = (int) config('dataset_management.max_records', 100000) + 1;
            while (($row = fgetcsv($handle)) !== false) {
                if (count(array_filter($row, fn ($value) => trim((string) $value) !== '')) > 0) $rows[] = $row;
                if (count($rows) > $maxRows) {
                    fclose($handle);
                    throw new RuntimeException('The dataset exceeds the configured record limit.');
                }
            }
            fclose($handle);
            return $rows;
        }
        if ($extension !== 'xlsx') throw new RuntimeException('Only CSV and XLSX files are supported.');
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $reader->setReadEmptyCells(false);
        $book = $reader->load($path);
        $rows = [];
        foreach ($book->getSheet(0)->toArray(null, true, true, false) as $row) {
            if (count(array_filter($row, fn ($value) => trim((string) $value) !== '')) > 0) $rows[] = $row;
            if (count($rows) > ((int) config('dataset_management.max_records', 100000) + 1)) {
                $book->disconnectWorksheets();
                throw new RuntimeException('The dataset exceeds the configured record limit.');
            }
        }
        $book->disconnectWorksheets();
        return $rows;
    }

    private function mapHeaders(array $headers): array
    {
        $mapped = [];
        foreach ($headers as $index => $header) {
            $normalized = preg_replace('/[^a-z0-9]+/', '', strtolower((string) $header));
            if ($normalized === '') {
                continue;
            }
            foreach (self::ALIASES as $field => $aliases) {
                $aliases = array_map(fn ($alias) => preg_replace('/[^a-z0-9]+/', '', $alias), $aliases);
                if (in_array($normalized, $aliases, true)) {
                    if (array_key_exists($field, $mapped)) {
                        throw new RuntimeException('The dataset contains duplicate or conflicting '.$field.' headers.');
                    }
                    $mapped[$field] = $index;
                    break;
                }
            }
        }
        return $mapped;
    }

    private function parseDate(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') return null;
        if (is_numeric($value) && (float) $value > 0) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }
        $value = trim((string) $value);
        foreach (['!Y-m-d', '!Y/m/d'] as $format) {
            try {
                $date = Carbon::createFromFormat($format, $value);
                if ($date !== false && $date->format(str_replace('!', '', $format)) === $value) return $date->toDateString();
            } catch (\Throwable) { /* try the next strict format */ }
        }
        return null;
    }
}

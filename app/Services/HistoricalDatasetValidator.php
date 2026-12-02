<?php

namespace App\Services;

use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

class HistoricalDatasetValidator
{
    private const HEADER_ALIASES = [
        'incident_date' => ['datecommitted', 'incidentdate', 'crime_date', 'crimedate', 'date'],
        'area' => ['barangay', 'area', 'geographicarea', 'geographic_area', 'locationarea', 'location_area'],
        'classification' => ['crimetype', 'crime_type', 'classification', 'crimecategory', 'crime_category', 'reportcategory', 'report_category'],
        'blotter' => ['blotterno', 'blotter_no', 'blotternumber', 'blotter_number', 'blotter'],
        'reported_at' => ['datereported', 'reported_at', 'reportingdate'],
        'encoded_at' => ['dateencoded', 'encoded_at', 'encodingdate'],
    ];

    public function validate(string $path): array
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($extension, config('dataset_management.allowed_extensions', []), true)) {
            throw new RuntimeException('Only CSV and XLSX files are supported.');
        }

        $rows = $extension === 'csv'
            ? $this->csvRows($path)
            : $this->xlsxRows($path);

        if ($rows === []) {
            throw new RuntimeException('The uploaded dataset has no readable rows.');
        }

        $headerIndex = 0;
        foreach (array_slice($rows, 0, 10) as $candidateIndex => $candidate) {
            if (count($this->mapHeaders($candidate)) >= 2) {
                $headerIndex = $candidateIndex;
                break;
            }
        }
        if ($headerIndex > 0) {
            $rows = array_slice($rows, $headerIndex);
        }
        $headers = array_shift($rows);
        $headerMap = $this->mapHeaders($headers);
        $missing = array_values(array_diff(['incident_date', 'area', 'classification'], array_keys($headerMap)));
        if ($missing !== []) {
            return $this->failedResult($headers, ['Missing required columns: '.implode(', ', $missing)]);
        }

        $maxRecords = (int) config('dataset_management.max_records', 100000);
        if (count($rows) > $maxRecords) {
            return $this->failedResult($headers, ["Record limit exceeded (maximum {$maxRecords})."]);
        }

        $errors = [];
        $preview = [];
        $seenRows = [];
        $blotters = [];
        $valid = 0;
        $invalid = 0;
        $dates = [];
        $areas = [];
        $duplicateRows = 0;

        foreach ($rows as $offset => $row) {
            $rowNumber = $offset + 2;
            $values = array_pad($row, count($headers), null);
            $normalized = array_map(static fn ($value) => trim((string) $value), $values);
            $rowHash = hash('sha256', json_encode($normalized, JSON_UNESCAPED_UNICODE));
            $isDuplicate = isset($seenRows[$rowHash]);
            $seenRows[$rowHash] = ($seenRows[$rowHash] ?? 0) + 1;
            if ($isDuplicate) {
                $duplicateRows++;
            }

            $date = $this->parseDate($values[$headerMap['incident_date']] ?? null);
            $area = trim((string) ($values[$headerMap['area']] ?? ''));
            $classification = trim((string) ($values[$headerMap['classification']] ?? ''));
            $rowErrors = [];

            if ($date === null) {
                $rowErrors[] = 'Invalid or missing incident date.';
            }
            if ($area === '') {
                $rowErrors[] = 'Missing geographic area.';
            }
            if (!$this->knownClassification($classification)) {
                $rowErrors[] = 'Unknown crime classification.';
            }

            if ($date !== null) {
                $dates[] = $date;
            }
            if ($area !== '') {
                $areas[$area] = true;
            }

            if (isset($headerMap['blotter'])) {
                $blotter = trim((string) ($values[$headerMap['blotter']] ?? ''));
                if ($blotter !== '') {
                    $blotters[$blotter][] = $rowNumber;
                }
            }

            if ($rowErrors === []) {
                $valid++;
            } else {
                $invalid++;
                foreach ($rowErrors as $error) {
                    if (count($errors) < (int) config('dataset_management.max_validation_errors', 200)) {
                        $errors[] = "Row {$rowNumber}: {$error}";
                    }
                }
            }

            if (count($preview) < (int) config('dataset_management.max_preview_rows', 50)) {
                $preview[] = [
                    'row' => $rowNumber,
                    'incident_date' => $date,
                    'area' => $area !== '' ? $area : '—',
                    'classification' => $classification !== '' ? $classification : '—',
                    'duplicate_candidate' => $isDuplicate,
                    'status' => $rowErrors === [] ? 'valid' : 'invalid',
                    'reasons' => $rowErrors,
                ];
            }
        }

        $repeatedBlotters = array_filter($blotters, static fn ($rows) => count($rows) > 1);
        $warnings = [];
        if ($duplicateRows > 0) {
            $warnings[] = "{$duplicateRows} exact duplicate row occurrence(s) require review; no rows were discarded.";
        }
        if ($repeatedBlotters !== []) {
            $warnings[] = count($repeatedBlotters).' repeated blotter identifier group(s) detected; records were retained.';
        }
        $warnings[] = 'Observed records are reported as supplied; absent area-month combinations are not treated as confirmed zero incidents.';

        return [
            'status' => $errors === [] ? 'ready_for_import' : 'validation_failed',
            'schema' => [
                'header_count' => count($headers),
                'headers' => array_values(array_map(static fn ($value) => trim((string) $value), $headers)),
                'mapped_fields' => array_keys($headerMap),
                'worksheet' => $extension === 'xlsx' ? 'first readable worksheet' : null,
            ],
            'record_count' => count($rows),
            'valid_record_count' => $valid,
            'invalid_record_count' => $invalid,
            'duplicate_candidate_count' => $duplicateRows,
            'repeated_blotter_group_count' => count($repeatedBlotters),
            'historical_start' => $dates === [] ? null : min($dates),
            'historical_end' => $dates === [] ? null : max($dates),
            'geographic_area_count' => count($areas),
            'geographic_areas' => array_keys($areas),
            'warnings' => $warnings,
            'errors' => $errors,
            'preview' => $preview,
            'coverage_semantics' => 'observed_records_only',
        ];
    }

    private function csvRows(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('The CSV file could not be opened.');
        }
        $rows = [];
        while (($row = fgetcsv($handle)) !== false) {
            if (count(array_filter($row, static fn ($value) => trim((string) $value) !== '')) > 0) {
                $rows[] = $row;
            }
        }
        fclose($handle);
        return $rows;
    }

    private function xlsxRows(string $path): array
    {
        if (class_exists('ZipArchive')) {
            $archive = new \ZipArchive();
            if ($archive->open($path) === true) {
                if ($archive->locateName('xl/vbaProject.bin') !== false) {
                    $archive->close();
                    throw new RuntimeException('Macro-enabled workbooks are not accepted.');
                }
                $archive->close();
            }
        }
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $reader->setReadEmptyCells(false);
        $spreadsheet = $reader->load($path);
        $sheet = $spreadsheet->getSheet(0);
        $rows = [];
        foreach ($sheet->toArray(null, true, true, false) as $row) {
            if (count(array_filter($row, static fn ($value) => trim((string) $value) !== '')) > 0) {
                $rows[] = $row;
            }
        }
        $spreadsheet->disconnectWorksheets();
        return $rows;
    }

    private function mapHeaders(array $headers): array
    {
        $normalized = array_map(fn ($value) => $this->normalizeHeader((string) $value), $headers);
        $mapped = [];
        foreach (self::HEADER_ALIASES as $field => $aliases) {
            foreach ($normalized as $index => $header) {
                if (in_array($header, array_map([$this, 'normalizeHeader'], $aliases), true)) {
                    $mapped[$field] = $index;
                    break;
                }
            }
        }
        return $mapped;
    }

    private function normalizeHeader(string $header): string
    {
        return Str::of($header)->lower()->replaceMatches('/[^a-z0-9]+/', '')->value();
    }

    private function parseDate(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        try {
            return \Illuminate\Support\Carbon::parse((string) $value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function knownClassification(string $value): bool
    {
        $normalized = Str::of($value)->upper()->replaceMatches('/\s+/', ' ')->trim()->value();
        return in_array($normalized, [
            'INDEX CRIME',
            'NON-INDEX CRIME',
            'VEHICULAR/TRAFFIC INCIDENT',
            'OTHER QUASI-OFFENSE',
            'VEHICULAR / TRAFFIC INCIDENT',
            'OTHER QUASI OFFENSE',
        ], true);
    }

    private function failedResult(array $headers, array $errors): array
    {
        return [
            'status' => 'validation_failed',
            'schema' => ['header_count' => count($headers), 'headers' => $headers, 'mapped_fields' => []],
            'record_count' => 0,
            'valid_record_count' => 0,
            'invalid_record_count' => 0,
            'duplicate_candidate_count' => 0,
            'repeated_blotter_group_count' => 0,
            'historical_start' => null,
            'historical_end' => null,
            'geographic_area_count' => 0,
            'geographic_areas' => [],
            'warnings' => [],
            'errors' => $errors,
            'preview' => [],
            'coverage_semantics' => 'observed_records_only',
        ];
    }
}

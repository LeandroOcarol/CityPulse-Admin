<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

class DatasetManagementService
{
    public function __construct(private readonly HistoricalDatasetValidator $validator)
    {
    }

    public function maxUploadKilobytes(): int
    {
        return (int) config('dataset_management.max_upload_kb', 51200);
    }

    public function inventory(): array
    {
        return array_values(array_filter($this->readManifest(), static fn ($item) => is_array($item)));
    }

    public function find(string $id): ?array
    {
        foreach ($this->inventory() as $item) {
            if (($item['id'] ?? null) === $id) {
                return $item;
            }
        }
        return null;
    }

    public function stage(UploadedFile $file, string $sourceOrganization): array
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());
        if (!in_array($extension, config('dataset_management.allowed_extensions', []), true)) {
            throw new RuntimeException('Only CSV and XLSX files are supported.');
        }
        $size = (int) $file->getSize();
        if ($size <= 0 || $size > $this->maxUploadKilobytes() * 1024) {
            throw new RuntimeException('The file is empty or exceeds the configured upload limit.');
        }

        $hash = hash_file('sha256', $file->getRealPath());
        foreach ($this->inventory() as $item) {
            if (($item['artifact_sha256'] ?? null) === $hash && ($item['status'] ?? null) !== 'discarded') {
                throw new RuntimeException('This dataset file has already been staged.');
            }
        }

        $id = (string) Str::uuid();
        $relativePath = trim(config('dataset_management.upload_directory'), '/').'/'.$id.'.'.$extension;
        $absolutePath = $this->diskRoot().DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        File::ensureDirectoryExists(dirname($absolutePath));
        $partPath = $absolutePath.'.part';
        if (!copy($file->getRealPath(), $partPath) || !rename($partPath, $absolutePath)) {
            @unlink($partPath);
            throw new RuntimeException('The dataset could not be stored privately.');
        }

        $record = [
            'id' => $id,
            'source_organization' => trim($sourceOrganization),
            'original_filename' => basename($file->getClientOriginalName()),
            'stored_path' => $relativePath,
            'artifact_sha256' => $hash,
            'uploaded_at' => now()->toIso8601String(),
            'status' => 'validating',
            'import_status' => 'not_imported',
        ];
        $items = $this->inventory();
        $items[] = $record;
        $this->writeManifest($items);

        try {
            $result = $this->validator->validate($absolutePath);
        } catch (\Throwable $exception) {
            $result = [
                'status' => 'validation_failed',
                'schema' => [],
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
                'errors' => [$exception->getMessage()],
                'preview' => [],
                'coverage_semantics' => 'observed_records_only',
            ];
        }
        $record['status'] = $result['status'];
        $record['validation'] = $result;
        $this->replace($record);
        return $record;
    }

    public function discard(string $id): bool
    {
        $record = $this->find($id);
        if ($record === null) {
            return false;
        }
        $record['status'] = 'discarded';
        $record['discarded_at'] = now()->toIso8601String();
        $this->replace($record);
        return true;
    }

    private function replace(array $record): void
    {
        $items = $this->inventory();
        foreach ($items as $index => $item) {
            if (($item['id'] ?? null) === $record['id']) {
                $items[$index] = $record;
                $this->writeManifest($items);
                return;
            }
        }
    }

    private function readManifest(): array
    {
        $path = $this->manifestPath();
        if (!is_file($path)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    private function writeManifest(array $items): void
    {
        $path = $this->manifestPath();
        File::ensureDirectoryExists(dirname($path));
        $temporary = $path.'.tmp';
        file_put_contents($temporary, json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
        rename($temporary, $path);
    }

    private function manifestPath(): string
    {
        return $this->diskRoot().DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, config('dataset_management.manifest'));
    }

    private function diskRoot(): string
    {
        return (string) config('filesystems.disks.'.config('dataset_management.disk').'.root', storage_path('app/private'));
    }
}

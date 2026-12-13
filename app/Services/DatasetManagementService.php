<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class DatasetManagementService
{
    public function __construct(
        private readonly HistoricalDatasetValidator $validator,
        private readonly SupabaseUserScopedClient $supabase,
        private readonly HistoricalDatasetProcessingService $processor,
    )
    {
    }

    public function maxUploadKilobytes(): int
    {
        return (int) config('dataset_management.max_upload_kb', 51200);
    }

    public function inventory(): array
    {
        $this->ensurePortableStorageContract();

        if ($this->usesUserScopedApi()) {
            $userId = (string) session('admin_user.id', '');
            $token = (string) session('supabase_access_token', '');
            if ($userId === '' || $token === '') {
                throw new RuntimeException('A verified Supabase user session is required.');
            }
            return array_map(fn (array $row) => $this->databaseRowToArray((object) $row), $this->supabase->submissions($token, $userId));
        }

        $localRecords = array_values(array_filter($this->readManifest(), static fn ($item) => is_array($item)));
        if (config('citypulse.portal_mode') === 'admin') {
            $institutional = $this->institutionalInventory();
            // Institutional metadata is authoritative in the database. Older
            // manifests may contain copied institutional rows; never present
            // those rows as local records or write them back to the manifest.
            $localRecords = array_values(array_filter($localRecords, static fn (array $item): bool =>
                ($item['source_type'] ?? null) !== 'ccpo_institutional_submission'
            ));
            return array_merge($localRecords, $institutional);
        }

        if ($this->usesDatabaseMetadata()) {
            $this->setMetadataIdentity();
            return DB::connection($this->metadataConnection())->table('ccpo_dataset_submissions')
                ->orderByDesc('created_at')
                ->get()
                ->map(fn ($row) => $this->databaseRowToArray($row))
                ->all();
        }

        return $localRecords;
    }

    public function localInventory(): array
    {
        $this->ensurePortableStorageContract();

        return array_values(array_filter($this->readManifest(), static fn ($item) => is_array($item)));
    }

    public function coverageSummary(): array
    {
        $summary = [
            'available' => false,
            'retrieval_error' => false,
            'status_label' => 'Unavailable',
            'status_key' => 'unavailable',
            'baseline_registered' => false,
            'baseline_type' => null,
            'baseline_start' => null,
            'baseline_end' => null,
            'baseline_label' => 'Not registered',
            'baseline_months' => null,
            'verified_cutoff' => null,
            'verified_months' => [],
            'coverage_months' => [],
            'coverage_years' => [],
            'readiness' => 'Historical coverage could not be loaded. Please try again.',
        ];

        // Feature tests must remain hermetic.  Coverage metadata is hosted
        // evidence and must not cause a page render test to open the runtime
        // PostgreSQL connection.
        if (app()->runningUnitTests()) {
            return $summary;
        }

        try {
            $connection = $this->metadataConnection();
            $schema = Schema::connection($connection);
            $db = DB::connection($connection);
            $baselines = $schema->hasTable('historical_coverage_baselines')
                ? $db->table('historical_coverage_baselines')->orderByDesc('coverage_end')->get()
                : collect();
            $baseline = $baselines->firstWhere('coverage_type', 'research') ?: $baselines->first();
            if ($baseline !== null) {
                $start = Carbon::parse($baseline->coverage_start, 'Asia/Manila')->startOfMonth();
                $end = Carbon::parse($baseline->coverage_end, 'Asia/Manila')->startOfMonth();
                $summary['baseline_registered'] = true;
                $summary['baseline_type'] = (string) $baseline->coverage_type;
                $summary['baseline_start'] = $start->toDateString();
                $summary['baseline_end'] = $end->copy()->endOfMonth()->toDateString();
                $summary['baseline_months'] = $start->diffInMonths($end) + 1;
                $summary['baseline_label'] = $start->format('M Y').' - '.$end->format('M Y');
            }

            $rows = $schema->hasTable('historical_month_coverage')
                ? $db->table('historical_month_coverage')->orderBy('month_start')->get()
                : collect();
            $observedMonths = $rows->map(function ($row): array {
                $month = Carbon::parse($row->month_start, 'Asia/Manila')->startOfMonth();
                $verified = ($row->status ?? null) === 'imported_complete'
                    && (bool) ($row->confirmed_complete ?? false)
                    && (bool) ($row->geographic_coverage_confirmed ?? false)
                    && trim((string) ($row->coverage_evidence_reference ?? '')) !== '';
                $status = $verified
                    ? ((bool) ($row->zero_reporting_confirmed ?? false) ? 'verified_zero' : 'verified')
                    : (in_array(($row->status ?? null), ['received', 'incomplete', 'validated', 'imported_unconfirmed', 'corrected'], true) ? 'incomplete' : 'unknown');
                return [
                    'month' => $month->format('Y-m'),
                    'label' => $month->format('M'),
                    'year' => (int) $month->format('Y'),
                    'status' => $status,
                ];
            })->keyBy('month');
            $rangeStart = $baseline !== null
                ? Carbon::parse($baseline->coverage_start, 'Asia/Manila')->startOfMonth()
                : ($observedMonths->isNotEmpty() ? Carbon::parse($observedMonths->keys()->first(), 'Asia/Manila') : null);
            $rangeEnd = $baseline !== null
                ? Carbon::parse($baseline->coverage_end, 'Asia/Manila')->startOfMonth()
                : ($observedMonths->isNotEmpty() ? Carbon::parse($observedMonths->keys()->last(), 'Asia/Manila') : null);
            if ($observedMonths->isNotEmpty()) {
                $rangeEnd = max($rangeEnd?->timestamp ?? 0, Carbon::parse($observedMonths->keys()->last(), 'Asia/Manila')->timestamp);
                $rangeEnd = Carbon::createFromTimestamp($rangeEnd, 'Asia/Manila')->startOfMonth();
            }
            $expandedMonths = [];
            for ($cursor = $rangeStart; $cursor !== null && $cursor->lte($rangeEnd); $cursor = $cursor->copy()->addMonth()) {
                $key = $cursor->format('Y-m');
                $month = $observedMonths->get($key);
                if ($month === null) {
                    $inBaseline = $baseline !== null
                        && $cursor->between(
                            Carbon::parse($baseline->coverage_start, 'Asia/Manila')->startOfMonth(),
                            Carbon::parse($baseline->coverage_end, 'Asia/Manila')->startOfMonth(),
                        );
                    $month = ['month' => $key, 'label' => $cursor->format('M'), 'year' => (int) $cursor->format('Y'), 'status' => $inBaseline ? 'baseline' : 'unknown'];
                }
                $expandedMonths[] = $month;
            }
            $summary['coverage_months'] = $expandedMonths;
            $summary['coverage_years'] = collect($summary['coverage_months'])->groupBy('year')->map(fn ($months, $year) => ['year' => $year, 'months' => $months->values()->all()])->values()->all();

            $cutoff = $this->latestContiguousEligibleCutoff();
            $summary['verified_cutoff'] = $cutoff;
            $summary['verified_months'] = collect($summary['coverage_months'])->whereIn('status', ['verified', 'verified_zero'])->pluck('month')->values()->all();
            $summary['available'] = true;
            if (!$summary['baseline_registered']) {
                $summary['status_key'] = 'not_registered';
                $summary['status_label'] = 'Not registered';
                $summary['readiness'] = 'No historical baseline coverage metadata is registered.';
            } elseif ($cutoff !== null) {
                $summary['status_key'] = 'verified';
                $summary['status_label'] = 'Verified';
                $summary['readiness'] = 'Verified operational coverage is contiguous through '.$cutoff.'.';
            } else {
                $summary['status_key'] = 'awaiting_verification';
                $summary['status_label'] = 'Awaiting verification';
                $summary['readiness'] = 'The baseline is registered, but verified operational reporting coverage is not established.';
            }
        } catch (\Throwable $exception) {
            report($exception);
            $summary['retrieval_error'] = true;
        }

        return $summary;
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

    public function readOriginal(string $id): string
    {
        $record = $this->find($id);
        if ($record === null || !is_string($record['stored_path'] ?? null)) {
            throw new RuntimeException('The staged original was not found.');
        }

        $sourceType = (string) ($record['source_type'] ?? '');
        if ($sourceType === 'ccpo_institutional_submission') {
            if (config('citypulse.portal_mode') !== 'admin'
                || strtolower((string) session('admin_user.role', '')) !== 'admin'
                || session('admin_user.is_active', true) === false) {
                throw new RuntimeException('Only an active Admin may read institutional originals.');
            }
            $token = (string) session('supabase_access_token', '');
            if ($token === '') {
                throw new RuntimeException('An authorized Admin Supabase session is required to read this original.');
            }
            return $this->supabase->downloadObject($token, $record['stored_path']);
        }

        if ($sourceType !== 'admin_local_staging') {
            throw new RuntimeException('The dataset source type is unsupported for original retrieval.');
        }

        $disk = Storage::disk(config('dataset_management.disk'));
        if (!$disk->exists($record['stored_path'])) {
            throw new RuntimeException('The staged original is no longer available.');
        }
        return (string) $disk->get($record['stored_path']);
    }

    public function stage(UploadedFile $file, string $sourceOrganization, array $metadata = []): array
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

        if ($this->usesUserScopedApi()) {
            $token = (string) session('supabase_access_token', '');
            if ($token === '') {
                throw new RuntimeException('A verified Supabase user session is required.');
            }
            $this->supabase->uploadObject($token, $relativePath, (string) file_get_contents($file->getRealPath()), (string) $file->getMimeType());
            try {
                $row = $this->supabase->insertSubmission($token, [
                    'submitted_by' => (string) session('admin_user.id', ''),
                    'source_organization' => trim($sourceOrganization),
                    'original_filename' => basename($file->getClientOriginalName()),
                    'storage_path' => $relativePath,
                    'artifact_sha256' => $hash,
                    'source_type' => $metadata['source_type'] ?? 'ccpo_institutional_submission',
                    'file_format' => $extension,
                    'file_size_bytes' => $size,
                    'declared_coverage_start' => $metadata['declared_coverage_start'] ?? null,
                    'declared_coverage_end' => $metadata['declared_coverage_end'] ?? null,
                ]);
            } catch (\Throwable $exception) {
                // The original remains recoverable for trusted Admin orphan
                // review; CCPO is intentionally not allowed to delete it.
                throw new RuntimeException('The submission metadata could not be recorded. The original is pending trusted orphan review.', 0, $exception);
            }
            return $this->databaseRowToArray((object) $row);
        }

        $disk = Storage::disk(config('dataset_management.disk'));
        $stream = fopen($file->getRealPath(), 'rb');
        if ($stream === false || !$disk->put($relativePath, $stream, ['visibility' => 'private'])) {
            if (is_resource($stream)) {
                fclose($stream);
            }
            throw new RuntimeException('The dataset could not be stored privately.');
        }
        fclose($stream);

        File::ensureDirectoryExists(storage_path('framework/cache'));
        $temporaryValidationPath = tempnam(storage_path('framework/cache'), 'citypulse-dataset-');
        if ($temporaryValidationPath === false || !copy($file->getRealPath(), $temporaryValidationPath)) {
            if ($temporaryValidationPath !== false) {
                @unlink($temporaryValidationPath);
            }
            throw new RuntimeException('The dataset could not be prepared for validation.');
        }

        $record = [
            'id' => $id,
            'source_organization' => trim($sourceOrganization),
            'original_filename' => basename($file->getClientOriginalName()),
            'stored_path' => $relativePath,
            'artifact_sha256' => $hash,
            'file_format' => $extension,
            'file_size_bytes' => $size,
            'uploaded_at' => now()->toIso8601String(),
            'status' => 'validating',
            'import_status' => 'not_imported',
            'validation_status' => 'pending',
            'review_status' => 'pending_review',
            'processing_status' => 'not_started',
            'submitted_by' => $metadata['submitted_by'] ?? null,
            'source_type' => $metadata['source_type'] ?? 'admin_local_staging',
            'declared_coverage_start' => $metadata['declared_coverage_start'] ?? null,
            'declared_coverage_end' => $metadata['declared_coverage_end'] ?? null,
        ];
        $this->storeRecord($record);

        try {
            $result = $this->validator->validate($temporaryValidationPath);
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
        @unlink($temporaryValidationPath);
        $record['status'] = $result['status'];
        $record['validation_status'] = $result['status'];
        $record['validation'] = $result;
        $record['validation_summary'] = $result;
        $this->replace($record);
        return $record;
    }

    public function discard(string $id): bool
    {
        $record = $this->find($id);
        if ($record === null) {
            return false;
        }
        if (($record['source_type'] ?? null) !== 'admin_local_staging') {
            return false;
        }
        $record['status'] = 'discarded';
        $record['discarded_at'] = now()->toIso8601String();
        $this->replace($record);
        return true;
    }

    public function validateSubmission(string $id): array
    {
        $record = $this->find($id);
        if ($record === null || !in_array($record['status'] ?? '', ['received', 'uploaded', 'validating', 'validation_failed'], true)) {
            throw new RuntimeException('Only received or previously failed submissions can be validated.');
        }
        $temporary = $this->temporaryOriginal($record);
        try {
            $result = $this->validator->validate($temporary);
        } finally {
            @unlink($temporary);
        }
        $record['status'] = $result['status'];
        $record['validation_status'] = $result['status'];
        $record['validation'] = $result;
        $record['validation_summary'] = $result;
        $this->persistRecord($record, ['status', 'validation_status', 'validation_summary']);
        return $record;
    }

    public function approveSubmission(string $id, string $adminId, bool $coverageConfirmed): array
    {
        $record = $this->find($id);
        if ($record === null || ($record['validation_status'] ?? null) !== 'ready_for_import' || ($record['status'] ?? null) !== 'ready_for_import') {
            throw new RuntimeException('Only a successfully validated submission can be approved.');
        }
        if (!$coverageConfirmed || empty($record['declared_coverage_start']) || empty($record['declared_coverage_end'])) {
            throw new RuntimeException('Explicit complete reporting coverage confirmation and declared dates are required.');
        }
        $record['status'] = 'approved';
        $record['review_status'] = 'approved';
        $record['reviewed_by'] = $adminId;
        $record['reviewed_at'] = now()->toIso8601String();
        $record['coverage_confirmed'] = true;
        $record['coverage_confirmed_by'] = $adminId;
        $record['coverage_confirmed_at'] = now()->toIso8601String();
        $this->persistRecord($record, ['status', 'review_status', 'reviewed_by', 'reviewed_at', 'coverage_confirmed', 'coverage_confirmed_by', 'coverage_confirmed_at']);
        return $record;
    }

    public function rejectSubmission(string $id, string $adminId, string $reason): array
    {
        $record = $this->find($id);
        if ($record === null) {
            throw new RuntimeException('The dataset submission was not found.');
        }
        if (($record['review_status'] ?? null) === 'rejected') {
            throw new RuntimeException('This dataset has already been rejected and cannot be rejected again.');
        }
        if (in_array($record['import_status'] ?? null, ['completed'], true) || in_array($record['processing_status'] ?? null, ['queued', 'completed'], true)) {
            throw new RuntimeException('Imported submissions cannot be rejected.');
        }
        $record['status'] = 'rejected';
        $record['review_status'] = 'rejected';
        $record['reviewed_by'] = $adminId;
        $record['reviewed_at'] = now()->toIso8601String();
        $record['failure_reason'] = trim($reason);
        $this->persistRecord($record, ['status', 'review_status', 'reviewed_by', 'reviewed_at', 'failure_reason']);
        return $record;
    }

    public function processSubmission(string $id): array
    {
        $record = $this->find($id);
        if ($record === null || ($record['review_status'] ?? null) !== 'approved' || ($record['import_status'] ?? null) === 'completed') {
            throw new RuntimeException('Only an approved, non-imported submission can be processed.');
        }
        $temporary = $this->temporaryOriginal($record);
        if (($record['source_type'] ?? null) === 'ccpo_institutional_submission') {
            $claimed = DB::connection($this->metadataConnection())->table('ccpo_dataset_submissions')
                ->where('id', $id)->where('review_status', 'approved')->where('import_status', '!=', 'completed')
                ->where('processing_status', '!=', 'queued')->update(['processing_status' => 'queued', 'updated_at' => now()]);
            if ($claimed !== 1) {
                @unlink($temporary);
                throw new RuntimeException('This submission is already being processed or has changed state.');
            }
            $record['processing_status'] = 'queued';
        } else {
            $record['processing_status'] = 'queued';
            $this->persistRecord($record, ['processing_status']);
        }
        try {
            $result = $this->processor->process($temporary, $record['validation'] ?? [], $record['artifact_sha256'] ?? null);
            if (($result['status'] ?? null) !== 'processed') {
                throw new RuntimeException('Processing produced unresolved rows and cannot proceed to import.');
            }
            $runId = (string) Str::uuid();
            $artifactPath = 'dataset-management/processing-artifacts/'.$record['id'].'/'.$runId.'.json';
            $artifactPayload = json_encode([
                'submission_id' => $record['id'], 'run_id' => $runId, 'artifact_sha256' => $record['artifact_sha256'] ?? null,
                'result' => $result,
            ], JSON_UNESCAPED_SLASHES);
            $processedArtifactSha = hash('sha256', (string) $artifactPayload);
            $written = Storage::disk(config('dataset_management.disk'))->put($artifactPath, $artifactPayload, ['visibility' => 'private']);
            if (!$written || !Storage::disk(config('dataset_management.disk'))->exists($artifactPath)) {
                throw new RuntimeException('The processed artifact could not be verified after writing.');
            }
            $record['status'] = 'processing_completed';
            $record['processing_status'] = 'completed';
            $record['processing_artifact_path'] = $artifactPath;
            $record['processing_artifact_sha256'] = $processedArtifactSha;
            $record['processing_run_id'] = $runId;
            $record['processing_summary'] = [
                'status' => $result['status'] ?? null,
                'record_count' => $result['record_count'] ?? 0,
                'normalized_record_count' => $result['normalized_record_count'] ?? 0,
                'invalid_record_count' => $result['invalid_record_count'] ?? 0,
                'observed_start' => $result['observed_start'] ?? null,
                'observed_end' => $result['observed_end'] ?? null,
                'observed_months' => $result['observed_months'] ?? [],
                'pipeline' => $result['pipeline'] ?? null,
            ];
            $this->persistRecord($record, ['status', 'processing_status', 'processing_run_id', 'processing_artifact_path', 'processing_artifact_sha256', 'processing_summary']);
            return $record;
        } catch (\Throwable $exception) {
            $record['status'] = 'processing_failed';
            $record['processing_status'] = 'failed';
            $record['failure_reason'] = $exception->getMessage();
            $this->persistRecord($record, ['status', 'processing_status', 'failure_reason']);
            throw $exception;
        } finally {
            @unlink($temporary);
        }
    }

    public function importSubmission(string $id, string $adminId): array
    {
        $connection = $this->metadataConnection();
        if (config('citypulse.portal_mode') !== 'admin') {
            throw new RuntimeException('Only the Admin portal may import historical records.');
        }
        if (!Schema::connection($connection)->hasTable('historical_import_records')
            || !Schema::connection($connection)->hasTable('historical_month_coverage')
            || !Schema::connection($connection)->hasTable('historical_area_mappings')
            || !Schema::connection($connection)->hasTable('historical_classification_mappings')
            || !Schema::connection($connection)->hasTable('historical_source_organizations')) {
            throw new RuntimeException('The historical import schema and reviewed mappings must be installed before import.');
        }
        $batchId = (string) Str::uuid();
        $imported = 0;
        $duplicates = 0;
        $monthlyCounts = [];
        $record = DB::connection($connection)->transaction(function () use ($connection, $id, $adminId, $batchId, &$imported, &$duplicates, &$monthlyCounts): array {
            $row = DB::connection($connection)->table('ccpo_dataset_submissions')->where('id', $id)->lockForUpdate()->first();
            $record = $row ? $this->databaseRowToArray($row) : null;
            if ($record === null || ($record['source_type'] ?? null) !== 'ccpo_institutional_submission') {
                throw new RuntimeException('Only database-backed institutional submissions can enter the operational import workflow.');
            }
            if (($record['review_status'] ?? null) !== 'approved' || ($record['processing_status'] ?? null) !== 'completed' || ($record['import_status'] ?? null) === 'completed') {
                throw new RuntimeException('Only an approved and successfully processed submission can be imported once.');
            }
            $artifactPath = $record['processing_artifact_path'] ?? null;
            if (!is_string($artifactPath) || !Storage::disk(config('dataset_management.disk'))->exists($artifactPath)) {
                throw new RuntimeException('The processed artifact is unavailable. Reprocess the submission.');
            }
            $artifact = json_decode((string) Storage::disk(config('dataset_management.disk'))->get($artifactPath), true);
            $artifactBytes = Storage::disk(config('dataset_management.disk'))->get($artifactPath);
            if (!is_array($artifact) || ($record['processing_artifact_sha256'] ?? null) !== hash('sha256', $artifactBytes) || ($artifact['submission_id'] ?? null) !== $id || ($artifact['run_id'] ?? null) !== ($record['processing_run_id'] ?? null) || ($artifact['artifact_sha256'] ?? null) !== ($record['artifact_sha256'] ?? null)) {
                throw new RuntimeException('The processed artifact is not associated with this submission.');
            }
            $payload = $artifact['result'] ?? [];
            $rows = is_array($payload['rows'] ?? null) ? $payload['rows'] : [];
            if (($payload['status'] ?? null) !== 'processed' || $rows === [] || (int) ($payload['normalized_record_count'] ?? count($rows)) !== count($rows)) throw new RuntimeException('The processed artifact has an invalid or empty normalized result.');
            if (collect($rows)->contains(fn (array $item) => empty($item['source_record_key']))) {
                throw new RuntimeException('Import is blocked because one or more records lack a stable source identifier.');
            }
            $this->assertDeclaredCoverage($record, $payload);
            $source = DB::connection($connection)->table('historical_source_organizations')->where('display_name', $this->canonicalSourceOrganization($record['source_organization']))->where('active', true)->first();
            if ($source === null) throw new RuntimeException('The institutional source organization is not registered in the trusted mapping table.');
            foreach ($rows as $row) {
                $month = substr((string) $row['incident_date'], 0, 7);
                $monthlyCounts[$month] ??= ['submitted' => 0, 'valid' => 0, 'imported' => 0, 'duplicates' => 0, 'conflicts' => 0];
                $monthlyCounts[$month]['submitted']++;
                $monthlyCounts[$month]['valid']++;
                $sourceKey = $source->organization_key.'|'.$row['source_record_key'];
                $contentFingerprint = hash('sha256', implode('|', [$row['incident_date'], strtoupper(trim($row['area'])), $row['classification']]));
                $existing = DB::connection($connection)->table('historical_import_records')->where('source_record_key', $sourceKey)->first();
                if ($existing !== null) {
                    if (($existing->content_fingerprint ?? null) !== $contentFingerprint) {
                        $monthlyCounts[$month]['conflicts']++;
                        throw new RuntimeException('A source identifier has changed content and requires explicit correction review.');
                    }
                    $duplicates++;
                    $monthlyCounts[$month]['duplicates']++;
                    continue;
                }
                $area = DB::connection($connection)->table('historical_area_mappings')->where('source_organization', $source->organization_key)->whereRaw('LOWER(raw_area) = ?', [strtolower(trim($row['area']))])->get();
                $classification = DB::connection($connection)->table('historical_classification_mappings')->whereRaw('UPPER(raw_classification) = ?', [strtoupper($row['classification'])])->get();
                if ($area->count() !== 1 || $classification->count() !== 1) {
                    throw new RuntimeException('Import mapping is unresolved or ambiguous for row '.$row['source_row'].'; no crime record was committed.');
                }
                $zoneId = $area->first()->zone_id;
                $typeId = $classification->first()->incident_type_id;
                if ($typeId === null) {
                    throw new RuntimeException('The classification mapping lacks a verified incident type for row '.$row['source_row'].'.');
                }
                $crimeId = DB::connection($connection)->table('crime_data')->insertGetId([
                    'type_id' => $typeId, 'zone_id' => $zoneId, 'crime_date' => $row['incident_date'],
                    'severity' => $classification->first()->severity, 'crime_count' => 1, 'source' => 'CCPO:'.$this->canonicalSourceOrganization($record['source_organization']), 'created_at' => now(),
                ], 'crime_id');
                DB::connection($connection)->table('historical_import_records')->insert([
                    'source_record_key' => $sourceKey, 'submission_id' => $record['id'], 'import_batch_id' => $batchId,
                    'crime_id' => $crimeId, 'source_organization' => $source->organization_key, 'content_fingerprint' => $contentFingerprint, 'canonical_area' => $area->first()->canonical_area, 'geographic_identifier' => $area->first()->geographic_identifier, 'coordinate_eligible' => false, 'processing_version' => 'raw-header-adapter-v1',
                    'imported_by' => $adminId, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $imported++;
                $monthlyCounts[$month]['imported']++;
            }
            $this->recordMonthlyCoverage($record, $payload, $adminId, $monthlyCounts, $connection);
            $summary = ['imported' => $imported, 'duplicates' => $duplicates, 'batch_id' => $batchId];
            $updated = DB::connection($connection)->table('ccpo_dataset_submissions')->where('id', $id)->where('status', 'processing_completed')->update([
                'status' => 'import_completed', 'import_status' => 'completed', 'import_batch_id' => $batchId,
                'imported_by' => $adminId, 'imported_at' => now(), 'import_summary' => json_encode($summary), 'updated_at' => now(),
            ]);
            if ($updated !== 1) throw new RuntimeException('The submission status could not be finalized; the import was rolled back.');
            $record['status'] = 'import_completed'; $record['import_status'] = 'completed'; $record['import_batch_id'] = $batchId; $record['imported_by'] = $adminId; $record['import_summary'] = $summary;
            return $record;
        });
        return $record;
    }

    private function recordMonthlyCoverage(array $record, array $payload, string $adminId, array $monthlyCounts, string $connection): void
    {
        $observed = array_fill_keys(array_filter($payload['observed_months'] ?? [], static fn ($month): bool =>
            is_string($month) && preg_match('/^\d{4}-\d{2}$/', $month) === 1
        ), true);
        $start = !empty($record['declared_coverage_start']) ? Carbon::parse($record['declared_coverage_start'])->startOfMonth() : null;
        $end = !empty($record['declared_coverage_end']) ? Carbon::parse($record['declared_coverage_end'])->startOfMonth() : null;
        if ($start === null || $end === null || $start->gt($end)) {
            return;
        }

        $cursor = $start->copy();
        $now = now();
        while ($cursor->lte($end)) {
            $month = $cursor->format('Y-m');
            $counts = $monthlyCounts[$month] ?? ['submitted' => 0, 'valid' => 0, 'imported' => 0, 'duplicates' => 0, 'conflicts' => 0];
            $complete = ($record['coverage_confirmed'] ?? false) === true && isset($observed[$month]);
            $existing = DB::connection($connection)->table('historical_month_coverage')->where('month_start', $cursor->toDateString())->first();
            if ($existing !== null && $existing->status === 'imported_complete') {
                DB::connection($connection)->table('historical_month_coverage')->where('month_start', $cursor->toDateString())->update([
                    'submitted_record_count' => $existing->submitted_record_count + $counts['submitted'],
                    'valid_record_count' => $existing->valid_record_count + $counts['valid'],
                    'observed_record_count' => $existing->observed_record_count + $counts['submitted'],
                    'imported_record_count' => $existing->imported_record_count + $counts['imported'],
                    'duplicate_record_count' => $existing->duplicate_record_count + $counts['duplicates'],
                    'conflict_record_count' => $existing->conflict_record_count + $counts['conflicts'],
                    'updated_at' => $now,
                ]);
                $cursor->addMonth(); continue;
            }
            if ($existing !== null) {
                DB::connection($connection)->table('historical_month_coverage')->where('month_start', $cursor->toDateString())->update([
                    'status' => $complete ? 'imported_complete' : $existing->status,
                    'submission_id' => $record['id'],
                    'confirmed_complete' => (bool) $existing->confirmed_complete || $complete,
                    'submitted_record_count' => $existing->submitted_record_count + $counts['submitted'],
                    'valid_record_count' => $existing->valid_record_count + $counts['valid'],
                    'observed_record_count' => $existing->observed_record_count + $counts['submitted'],
                    'imported_record_count' => $existing->imported_record_count + $counts['imported'],
                    'duplicate_record_count' => $existing->duplicate_record_count + $counts['duplicates'],
                    'conflict_record_count' => $existing->conflict_record_count + $counts['conflicts'],
                    'last_updated_by' => $adminId, 'updated_at' => $now,
                ]);
                $cursor->addMonth(); continue;
            }
            DB::connection($connection)->table('historical_month_coverage')->updateOrInsert(
                ['month_start' => $cursor->toDateString()],
                ['status' => $complete ? 'imported_complete' : 'incomplete', 'submission_id' => $record['id'], 'confirmed_complete' => $complete, 'submitted_record_count' => $counts['submitted'], 'valid_record_count' => $counts['valid'], 'observed_record_count' => $counts['submitted'], 'imported_record_count' => $counts['imported'], 'duplicate_record_count' => $counts['duplicates'], 'conflict_record_count' => $counts['conflicts'], 'last_updated_by' => $adminId, 'updated_at' => $now, 'created_at' => $now]
            );
            $cursor->addMonth();
        }
    }

    public function latestContiguousEligibleCutoff(): ?string
    {
        $connection = $this->metadataConnection();
        if (!Schema::connection($connection)->hasTable('historical_month_coverage') || !Schema::connection($connection)->hasTable('historical_coverage_baselines')) return null;
        $baselines = DB::connection($connection)->table('historical_coverage_baselines')->where('coverage_type', 'operational')->where('verified', true)->get();
        $baseline = $baselines->first();
        if ($baselines->count() > 1) {
            if (!Schema::connection($connection)->hasColumn('historical_coverage_baselines', 'is_active')) return null;
            $active = $baselines->filter(fn ($row) => (bool) ($row->is_active ?? false));
            if ($active->count() !== 1) return null;
            $baseline = $active->first();
        }
        if ($baseline === null) return null;
        $rows = DB::connection($connection)->table('historical_month_coverage')->where('status', 'imported_complete')->where('confirmed_complete', true)->where('geographic_coverage_confirmed', true)->whereNotNull('coverage_evidence_reference')->orderBy('month_start')->get(['month_start']);
        $baselineStart = Carbon::createFromFormat('!Y-m-d', (string) $baseline->coverage_start, 'Asia/Manila');
        $baselineEndDate = Carbon::createFromFormat('!Y-m-d', (string) $baseline->coverage_end, 'Asia/Manila');
        if ($baselineStart === false || $baselineEndDate === false || $baselineStart->format('Y-m-d') !== (string) $baseline->coverage_start || $baselineEndDate->format('Y-m-d') !== (string) $baseline->coverage_end || !$baselineStart->isStartOfMonth() || !$baselineEndDate->isLastOfMonth() || $baselineEndDate->lt($baselineStart)) return null;
        $baselineStart = $baselineStart->startOfMonth();
        $baselineEnd = $baselineEndDate->startOfMonth();
        if ($baselineEnd->gte(Carbon::now('Asia/Manila')->startOfMonth())) return null;
        $last = $baselineEnd->copy()->endOfMonth()->toDateString();
        $expected = $baselineEnd->copy()->addMonth()->startOfMonth();
        foreach ($rows as $row) {
            $month = $row->month_start;
            $current = Carbon::parse($month, 'Asia/Manila')->startOfMonth();
            if ($current->lt($expected)) continue;
            if (!$current->equalTo($expected)) break;
            if ($current->gte(Carbon::now('Asia/Manila')->startOfMonth())) break;
            $last = $current->copy()->endOfMonth()->toDateString();
            $expected = $current->addMonth();
        }
        return $last;
    }

    /** Record an evidence-backed complete month with zero incidents. */
    public function confirmZeroReportingMonth(string $month, string $sourceOrganization, string $evidenceReference, string $adminId, bool $geographicCoverageConfirmed = true, ?string $submissionIdentifier = null, ?string $notes = null): array
    {
        $connection = $this->metadataConnection();
        if (trim($adminId) === '' || trim($sourceOrganization) === '' || trim($evidenceReference) === '' || !$geographicCoverageConfirmed) throw new RuntimeException('Zero reporting requires an authorized administrator, source, evidence, and geographic coverage confirmation.');
        $date = Carbon::createFromFormat('!Y-m-d', $month.'-01', 'Asia/Manila');
        if ($date === false || $date->format('Y-m-d') !== $month.'-01' || !$date->isStartOfMonth() || $date->gte(Carbon::now('Asia/Manila')->startOfMonth())) throw new RuntimeException('Only a past, exact reporting month can be confirmed.');
        foreach (['historical_month_coverage','historical_source_organizations','historical_import_records','crime_data'] as $table) if (!Schema::connection($connection)->hasTable($table)) throw new RuntimeException('The zero-reporting verification schema is incomplete.');
        foreach (['zero_reporting_confirmed','zero_reporting_source_organization','zero_reporting_confirmed_by','zero_reporting_confirmed_at','coverage_evidence_reference'] as $column) if (!Schema::connection($connection)->hasColumn('historical_month_coverage', $column)) throw new RuntimeException('The zero-reporting follow-up migration is required.');
        $source = DB::connection($connection)->table('historical_source_organizations')->where('display_name', $this->canonicalSourceOrganization($sourceOrganization))->where('active', true)->first();
        if ($source === null) throw new RuntimeException('The source organization is not registered as eligible.');
        $conflict = DB::connection($connection)->table('historical_import_records as h')->join('crime_data as c', 'c.crime_id', '=', 'h.crime_id')->whereBetween('c.crime_date', [$date->toDateString(), $date->copy()->endOfMonth()->toDateString()])->exists();
        if ($conflict) throw new RuntimeException('Zero reporting conflicts with existing eligible incident records.');
        return DB::connection($connection)->transaction(function () use ($connection, $date, $source, $evidenceReference, $adminId, $submissionIdentifier, $notes): array {
            DB::connection($connection)->table('historical_month_coverage')->where('month_start', $date->toDateString())->lockForUpdate()->first();
            DB::connection($connection)->table('historical_month_coverage')->updateOrInsert(['month_start' => $date->toDateString()], [
                'status' => 'imported_complete', 'confirmed_complete' => true, 'geographic_coverage_confirmed' => true, 'coverage_evidence_reference' => trim($evidenceReference), 'zero_reporting_confirmed' => true, 'zero_reporting_source_organization' => $source->organization_key, 'zero_reporting_submission_identifier' => $submissionIdentifier, 'zero_reporting_confirmed_by' => $adminId, 'zero_reporting_confirmed_at' => now('Asia/Manila'), 'zero_reporting_notes' => $notes, 'submitted_record_count' => 0, 'valid_record_count' => 0, 'observed_record_count' => 0, 'imported_record_count' => 0, 'last_updated_by' => $adminId, 'updated_at' => now(), 'created_at' => now(),
            ]);
            return ['month_start' => $date->toDateString(), 'status' => 'imported_complete', 'zero_reporting_confirmed' => true, 'source_organization' => $source->organization_key, 'evidence_reference' => trim($evidenceReference), 'confirmed_by' => $adminId];
        });
    }

    private function assertDeclaredCoverage(array $record, array $payload): void
    {
        $start = !empty($record['declared_coverage_start']) ? Carbon::parse($record['declared_coverage_start']) : null;
        $end = !empty($record['declared_coverage_end']) ? Carbon::parse($record['declared_coverage_end']) : null;
        if ($start === null || $end === null || !$start->isStartOfMonth() || !$end->isLastOfMonth() || $end->lt($start)) {
            throw new RuntimeException('Declared coverage must cover complete calendar months.');
        }
        $today = Carbon::now('Asia/Manila')->startOfMonth();
        if ($end->copy()->startOfMonth()->gte($today)) throw new RuntimeException('Current and future calendar months cannot be confirmed complete.');
        foreach (($payload['rows'] ?? []) as $row) {
            $date = Carbon::parse($row['incident_date']);
            if ($date->lt($start) || $date->gt($end)) throw new RuntimeException('A record falls outside the declared reporting coverage.');
        }
    }

    private function canonicalSourceOrganization(string $value): string
    {
        return strtoupper(trim(preg_replace('/\s+/', ' ', $value)));
    }

    public function storageUsageSummary(): array
    {
        $records = $this->inventory();
        return [
            'original_bytes' => array_sum(array_map(static fn (array $item): int => (int) ($item['file_size_bytes'] ?? 0), $records)),
            'original_count' => count(array_filter($records, static fn (array $item): bool => ($item['status'] ?? '') !== 'discarded')),
            'processed_artifact_count' => count(array_filter($records, static fn (array $item): bool => !empty($item['processing_artifact_path']))),
        ];
    }

    private function replace(array $record): void
    {
        if (($record['source_type'] ?? null) === 'ccpo_institutional_submission') {
            $this->storeRecord($record, true);
            return;
        }

        $items = $this->readManifest();
        foreach ($items as $index => $item) {
            if (($item['id'] ?? null) === $record['id']) {
                $items[$index] = $record;
                $this->writeManifest($items);
                return;
            }
        }
    }

    private function persistRecord(array $record, array $fields): void
    {
        if (($record['source_type'] ?? null) === 'ccpo_institutional_submission') {
            $this->updateInstitutionalRecord($record, $fields);
            return;
        }
        $items = $this->readManifest();
        foreach ($items as $index => $item) {
            if (($item['id'] ?? null) === ($record['id'] ?? null)) {
                foreach ($fields as $field) {
                    if (array_key_exists($field, $record)) $items[$index][$field] = $record[$field];
                }
                $this->writeManifest($items);
                return;
            }
        }
        throw new RuntimeException('The local staging record could not be updated.');
    }

    private function updateInstitutionalRecord(array $record, array $fields): void
    {
        $values = ['updated_at' => now()];
        foreach ($fields as $field) {
            if (!array_key_exists($field, $record)) continue;
            $values[$field] = in_array($field, ['validation', 'validation_summary', 'processing_summary', 'import_summary'], true)
                ? json_encode($record[$field], JSON_UNESCAPED_SLASHES)
                : $record[$field];
        }
        DB::connection($this->metadataConnection())->table('ccpo_dataset_submissions')->where('id', $record['id'])->update($values);
    }

    private function temporaryOriginal(array $record): string
    {
        $contents = $this->readOriginal($record['id']);
        File::ensureDirectoryExists(storage_path('framework/cache'));
        $path = tempnam(storage_path('framework/cache'), 'citypulse-processing-');
        if ($path === false || file_put_contents($path, $contents) === false) {
            throw new RuntimeException('The original could not be prepared for local processing.');
        }
        $extension = $record['file_format'] ?? pathinfo((string) ($record['original_filename'] ?? ''), PATHINFO_EXTENSION);
        $target = $path.'.'.strtolower((string) $extension);
        rename($path, $target);
        return $target;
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

    private function institutionalInventory(): array
    {
        $connection = $this->metadataConnection();
        try {
            if (!Schema::connection($connection)->hasTable('ccpo_dataset_submissions')) {
                if (app()->runningUnitTests()) {
                    return [];
                }
                throw new RuntimeException('The institutional submission table is unavailable on the Admin database connection.');
            }
            return DB::connection($connection)->table('ccpo_dataset_submissions')
                ->orderByDesc('created_at')
                ->get()
                ->map(fn ($row) => $this->databaseRowToArray($row))
                ->all();
        } catch (\Throwable $exception) {
            throw new RuntimeException('The institutional submission inventory could not be retrieved.', 0, $exception);
        }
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

    private function usesDatabaseMetadata(): bool
    {
        return config('dataset_management.metadata_store') === 'database';
    }

    private function usesUserScopedApi(): bool
    {
        return config('citypulse.portal_mode') === 'ccpo'
            && $this->usesDatabaseMetadata();
    }

    private function metadataConnection(): string
    {
        return (string) (config('dataset_management.metadata_connection')
            ?: (config('citypulse.portal_mode') === 'ccpo'
                ? config('citypulse.ccpo_database_connection', 'ccpo_runtime')
                : config('citypulse.admin_database_connection', 'pgsql_runtime')));
    }

    private function ensurePortableStorageContract(): void
    {
        if (config('citypulse.portal_mode') === 'ccpo'
            && config('app.env') === 'production'
            && !$this->usesDatabaseMetadata()) {
            throw new RuntimeException('Production CCPO requires DATASET_MANAGEMENT_METADATA_STORE=database; local manifests are not persistent.');
        }

        if (config('dataset_management.disk') !== 'local' && !$this->usesDatabaseMetadata()) {
            throw new RuntimeException('A non-local dataset disk requires DATASET_MANAGEMENT_METADATA_STORE=database.');
        }

        if ($this->usesDatabaseMetadata() && !$this->usesUserScopedApi() && !Schema::connection($this->metadataConnection())->hasTable('ccpo_dataset_submissions')) {
            throw new RuntimeException('The ccpo_dataset_submissions table is required for database-backed dataset metadata.');
        }
    }

    private function storeRecord(array $record, bool $update = false): void
    {
        if (!$this->usesDatabaseMetadata()) {
            $items = $this->readManifest();
            $items[] = $record;
            $this->writeManifest($items);
            return;
        }

        $this->setMetadataIdentity();

        $values = [
            'status' => $record['status'],
            'validation_status' => $record['validation_status'],
            'validation_summary' => json_encode($record['validation'] ?? [], JSON_UNESCAPED_SLASHES),
            'updated_at' => now(),
        ];

        if (!$update) {
            $values = array_merge($values, [
            'submitted_by' => $record['submitted_by'],
            'source_organization' => $record['source_organization'],
            'original_filename' => $record['original_filename'],
            'storage_path' => $record['stored_path'],
            'artifact_sha256' => $record['artifact_sha256'],
            'file_format' => $record['file_format'],
            'file_size_bytes' => $record['file_size_bytes'],
            'source_type' => $record['source_type'],
            'declared_coverage_start' => $record['declared_coverage_start'],
            'declared_coverage_end' => $record['declared_coverage_end'],
            'review_status' => $record['review_status'],
            'import_status' => $record['import_status'],
            'processing_status' => $record['processing_status'],
            ]);
        }

        if (!$update) {
            $values['id'] = $record['id'];
            $values['created_at'] = $record['uploaded_at'];
            DB::connection($this->metadataConnection())->table('ccpo_dataset_submissions')->insert($values);
            return;
        }

        DB::connection($this->metadataConnection())->table('ccpo_dataset_submissions')->where('id', $record['id'])->update($values);
    }

    private function databaseRowToArray(object $row): array
    {
        $rawValidation = $row->validation_summary ?? [];
        if (is_array($rawValidation)) {
            $validation = $rawValidation;
        } elseif (is_object($rawValidation)) {
            $validation = json_decode(json_encode($rawValidation), true);
        } elseif (is_string($rawValidation)) {
            $validation = json_decode($rawValidation, true);
        } else {
            $validation = [];
        }
        return [
            'id' => (string) $row->id,
            'source_organization' => data_get($row, 'source_organization'),
            'original_filename' => data_get($row, 'original_filename'),
            'stored_path' => data_get($row, 'storage_path'),
            'artifact_sha256' => data_get($row, 'artifact_sha256'),
            'uploaded_at' => (string) data_get($row, 'created_at', data_get($row, 'uploaded_at', '')),
            'status' => data_get($row, 'status'),
            'validation_status' => data_get($row, 'validation_status'),
            'review_status' => data_get($row, 'review_status'),
            'import_status' => data_get($row, 'import_status'),
            'processing_status' => data_get($row, 'processing_status'),
            'submitted_by' => data_get($row, 'submitted_by'),
            'source_type' => data_get($row, 'source_type'),
            'file_format' => data_get($row, 'file_format'),
            'file_size_bytes' => data_get($row, 'file_size_bytes') !== null ? (int) data_get($row, 'file_size_bytes') : null,
            'declared_coverage_start' => data_get($row, 'declared_coverage_start'),
            'declared_coverage_end' => data_get($row, 'declared_coverage_end'),
            'validation' => is_array($validation) ? $validation : [],
            'failure_reason' => data_get($row, 'failure_reason'),
            'reviewed_by' => data_get($row, 'reviewed_by'),
            'reviewed_at' => data_get($row, 'reviewed_at'),
            'coverage_confirmed' => (bool) data_get($row, 'coverage_confirmed', false),
            'coverage_confirmed_by' => data_get($row, 'coverage_confirmed_by'),
            'coverage_confirmed_at' => data_get($row, 'coverage_confirmed_at'),
            'processing_artifact_path' => data_get($row, 'processing_artifact_path'),
            'processing_artifact_sha256' => data_get($row, 'processing_artifact_sha256'),
            'processing_run_id' => data_get($row, 'processing_run_id'),
            'processing_summary' => $this->decodeJsonField(data_get($row, 'processing_summary')),
            'import_batch_id' => data_get($row, 'import_batch_id'),
            'imported_by' => data_get($row, 'imported_by'),
            'imported_at' => data_get($row, 'imported_at'),
            'import_summary' => $this->decodeJsonField(data_get($row, 'import_summary')),
        ];
    }

    private function decodeJsonField(mixed $value): array
    {
        if (is_array($value)) return $value;
        if (is_object($value)) return json_decode(json_encode($value), true) ?: [];
        if (is_string($value)) return json_decode($value, true) ?: [];
        return [];
    }

    private function setMetadataIdentity(): void
    {
        // CCPO uses Supabase Auth-token-scoped REST/Storage calls. This method
        // remains a no-op for the direct, trusted Admin metadata connection.
    }

    private function diskRoot(): string
    {
        return (string) config('filesystems.disks.'.config('dataset_management.disk').'.root', storage_path('app/private'));
    }
}

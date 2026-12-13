<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

final class DashboardActivityService
{
    public function __construct(
        private readonly DatasetManagementService $datasetManagement,
        private readonly ForecastRegistry $forecastRegistry,
    )
    {
    }

    public function recent(int $limit = 20): array
    {
        $limit = max(1, min($limit, 20));
        $events = [];
        $available = true;
        $datasetLimit = max($limit * 2, 10);

        $sources = [
            'tourist' => fn () => DB::table('profiles')->where('role', 'tourist')->select(['id', 'created_at'])->orderByDesc('created_at')->limit($limit)->get(),
            'tourist_spot' => fn () => DB::table('tourist_spots')->select(['tourist_id', 'name', 'created_at'])->orderByDesc('created_at')->limit($limit)->get(),
            'incident' => fn () => DB::table('incidents as i')->leftJoin('incident_types as it', 'it.type_id', '=', 'i.type_id')->select(['i.incident_id', 'i.created_at', 'i.reviewed_at', 'i.status', 'it.report_category', 'it.incident_name'])->orderByDesc('i.created_at')->limit($limit)->get(),
            'review' => fn () => DB::table('reviews')->select(['review_id', 'created_at'])->orderByDesc('created_at')->limit($limit)->get(),
            'safety_alert' => fn () => DB::table('safety_alerts')->select(['alert_id', 'title', 'created_at'])->orderByDesc('created_at')->limit($limit)->get(),
            'crime' => fn () => DB::table('crime_data as c')->leftJoin('incident_types as it', 'it.type_id', '=', 'c.type_id')->select(['c.crime_id', 'c.created_at', 'it.incident_name'])->where(function ($query) { $query->whereNull('c.source')->orWhere('c.source', 'not ilike', 'CCPO:%'); })->orderByDesc('c.created_at')->limit($limit)->get(),
            'dataset' => fn () => $this->datasetRows($datasetLimit),
            'forecast' => fn () => $this->forecastRows(),
            'heatmap' => fn () => DB::connection(config('dataset_management.metadata_connection') ?: config('database.default'))->table('temporal_heatmap_releases')->select(['release_id', 'requested_period', 'publication_status', 'published_at'])->where('publication_status', 'published')->orderByDesc('published_at')->limit($limit)->get(),
        ];

        foreach ($sources as $source => $query) {
            try {
                $rows = $query();
            } catch (\Throwable $exception) {
                report($exception);
                $available = false;
                continue;
            }

            foreach ($rows as $row) {
                $rowEvents = match ($source) {
                    'dataset' => $this->datasetEvents($row),
                    'forecast' => $this->forecastEvents($row),
                    default => $this->toEvents($source, $row),
                };
                foreach ($rowEvents as $event) {
                    if ($event !== null) {
                        $events[] = $event;
                    }
                }
            }
        }

        usort($events, function (array $left, array $right): int {
            $timestampOrder = $right['timestamp_sort'] <=> $left['timestamp_sort'];
            return $timestampOrder !== 0 ? $timestampOrder : [$left['source'], $left['source_id'], $left['event_type']] <=> [$right['source'], $right['source_id'], $right['event_type']];
        });

        return ['items' => array_slice($events, 0, $limit), 'available' => $available];
    }

    private function forecastRows(): array
    {
        return collect($this->forecastRegistry->all())->map(function (array $row, string $key): object {
            $row['key'] = $key;
            return (object) $row;
        })->values()->all();
    }

    private function forecastEvents(object $row): array
    {
        $sourceId = trim((string) ($row->key ?? ''));
        if ($sourceId === '') return [];

        $period = trim((string) ($row->prediction_period ?? $row->target_month ?? ''));
        $description = $period !== '' ? $period : null;
        $events = [];

        $generated = $this->parseTimestamp($row->generation_timestamp ?? null);
        if ($generated !== null) {
            $events[] = $this->buildEvent('forecast', $sourceId, 'generated', 'Monthly Prediction Generated', $description, $generated);
        }

        $published = $this->parseTimestamp($row->published_at ?? null);
        if ($published !== null && strtoupper(trim((string) ($row->publication_status ?? ''))) === 'PUBLISHED') {
            $events[] = $this->buildEvent('forecast', $sourceId, 'published', 'Operational Forecast Published', $description, $published);
        }

        $withdrawn = $this->parseTimestamp($row->withdrawn_at ?? null);
        if ($withdrawn !== null && strtoupper(trim((string) ($row->publication_status ?? ''))) === 'WITHDRAWN') {
            $events[] = $this->buildEvent('forecast', $sourceId, 'withdrawn', 'Forecast Withdrawn', $description, $withdrawn);
        }

        return $events;
    }

    private function datasetRows(int $limit): array
    {
        try {
            return DB::connection(config('dataset_management.metadata_connection') ?: config('database.default'))
                ->table('ccpo_dataset_submissions')
                ->select(['id', 'source_organization', 'review_status', 'import_status', 'created_at', 'reviewed_at', 'imported_at'])
                ->orderByDesc('created_at')
                ->limit($limit)
                ->get()
                ->map(fn (object $row): object => (object) [
                    'id' => $row->id ?? null,
                    'source_organization' => $row->source_organization ?? null,
                    'review_status' => $row->review_status ?? null,
                    'import_status' => $row->import_status ?? null,
                    'created_at' => $row->created_at ?? null,
                    'reviewed_at' => $row->reviewed_at ?? null,
                    'imported_at' => $row->imported_at ?? null,
                ])->all();
        } catch (\Throwable) {
            // Local-manifest deployments do not have the institutional table.
        }

        return collect($this->datasetManagement->inventory())
            ->sortByDesc(fn (array $row): string => (string) ($row['uploaded_at'] ?? ''))
            ->take($limit)
            ->map(fn (array $row): object => (object) [
                'id' => $row['id'] ?? null,
                'source_organization' => $row['source_organization'] ?? null,
                'review_status' => $row['review_status'] ?? null,
                'import_status' => $row['import_status'] ?? null,
                'created_at' => $row['uploaded_at'] ?? null,
                'reviewed_at' => $row['reviewed_at'] ?? null,
                'imported_at' => $row['imported_at'] ?? null,
            ])->values()->all();
    }

    private function datasetEvents(object $row): array
    {
        $sourceId = trim((string) ($row->id ?? ''));
        if ($sourceId === '') {
            return [];
        }

        $context = $this->datasetContext($row->source_organization ?? null);
        $events = [];
        $submission = $this->parseTimestamp($row->created_at ?? null);
        if ($submission !== null) {
            $events[] = $this->buildEvent('dataset', $sourceId, 'submitted', 'Dataset Submitted', $context, $submission);
        }

        $review = $this->parseTimestamp($row->reviewed_at ?? null);
        $reviewStatus = strtolower(trim((string) ($row->review_status ?? '')));
        if ($review !== null && in_array($reviewStatus, ['approved', 'rejected'], true)) {
            $events[] = $this->buildEvent('dataset', $sourceId, $reviewStatus, $reviewStatus === 'approved' ? 'Dataset Approved' : 'Dataset Rejected', $context, $review);
        }

        $imported = $this->parseTimestamp($row->imported_at ?? null);
        if ($imported !== null && strtolower(trim((string) ($row->import_status ?? ''))) === 'completed') {
            $events[] = $this->buildEvent('dataset', $sourceId, 'imported', 'Historical Dataset Imported', $context, $imported);
        }

        return $events;
    }

    private function datasetContext(mixed $organization): string
    {
        $organization = trim((string) $organization);
        return $organization !== '' ? $organization : 'CCPO historical dataset';
    }

    private function toEvents(string $source, object $row): array
    {
        $timestamp = $this->parseTimestamp($source === 'heatmap' ? ($row->published_at ?? null) : ($row->created_at ?? null));
        if ($timestamp === null) {
            return [];
        }

        $sourceId = (string) ($row->id ?? $row->tourist_id ?? $row->incident_id ?? $row->review_id ?? $row->alert_id ?? $row->crime_id ?? $row->release_id ?? '');
        if ($sourceId === '') {
            return [];
        }

        $events = match ($source) {
            'tourist' => [$this->buildEvent('tourist', $sourceId, 'created', 'New Tourist Account', null, $timestamp)],
            'tourist_spot' => [$this->buildEvent('tourist_spot', $sourceId, 'created', 'Tourist Spot Added', trim((string) ($row->name ?? '')) ?: null, $timestamp)],
            'incident' => [$this->buildEvent('incident', $sourceId, 'created', 'New Incident Report', $this->incidentContext($row), $timestamp)],
            'review' => [$this->buildEvent('review', $sourceId, 'created', 'New Tourist Review', null, $timestamp)],
            'safety_alert' => [$this->buildEvent('safety_alert', $sourceId, 'created', 'Safety Alert Created', null, $timestamp)],
            'crime' => [$this->buildEvent('crime', $sourceId, 'created', 'Crime Record Added', $this->crimeContext($row), $timestamp)],
            'heatmap' => [$this->buildEvent('heatmap', $sourceId, 'published', 'Safety Heat Map Published', trim((string) ($row->requested_period ?? '')) ?: null, $timestamp)],
            default => [],
        };

        if ($source === 'incident') {
            $reviewedAt = $this->parseTimestamp($row->reviewed_at ?? null);
            $status = strtolower(trim((string) ($row->status ?? '')));
            if ($reviewedAt !== null && in_array($status, ['approved', 'rejected'], true)) {
                $events[] = $this->buildEvent('incident', $sourceId, $status, $status === 'approved' ? 'Incident Report Approved' : 'Incident Report Rejected', $this->incidentContext($row), $reviewedAt);
            }
        }

        return $events;
    }

    private function crimeContext(object $row): ?string
    {
        $name = trim((string) ($row->incident_name ?? ''));
        return $name !== '' && !in_array(strtolower($name), ['official', 'community'], true) ? $name : null;
    }

    private function incidentContext(object $row): ?string
    {
        $incidentName = trim((string) ($row->incident_name ?? ''));
        return $incidentName !== '' && !in_array(strtolower($incidentName), ['official', 'community'], true) ? $incidentName : null;
    }

    private function buildEvent(string $source, string $sourceId, string $eventType, string $title, ?string $description, Carbon $timestamp): array
    {
        return ['source' => $source, 'source_id' => $sourceId, 'event_type' => $eventType, 'title' => $title, 'description' => $description, 'timestamp' => $timestamp->diffForHumans(), 'timestamp_iso' => $timestamp->toIso8601String(), 'timestamp_sort' => $timestamp->getTimestamp()];
    }

    private function parseTimestamp(mixed $value): ?Carbon
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        try {
            return Carbon::parse($value)->setTimezone(config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }
    }
}

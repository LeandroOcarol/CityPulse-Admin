<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Carbon\CarbonImmutable;

/** Guarded local publication workflow for future methodology-backed releases. */
class TemporalHeatmapPublicationService
{
    public function __construct(private readonly TemporalCrimeHeatmapService $heatmap) {}

    public function generate(string $period): array
    {
        $actor = $this->adminId();
        $result = $this->heatmap->aggregate($period);
        if (!($result['metadata']['available'] ?? false)) throw new RuntimeException((string) ($result['metadata']['reason'] ?? 'Temporal heatmap evidence is unavailable.'));
        $connection = $this->connection();
        $this->requireSchema($connection);
        $releaseId = (string) Str::uuid();
        $batchId = (string) Str::uuid();
        $metadata = $result['metadata'];
        $fingerprint = hash('sha256', json_encode(['period'=>$period,'metadata'=>$metadata,'cells'=>$result['cells']], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
        DB::connection($connection)->transaction(function () use ($connection, $releaseId, $batchId, $period, $metadata, $result, $fingerprint, $actor): void {
            $version = ((int) DB::connection($connection)->table('temporal_heatmap_releases')->where('requested_period', $period)->lockForUpdate()->max('publication_version')) + 1;
            DB::connection($connection)->table('temporal_heatmap_releases')->insert([
                'release_id'=>$releaseId, 'requested_period'=>$period, 'resolved_period_start'=>$metadata['resolved_start'], 'resolved_period_end'=>$metadata['resolved_end'],
                'historical_input_cutoff'=>$metadata['latest_eligible_cutoff'], 'source_mode'=>$metadata['source_mode'], 'coverage_status'=>$metadata['coverage_status'] ?? 'complete',
                'spatial_coverage_status'=>$metadata['spatial_coverage_status'], 'aggregation_methodology_version'=>$metadata['aggregation_methodology_version'] ?? 'unverified',
                'publication_status'=>'generated', 'publication_version'=>$version, 'generated_at'=>now('Asia/Manila'), 'valid_from'=>$metadata['resolved_start'], 'valid_until'=>$metadata['resolved_end'], 'methodology_evidence_fingerprint'=>config('temporal_heatmap.methodology_evidence_sha256'), 'publication_batch_id'=>$batchId,
                'source_snapshot_fingerprint'=>$fingerprint, 'coverage_evidence_reference'=>$metadata['coverage_evidence_reference'] ?? null,
                'spatial_eligibility_evidence_reference'=>$metadata['spatial_eligibility_evidence_reference'] ?? null, 'created_at'=>now(), 'updated_at'=>now(),
            ]);
            foreach ($result['cells'] as $cell) DB::connection($connection)->table('temporal_heatmap_release_cells')->insert([
                'release_id'=>$releaseId, 'grid_x'=>$cell['grid_x'], 'grid_y'=>$cell['grid_y'], 'latitude'=>$cell['latitude'], 'longitude'=>$cell['longitude'],
                'incident_count'=>$cell['incident_count'], 'concentration_class'=>CrimeHeatmapPresentation::classificationForWeight((int) $cell['incident_count'])['label'],
            ]);
        });
        return ['release_id'=>$releaseId, 'publication_batch_id'=>$batchId, 'status'=>'generated', 'generated_by'=>$actor, 'metadata'=>$metadata, 'fingerprint'=>$fingerprint];
    }

    public function review(string $releaseId): array
    {
        $actor = $this->adminId(); $connection = $this->connection(); $this->requireSchema($connection);
        $updated = DB::connection($connection)->table('temporal_heatmap_releases')->where('release_id',$releaseId)->where('publication_status','generated')->update(['reviewed_by'=>$actor,'reviewing_admin_at'=>now('Asia/Manila'),'updated_at'=>now()]);
        if ($updated !== 1) throw new RuntimeException('Only a generated temporal release can be reviewed.');
        return ['release_id'=>$releaseId,'status'=>'reviewed','reviewed_by'=>$actor];
    }

    public function publish(string $releaseId): array
    {
        $actor = $this->adminId(); $connection = $this->connection(); $this->requireSchema($connection);
        return DB::connection($connection)->transaction(function () use ($connection, $releaseId, $actor): array {
            $release = DB::connection($connection)->table('temporal_heatmap_releases')->where('release_id',$releaseId)->lockForUpdate()->first();
            if ($release === null || $release->publication_status !== 'generated' || empty($release->reviewed_by)) throw new RuntimeException('A reviewed generated temporal release is required.');
            if ($release->source_mode !== 'operational' || $release->spatial_coverage_status === 'unverified_spatial_methodology') throw new RuntimeException('Unverified temporal methodology cannot be published.');
            $today = CarbonImmutable::now('Asia/Manila')->startOfDay();
            if ($today->gt(CarbonImmutable::parse($release->valid_until, 'Asia/Manila')->startOfDay())) throw new RuntimeException('The temporal release validity period has expired.');
            $previous = DB::connection($connection)->table('temporal_heatmap_releases')->where('requested_period',$release->requested_period)->where('publication_status','published')->lockForUpdate()->first();
            if ($previous !== null) DB::connection($connection)->table('temporal_heatmap_releases')->where('release_id',$previous->release_id)->update(['publication_status'=>'superseded','updated_at'=>now()]);
            $publishedAt = now('Asia/Manila');
            DB::connection($connection)->table('temporal_heatmap_releases')->where('release_id',$releaseId)->update(['publication_status'=>'published','published_by'=>$actor,'published_at'=>$publishedAt,'updated_at'=>now()]);
            return ['release_id'=>$releaseId,'status'=>'published','publication_version'=>$release->publication_version,'published_at'=>$publishedAt->toIso8601String()];
        });
    }

    public function withdraw(string $releaseId, string $reason): array
    {
        $actor = $this->adminId(); if (trim($reason) === '') throw new RuntimeException('A withdrawal reason is required.');
        $connection = $this->connection(); $this->requireSchema($connection);
        return DB::connection($connection)->transaction(function () use ($connection, $releaseId, $reason, $actor): array {
            $release = DB::connection($connection)->table('temporal_heatmap_releases')->where('release_id',$releaseId)->lockForUpdate()->first();
            if ($release === null || $release->publication_status !== 'published') throw new RuntimeException('Only an authoritative published temporal release may be withdrawn.');
            DB::connection($connection)->table('temporal_heatmap_releases')->where('release_id',$releaseId)->update(['publication_status'=>'withdrawn','withdrawn_at'=>now('Asia/Manila'),'withdrawal_reason'=>trim($reason),'updated_at'=>now()]);
            return ['release_id'=>$releaseId,'status'=>'withdrawn','withdrawn_by'=>$actor,'reason'=>trim($reason)];
        });
    }

    private function connection(): string { return (string) config('dataset_management.metadata_connection') ?: (string) config('database.default'); }
    private function requireSchema(string $connection): void { foreach (['temporal_heatmap_releases','temporal_heatmap_release_cells'] as $table) if (!Schema::connection($connection)->hasTable($table)) throw new RuntimeException('Temporal publication schema is unavailable.'); }
    private function adminId(): string
    {
        $admin = session('admin_user');
        if (!is_array($admin) || !request()->hasSession() || !app(PortalSessionAuthorizer::class)->isAuthorized(request(), 'admin') || empty($admin['id'] ?? $admin['user_id'] ?? null)) throw new RuntimeException('An active administrator session is required.');
        return (string) ($admin['id'] ?? $admin['user_id']);
    }
}

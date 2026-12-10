<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ForecastPublicationService
{
    public function __construct(
        private readonly ForecastRegistry $registry,
        private readonly ForecastEligibilityService $eligibility,
    ) {}

    public function review(string $key, string $decision, ?string $notes = null): array
    {
        $actor = $this->adminId();
        $forecast = $this->load($key);
        if ($decision === 'approve') {
            if (($forecast['input_mode'] ?? null) === 'operational' && !$this->integrityIsCurrent($forecast)) throw new RuntimeException('Operational approval requires verified, unchanged forecast artifacts and evidence.');
            $assessment = $this->eligibility->assess($forecast);
            if (!$assessment['eligible']) throw new RuntimeException(implode(' ', $assessment['reasons']));
            $forecast['approval_status'] = 'APPROVED';
            $forecast['review_status'] = 'APPROVED';
            $forecast['reviewed_by'] = $actor;
            $forecast['reviewed_at'] = CarbonImmutable::now('Asia/Manila')->toIso8601String();
            $forecast['review_notes'] = trim((string) $notes);
            $forecast['eligibility_status'] = 'ELIGIBLE';
            $forecast['approved_evidence_fingerprint'] = $forecast['evidence_fingerprint'] ?? $forecast['artifact_sha256'] ?? null;
            $forecast['approved_forecast_artifact_sha256'] = $forecast['forecast_artifact_sha256'] ?? $forecast['artifact_sha256'] ?? null;
            $forecast['approved_evaluation_artifact_sha256'] = $forecast['evaluation_artifact_sha256'] ?? null;
            $forecast['approved_geographic_mapping_fingerprint'] = $forecast['geographic_mapping_fingerprint'] ?? null;
        } elseif ($decision === 'reject') {
            if (trim((string) $notes) === '') throw new RuntimeException('A rejection reason is required.');
            if (in_array(strtoupper((string) ($forecast['publication_status'] ?? 'UNPUBLISHED')), ['PUBLISHED'], true)) throw new RuntimeException('A published forecast must be withdrawn before rejection.');
            $forecast['approval_status'] = 'REJECTED';
            $forecast['review_status'] = 'REJECTED';
            $forecast['reviewed_by'] = $actor;
            $forecast['reviewed_at'] = CarbonImmutable::now('Asia/Manila')->toIso8601String();
            $forecast['review_notes'] = trim((string) $notes);
            $forecast['eligibility_status'] = 'BLOCKED';
        } else throw new RuntimeException('Unsupported forecast review decision.');
        $this->registry->updateGenerated($key, $forecast);
        return $forecast;
    }

    public function publish(string $key): array
    {
        $actor = $this->adminId();
        $forecast = $this->load($key);
        if (($forecast['approval_status'] ?? null) !== 'APPROVED') throw new RuntimeException('Only an approved forecast may be published.');
        $assessment = $this->eligibility->assess($forecast);
        if (!$assessment['eligible']) throw new RuntimeException(implode(' ', $assessment['reasons']));
        if (($forecast['publication_status'] ?? 'UNPUBLISHED') === 'PUBLISHED') return $this->reconcilePublished($key, $forecast);
        $targetStart = CarbonImmutable::createFromFormat('!Y-m-d', $forecast['prediction_period'].'-01', 'Asia/Manila');
        $targetEnd = $targetStart->endOfMonth();
        $publishedAt = CarbonImmutable::now('Asia/Manila');
        if ($publishedAt->gt($targetEnd)) throw new RuntimeException('The target month has ended; this forecast can no longer be published.');
        $forecast['valid_from'] = ($publishedAt->lt($targetStart) ? $targetStart : $publishedAt)->toDateString();
        $forecast['valid_until'] = $targetEnd->toDateString();
        $connection = (string) config('dataset_management.metadata_connection') ?: (string) config('database.default');
        foreach (['forecast_releases', 'forecast_release_predictions'] as $table) if (!Schema::connection($connection)->hasTable($table)) throw new RuntimeException('Forecast publication schema is unavailable; the local registry was not marked published.');
        if (!preg_match('/^[0-9a-f-]{36}$/i', (string) ($forecast['forecast_id'] ?? ''))) throw new RuntimeException('A stable forecast identifier established during generation is required.');
        if (!$this->integrityIsCurrent($forecast)) throw new RuntimeException('Current forecast artifacts or approved evidence no longer match the reviewed forecast.');
        $authoritative = DB::connection($connection)->table('forecast_releases')->where('forecast_id', $forecast['forecast_id'])->first();
        if ($authoritative !== null) {
            if ($authoritative->publication_status !== 'published') throw new RuntimeException('The stable forecast identity already has a non-publishable authoritative release.');
            if (!hash_equals(strtolower((string) $authoritative->evidence_fingerprint), strtolower((string) $forecast['evidence_fingerprint']))) throw new RuntimeException('The authoritative release evidence fingerprint conflicts with the reviewed forecast.');
            $forecast['release_version'] = (int) $authoritative->release_version;
            $forecast['published_at'] = (string) $authoritative->published_at;
            $forecast['published_by'] = (string) $authoritative->published_by;
            $forecast['publication_status'] = 'PUBLISHED';
            try { $this->registry->updateGenerated($key, $forecast); $forecast['registry_sync_status'] = 'synchronized'; }
            catch (Throwable) { $forecast['registry_sync_status'] = 'database_published_registry_sync_pending'; }
            return $forecast;
        }
        if (trim((string) ($forecast['geographic_mapping_version'] ?? '')) === '') throw new RuntimeException('A verified geographic mapping version is required for operational publication.');
        $forecast['published_by'] = $actor;
        $forecast['published_at'] = $publishedAt->toIso8601String();
        $forecast['release_version'] = (int) ($forecast['release_version'] ?? 0) + 1;
        $predictionRows = $this->predictionRows($forecast);
        if ($predictionRows === []) throw new RuntimeException('The reviewed forecast has no publishable predictions.');
        DB::connection($connection)->transaction(function () use ($connection, &$forecast, $actor, $predictionRows): void {
            if (DB::connection($connection)->getDriverName() === 'pgsql') DB::connection($connection)->selectOne("select pg_advisory_xact_lock(hashtext(?))", ['citypulse forecast:'.$forecast['prediction_period']]);
            $existing = DB::connection($connection)->table('forecast_releases')->where('forecast_id', $forecast['forecast_id'])->lockForUpdate()->first();
            if ($existing !== null) {
                if ((string) $existing->evidence_fingerprint !== strtolower((string) ($forecast['evidence_fingerprint'] ?? $forecast['artifact_sha256']))) throw new RuntimeException('A release with this forecast identity has a conflicting evidence fingerprint.');
                if ($existing->publication_status === 'published') return;
                throw new RuntimeException('The forecast identity already has a non-publishable database release.');
            }
            $previous = DB::connection($connection)->table('forecast_releases')->where('target_month', $forecast['prediction_period'].'-01')->where('publication_status', 'published')->lockForUpdate()->first();
            $version = ((int) (DB::connection($connection)->table('forecast_releases')->where('target_month', $forecast['prediction_period'].'-01')->max('release_version'))) + 1;
            $forecast['release_version'] = $version;
            DB::connection($connection)->table('forecast_releases')->insert([
                'forecast_id'=>$forecast['forecast_id'],'run_id'=>$forecast['run_id'] ?? $forecast['forecast_id'],'model_version'=>(string) ($forecast['model_version'] ?? $forecast['model_identifier'] ?? 'unknown'),'target_month'=>$forecast['prediction_period'].'-01','historical_input_cutoff'=>$forecast['historical_data_cutoff'],'issued_at'=>$forecast['generation_timestamp'],'valid_from'=>$forecast['valid_from'],'valid_until'=>$forecast['valid_until'],'eligibility_status'=>'eligible','approval_status'=>'approved','publication_status'=>'unpublished','release_version'=>$version,'evidence_fingerprint'=>strtolower((string) ($forecast['evidence_fingerprint'] ?? $forecast['artifact_sha256'])),'source_mode'=>'operational','baseline_artifact_sha256'=>$forecast['baseline_artifact_sha256'] ?? $forecast['baseline_artifact_fingerprint'] ?? null,'evaluation_artifact_sha256'=>$forecast['evaluation_artifact_sha256'] ?? null,'model_artifact_sha256'=>$forecast['model_artifact_sha256'] ?? null,'forecast_artifact_sha256'=>$forecast['forecast_artifact_sha256'] ?? null,'prediction_csv_artifact_sha256'=>$forecast['prediction_csv_sha256'],'eligible_source_snapshot_fingerprint'=>$forecast['eligible_source_snapshot_fingerprint'] ?? null,'geographic_mapping_fingerprint'=>$forecast['geographic_mapping_fingerprint'] ?? null,'classification_mapping_fingerprint'=>$forecast['classification_mapping_fingerprint'] ?? null,'feature_schema_version'=>$forecast['feature_schema_version'] ?? null,'training_artifact_sha256'=>$forecast['training_artifact_sha256'] ?? null,'candidate_artifact_sha256'=>$forecast['candidate_artifact_sha256'] ?? null,'confusion_artifact_sha256'=>$forecast['confusion_artifact_sha256'] ?? null,'generation_completed_at'=>$forecast['generation_completed_at'] ?? $forecast['generation_timestamp'],'geographic_mapping_version'=>$forecast['geographic_mapping_version'],'registry_sync_status'=>'pending','approved_by'=>$forecast['reviewed_by'] ?? $actor,'approved_at'=>$forecast['reviewed_at'] ?? now(),'supersedes_forecast_id'=>$previous?->forecast_id,'created_at'=>now(),'updated_at'=>now(),
            ]);
            DB::connection($connection)->table('forecast_release_predictions')->insert(array_map(fn (array $row): array => $row + ['forecast_id' => $forecast['forecast_id']], $predictionRows));
            $expected = array_values(array_unique(array_map('strval', $forecast['geographic_identifiers'] ?? [])));
            if ($expected === []) throw new RuntimeException('The reviewed forecast has no verified stable geographic identifier set.');
            $actual = DB::connection($connection)->table('forecast_release_predictions')->where('forecast_id', $forecast['forecast_id'])->pluck('geographic_identifier')->all();
            sort($expected); sort($actual);
            if ($expected !== $actual) throw new RuntimeException('The published prediction set does not exactly match verified geographic evidence.');
            if ($previous !== null) DB::connection($connection)->table('forecast_releases')->where('forecast_id', $previous->forecast_id)->update(['publication_status'=>'superseded','updated_at'=>now()]);
            DB::connection($connection)->table('forecast_releases')->where('forecast_id', $forecast['forecast_id'])->update(['publication_status'=>'published','published_by'=>$actor,'published_at'=>$forecast['published_at'],'updated_at'=>now()]);
        });
        $forecast['publication_status'] = 'PUBLISHED';
        try { $this->registry->updateGenerated($key, $forecast); $forecast['registry_sync_status'] = 'synchronized'; }
        catch (\Throwable) { $forecast['registry_sync_status'] = 'database_published_registry_sync_pending'; }
        return $forecast;
    }

    public function withdraw(string $key, string $reason): array
    {
        $actor = $this->adminId();
        if (trim($reason) === '') throw new RuntimeException('A withdrawal reason is required.');
        $forecast = $this->load($key);
        if (!preg_match('/^[0-9a-f-]{36}$/i', (string) ($forecast['forecast_id'] ?? ''))) throw new RuntimeException('A stable forecast identifier is required for withdrawal.');
        $connection = (string) config('dataset_management.metadata_connection') ?: (string) config('database.default');
        if (!Schema::connection($connection)->hasTable('forecast_releases')) throw new RuntimeException('Forecast publication schema is unavailable; withdrawal was not recorded.');
        DB::connection($connection)->transaction(function () use ($connection, $forecast, $reason, $actor): void {
            $release = DB::connection($connection)->table('forecast_releases')->where('forecast_id', $forecast['forecast_id'])->lockForUpdate()->first();
            if ($release === null) throw new RuntimeException('The authoritative database release was not found.');
            if ($release->publication_status === 'withdrawn') return;
            if ($release->publication_status !== 'published') throw new RuntimeException('The authoritative database release is not withdrawable.');
            DB::connection($connection)->table('forecast_releases')->where('forecast_id', $forecast['forecast_id'])->update(['publication_status' => 'withdrawn', 'withdrawn_by' => $actor, 'withdrawn_at' => now(), 'withdrawal_reason' => trim($reason), 'updated_at' => now()]);
        });
        $forecast['publication_status'] = 'WITHDRAWN';
        $forecast['withdrawn_by'] = $actor;
        $forecast['withdrawn_at'] = CarbonImmutable::now('Asia/Manila')->toIso8601String();
        $forecast['withdrawal_reason'] = trim($reason);
        try {
            $this->registry->updateGenerated($key, $forecast);
            $forecast['registry_sync_status'] = 'synchronized';
        } catch (\Throwable) {
            $forecast['registry_sync_status'] = 'database_withdrawn_registry_sync_pending';
        }
        return $forecast;
    }

    private function load(string $key): array
    {
        foreach ($this->registry->all() as $forecast) if (($forecast['key'] ?? null) === $key && str_starts_with($key, 'monthly_')) return $forecast;
        throw new RuntimeException('Forecast version was not found.');
    }

    private function adminId(): string
    {
        $admin = session('admin_user');
        if (!is_array($admin) || !request()->hasSession() || !app(PortalSessionAuthorizer::class)->isAuthorized(request(), 'admin') || empty($admin['id'] ?? $admin['user_id'] ?? null)) throw new RuntimeException('An active administrator session is required.');
        return (string) ($admin['id'] ?? $admin['user_id']);
    }

    private function predictionRows(array $forecast): array
    {
        $path = (string) ($forecast['prediction_path'] ?? '');
        if ($path === '' || !is_file($path)) $path = storage_path('app/private/predictive-analytics/'.$path);
        if (!is_file($path) || ($handle = fopen($path, 'rb')) === false) return [];
        $expectedHash = strtolower((string) ($forecast['prediction_csv_sha256'] ?? $forecast['artifact_sha256'] ?? ''));
        if (!preg_match('/^[0-9a-f]{64}$/', $expectedHash) || !hash_equals($expectedHash, strtolower((string) hash_file('sha256', $path)))) { fclose($handle); return []; }
        $headers = fgetcsv($handle) ?: [];
        foreach (['geographic_identifier','geographic_area','predicted_risk_level','prediction_for_month','historical_data_cutoff','forecast_run_id'] as $required) if (!in_array($required, $headers, true)) { fclose($handle); return []; }
        $rows = [];
        while (($values = fgetcsv($handle)) !== false) {
            $row = array_combine($headers, array_pad($values, count($headers), null));
            $identifier = trim((string) ($row['geographic_identifier'] ?? ''));
            $area = trim((string) ($row['geographic_area'] ?? ''));
            $legacyArea = trim((string) ($row['barangay'] ?? ''));
            if ($area === '' && $legacyArea !== '') $area = $legacyArea;
            if ($legacyArea !== '' && $area !== $legacyArea) { fclose($handle); return []; }
            $risk = trim((string) ($row['predicted_risk_level'] ?? $row['prediction'] ?? ''));
            if ($identifier === '' || $area === '' || !in_array($risk, ['Low', 'Medium', 'High'], true) || (string) ($row['prediction_for_month'] ?? '') !== (string) ($forecast['prediction_period'] ?? '') || (string) ($row['historical_data_cutoff'] ?? '') !== (string) ($forecast['historical_data_cutoff'] ?? '') || (string) ($row['forecast_run_id'] ?? '') !== (string) ($forecast['run_id'] ?? '')) { fclose($handle); return []; }
            $rows[] = ['geographic_identifier' => $identifier, 'geographic_area' => $area, 'predicted_risk_level' => $risk];
        }
        fclose($handle);
        return $rows !== [] && count($rows) === count(array_unique(array_column($rows, 'geographic_identifier'))) ? $rows : [];
    }

    private function integrityIsCurrent(array $forecast): bool
    {
        foreach (['evidence_fingerprint','baseline_artifact_path','baseline_artifact_sha256','eligible_source_snapshot_fingerprint','geographic_mapping_fingerprint','classification_mapping_fingerprint','training_artifact_sha256','candidate_artifact_sha256','model_artifact_sha256','forecast_artifact_sha256','prediction_csv_sha256','evaluation_artifact_sha256','confusion_artifact_sha256','feature_schema_version','model_version','historical_data_cutoff','prediction_period','approved_evidence_fingerprint','approved_forecast_artifact_sha256','approved_evaluation_artifact_sha256','approved_geographic_mapping_fingerprint','reviewed_by','reviewed_at'] as $field) if (trim((string) ($forecast[$field] ?? '')) === '') return false;
        if (!hash_equals(strtolower((string) $forecast['approved_evidence_fingerprint']), strtolower((string) $forecast['evidence_fingerprint']))) return false;
        foreach (['approved_forecast_artifact_sha256'=>'forecast_artifact_sha256','approved_evaluation_artifact_sha256'=>'evaluation_artifact_sha256','approved_geographic_mapping_fingerprint'=>'geographic_mapping_fingerprint'] as $approved => $current) if (!hash_equals(strtolower((string) $forecast[$approved]), strtolower((string) $forecast[$current]))) return false;
        return $this->registry->operationalArtifactsAreValid($forecast);
    }

    private function reconcilePublished(string $key, array $forecast): array
    {
        $connection = (string) config('dataset_management.metadata_connection') ?: (string) config('database.default');
        if (!Schema::connection($connection)->hasTable('forecast_releases')) throw new RuntimeException('The authoritative forecast release table is unavailable.');
        $release = DB::connection($connection)->table('forecast_releases')->where('forecast_id', $forecast['forecast_id'])->first();
        if ($release === null) throw new RuntimeException('The local published state has no authoritative database release.');
        if ($release->publication_status !== 'published') throw new RuntimeException('The authoritative release is no longer published and cannot be reactivated.');
        if (!hash_equals(strtolower((string) $release->evidence_fingerprint), strtolower((string) ($forecast['evidence_fingerprint'] ?? '')))) throw new RuntimeException('The authoritative release evidence fingerprint conflicts with the registry.');
        $forecast['release_version'] = (int) $release->release_version;
        $forecast['published_at'] = (string) $release->published_at;
        $forecast['published_by'] = (string) $release->published_by;
        $forecast['publication_status'] = 'PUBLISHED';
        $this->registry->updateGenerated($key, $forecast);
        return $forecast;
    }
}

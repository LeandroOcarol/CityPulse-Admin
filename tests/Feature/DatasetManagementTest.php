<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use App\Services\DatasetManagementService;
use Mockery;
use Tests\TestCase;

class DatasetManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $root = storage_path('framework/testing/dataset-management-'.Str::uuid());
        File::ensureDirectoryExists($root);
        config(['filesystems.disks.local.root' => $root]);
    }

    public function test_dataset_inventory_requires_admin(): void
    {
        $this->get(route('admin.datasets.index'))->assertRedirect(route('admin.login'));
    }

    public function test_admin_can_view_upload_form_without_exposing_operational_import(): void
    {
        $this->withSession(['admin_user' => ['role' => 'admin'], 'supabase_token_expires_at' => now()->addHour()->timestamp])
            ->get(route('admin.datasets.create'))
            ->assertOk()
            ->assertSee('Upload and Validate')
            ->assertSee('Original files remain private. Uploading does not import records into the operational database.');
    }

    public function test_dataset_management_keeps_forecast_controls_on_predictive_analytics(): void
    {
        $response = $this->withSession(['admin_user' => ['role' => 'admin'], 'supabase_token_expires_at' => now()->addHour()->timestamp])
            ->get(route('admin.datasets.index'))
            ->assertOk();

        $response->assertSee('Historical Datasets')
            ->assertSee('Historical Data Coverage')
            ->assertDontSee('Forecast Datasets')
            ->assertDontSee('Monthly Prediction Status')
            ->assertDontSee('Confirm Verified Zero Reporting');
    }

    public function test_dataset_summary_cards_precede_historical_sections(): void
    {
        $response = $this->withSession(['admin_user' => ['role' => 'admin'], 'supabase_token_expires_at' => now()->addHour()->timestamp])
            ->get(route('admin.datasets.index'))
            ->assertOk();

        $html = $response->getContent();
        self::assertLessThan(strpos($html, 'Historical Data Coverage'), strpos($html, 'Total Datasets'));
        self::assertStringContainsString('Pending Review', $html);
        self::assertStringContainsString('Imported', $html);
        self::assertStringContainsString('Rejected', $html);
    }

    public function test_historical_coverage_card_renders_registered_baseline_and_collapsed_details(): void
    {
        $service = Mockery::mock(DatasetManagementService::class);
        $service->shouldReceive('inventory')->once()->andReturn([]);
        $service->shouldReceive('coverageSummary')->once()->andReturn([
            'available' => true, 'retrieval_error' => false, 'baseline_registered' => true,
            'baseline_type' => 'research', 'baseline_label' => 'Jan 2025 - Jun 2026',
            'verified_cutoff' => null, 'status_key' => 'awaiting_verification',
            'status_label' => 'Awaiting verification', 'readiness' => 'Awaiting evidence.',
            'coverage_years' => [['year' => 2025, 'months' => [['month' => '2025-01', 'label' => 'Jan', 'status' => 'baseline']]]],
            'can_confirm_zero_reporting' => true,
        ]);
        $this->app->instance(DatasetManagementService::class, $service);

        $response = $this->withSession(['admin_user' => ['role' => 'admin'], 'supabase_token_expires_at' => now()->addHour()->timestamp])
            ->get(route('admin.datasets.index'))->assertOk();

        $response->assertSee('Existing Baseline')->assertSee('Jan 2025 - Jun 2026')
            ->assertSee('Awaiting verification')->assertSee('Missing reporting months are not treated as zero incidents.')
            ->assertSee('Confirm Zero Reporting');
        self::assertStringContainsString('<details class="dataset-coverage-details">', $response->getContent());
        self::assertStringNotContainsString('<details class="dataset-coverage-details" open>', $response->getContent());
    }

    public function test_coverage_retrieval_failure_is_not_presented_as_missing_evidence(): void
    {
        $service = Mockery::mock(DatasetManagementService::class);
        $service->shouldReceive('inventory')->once()->andReturn([]);
        $service->shouldReceive('coverageSummary')->once()->andReturn([
            'retrieval_error' => true, 'status_key' => 'unavailable', 'status_label' => 'Unavailable',
            'baseline_label' => 'Not registered', 'coverage_years' => [],
        ]);
        $this->app->instance(DatasetManagementService::class, $service);

        $this->withSession(['admin_user' => ['role' => 'admin'], 'supabase_token_expires_at' => now()->addHour()->timestamp])
            ->get(route('admin.datasets.index'))->assertOk()
            ->assertSee('Historical coverage could not be loaded. Please try again.');
    }

    public function test_retired_experimental_dataset_is_not_active(): void
    {
        $this->withSession(['admin_user' => ['role' => 'admin'], 'supabase_token_expires_at' => now()->addHour()->timestamp])
            ->get(route('admin.datasets.index', ['dataset' => 'december_2026']))
            ->assertOk()
            ->assertDontSee('December 2026 experimental forecast')
            ->assertDontSee('6 months ahead');
    }

    public function test_dataset_review_presentation_separates_validation_and_review_statuses(): void
    {
        $html = view('admin.datasets.show', [
            'errors' => new ViewErrorBag(),
            'dataset' => [
                'id' => 'fixture-id',
                'original_filename' => 'sample.csv',
                'source_organization' => 'Fixture Organization',
                'source_type' => 'ccpo_institutional_submission',
                'artifact_sha256' => str_repeat('a', 64),
                'file_format' => 'csv',
                'uploaded_at' => '2026-07-01T10:00:00+08:00',
                'reviewed_at' => '2026-07-02T10:00:00+08:00',
                'reviewed_by' => 'admin-fixture',
                'failure_reason' => 'Fixture rejected for review.',
                'status' => 'rejected',
                'validation_status' => 'ready_for_import',
                'review_status' => 'rejected',
                'processing_status' => 'not_started',
                'import_status' => 'not_imported',
                'declared_coverage_start' => '2026-07-01',
                'declared_coverage_end' => '2026-07-31',
                'validation' => [
                    'status' => 'ready_for_import',
                    'record_count' => 3,
                    'valid_record_count' => 3,
                    'invalid_record_count' => 0,
                    'geographic_area_count' => 2,
                    'historical_start' => '2026-07-01',
                    'historical_end' => '2026-07-03',
                    'duplicate_candidate_count' => 0,
                    'repeated_blotter_group_count' => 0,
                    'coverage_semantics' => 'observed_records_only',
                    'schema' => ['header_count' => 4, 'headers' => ['incident_date', 'area', 'classification', 'blotter']],
                    'warnings' => ['Absent area-month combinations are not treated as confirmed zero incidents.'],
                    'preview' => [[
                        'row' => 2, 'incident_date' => '2026-07-01', 'area' => 'AREA A',
                        'classification' => 'INDEX CRIME', 'status' => 'valid', 'duplicate_candidate' => false,
                    ]],
                ],
            ],
        ])->render();

        self::assertStringContainsString('Validation: Validation Passed', $html);
        self::assertStringContainsString('Review: Rejected', $html);
        self::assertStringContainsString('Dataset Information', $html);
        self::assertStringContainsString('Technical Details', $html);
        self::assertStringContainsString('Dataset Preview', $html);
        self::assertStringContainsString('Index Crime', $html);
        self::assertLessThan(strpos($html, 'Dataset Information'), strpos($html, 'Records Inspected'));
        self::assertStringContainsString('Showing 1 preview records (limited preview)', $html);
        self::assertStringContainsString('Fixture rejected for review.', $html);
        self::assertStringNotContainsString('Enter reason for rejecting this dataset...', $html);
        self::assertStringNotContainsString('Validate Dataset', $html);
        self::assertStringNotContainsString('Data Processing', $html);
        self::assertStringNotContainsString('Import Historical Records', $html);
    }

    public function test_rejected_dataset_cannot_be_rejected_again_or_overwrite_review_audit(): void
    {
        config(['dataset_management.metadata_store' => 'manifest']);
        $id = (string) Str::uuid();
        $record = [
            'id' => $id,
            'source_type' => 'admin_local_staging',
            'source_organization' => 'Fixture Organization',
            'original_filename' => 'rejected.csv',
            'stored_path' => 'dataset-management/uploads/rejected.csv',
            'status' => 'rejected',
            'validation_status' => 'ready_for_import',
            'review_status' => 'rejected',
            'import_status' => 'not_imported',
            'processing_status' => 'not_started',
            'failure_reason' => 'Original rejection reason',
            'reviewed_by' => 'original-admin',
            'reviewed_at' => '2026-07-02T10:00:00+08:00',
        ];
        $root = config('filesystems.disks.local.root');
        $manifestPath = $root.'/dataset-management/datasets.json';
        File::ensureDirectoryExists(dirname($manifestPath));
        File::put($manifestPath, json_encode([$record]));
        config(['dataset_management.manifest' => 'dataset-management/datasets.json']);

        try {
            app(DatasetManagementService::class)->rejectSubmission($id, 'new-admin', 'Replacement reason');
            self::fail('A rejected dataset should not be rejectable again.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('already been rejected', $exception->getMessage());
        }

        self::assertSame($record, json_decode(File::get($manifestPath), true)[0]);
    }

    public function test_admin_upload_is_private_fingerprinted_and_duplicate_safe(): void
    {
        $file = UploadedFile::fake()->createWithContent(
            'historical.csv',
            "dateCommitted,barangay,crimeType\n2026-01-01,LAHUG,INDEX CRIME\n"
        );

        $session = ['admin_user' => ['role' => 'admin'], 'supabase_token_expires_at' => now()->addHour()->timestamp];
        $first = $this->withSession($session)->post(route('admin.datasets.store'), [
            'source_organization' => 'Synthetic test source',
            'dataset' => $file,
        ]);
        $first->assertRedirect();
        $this->assertStringContainsString('dataset-management/uploads/', (string) file_get_contents(
            config('filesystems.disks.local.root').'/dataset-management/datasets.json'
        ));

        $second = $this->withSession($session)->post(route('admin.datasets.store'), [
            'source_organization' => 'Synthetic test source',
            'dataset' => $file,
        ]);
        $second->assertSessionHasErrors('dataset');
    }

    public function test_local_validation_summary_is_persisted_and_survives_reload(): void
    {
        $file = UploadedFile::fake()->createWithContent(
            'persisted-validation.csv',
            "dateCommitted,barangay,crimeType\n2026-07-02,LAHUG,INDEX CRIME\n"
        );
        $this->withSession(['admin_user' => ['role' => 'admin'], 'supabase_token_expires_at' => now()->addHour()->timestamp])
            ->post(route('admin.datasets.store'), ['source_organization' => 'Synthetic validation source', 'dataset' => $file])
            ->assertRedirect();

        $manifest = json_decode(File::get(config('filesystems.disks.local.root').'/dataset-management/datasets.json'), true);
        $record = end($manifest);
        $this->assertArrayHasKey('validation_summary', $record);
        $this->assertSame($record['validation']['record_count'], $record['validation_summary']['record_count']);
    }

    public function test_postgrest_jsonb_arrays_and_direct_json_strings_are_normalized(): void
    {
        config([
            'citypulse.portal_mode' => 'ccpo',
            'dataset_management.metadata_store' => 'database',
            'dataset_management.disk' => 'local',
            'services.supabase.url' => 'https://test.supabase.co',
            'services.supabase.key' => 'eyJhbGciOiJub25lIn0.eyJyb2xlIjoiYW5vbiJ9.signature',
        ]);
        $userId = (string) Str::uuid();
        session([
            'admin_user' => ['id' => $userId, 'role' => 'ccpo', 'is_active' => true],
            'supabase_access_token' => 'test-user-token',
        ]);
        Http::fake(['*/rest/v1/ccpo_dataset_submissions*' => Http::sequence()
            ->push([['id' => (string) Str::uuid(), 'source_organization' => 'CCPO', 'original_filename' => 'a.csv', 'storage_path' => 'dataset-management/uploads/a.csv', 'artifact_sha256' => str_repeat('a', 64), 'uploaded_at' => now()->toIso8601String(), 'created_at' => now()->toIso8601String(), 'status' => 'received', 'validation_status' => 'pending', 'review_status' => 'pending_review', 'import_status' => 'not_imported', 'processing_status' => 'not_started', 'submitted_by' => $userId, 'source_type' => 'ccpo_institutional_submission', 'validation_summary' => ['errors' => []]]], 200)
            ->push([['id' => (string) Str::uuid(), 'source_organization' => 'CCPO', 'original_filename' => 'b.csv', 'storage_path' => 'dataset-management/uploads/b.csv', 'artifact_sha256' => str_repeat('b', 64), 'uploaded_at' => now()->toIso8601String(), 'created_at' => now()->toIso8601String(), 'status' => 'received', 'validation_status' => 'pending', 'review_status' => 'pending_review', 'import_status' => 'not_imported', 'processing_status' => 'not_started', 'submitted_by' => $userId, 'source_type' => 'ccpo_institutional_submission', 'validation_summary' => '{"errors":[]}']], 200)]);

        $first = app(DatasetManagementService::class)->inventory();
        $second = app(DatasetManagementService::class)->inventory();
        $this->assertSame([], $first[0]['validation']['errors']);
        $this->assertSame([], $second[0]['validation']['errors']);
    }

    public function test_production_ccpo_rejects_manifest_metadata(): void
    {
        config([
            'app.env' => 'production',
            'citypulse.portal_mode' => 'ccpo',
            'dataset_management.metadata_store' => 'manifest',
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Production CCPO requires');
        app(DatasetManagementService::class)->inventory();
    }

    public function test_admin_inventory_merges_local_and_institutional_records(): void
    {
        Schema::dropIfExists('ccpo_dataset_submissions');
        Schema::create('ccpo_dataset_submissions', function ($table) {
            $table->uuid('id')->primary();
            $table->uuid('submitted_by')->nullable();
            $table->string('source_organization');
            $table->string('original_filename');
            $table->string('storage_path');
            $table->string('file_format');
            $table->unsignedBigInteger('file_size_bytes');
            $table->string('artifact_sha256');
            $table->string('source_type');
            $table->string('status');
            $table->string('validation_status');
            $table->string('review_status');
            $table->string('import_status');
            $table->string('processing_status');
            $table->text('validation_summary')->nullable();
            $table->date('declared_coverage_start')->nullable();
            $table->date('declared_coverage_end')->nullable();
            $table->timestamps();
        });
        DB::table('ccpo_dataset_submissions')->insert([
            'id' => (string) Str::uuid(), 'submitted_by' => (string) Str::uuid(),
            'source_organization' => 'CCPO', 'original_filename' => 'institutional.csv',
            'storage_path' => 'dataset-management/uploads/institutional.csv', 'file_format' => 'csv',
            'file_size_bytes' => 10, 'artifact_sha256' => str_repeat('c', 64),
            'source_type' => 'ccpo_institutional_submission', 'status' => 'received',
            'validation_status' => 'pending', 'review_status' => 'pending_review',
            'import_status' => 'not_imported', 'processing_status' => 'not_started',
            'validation_summary' => '{"errors":[]}', 'created_at' => now(), 'updated_at' => now(),
        ]);

        config(['citypulse.portal_mode' => 'admin', 'dataset_management.metadata_store' => 'manifest']);
        $inventory = app(DatasetManagementService::class)->inventory();
        $this->assertTrue(collect($inventory)->contains('source_type', 'ccpo_institutional_submission'));
    }

    public function test_admin_staged_dataset_filters_include_institutional_records_without_losing_local_records(): void
    {
        Schema::dropIfExists('ccpo_dataset_submissions');
        Schema::create('ccpo_dataset_submissions', function ($table) {
            $table->uuid('id')->primary();
            $table->uuid('submitted_by')->nullable();
            $table->string('source_organization');
            $table->string('original_filename');
            $table->string('storage_path');
            $table->string('file_format');
            $table->unsignedBigInteger('file_size_bytes');
            $table->string('artifact_sha256');
            $table->string('source_type');
            $table->string('status');
            $table->string('validation_status');
            $table->string('review_status');
            $table->string('import_status');
            $table->string('processing_status');
            $table->text('validation_summary')->nullable();
            $table->date('declared_coverage_start')->nullable();
            $table->date('declared_coverage_end')->nullable();
            $table->timestamps();
        });
        $root = config('filesystems.disks.local.root');
        File::ensureDirectoryExists($root.'/dataset-management');
        File::put($root.'/dataset-management/datasets.json', json_encode([[
            'id' => (string) Str::uuid(), 'source_organization' => 'Local source', 'original_filename' => 'local-only.csv',
            'stored_path' => 'dataset-management/uploads/local-only.csv', 'status' => 'received', 'uploaded_at' => '2026-06-01T00:00:00Z',
            'declared_coverage_start' => '2026-06-01', 'declared_coverage_end' => '2026-06-30', 'source_type' => 'admin_local_staging',
        ]]));
        DB::table('ccpo_dataset_submissions')->insert([
            'id' => (string) Str::uuid(), 'submitted_by' => (string) Str::uuid(), 'source_organization' => 'Cebu City Police Office',
            'original_filename' => 'CCPO_TEST_VALID_DO_NOT_IMPORT.csv', 'storage_path' => '2026/test.csv', 'file_format' => 'csv',
            'file_size_bytes' => 10, 'artifact_sha256' => str_repeat('e', 64), 'source_type' => 'ccpo_institutional_submission',
            'status' => 'received', 'validation_status' => 'pending', 'review_status' => 'pending_review', 'import_status' => 'not_imported',
            'processing_status' => 'not_started', 'validation_summary' => '{}', 'declared_coverage_start' => '2026-07-01',
            'declared_coverage_end' => '2026-07-31', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withSession(['admin_user' => ['role' => 'admin'], 'supabase_token_expires_at' => now()->addHour()->timestamp])
            ->get(route('admin.datasets.index', ['search' => 'CCPO_TEST_VALID_DO_NOT_IMPORT', 'status' => 'received', 'coverage_from' => '2026-07-01', 'coverage_to' => '2026-07-31']))
            ->assertOk()->assertSee('CCPO_TEST_VALID_DO_NOT_IMPORT.csv')->assertDontSee('local-only.csv');
    }

    public function test_admin_keeps_local_inventory_visible_and_surfaces_institutional_retrieval_failure(): void
    {
        $service = Mockery::mock(DatasetManagementService::class);
        $service->shouldReceive('inventory')->once()->andThrow(new \RuntimeException('database unavailable'));
        $service->shouldReceive('localInventory')->once()->andReturn([[
            'id' => (string) Str::uuid(), 'source_organization' => 'Local source', 'original_filename' => 'local-only.csv',
            'status' => 'received', 'uploaded_at' => now()->toIso8601String(), 'source_type' => 'admin_local_staging',
        ]]);
        $service->shouldReceive('coverageSummary')->once()->andReturn([
            'available' => false,
            'baseline_start' => null,
            'baseline_end' => null,
            'baseline_months' => null,
            'verified_cutoff' => null,
            'additional_months' => [],
            'readiness' => 'Operational coverage verification is unavailable.',
        ]);
        $this->app->instance(DatasetManagementService::class, $service);

        $this->withSession(['admin_user' => ['role' => 'admin'], 'supabase_token_expires_at' => now()->addHour()->timestamp])
            ->get(route('admin.datasets.index'))
            ->assertOk()->assertSee('Institutional submission inventory is temporarily unavailable')
            ->assertSee('local-only.csv');
    }

    public function test_original_retrieval_is_source_aware_and_ccpo_cannot_read_it(): void
    {
        config(['citypulse.portal_mode' => 'admin', 'dataset_management.metadata_store' => 'manifest']);
        Schema::dropIfExists('ccpo_dataset_submissions');
        Schema::create('ccpo_dataset_submissions', function ($table) {
            $table->uuid('id')->primary();
            $table->uuid('submitted_by')->nullable();
            $table->string('source_organization');
            $table->string('original_filename');
            $table->string('storage_path');
            $table->string('file_format');
            $table->unsignedBigInteger('file_size_bytes');
            $table->string('artifact_sha256');
            $table->string('source_type');
            $table->string('status');
            $table->string('validation_status');
            $table->string('review_status');
            $table->string('import_status');
            $table->string('processing_status');
            $table->text('validation_summary')->nullable();
            $table->date('declared_coverage_start')->nullable();
            $table->date('declared_coverage_end')->nullable();
            $table->timestamps();
        });
        $root = config('filesystems.disks.local.root');
        File::ensureDirectoryExists($root.'/dataset-management/uploads');
        File::ensureDirectoryExists($root.'/dataset-management');
        File::put($root.'/dataset-management/uploads/local.csv', 'local-original');
        File::put($root.'/dataset-management/uploads/institutional.csv', '');
        File::put($root.'/dataset-management/datasets.json', json_encode([
            ['id' => (string) Str::uuid(), 'source_type' => 'admin_local_staging', 'stored_path' => 'dataset-management/uploads/local.csv', 'status' => 'validating'],
            ['id' => (string) Str::uuid(), 'source_type' => 'ccpo_institutional_submission', 'stored_path' => 'dataset-management/uploads/institutional.csv', 'status' => 'received'],
        ]));
        $records = json_decode(File::get($root.'/dataset-management/datasets.json'), true);
        $localId = $records[0]['id'];
        $institutionalId = $records[1]['id'];
        DB::table('ccpo_dataset_submissions')->insert([
            'id' => $institutionalId, 'source_organization' => 'CCPO', 'original_filename' => 'institutional.csv',
            'storage_path' => 'dataset-management/uploads/institutional.csv', 'file_format' => 'csv',
            'file_size_bytes' => 20, 'artifact_sha256' => str_repeat('d', 64),
            'source_type' => 'ccpo_institutional_submission', 'status' => 'received',
            'validation_status' => 'pending', 'review_status' => 'pending_review',
            'import_status' => 'not_imported', 'processing_status' => 'not_started',
            'validation_summary' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withSession(['admin_user' => ['role' => 'admin', 'is_active' => true]])
            ->get(route('admin.datasets.index'));
        $this->assertSame('local-original', app(DatasetManagementService::class)->readOriginal($localId));

        Http::fake(['*/storage/v1/object/ccpo-datasets/*' => Http::response('institutional-original', 200)]);
        session(['admin_user' => ['role' => 'admin', 'is_active' => true], 'supabase_access_token' => 'admin-token']);
        $this->assertSame('institutional-original', app(DatasetManagementService::class)->readOriginal($institutionalId));

        session(['admin_user' => ['role' => 'ccpo', 'is_active' => true], 'supabase_access_token' => 'ccpo-token']);
        $this->expectException(\RuntimeException::class);
        app(DatasetManagementService::class)->readOriginal($institutionalId);
    }
}

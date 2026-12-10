<?php

namespace Tests\Unit;

use App\Services\DatasetManagementService;
use App\Services\HistoricalFeatureGenerationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use RuntimeException;

class HistoricalFeatureGenerationServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        foreach (['historical_import_records','crime_data','historical_month_coverage','historical_coverage_baselines'] as $table) Schema::dropIfExists($table);
        parent::tearDown();
    }

    public function test_unverified_legacy_baseline_cannot_generate_operational_features(): void
    {
        Schema::create('historical_coverage_baselines', function ($table) { $table->string('baseline_key')->primary(); $table->string('coverage_type'); $table->date('coverage_start'); $table->date('coverage_end'); $table->integer('source_record_count'); $table->integer('geographic_area_count'); $table->string('feature_dataset_fingerprint'); $table->string('evidence_reference'); $table->string('geographic_mapping_fingerprint'); $table->string('classification_mapping_fingerprint'); $table->string('feature_methodology_version'); $table->string('verified_by'); $table->timestamp('verified_at'); $table->boolean('verified'); $table->timestamps(); });
        Schema::create('historical_month_coverage', function ($table) { $table->date('month_start')->primary(); $table->string('status'); $table->boolean('confirmed_complete')->default(false); $table->boolean('geographic_coverage_confirmed')->default(false); $table->string('coverage_evidence_reference')->nullable(); $table->timestamps(); });
        Schema::create('crime_data', function ($table) { $table->bigInteger('crime_id')->primary(); $table->date('crime_date'); $table->string('severity'); });
        Schema::create('historical_import_records', function ($table) { $table->string('source_record_key')->primary(); $table->bigInteger('crime_id'); $table->string('canonical_area'); });
        $baselineFingerprint = hash('sha256', hash_file('sha256', config('predictive_analytics.training_feature_path')).hash_file('sha256', config('predictive_analytics.candidate_feature_path')));
        DB::table('historical_coverage_baselines')->insert(['baseline_key'=>'research-compatible','coverage_type'=>'operational','coverage_start'=>'2025-01-01','coverage_end'=>'2026-06-30','source_record_count'=>8226,'geographic_area_count'=>80,'feature_dataset_fingerprint'=>$baselineFingerprint,'evidence_reference'=>'isolated-test-baseline','geographic_mapping_fingerprint'=>'isolated-area-map','classification_mapping_fingerprint'=>'isolated-class-map','feature_methodology_version'=>'monthly-area-features-v1','verified_by'=>'test-admin','verified_at'=>now(),'verified'=>true,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('historical_month_coverage')->insert([
            ['month_start'=>'2026-07-01','status'=>'imported_complete','confirmed_complete'=>true,'geographic_coverage_confirmed'=>true,'coverage_evidence_reference'=>'isolated-test-july','created_at'=>now(),'updated_at'=>now()],
            ['month_start'=>'2026-08-01','status'=>'imported_complete','confirmed_complete'=>true,'geographic_coverage_confirmed'=>true,'coverage_evidence_reference'=>'isolated-test-august','created_at'=>now(),'updated_at'=>now()],
        ]);
        DB::table('crime_data')->insert([['crime_id'=>1,'crime_date'=>'2026-07-02','severity'=>'high'],['crime_id'=>2,'crime_date'=>'2026-08-03','severity'=>'medium']]);
        DB::table('historical_import_records')->insert([['source_record_key'=>'CCPO|1','crime_id'=>1,'canonical_area'=>'ADLAON'],['source_record_key'=>'CCPO|2','crime_id'=>2,'canonical_area'=>'ADLAON']]);

        $dataset = app(DatasetManagementService::class);
        $this->assertSame('2026-08-31', $dataset->latestContiguousEligibleCutoff());
        DB::table('historical_month_coverage')->where('month_start','2026-08-01')->update(['status'=>'incomplete']);
        $this->assertSame('2026-07-31', $dataset->latestContiguousEligibleCutoff());
        DB::table('historical_month_coverage')->where('month_start','2026-08-01')->update(['status'=>'imported_complete']);

        $this->expectException(RuntimeException::class);
        app(HistoricalFeatureGenerationService::class)->prepare('operational', '2026-08-31');
    }
}

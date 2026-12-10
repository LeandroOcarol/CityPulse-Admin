<?php

namespace Tests\Unit;

use App\Services\TemporalCrimeHeatmapService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TemporalCrimeHeatmapServiceTest extends TestCase
{
    private string $methodologyEvidence;

    protected function setUp(): void
    {
        parent::setUp();
        $this->methodologyEvidence = tempnam(sys_get_temp_dir(), 'citypulse-methodology-');
        file_put_contents($this->methodologyEvidence, 'isolated evidence fixture');
        config(['temporal_heatmap.methodology_verified' => true]);
        config(['temporal_heatmap.methodology_evidence_path' => $this->methodologyEvidence, 'temporal_heatmap.methodology_evidence_sha256' => hash_file('sha256', $this->methodologyEvidence)]);
        config(['temporal_heatmap.require_verified_boundary' => false]);
    }

    protected function tearDown(): void
    {
        foreach (['historical_import_records','crime_data','historical_month_coverage','historical_coverage_baselines'] as $table) Schema::dropIfExists($table);
        if (isset($this->methodologyEvidence) && is_file($this->methodologyEvidence)) @unlink($this->methodologyEvidence);
        parent::tearDown();
    }

    public function test_latest_and_three_month_periods_aggregate_actual_dated_coordinate_records(): void
    {
        Schema::create('historical_coverage_baselines', function ($table) { $table->string('baseline_key')->primary(); $table->string('coverage_type'); $table->date('coverage_start'); $table->date('coverage_end'); $table->boolean('verified'); $table->timestamps(); });
        Schema::create('historical_month_coverage', function ($table) { $table->date('month_start')->primary(); $table->string('status'); $table->boolean('confirmed_complete'); $table->boolean('geographic_coverage_confirmed'); $table->string('coverage_evidence_reference')->nullable(); $table->timestamps(); });
        Schema::create('crime_data', function ($table) { $table->bigInteger('crime_id')->primary(); $table->date('crime_date'); $table->decimal('latitude', 10, 7); $table->decimal('longitude', 10, 7); $table->integer('crime_count')->default(1); $table->string('severity'); });
        Schema::create('historical_import_records', function ($table) { $table->string('source_record_key')->primary(); $table->bigInteger('crime_id'); $table->boolean('coordinate_eligible')->default(false); });
        DB::table('historical_coverage_baselines')->insert(['baseline_key'=>'test','coverage_type'=>'operational','coverage_start'=>'2026-01-01','coverage_end'=>'2026-01-31','verified'=>true,'created_at'=>now(),'updated_at'=>now()]);
        foreach (['2026-02-01','2026-03-01','2026-04-01','2026-05-01','2026-06-01'] as $month) DB::table('historical_month_coverage')->insert(['month_start'=>$month,'status'=>'imported_complete','confirmed_complete'=>true,'geographic_coverage_confirmed'=>true,'coverage_evidence_reference'=>'fixture','created_at'=>now(),'updated_at'=>now()]);
        DB::table('crime_data')->insert([
            ['crime_id'=>1,'crime_date'=>'2026-04-05','latitude'=>10.30,'longitude'=>123.88,'crime_count'=>3,'severity'=>'medium'],
            ['crime_id'=>2,'crime_date'=>'2026-06-05','latitude'=>10.30,'longitude'=>123.88,'crime_count'=>3,'severity'=>'medium'],
        ]);
        DB::table('historical_import_records')->insert([['source_record_key'=>'one','crime_id'=>1,'coordinate_eligible'=>true],['source_record_key'=>'two','crime_id'=>2,'coordinate_eligible'=>true]]);
        $result = app(TemporalCrimeHeatmapService::class)->aggregate('last_3_complete_months');
        $this->assertTrue($result['metadata']['available']);
        $this->assertSame('2026-04-01', $result['metadata']['resolved_start']);
        $this->assertSame('2026-06-30', $result['metadata']['resolved_end']);
        $this->assertCount(1, $result['cells']);
        $this->assertSame(6, $result['cells'][0]['incident_count']);
    }

    public function test_missing_geographic_coordinates_returns_explicit_spatial_unavailable_state(): void
    {
        Schema::create('historical_coverage_baselines', function ($table) { $table->string('baseline_key')->primary(); $table->string('coverage_type'); $table->date('coverage_start'); $table->date('coverage_end'); $table->boolean('verified'); $table->timestamps(); });
        Schema::create('historical_month_coverage', function ($table) { $table->date('month_start')->primary(); $table->string('status'); $table->boolean('confirmed_complete'); $table->boolean('geographic_coverage_confirmed'); $table->string('coverage_evidence_reference')->nullable(); $table->timestamps(); });
        Schema::create('crime_data', function ($table) { $table->bigInteger('crime_id')->primary(); $table->date('crime_date'); $table->decimal('latitude', 10, 7)->nullable(); $table->decimal('longitude', 10, 7)->nullable(); $table->integer('crime_count')->default(1); $table->string('severity')->default('low'); });
        Schema::create('historical_import_records', function ($table) { $table->string('source_record_key')->primary(); $table->bigInteger('crime_id'); $table->boolean('coordinate_eligible')->default(false); });
        DB::table('historical_coverage_baselines')->insert(['baseline_key'=>'test','coverage_type'=>'operational','coverage_start'=>'2026-01-01','coverage_end'=>'2026-01-31','verified'=>true,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('historical_month_coverage')->insert(['month_start'=>'2026-02-01','status'=>'imported_complete','confirmed_complete'=>true,'geographic_coverage_confirmed'=>true,'coverage_evidence_reference'=>'fixture','created_at'=>now(),'updated_at'=>now()]);
        $result = app(TemporalCrimeHeatmapService::class)->aggregate('latest_complete_month');
        $this->assertContains($result['metadata']['spatial_coverage_status'], ['requires_coordinate_records', 'no_verified_incident_coordinates', 'no_publishable_coordinates', 'insufficient_spatial_data', 'test_boundary_override']);
    }
}

<?php

namespace Tests\Unit;

use App\Services\DatasetManagementService;
use App\Services\OperationalBaselineResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ForecastIntegrityControlsTest extends TestCase
{
    private array $files = [];

    protected function tearDown(): void
    {
        foreach (['historical_coverage_baselines','historical_month_coverage','historical_source_organizations','historical_import_records','crime_data'] as $table) Schema::dropIfExists($table);
        foreach ($this->files as $file) if (is_file($file)) @unlink($file);
        parent::tearDown();
    }

    public function test_multiple_verified_baselines_fail_without_active_selection(): void
    {
        Schema::create('historical_coverage_baselines', function ($table): void {
            $table->string('baseline_key')->primary(); $table->string('coverage_type'); $table->date('coverage_start'); $table->date('coverage_end'); $table->boolean('verified');
        });
        DB::table('historical_coverage_baselines')->insert([
            ['baseline_key'=>'one','coverage_type'=>'operational','coverage_start'=>'2025-01-01','coverage_end'=>'2025-01-31','verified'=>true],
            ['baseline_key'=>'two','coverage_type'=>'operational','coverage_start'=>'2025-02-01','coverage_end'=>'2025-02-28','verified'=>true],
        ]);
        $this->expectExceptionMessage('without an active selection');
        app(OperationalBaselineResolver::class)->resolve();
    }

    public function test_zero_reporting_requires_evidence_and_persists_without_a_crime_row(): void
    {
        Schema::create('historical_month_coverage', function ($table): void { $table->date('month_start')->primary(); $table->string('status')->nullable(); $table->boolean('confirmed_complete')->default(false); $table->boolean('geographic_coverage_confirmed')->default(false); $table->string('coverage_evidence_reference')->nullable(); $table->boolean('zero_reporting_confirmed')->default(false); $table->string('zero_reporting_source_organization')->nullable(); $table->string('zero_reporting_submission_identifier')->nullable(); $table->string('zero_reporting_confirmed_by')->nullable(); $table->timestamp('zero_reporting_confirmed_at')->nullable(); $table->text('zero_reporting_notes')->nullable(); $table->string('last_updated_by')->nullable(); foreach (['submitted_record_count','valid_record_count','observed_record_count','imported_record_count'] as $column) $table->unsignedInteger($column)->default(0); $table->timestamps(); });
        Schema::create('historical_source_organizations', function ($table): void { $table->string('organization_key')->primary(); $table->string('display_name'); $table->boolean('active')->default(true); });
        Schema::create('historical_import_records', function ($table): void { $table->string('source_record_key')->primary(); $table->unsignedBigInteger('crime_id'); });
        Schema::create('crime_data', function ($table): void { $table->unsignedBigInteger('crime_id')->primary(); $table->date('crime_date'); });
        DB::table('historical_source_organizations')->insert(['organization_key'=>'CCPO','display_name'=>'CCPO','active'=>true]);
        $result = app(DatasetManagementService::class)->confirmZeroReportingMonth('2026-02', 'CCPO', 'fixture-evidence-2026-02', 'admin-1', true, 'submission-1');
        $this->assertTrue($result['zero_reporting_confirmed']);
        $this->assertSame(0, DB::table('historical_month_coverage')->where('month_start','2026-02-01')->value('observed_record_count'));
        $this->assertSame(0, DB::table('crime_data')->count());
    }

    public function test_zero_reporting_rejects_existing_eligible_incident(): void
    {
        Schema::create('historical_month_coverage', function ($table): void { $table->date('month_start')->primary(); $table->string('status')->nullable(); $table->boolean('confirmed_complete')->default(false); $table->boolean('geographic_coverage_confirmed')->default(false); $table->string('coverage_evidence_reference')->nullable(); $table->boolean('zero_reporting_confirmed')->default(false); $table->string('zero_reporting_source_organization')->nullable(); $table->string('zero_reporting_submission_identifier')->nullable(); $table->string('zero_reporting_confirmed_by')->nullable(); $table->timestamp('zero_reporting_confirmed_at')->nullable(); $table->text('zero_reporting_notes')->nullable(); $table->string('last_updated_by')->nullable(); foreach (['submitted_record_count','valid_record_count','observed_record_count','imported_record_count'] as $column) $table->unsignedInteger($column)->default(0); $table->timestamps(); });
        Schema::create('historical_source_organizations', function ($table): void { $table->string('organization_key')->primary(); $table->string('display_name'); $table->boolean('active')->default(true); });
        Schema::create('historical_import_records', function ($table): void { $table->string('source_record_key')->primary(); $table->unsignedBigInteger('crime_id'); });
        Schema::create('crime_data', function ($table): void { $table->unsignedBigInteger('crime_id')->primary(); $table->date('crime_date'); });
        DB::table('historical_source_organizations')->insert(['organization_key'=>'CCPO','display_name'=>'CCPO','active'=>true]);
        DB::table('crime_data')->insert(['crime_id'=>1,'crime_date'=>'2026-02-03']);
        DB::table('historical_import_records')->insert(['source_record_key'=>'incident-1','crime_id'=>1]);
        $this->expectExceptionMessage('conflicts with existing eligible incident');
        app(DatasetManagementService::class)->confirmZeroReportingMonth('2026-02', 'CCPO', 'fixture-evidence-2026-02', 'admin-1');
    }
}

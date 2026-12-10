<?php

namespace Tests\Feature;

use Tests\TestCase;

class DeploymentPortabilityTest extends TestCase
{
    public function test_portal_and_storage_settings_are_provider_neutral(): void
    {
        $this->assertSame(['admin', 'ccpo'], config('citypulse.portal_modes'));
        $this->assertSame('local', config('dataset_management.disk'));
        $this->assertSame('manifest', config('dataset_management.metadata_store'));
        $this->assertArrayHasKey('s3', config('filesystems.disks'));
    }

    public function test_container_defers_environment_dependent_caching_to_startup(): void
    {
        $dockerfile = file_get_contents(base_path('Dockerfile'));
        $entrypoint = file_get_contents(base_path('docker/entrypoint.sh'));
        $phpIni = file_get_contents(base_path('docker/php.ini'));

        $this->assertIsString($dockerfile);
        $this->assertIsString($entrypoint);
        $this->assertIsString($phpIni);
        $this->assertStringContainsString('FROM php:8.3-apache', $dockerfile);
        $this->assertStringNotContainsString('RUN npm run build && php artisan config:cache', $dockerfile);
        $this->assertStringContainsString('php artisan config:cache', $entrypoint);
        $this->assertStringContainsString('APP_KEY must be provided', $entrypoint);
        $this->assertStringNotContainsString('php artisan migrate', $entrypoint);
        $this->assertStringContainsString('upload_max_filesize=50M', $phpIni);
        $this->assertStringContainsString('post_max_size=52M', $phpIni);
    }

    public function test_render_configuration_uses_no_paid_persistent_services(): void
    {
        $render = file_get_contents(base_path('render.yaml'));

        $this->assertIsString($render);
        $this->assertStringContainsString('plan: free', $render);
        $this->assertStringContainsString('healthCheckPath: /up', $render);
        $this->assertStringContainsString('DATASET_MANAGEMENT_METADATA_STORE', $render);
        $this->assertStringContainsString('SESSION_DRIVER', $render);
        $this->assertStringNotContainsString('persistentDisk', $render);
        $this->assertStringNotContainsString('worker', $render);
        $this->assertStringNotContainsString('cron', $render);
    }

    public function test_hosted_ccpo_does_not_configure_a_direct_database_or_storage_bypass(): void
    {
        $render = file_get_contents(base_path('render.yaml'));
        $env = file_get_contents(base_path('.env.example'));
        $service = file_get_contents(base_path('app/Services/SupabaseUserScopedClient.php'));
        $dataset = file_get_contents(base_path('app/Services/DatasetManagementService.php'));

        $this->assertIsString($render);
        $this->assertIsString($env);
        $this->assertIsString($service);
        $this->assertIsString($dataset);
        $this->assertStringNotContainsString('CCPO_DB_', $render);
        $this->assertStringNotContainsString('CCPO_DB_', $env);
        $this->assertStringContainsString('/rest/v1/', $service);
        $this->assertStringContainsString('/storage/v1/object/', $service);
        $this->assertStringNotContainsString("set_config('request.jwt.claim.sub'", $dataset);
    }

    public function test_security_sql_requires_auth_identity_and_server_owned_submission_fields(): void
    {
        $security = file_get_contents(base_path('database/sql/ccpo_security_migration.sql'));
        $submission = file_get_contents(base_path('database/sql/ccpo_portal_submission_migration.sql'));

        $this->assertIsString($security);
        $this->assertIsString($submission);
        $this->assertStringContainsString("role IN ('tourist', 'admin', 'ccpo')", $security);
        $this->assertStringContainsString('public.is_active_ccpo()', $submission);
        $this->assertStringNotContainsString('current_setting(\'request.jwt.claim.sub\'', $submission);
        $this->assertStringContainsString('GRANT INSERT (submitted_by, source_organization', $submission);
        $this->assertStringContainsString('ccpo_submission_review_check', $submission);
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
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
            ->assertSee('Stage and Validate')
            ->assertSee('never imports rows into operational tables');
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
}

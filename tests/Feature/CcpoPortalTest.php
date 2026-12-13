<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use App\Services\DatasetManagementService;
use Mockery;
use Tests\TestCase;

class CcpoPortalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['citypulse.portal_mode' => 'ccpo']);
        config([
            'services.supabase.url' => 'https://test.supabase.co',
            'services.supabase.key' => 'eyJhbGciOiJub25lIn0.eyJyb2xlIjoiYW5vbiJ9.signature',
        ]);
        $root = storage_path('framework/testing/ccpo-'.Str::uuid());
        File::ensureDirectoryExists($root);
        config(['filesystems.disks.local.root' => $root]);
    }

    public function test_ccpo_mode_exposes_only_ccpo_authentication_and_routes(): void
    {
        $this->get('/admin/login')->assertNotFound();
        $this->get('/admin/dashboard')->assertNotFound();
        $this->get(route('ccpo.login'))->assertOk()->assertSee('CCPO Data Portal');
    }

    public function test_ccpo_login_uses_the_finalized_login_presentation(): void
    {
        $response = $this->get(route('ccpo.login'));

        $response->assertOk()
            ->assertSee('images/citypulse-logo-symbol.png')
            ->assertSee('placeholder="Enter your email address"', false)
            ->assertSee('placeholder="Enter your password"', false)
            ->assertSee('id="ccpoTogglePassword"', false)
            ->assertSee('Authorized CCPO personnel only.')
            ->assertDontSee('Cebu City Police Office institutional access')
            ->assertDontSee('Uploaded files remain private and require administrative review.')
            ->assertDontSee('login-divider');
    }

    public function test_active_ccpo_session_can_access_portal_but_not_admin_routes(): void
    {
        $session = ['admin_user' => ['id' => (string) Str::uuid(), 'role' => 'ccpo', 'is_active' => true], 'supabase_token_expires_at' => now()->addHour()->timestamp];
        $this->withSession($session)->get(route('ccpo.dashboard'))->assertOk()->assertSee('Dashboard')->assertSee('Submit New Dataset')->assertDontSee('Institutional workspace')->assertDontSee('Manage historical crime dataset submissions.')->assertDontSee('Submission workflow');
        $this->withSession($session)->get(route('admin.dashboard'))->assertNotFound();
    }

    public function test_dashboard_counts_only_account_submissions_and_keeps_validation_separate_from_review(): void
    {
        $userId = (string) Str::uuid();
        $service = Mockery::mock(DatasetManagementService::class);
        $service->shouldReceive('inventory')->once()->andReturn([
            ['submitted_by' => $userId, 'original_filename' => 'pending.csv', 'validation_status' => 'validation_failed', 'review_status' => 'pending_review', 'uploaded_at' => '2026-12-01T00:00:00Z'],
            ['submitted_by' => $userId, 'original_filename' => 'approved.csv', 'validation_status' => 'ready_for_import', 'review_status' => 'approved', 'uploaded_at' => '2026-11-01T00:00:00Z'],
            ['submitted_by' => $userId, 'original_filename' => 'rejected.csv', 'validation_status' => 'validation_failed', 'review_status' => 'rejected', 'uploaded_at' => '2026-10-01T00:00:00Z'],
            ['submitted_by' => (string) Str::uuid(), 'original_filename' => 'other-user.csv', 'validation_status' => 'ready_for_import', 'review_status' => 'approved', 'uploaded_at' => '2026-12-02T00:00:00Z'],
        ]);
        $this->app->instance(DatasetManagementService::class, $service);

        $response = $this->withSession(['admin_user' => ['id' => $userId, 'role' => 'ccpo', 'is_active' => true], 'supabase_token_expires_at' => now()->addHour()->timestamp])->get(route('ccpo.dashboard'));

        $response->assertOk()->assertSee('Total Submissions')->assertSee('>3<', false)->assertSee('>1<', false)->assertSee('pending.csv')->assertSee('Pending review')->assertSee('Approved')->assertSee('Rejected')->assertDontSee('other-user.csv');
    }

    public function test_dashboard_uses_readable_coverage_dates_and_status_presentation(): void
    {
        $userId = (string) Str::uuid();
        $service = Mockery::mock(DatasetManagementService::class);
        $service->shouldReceive('inventory')->once()->andReturn([[
            'id' => (string) Str::uuid(),
            'submitted_by' => $userId,
            'original_filename' => 'july.csv',
            'source_organization' => 'Cebu City Police Office',
            'declared_coverage_start' => '2026-07-01',
            'declared_coverage_end' => '2026-07-31',
            'validation_status' => 'ready_for_import',
            'review_status' => 'pending_review',
            'uploaded_at' => '2026-12-01T00:00:00Z',
        ]]);
        $this->app->instance(DatasetManagementService::class, $service);

        $this->withSession(['admin_user' => ['id' => $userId, 'role' => 'ccpo', 'is_active' => true], 'supabase_token_expires_at' => now()->addHour()->timestamp])
            ->get(route('ccpo.dashboard'))
            ->assertOk()
            ->assertSee('Jul 1 – 31, 2026')
            ->assertSee('Ready for import')
            ->assertSee('Pending review')
            ->assertDontSee('Cebu City Police Office');
    }

    public function test_dashboard_and_history_distinguish_retrieval_failure_from_empty_data(): void
    {
        $service = Mockery::mock(DatasetManagementService::class);
        $service->shouldReceive('inventory')->twice()->andThrow(new \RuntimeException('temporary failure'));
        $this->app->instance(DatasetManagementService::class, $service);
        $session = ['admin_user' => ['id' => (string) Str::uuid(), 'role' => 'ccpo', 'is_active' => true], 'supabase_token_expires_at' => now()->addHour()->timestamp];

        $this->withSession($session)->get(route('ccpo.dashboard'))->assertOk()->assertSee('Unavailable')->assertSee('temporarily unavailable');
        $this->withSession($session)->get(route('ccpo.submissions.index'))->assertOk()->assertSee('temporarily unavailable')->assertDontSee('No submissions yet');
    }

    public function test_empty_history_and_submission_form_render_the_approved_ui_contract(): void
    {
        $service = Mockery::mock(DatasetManagementService::class);
        $service->shouldReceive('inventory')->once()->andReturn([]);
        $service->shouldReceive('maxUploadKilobytes')->once()->andReturn(51200);
        $this->app->instance(DatasetManagementService::class, $service);
        $session = ['admin_user' => ['id' => (string) Str::uuid(), 'role' => 'ccpo', 'is_active' => true], 'supabase_token_expires_at' => now()->addHour()->timestamp];

        $this->withSession($session)->get(route('ccpo.submissions.index'))->assertOk()->assertSee('No submissions yet')->assertSee('Your uploaded datasets will appear here.');
        $this->withSession($session)->get(route('ccpo.submissions.create'))->assertOk()->assertSee('Dataset Management')->assertSee('Submit New Dataset')->assertSee('Source Organization')->assertSee('Reporting Coverage Start')->assertSee('Reporting Coverage End')->assertSee('Choose Dataset File')->assertSee('Maximum 50 MB')->assertSee('Submission Review')->assertSee('Submit for Validation')->assertSee('readonly', false);
    }

    public function test_submission_history_filters_before_pagination_and_preserves_account_isolation(): void
    {
        $userId = (string) Str::uuid();
        $otherUserId = (string) Str::uuid();
        $records = [];
        foreach (range(1, 11) as $index) {
            $records[] = [
                'id' => (string) Str::uuid(),
                'submitted_by' => $userId,
                'original_filename' => 'account-'.$index.'.csv',
                'declared_coverage_start' => '2026-07-01',
                'declared_coverage_end' => '2026-07-31',
                'validation_status' => $index === 1 ? 'validation_failed' : 'ready_for_import',
                'review_status' => $index === 1 ? 'rejected' : 'pending_review',
                'uploaded_at' => now()->subDays($index)->toIso8601String(),
            ];
        }
        $records[] = ['id' => (string) Str::uuid(), 'submitted_by' => $otherUserId, 'original_filename' => 'other-account.csv', 'validation_status' => 'ready_for_import', 'review_status' => 'approved', 'uploaded_at' => now()->toIso8601String()];

        $service = Mockery::mock(DatasetManagementService::class);
        $service->shouldReceive('inventory')->once()->andReturn($records);
        $this->app->instance(DatasetManagementService::class, $service);
        $session = ['admin_user' => ['id' => $userId, 'role' => 'ccpo', 'is_active' => true], 'supabase_token_expires_at' => now()->addHour()->timestamp];

        $this->withSession($session)->get(route('ccpo.submissions.index', ['search' => 'account', 'validation_status' => 'ready_for_import', 'review_status' => 'pending_review']))
            ->assertOk()->assertSee('Showing')->assertSee('1')->assertSee('10')->assertSee('of')->assertSee('account-2.csv')->assertDontSee('account-1.csv')->assertDontSee('other-account.csv');
    }

    public function test_submission_history_paginates_and_distinguishes_empty_filters(): void
    {
        $userId = (string) Str::uuid();
        $records = collect(range(1, 11))->map(fn (int $index) => ['id' => (string) Str::uuid(), 'submitted_by' => $userId, 'original_filename' => 'report-'.$index.'.csv', 'validation_status' => 'ready_for_import', 'review_status' => 'pending_review', 'uploaded_at' => now()->subDays($index)->toIso8601String()])->all();
        $service = Mockery::mock(DatasetManagementService::class);
        $service->shouldReceive('inventory')->twice()->andReturn($records);
        $this->app->instance(DatasetManagementService::class, $service);
        $session = ['admin_user' => ['id' => $userId, 'role' => 'ccpo', 'is_active' => true], 'supabase_token_expires_at' => now()->addHour()->timestamp];

        $this->withSession($session)->get(route('ccpo.submissions.index', ['search' => 'report', 'page' => 2]))
            ->assertOk()->assertSee('Showing')->assertSee('11')->assertSee('of')->assertSee('report-11.csv');
        $this->withSession($session)->get(route('ccpo.submissions.index', ['search' => 'missing']))
            ->assertOk()->assertSee('No matching submissions')->assertDontSee('No submissions yet');
    }

    public function test_tourist_and_inactive_sessions_are_rejected(): void
    {
        $this->withSession(['admin_user' => ['role' => 'tourist'], 'supabase_token_expires_at' => now()->addHour()->timestamp])->get(route('ccpo.dashboard'))->assertForbidden();
        $this->withSession(['admin_user' => ['role' => 'ccpo', 'is_active' => false], 'supabase_token_expires_at' => now()->addHour()->timestamp])->get(route('ccpo.dashboard'))->assertForbidden();
        $this->flushSession();
        $this->get(route('ccpo.dashboard'))->assertRedirect(route('ccpo.login'));
    }

    public function test_invalid_portal_mode_fails_closed(): void
    {
        config(['citypulse.portal_mode' => 'invalid']);
        $this->get(route('ccpo.login'))->assertServerError();
    }

    public function test_ccpo_submission_is_owned_by_the_trusted_session_and_not_approved(): void
    {
        $userId = (string) Str::uuid();
        $session = ['admin_user' => ['id' => $userId, 'role' => 'ccpo', 'is_active' => true], 'supabase_token_expires_at' => now()->addHour()->timestamp];
        $file = UploadedFile::fake()->createWithContent('ccpo.csv', "dateCommitted,barangay,crimeType\n2026-01-01,LAHUG,INDEX CRIME\n");

        $this->withSession($session)->post(route('ccpo.submissions.store'), [
            'source_organization' => 'Forged Organization',
            'coverage_start' => '2026-01-01',
            'coverage_end' => '2026-01-31',
            'dataset' => $file,
        ])->assertRedirect(route('ccpo.submissions.index'));

        $manifest = json_decode((string) file_get_contents(config('filesystems.disks.local.root').'/dataset-management/datasets.json'), true);
        $record = $manifest[0] ?? [];
        $this->assertSame($userId, $record['submitted_by']);
        $this->assertSame(config('citypulse.ccpo_source_organization'), $record['source_organization']);
        $this->assertSame('pending_review', $record['review_status']);
        $this->assertSame('not_imported', $record['import_status']);
        $this->assertSame('not_started', $record['processing_status']);
    }

    public function test_production_equivalent_ccpo_authorization_uses_the_exact_profile_query(): void
    {
        $userId = (string) Str::uuid();
        Http::fake(['*/rest/v1/profiles*' => Http::response([[
            'id' => $userId, 'role' => 'ccpo', 'is_active' => true,
        ]], 200)]);

        $this->withSession([
            'admin_user' => ['id' => $userId, 'role' => 'ccpo'],
            'supabase_access_token' => 'test-user-token',
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->get(route('ccpo.dashboard'))->assertOk();

        Http::assertSent(function ($request) use ($userId) {
            return str_contains($request->url(), '/rest/v1/profiles')
                && str_contains($request->url(), 'select=id%2Crole%2Cis_active%2Cfirst_name%2Clast_name')
                && str_contains($request->url(), 'id=eq.'.rawurlencode($userId));
        });
    }

    public function test_profile_role_status_and_identity_mismatches_fail_closed(): void
    {
        $userId = (string) Str::uuid();
        Http::fake(['*/rest/v1/profiles*' => Http::sequence()
            ->push([['id' => $userId, 'role' => 'tourist', 'is_active' => true]], 200)
            ->push([['id' => $userId, 'role' => 'ccpo', 'is_active' => false]], 200)
            ->push([['id' => (string) Str::uuid(), 'role' => 'ccpo', 'is_active' => true]], 200)]);

        foreach (range(1, 3) as $index) {
            $this->withSession([
                'admin_user' => ['id' => $userId, 'role' => 'ccpo'],
                'supabase_access_token' => 'token-'.$index,
                'supabase_token_expires_at' => now()->addHour()->timestamp,
            ])->get(route('ccpo.dashboard'))->assertForbidden();
        }
    }

    public function test_profile_api_failure_and_expired_token_fail_closed(): void
    {
        $userId = (string) Str::uuid();
        Http::fake(['*/rest/v1/profiles*' => Http::response([], 503)]);

        $this->withSession([
            'admin_user' => ['id' => $userId, 'role' => 'ccpo'],
            'supabase_access_token' => 'test-user-token',
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->get(route('ccpo.dashboard'))->assertForbidden();

        $this->withSession([
            'admin_user' => ['id' => $userId, 'role' => 'ccpo'],
            'supabase_access_token' => 'expired-token',
            'supabase_token_expires_at' => now()->subMinute()->timestamp,
        ])->get(route('ccpo.dashboard'))->assertRedirect(route('ccpo.login'));
    }
}

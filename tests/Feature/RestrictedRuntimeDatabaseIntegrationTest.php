<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RestrictedRuntimeDatabaseIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!env('RUNTIME_INTEGRATION_PORT')) {
            $this->markTestSkipped(
                'Set RUNTIME_INTEGRATION_PORT to run the isolated PostgreSQL integration suite.'
            );
        }

        config([
            'database.default' => 'pgsql_runtime',
            'database.connections.pgsql_runtime' => [
                'driver' => 'pgsql',
                'host' => '127.0.0.1',
                'port' => (int) env('RUNTIME_INTEGRATION_PORT'),
                'database' => 'postgres',
                'username' => 'citypulse_laravel_runtime',
                'password' => (string) env('RUNTIME_INTEGRATION_PASSWORD'),
                'charset' => 'utf8',
                'prefix' => '',
                'search_path' => 'public',
                'sslmode' => 'disable',
            ],
            'services.incident_v2.enabled' => false,
            'database.connections.pgsql_fixture_admin' => [
                'driver' => 'pgsql',
                'host' => '127.0.0.1',
                'port' => (int) env('RUNTIME_INTEGRATION_PORT'),
                'database' => 'postgres',
                'username' => 'postgres',
                'password' => (string) env('RUNTIME_INTEGRATION_ADMIN_PASSWORD'),
                'charset' => 'utf8',
                'prefix' => '',
                'search_path' => 'public',
                'sslmode' => 'disable',
            ],
        ]);

        DB::purge('pgsql_runtime');
    }

    private function adminSession(): array
    {
        return [
            'admin_user' => [
                'id' => '22222222-2222-4222-8222-222222222222',
                'role' => 'admin',
            ],
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ];
    }

    public function test_read_only_admin_modules_use_the_restricted_runtime_connection(): void
    {
        $session = $this->adminSession();

        $this->withSession($session)
            ->get(route('admin.dashboard'))
            ->assertOk();

        $this->withSession($session)
            ->get(route('admin.incident-reports.index'))
            ->assertOk();

        $this->withSession($session)
            ->get(route('admin.incident-reports.show', 1))
            ->assertOk();

        $this->withSession($session)
            ->get(route('admin.tourist-accounts.index'))
            ->assertOk();

        $this->withSession($session)
            ->get(route('admin.tourist-accounts.show', '11111111-1111-4111-8111-111111111111'))
            ->assertOk();

        $this->withSession($session)
            ->get(route('admin.ratings-feedback.show', 1))
            ->assertOk();
    }

    public function test_notifications_controller_reads_from_the_restricted_runtime_connection(): void
    {
        $this->withSession($this->adminSession())
            ->get(route('admin.notifications.index'))
            ->assertOk()
            ->assertJsonPath('notifications.0.title', 'Synthetic notification');
    }

    public function test_notification_sync_initializes_watchers_and_marks_notifications_read(): void
    {
        $session = $this->adminSession();

        $this->withSession($session)
            ->post(route('admin.notifications.sync'))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('inserted_count', 0);

        DB::connection('pgsql_fixture_admin')->table('reviews')->insert([
            'user_id' => '11111111-1111-4111-8111-111111111111',
            'tourist_id' => 1,
            'rating' => 4,
            'comment' => 'Synthetic post-watcher review',
            'created_at' => now()->addMinute(),
        ]);

        $this->withSession($session)
            ->post(route('admin.notifications.sync'))
            ->assertOk()
            ->assertJsonPath('inserted_count', 1);

        $this->withSession($session)
            ->post(route('admin.notifications.sync'))
            ->assertOk()
            ->assertJsonPath('inserted_count', 0);

        $notificationId = DB::connection('pgsql_runtime')
            ->table('admin_notifications')
            ->where('source_type', 'review')
            ->where('source_id', '2')
            ->value('id');

        $this->withSession($session)
            ->post(route('admin.notifications.read', $notificationId))
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->withSession($session)
            ->post(route('admin.notifications.read-all'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
    }
}

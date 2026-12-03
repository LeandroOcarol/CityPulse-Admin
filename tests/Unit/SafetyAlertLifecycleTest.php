<?php

namespace Tests\Unit;

use App\Http\Controllers\SafetyAlertController;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SafetyAlertLifecycleTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        session()->flush();

        parent::tearDown();
    }

    public function test_effective_statuses_respect_enabled_state_and_exact_boundaries(): void
    {
        $controller = new SafetyAlertController();
        $now = Carbon::parse('2026-12-02 12:00:00', 'UTC');

        $this->assertSame('scheduled', $this->effectiveStatus($controller, [
            'is_active' => true,
            'starts_at' => '2026-12-02 12:00:01+00',
            'ends_at' => '2026-12-03 12:00:00+00',
        ], $now));

        $this->assertSame('active', $this->effectiveStatus($controller, [
            'is_active' => true,
            'starts_at' => '2026-12-02 12:00:00+00',
            'ends_at' => '2026-12-03 12:00:00+00',
        ], $now));

        $this->assertSame('expired', $this->effectiveStatus($controller, [
            'is_active' => true,
            'starts_at' => '2026-12-01 12:00:00+00',
            'ends_at' => '2026-12-02 12:00:00+00',
        ], $now));

        $this->assertSame('inactive', $this->effectiveStatus($controller, [
            'is_active' => false,
            'starts_at' => '2026-12-01 12:00:00+00',
            'ends_at' => null,
        ], $now));
    }

    public function test_open_ended_enabled_alert_is_active_after_start(): void
    {
        $controller = new SafetyAlertController();
        $now = Carbon::parse('2026-12-02 12:00:00', 'UTC');

        $this->assertSame('active', $this->effectiveStatus($controller, [
            'is_active' => true,
            'starts_at' => '2026-12-01 12:00:00+00',
            'ends_at' => null,
        ], $now));
    }

    public function test_timezone_conversion_preserves_manila_input_as_utc(): void
    {
        $controller = new SafetyAlertController();
        $method = new \ReflectionMethod($controller, 'toUtc');
        $method->setAccessible(true);

        $converted = $method->invoke($controller, 'December 2, 2026 8:00 PM');

        $this->assertSame('2026-12-02 12:00:00', $converted->format('Y-m-d H:i:s'));
        $this->assertSame('UTC', $converted->getTimezone()->getName());
    }

    public function test_existing_date_contract_rejects_end_before_start(): void
    {
        $validator = Validator::make([
            'starts_at' => '2026-12-02 10:00',
            'ends_at' => '2026-12-02 09:59',
        ], [
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('ends_at', $validator->errors()->toArray());
    }

    public function test_controller_rejects_missing_invalid_and_expired_admin_sessions(): void
    {
        $controller = new SafetyAlertController();

        $this->assertAuthorizationFailure($controller, [], 403);
        $this->assertAuthorizationFailure($controller, [
            'admin_user' => [
                'id' => 'not-a-uuid',
                'role' => 'admin',
            ],
            'supabase_access_token' => 'token',
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ], 403);
        $this->assertAuthorizationFailure($controller, [
            'admin_user' => [
                'id' => '00000000-0000-4000-8000-000000000001',
                'role' => 'tourist',
            ],
            'supabase_access_token' => 'token',
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ], 403);
        $this->assertAuthorizationFailure($controller, [
            'admin_user' => [
                'id' => '00000000-0000-4000-8000-000000000001',
                'role' => 'admin',
            ],
            'supabase_access_token' => 'token',
            'supabase_token_expires_at' => now()->subSecond()->timestamp,
        ], 401);
    }

    public function test_controller_accepts_a_valid_administrator_session(): void
    {
        session([
            'admin_user' => [
                'id' => '00000000-0000-4000-8000-000000000001',
                'role' => 'admin',
            ],
            'supabase_access_token' => 'token',
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ]);

        $controller = new SafetyAlertController();
        $method = new \ReflectionMethod($controller, 'requireAdmin');
        $method->setAccessible(true);

        $this->assertSame(
            '00000000-0000-4000-8000-000000000001',
            $method->invoke($controller)
        );
    }

    private function effectiveStatus(
        SafetyAlertController $controller,
        array $attributes,
        Carbon $now,
    ): string {
        $method = new \ReflectionMethod($controller, 'effectiveStatus');
        $method->setAccessible(true);

        return $method->invoke($controller, (object) $attributes, $now);
    }

    private function assertAuthorizationFailure(
        SafetyAlertController $controller,
        array $session,
        int $status,
    ): void {
        session($session);
        $method = new \ReflectionMethod($controller, 'requireAdmin');
        $method->setAccessible(true);

        try {
            $method->invoke($controller);
            $this->fail('Expected authorization to fail.');
        } catch (HttpException $exception) {
            $this->assertSame($status, $exception->getStatusCode());
        }

        session()->flush();
    }
}

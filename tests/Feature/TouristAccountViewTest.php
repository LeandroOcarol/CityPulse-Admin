<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class TouristAccountViewTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_tourist_account_view_contains_only_masked_contact_data(): void
    {
        $html = view('admin.tourist-accounts.show', [
            'tourist' => (object) [
                'id' => 'tourist-00000000-0000-4000-8000-000000000001',
                'first_name' => 'Alexandria',
                'last_name' => 'Longsurname',
                'profile_image_url' => null,
                'is_active' => true,
                'created_at' => Carbon::parse('2026-01-15 09:30:00'),
                'last_sign_in_at' => null,
            ],
            'maskedPhoneNumber' => str_repeat("\u{2022}", 8) . '468',
            'maskedEmail' => str_repeat("\u{2022}", 8) . 'er@gmail.com',
            'tripCount' => 0,
            'completedTrips' => 0,
            'reviewCount' => 1200,
            'incidentCount' => 3,
        ])->render();

        self::assertStringContainsString(str_repeat("\u{2022}", 8) . '468', $html);
        self::assertStringContainsString(str_repeat("\u{2022}", 8) . 'er@gmail.com', $html);
        self::assertStringContainsString('User ID', $html);
        self::assertStringContainsString('Deactivate Account', $html);
        self::assertStringContainsString('Deactivate Account?\\n\\nThis tourist', $html);
        self::assertStringContainsString('Never', $html);
        self::assertStringContainsString('Total Trips', $html);
        self::assertStringNotContainsString('sampleuser@gmail.com', $html);
        self::assertStringNotContainsString('09123456468', $html);
        self::assertStringNotContainsString('tourist-profile-role', $html);
        self::assertStringNotContainsString('>Status<', $html);
    }

    public function test_inactive_tourist_account_view_uses_activation_presentation(): void
    {
        $html = view('admin.tourist-accounts.show', [
            'tourist' => (object) [
                'id' => 'tourist-00000000-0000-4000-8000-000000000002',
                'first_name' => 'Inactive',
                'last_name' => 'Tourist',
                'profile_image_url' => null,
                'is_active' => false,
                'created_at' => null,
                'last_sign_in_at' => null,
            ],
            'maskedPhoneNumber' => null,
            'maskedEmail' => 'Unavailable',
            'tripCount' => 0,
            'completedTrips' => 0,
            'reviewCount' => 0,
            'incidentCount' => 0,
        ])->render();

        self::assertStringContainsString('Activate Account', $html);
        self::assertStringContainsString('Activate Account?\\n\\nThis will restore the tourist', $html);
        self::assertStringContainsString('Inactive', $html);
        self::assertStringContainsString('Not provided', $html);
        self::assertStringContainsString('Unavailable', $html);
        self::assertStringNotContainsString('Reactivate Account', $html);
    }

    public function test_status_action_requires_an_authenticated_admin(): void
    {
        $response = $this->patch(route('admin.tourist-accounts.status', 'tourist-id'), [
            'is_active' => 0,
        ]);

        $response->assertRedirect(route('admin.login'));
    }

    public function test_status_action_updates_only_tourist_profiles(): void
    {
        $query = Mockery::mock();
        $query->shouldReceive('where')->once()->with('id', 'tourist-id')->andReturnSelf();
        $query->shouldReceive('where')->once()->with('role', 'tourist')->andReturnSelf();
        $query->shouldReceive('update')->once()->with(['is_active' => false])->andReturn(1);

        DB::shouldReceive('table')->once()->with('profiles')->andReturn($query);

        $response = $this->withSession([
            'admin_user' => ['id' => 'admin-id', 'role' => 'admin'],
            'supabase_token_expires_at' => now()->addHour()->timestamp,
        ])->patch(route('admin.tourist-accounts.status', 'tourist-id'), [
            'is_active' => 0,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', 'Tourist account deactivated successfully.');
    }
}

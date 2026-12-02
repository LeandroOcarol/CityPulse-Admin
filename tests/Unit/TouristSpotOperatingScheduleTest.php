<?php

namespace Tests\Unit;

use App\Services\TouristSpotOperatingSchedule;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class TouristSpotOperatingScheduleTest extends TestCase
{
    private function rows(array $overrides = []): array
    {
        $rows = collect(range(1, 7))->map(fn ($day) => [
            'day_of_week' => $day,
            'status' => 'closed',
            'opens_at' => null,
            'closes_at' => null,
            'is_24_hours' => false,
        ])->all();
        foreach ($overrides as $day => $row) $rows[$day - 1] = array_merge($rows[$day - 1], $row);
        return $rows;
    }

    public function test_rejects_duplicate_weekdays(): void
    {
        $rows = $this->rows();
        $rows[1]['day_of_week'] = 1;
        $this->expectException(InvalidArgumentException::class);
        (new TouristSpotOperatingSchedule())->normalize($rows);
    }

    public function test_rejects_equal_times_without_24_hours(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new TouristSpotOperatingSchedule())->normalize($this->rows([
            1 => ['status' => 'open', 'opens_at' => '09:00', 'closes_at' => '09:00'],
        ]));
    }

    public function test_accepts_overnight_and_24_hour_rows(): void
    {
        $rows = (new TouristSpotOperatingSchedule())->normalize($this->rows([
            1 => ['status' => 'open', 'opens_at' => '22:00', 'closes_at' => '02:00'],
            2 => ['status' => 'open', 'is_24_hours' => true],
        ]));
        self::assertSame('22:00', $rows[0]['opens_at']);
        self::assertTrue($rows[1]['is_24_hours']);
    }

    public function test_handles_previous_day_overnight_status(): void
    {
        $service = new TouristSpotOperatingSchedule();
        $rows = $service->normalize($this->rows([
            1 => ['status' => 'open', 'opens_at' => '22:00', 'closes_at' => '02:00'],
            2 => ['status' => 'unknown'],
        ]));
        self::assertSame('Open Now', $service->currentStatus($rows, CarbonImmutable::parse('2026-12-01 01:30', 'Asia/Manila')));
        self::assertSame('Hours Unknown', $service->currentStatus($rows, CarbonImmutable::parse('2026-12-01 10:00', 'Asia/Manila')));
    }

    public function test_overnight_interval_belongs_to_opening_day(): void
    {
        $service = new TouristSpotOperatingSchedule();
        $rows = $service->normalize($this->rows([
            2 => ['status' => 'open', 'opens_at' => '22:00', 'closes_at' => '02:00'],
            3 => ['status' => 'closed'],
        ]));

        self::assertSame('Closed Now', $service->currentStatus($rows, CarbonImmutable::parse('2026-12-01 01:00', 'Asia/Manila')));
        self::assertSame('Open Now', $service->currentStatus($rows, CarbonImmutable::parse('2026-12-01 22:00', 'Asia/Manila')));
        self::assertSame('Open Now', $service->currentStatus($rows, CarbonImmutable::parse('2026-12-02 01:00', 'Asia/Manila')));
        self::assertSame('Closed Now', $service->currentStatus($rows, CarbonImmutable::parse('2026-12-02 02:00', 'Asia/Manila')));
    }

    public function test_sunday_overnight_carries_into_monday_only(): void
    {
        $service = new TouristSpotOperatingSchedule();
        $rows = $service->normalize($this->rows([
            1 => ['status' => 'closed'],
            7 => ['status' => 'open', 'opens_at' => '22:00', 'closes_at' => '02:00'],
        ]));

        self::assertSame('Open Now', $service->currentStatus($rows, CarbonImmutable::parse('2026-12-07 01:00', 'Asia/Manila')));
        self::assertSame('Closed Now', $service->currentStatus($rows, CarbonImmutable::parse('2026-12-07 02:00', 'Asia/Manila')));
        self::assertSame('Closed Now', $service->currentStatus($rows, CarbonImmutable::parse('2026-12-06 21:59', 'Asia/Manila')));
        self::assertSame('Open Now', $service->currentStatus($rows, CarbonImmutable::parse('2026-12-06 22:00', 'Asia/Manila')));
    }

    public function test_incomplete_schedule_is_always_hours_unknown(): void
    {
        $service = new TouristSpotOperatingSchedule();
        $rows = $this->rows([
            1 => ['status' => 'open', 'opens_at' => '22:00', 'closes_at' => '02:00'],
        ]);
        array_pop($rows);

        self::assertSame('Hours Unknown', $service->currentStatus($rows, CarbonImmutable::parse('2026-12-01 23:00', 'Asia/Manila')));
    }

    public function test_groups_weekend_wrap_and_summary(): void
    {
        $service = new TouristSpotOperatingSchedule();
        $rows = $service->normalize($this->rows([
            1 => ['status' => 'closed'], 2 => ['status' => 'open', 'opens_at' => '09:00', 'closes_at' => '16:00'],
            3 => ['status' => 'open', 'opens_at' => '09:00', 'closes_at' => '16:00'], 4 => ['status' => 'open', 'opens_at' => '09:00', 'closes_at' => '16:00'],
            5 => ['status' => 'open', 'opens_at' => '09:00', 'closes_at' => '16:00'], 6 => ['status' => 'open', 'opens_at' => '09:00', 'closes_at' => '16:00'],
            7 => ['status' => 'closed'],
        ]));
        self::assertStringContainsString('Tuesday–Saturday', $service->summary($rows));
        self::assertStringContainsString('Sunday–Monday: Closed', $service->summary($rows));
    }
}

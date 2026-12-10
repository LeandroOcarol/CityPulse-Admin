<?php

namespace Tests\Unit;

use App\Services\TouristDensityAggregator;
use App\Services\TouristDensityDemoDataset;
use Carbon\Carbon;
use Tests\TestCase;

class TouristDensityAggregatorTest extends TestCase
{
    public function test_demo_dataset_produces_only_eligible_privacy_thresholded_grids(): void
    {
        $now = Carbon::parse('2026-12-03 12:00:00', 'UTC');
        $areas = app(TouristDensityAggregator::class)->aggregate(
            app(TouristDensityDemoDataset::class)->rows($now),
            $now
        );

        self::assertCount(2, $areas);
        self::assertSame([8, 7], array_column($areas, 'tourist_count'));
        self::assertSame([
            ['latitude' => 10.31, 'longitude' => 123.91, 'tourist_count' => 8],
            ['latitude' => 10.31, 'longitude' => 123.89, 'tourist_count' => 7],
        ], $areas);
    }

    public function test_grid_boundaries_and_freshness_boundary_match_production_rules(): void
    {
        $now = Carbon::parse('2026-12-03 12:00:00', 'UTC');
        $rows = [];
        for ($i = 0; $i < 5; $i++) {
            $rows[] = [
                'user_id' => 'boundary-' . $i,
                'latitude' => 10.30 + ($i === 0 ? 0.0 : 0.001),
                'longitude' => 123.90 + ($i === 0 ? 0.0 : 0.001),
                'updated_at' => $now->copy()->subMinutes(15),
                'role' => 'tourist',
                'is_active' => true,
            ];
        }

        self::assertSame([
            ['latitude' => 10.31, 'longitude' => 123.91, 'tourist_count' => 5],
        ], app(TouristDensityAggregator::class)->aggregate($rows, $now));

        $rows[0]['updated_at'] = $now->copy()->subMinutes(15)->subSecond();
        self::assertSame([], app(TouristDensityAggregator::class)->aggregate($rows, $now));
    }

    public function test_four_distinct_tourists_are_suppressed_and_repeated_updates_do_not_inflate_counts(): void
    {
        $now = Carbon::parse('2026-12-03 12:00:00', 'UTC');
        $rows = [];
        for ($i = 1; $i <= 4; $i++) {
            $rows[] = [
                'user_id' => 'repeat-' . $i,
                'latitude' => 10.316,
                'longitude' => 123.905,
                'updated_at' => $now->copy()->subMinutes(2),
                'role' => 'tourist',
                'is_active' => true,
            ];
            $rows[] = $rows[array_key_last($rows)];
        }

        self::assertSame([], app(TouristDensityAggregator::class)->aggregate($rows, $now));
        $rows[] = [
            'user_id' => 'repeat-5',
            'latitude' => 10.316,
            'longitude' => 123.905,
            'updated_at' => $now->copy()->subMinutes(2),
            'role' => 'tourist',
            'is_active' => true,
        ];
        self::assertSame(5, app(TouristDensityAggregator::class)->aggregate($rows, $now)[0]['tourist_count']);
    }
}

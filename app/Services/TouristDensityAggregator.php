<?php

namespace App\Services;

use Carbon\CarbonInterface;

class TouristDensityAggregator
{
    public const GRID_SIZE = 0.02;
    public const ACTIVITY_WINDOW_MINUTES = 15;
    public const MINIMUM_GROUP_SIZE = 5;

    /**
     * Aggregate synthetic rows using the same grid, freshness, active-tourist,
     * distinct-tourist, and minimum-group rules as the production SQL query.
     *
     * @param iterable<array{user_id:string, latitude:float, longitude:float, updated_at:CarbonInterface, role:string, is_active:bool}> $rows
     * @return list<array{latitude:float, longitude:float, tourist_count:int}>
     */
    public function aggregate(iterable $rows, CarbonInterface $now): array
    {
        $cutoff = $now->copy()->subMinutes(self::ACTIVITY_WINDOW_MINUTES);
        $groups = [];

        foreach ($rows as $row) {
            if (($row['role'] ?? null) !== 'tourist'
                || ($row['is_active'] ?? false) !== true
                || $row['updated_at']->lt($cutoff)
                || $row['updated_at']->gt($now)
            ) {
                continue;
            }

            $latitudeGrid = (int) floor($row['latitude'] / self::GRID_SIZE);
            $longitudeGrid = (int) floor($row['longitude'] / self::GRID_SIZE);
            $key = $latitudeGrid . ':' . $longitudeGrid;

            $groups[$key] ??= [
                'latitude_grid' => $latitudeGrid,
                'longitude_grid' => $longitudeGrid,
                'user_ids' => [],
            ];
            $groups[$key]['user_ids'][$row['user_id']] = true;
        }

        $areas = [];
        foreach ($groups as $group) {
            $count = count($group['user_ids']);
            if ($count < self::MINIMUM_GROUP_SIZE) {
                continue;
            }

            $areas[] = [
                'latitude' => round(($group['latitude_grid'] + 0.5) * self::GRID_SIZE, 5),
                'longitude' => round(($group['longitude_grid'] + 0.5) * self::GRID_SIZE, 5),
                'tourist_count' => $count,
            ];
        }

        usort($areas, fn (array $left, array $right): int =>
            $right['tourist_count'] <=> $left['tourist_count']);

        return array_values($areas);
    }
}

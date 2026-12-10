<?php

namespace App\Services;

use Carbon\CarbonInterface;

class TouristDensityDemoDataset
{
    /** @return list<array{user_id:string, latitude:float, longitude:float, updated_at:CarbonInterface, role:string, is_active:bool}> */
    public function rows(CarbonInterface $now): array
    {
        $rows = [];
        $add = function (string $id, float $latitude, float $longitude, int $minutesAgo = 3, bool $active = true) use (&$rows, $now): void {
            $rows[] = [
                'user_id' => $id,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'updated_at' => $now->copy()->subMinutes($minutesAgo),
                'role' => 'tourist',
                'is_active' => $active,
            ];
        };

        // Cebu Business Park: 8 eligible tourists, plus repeated updates.
        for ($i = 1; $i <= 8; $i++) {
            $add('demo-tourist-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), 10.316 + ($i % 2) * 0.001, 123.905 + ($i % 3) * 0.001);
        }
        $add('demo-tourist-01', 10.317, 123.906, 2);
        $add('demo-tourist-02', 10.316, 123.907, 1);

        // Fuente Osmeña: 7 eligible tourists.
        for ($i = 9; $i <= 15; $i++) {
            $add('demo-tourist-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), 10.311 + ($i % 2) * 0.001, 123.895 + ($i % 3) * 0.001);
        }

        // Colon: 4 eligible tourists, intentionally suppressed by the privacy threshold.
        for ($i = 16; $i <= 19; $i++) {
            $add('demo-tourist-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), 10.296 + ($i % 2) * 0.001, 123.899 + ($i % 2) * 0.001);
        }

        // Inactive tourists are excluded even though their timestamps are fresh.
        for ($i = 20; $i <= 22; $i++) {
            $add('demo-tourist-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), 10.317, 123.905, 2, false);
        }

        // Stale tourists are outside the 15-minute production freshness window.
        for ($i = 23; $i <= 25; $i++) {
            $add('demo-tourist-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), 10.311, 123.895, 16);
        }

        // Three repeated fresh records keep the fixture near thirty rows and
        // exercise distinct counting without adding visible grid members.
        for ($i = 26; $i <= 28; $i++) {
            $add('demo-tourist-' . str_pad((string) (16 + (($i - 26) % 4)), 2, '0', STR_PAD_LEFT), 10.296, 123.899, 3);
        }

        return $rows;
    }
}

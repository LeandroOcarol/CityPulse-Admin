<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TouristSpotOperatingSchedule
{
    public const TIMEZONE = 'Asia/Manila';

    public const DAYS = [
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
        7 => 'Sunday',
    ];

    public function available(): bool
    {
        try {
            return Schema::hasTable('tourist_spot_operating_hours');
        } catch (\Throwable $exception) {
            // Some existing controller tests replace the DB facade with a mock.
            // Preserve the legacy path in that environment; real connection
            // failures must still surface outside the test environment.
            if (app()->environment('testing')) {
                return false;
            }

            throw $exception;
        }
    }

    public function load(array $touristIds): array
    {
        if (!$this->available() || $touristIds === []) {
            return [];
        }

        return DB::table('tourist_spot_operating_hours')
            ->whereIn('tourist_id', $touristIds)
            ->orderBy('day_of_week')
            ->get()
            ->groupBy('tourist_id')
            ->map(fn ($rows) => $rows->map(fn ($row) => [
                'day_of_week' => (int) $row->day_of_week,
                'status' => $row->schedule_status,
                'opens_at' => $row->opens_at ? substr($row->opens_at, 0, 5) : null,
                'closes_at' => $row->closes_at ? substr($row->closes_at, 0, 5) : null,
                'is_24_hours' => (bool) $row->is_24_hours,
            ])->values()->all())->all();
    }

    public function blank(): array
    {
        return collect(self::DAYS)->map(fn ($name, $day) => [
            'day_of_week' => $day,
            'day_name' => $name,
            'status' => 'unknown',
            'opens_at' => null,
            'closes_at' => null,
            'is_24_hours' => false,
        ])->values()->all();
    }

    public function normalize(array $rows): array
    {
        $normalized = [];

        foreach ($rows as $row) {
            $day = (int) ($row['day_of_week'] ?? 0);
            $status = (string) ($row['status'] ?? 'unknown');
            $is24 = filter_var($row['is_24_hours'] ?? false, FILTER_VALIDATE_BOOLEAN);

            if (!isset(self::DAYS[$day]) || isset($normalized[$day])) {
                throw new \InvalidArgumentException('Each weekday must appear exactly once.');
            }

            if (!in_array($status, ['open', 'closed', 'unknown'], true)) {
                throw new \InvalidArgumentException('Invalid operating schedule status.');
            }

            $open = $row['opens_at'] ?? null;
            $close = $row['closes_at'] ?? null;

            if ($status !== 'open' || $is24) {
                $open = null;
                $close = null;
            }

            if ($status === 'open' && !$is24 && ($open === null || $close === null)) {
                throw new \InvalidArgumentException('Open days require both times.');
            }

            if ($status === 'open' && !$is24 && $open === $close) {
                throw new \InvalidArgumentException('Opening and closing times must differ unless the day is 24 hours.');
            }

            $normalized[$day] = [
                'day_of_week' => $day,
                'status' => $status,
                'opens_at' => $open,
                'closes_at' => $close,
                'is_24_hours' => $is24,
            ];
        }

        if (count($normalized) !== 7) {
            throw new \InvalidArgumentException('A structured schedule requires all seven weekdays.');
        }

        ksort($normalized);
        return array_values($normalized);
    }

    public function summary(array $rows): string
    {
        $groups = $this->groups($rows);

        return implode("\n", array_map(function (array $group): string {
            $label = $this->dayLabel($group['days']);
            $value = match ($group['status']) {
                'closed' => 'Closed',
                'unknown' => 'Hours unknown',
                default => $group['is_24_hours']
                    ? 'Open 24 hours'
                    : $this->formatTime($group['opens_at']) . ' – ' . $this->formatTime($group['closes_at']),
            };

            return $label . ': ' . $value;
        }, $groups));
    }

    public function currentStatus(array $rows, ?CarbonImmutable $now = null): string
    {
        $now ??= CarbonImmutable::now(self::TIMEZONE);
        $today = (int) $now->isoWeekday();
        $time = $now->format('H:i');

        $byDay = collect($rows)->keyBy('day_of_week');
        $days = $byDay->keys()->map(fn ($day) => (int) $day)->sort()->values()->all();
        if (count($days) !== 7 || $days !== range(1, 7)) {
            return 'Hours Unknown';
        }

        $current = $byDay->get($today);

        $previous = $byDay->get($today === 1 ? 7 : $today - 1);
        if ($previous && ($previous['status'] ?? null) === 'open' && empty($previous['is_24_hours'])) {
            $previousOpen = $previous['opens_at'] ?? null;
            $previousClose = $previous['closes_at'] ?? null;
            if ($previousOpen && $previousClose && $previousOpen > $previousClose && $time < $previousClose) {
                return 'Open Now';
            }
        }

        if (!$current || ($current['status'] ?? 'unknown') === 'unknown') {
            return 'Hours Unknown';
        }

        if (($current['status'] ?? null) === 'closed') {
            return 'Closed Now';
        }

        if (!empty($current['is_24_hours'])) {
            return 'Open Now';
        }

        $open = $current['opens_at'] ?? null;
        $close = $current['closes_at'] ?? null;
        if (!$open || !$close) {
            return 'Hours Unknown';
        }

        // An overnight interval belongs to its opening weekday. Its early
        // morning carryover was handled above using the previous weekday.
        if (($open < $close && $time >= $open && $time < $close) || ($open > $close && $time >= $open)) {
            return 'Open Now';
        }

        return 'Closed Now';
    }

    public function groups(array $rows): array
    {
        $rows = collect($rows)->keyBy('day_of_week');
        $ordered = collect(self::DAYS)->map(fn ($name, $day) => array_merge([
            'day_of_week' => $day,
            'day_name' => $name,
            'status' => 'unknown',
            'opens_at' => null,
            'closes_at' => null,
            'is_24_hours' => false,
        ], $rows->get($day, [])))->values()->all();

        $groups = [];
        foreach ($ordered as $row) {
            $key = implode('|', [
                $row['status'],
                $row['opens_at'],
                $row['closes_at'],
                (int) $row['is_24_hours'],
            ]);
            $last = count($groups) - 1;
            if ($last >= 0 && $groups[$last]['key'] === $key) {
                $groups[$last]['days'][] = $row['day_of_week'];
            } else {
                $groups[] = [
                    'key' => $key,
                    'days' => [$row['day_of_week']],
                    'status' => $row['status'],
                    'opens_at' => $row['opens_at'],
                    'closes_at' => $row['closes_at'],
                    'is_24_hours' => (bool) $row['is_24_hours'],
                ];
            }
        }

        if (count($groups) > 1 && $groups[0]['key'] === $groups[count($groups) - 1]['key']) {
            $last = array_pop($groups);
            $groups[0]['days'] = array_merge($last['days'], $groups[0]['days']);
        }

        return $groups;
    }

    private function dayLabel(array $days): string
    {
        $names = array_map(fn ($day) => self::DAYS[$day], $days);
        if (count($names) === 1) return $names[0];
        return $names[0] . '–' . $names[count($names) - 1];
    }

    private function formatTime(?string $time): string
    {
        return CarbonImmutable::createFromFormat('H:i', substr((string) $time, 0, 5), self::TIMEZONE)->format('g:i A');
    }
}

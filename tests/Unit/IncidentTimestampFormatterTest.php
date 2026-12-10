<?php

namespace Tests\Unit;

use App\Services\IncidentTimestampFormatter;
use Carbon\Carbon;
use Tests\TestCase;

class IncidentTimestampFormatterTest extends TestCase
{
    public function test_utc_timestamp_is_displayed_in_philippine_time(): void
    {
        self::assertSame(
            'December 03, 2026 08:00 PM',
            IncidentTimestampFormatter::dateTime('2026-12-03T12:00:00Z')
        );
    }

    public function test_conversion_crossing_midnight_is_correct(): void
    {
        self::assertSame(
            'December 04, 2026 02:30 AM',
            IncidentTimestampFormatter::dateTime('2026-12-03T18:30:00Z')
        );
    }

    public function test_explicit_offset_is_respected(): void
    {
        self::assertSame(
            'December 03, 2026 08:00 PM',
            IncidentTimestampFormatter::dateTime('2026-12-03T20:00:00+08:00')
        );
    }

    public function test_already_manila_timestamp_is_not_shifted_twice(): void
    {
        $timestamp = Carbon::parse('2026-12-03T20:00:00+08:00');

        self::assertSame(
            'December 03, 2026 08:00 PM',
            IncidentTimestampFormatter::dateTime($timestamp)
        );
    }

    public function test_unknown_and_null_values_remain_empty(): void
    {
        self::assertNull(IncidentTimestampFormatter::dateTime(null));
        self::assertNull(IncidentTimestampFormatter::dateTime(''));
        self::assertNull(IncidentTimestampFormatter::dateTime('not-a-timestamp'));
    }

    public function test_date_format_does_not_change_the_stored_value(): void
    {
        $stored = '2026-12-03T12:00:00Z';

        self::assertSame('Dec 03, 2026', IncidentTimestampFormatter::date($stored));
        self::assertSame('2026-12-03T12:00:00Z', $stored);
    }

    public function test_incident_list_and_detail_use_the_shared_formatter(): void
    {
        $list = file_get_contents(resource_path('views/admin/incident-reports/index.blade.php'));
        $detail = file_get_contents(resource_path('views/admin/incident-reports/show.blade.php'));

        self::assertStringContainsString('IncidentTimestampFormatter::date(', $list);
        self::assertStringContainsString('IncidentTimestampFormatter::dateTime(', $detail);
        self::assertStringNotContainsString('Carbon::parse($incident->created_at)->format', $detail);
    }
}

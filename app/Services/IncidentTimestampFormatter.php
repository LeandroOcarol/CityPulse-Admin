<?php

namespace App\Services;

use Carbon\Carbon;
use DateTimeInterface;

final class IncidentTimestampFormatter
{
    public const DISPLAY_TIMEZONE = 'Asia/Manila';

    private function __construct()
    {
    }

    public static function dateTime(mixed $value): ?string
    {
        return self::format($value, 'F d, Y h:i A');
    }

    public static function date(mixed $value): ?string
    {
        return self::format($value, 'M d, Y');
    }

    public static function iso8601(mixed $value): ?string
    {
        return self::format($value, \DateTimeInterface::ATOM);
    }

    private static function format(mixed $value, string $format): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            $timestamp = $value instanceof DateTimeInterface
                ? Carbon::instance($value)
                : self::parseString((string) $value);

            return $timestamp
                ->setTimezone(self::DISPLAY_TIMEZONE)
                ->format($format);
        } catch (\Throwable) {
            return null;
        }
    }

    private static function parseString(string $value): Carbon
    {
        // Incident timestamp columns are timestamptz. Explicit offsets are
        // retained by Carbon; an offset-less database value is interpreted as
        // UTC rather than silently using the display timezone.
        $hasOffset = preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/i', trim($value));

        return Carbon::parse($value, $hasOffset ? null : 'UTC');
    }
}

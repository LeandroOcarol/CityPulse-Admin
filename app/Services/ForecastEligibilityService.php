<?php

namespace App\Services;

use Carbon\CarbonImmutable;

class ForecastEligibilityService
{
    /** @return array{eligible: bool, state: string, reasons: array<int, string>} */
    public function assess(array $forecast, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('Asia/Manila');
        $now = $now->setTimezone('Asia/Manila');
        $reasons = [];
        $mode = (string) ($forecast['input_mode'] ?? 'research');
        if ($mode !== 'operational') $reasons[] = 'Only operational forecasts may be published.';
        if (!array_key_exists('experimental', $forecast) || !is_bool($forecast['experimental'])) $reasons[] = 'Forecast experimental status must be explicit.';
        elseif ($forecast['experimental'] === true) $reasons[] = 'Experimental forecasts are not publishable.';
        if (strtoupper((string) ($forecast['deployment_eligibility'] ?? 'BLOCKED')) !== 'PENDING_REVIEW') $reasons[] = 'Forecast generation did not establish pending operational review.';
        if (strtoupper((string) ($forecast['geographic_validation_status'] ?? 'UNVERIFIED')) !== 'VERIFIED') $reasons[] = 'Geographic mapping evidence is not verified.';
        if (($forecast['evaluation_status'] ?? null) !== 'sufficient') $reasons[] = 'Temporal evaluation evidence is insufficient.';
        if (strtoupper((string) ($forecast['approval_status'] ?? 'PENDING_REVIEW')) === 'REJECTED') $reasons[] = 'The forecast was rejected.';
        $target = (string) ($forecast['prediction_period'] ?? '');
        $issued = (string) ($forecast['generation_timestamp'] ?? '');
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $target)) $reasons[] = 'Forecast target month is invalid.';
        if ($issued === '') $reasons[] = 'Forecast issuance timestamp is missing.';
        elseif (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/', $issued)) $reasons[] = 'Forecast issuance timestamp is invalid.';
        $targetStart = null;
        $targetEnd = null;
        if ($issued !== '' && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $target) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/', $issued)) {
            try {
                $issuedAt = CarbonImmutable::parse($issued)->setTimezone('Asia/Manila');
                $targetStart = CarbonImmutable::createFromFormat('!Y-m-d', $target . '-01', 'Asia/Manila');
                $targetEnd = $targetStart->endOfMonth();
                if ($issuedAt->gt($now)) $reasons[] = 'Forecast issuance cannot be in the future.';
                if ($issuedAt->gt($targetEnd)) $reasons[] = 'Forecast issuance cannot occur after the target month ends.';
            } catch (\Throwable) { $reasons[] = 'Forecast issuance timestamp is invalid.'; }
        }
        if ($targetEnd !== null && $now->startOfDay()->gt($targetEnd->startOfDay())) $reasons[] = 'The forecast validity period has expired.';
        foreach (['valid_from', 'valid_until'] as $field) {
            if (array_key_exists($field, $forecast) && $forecast[$field] !== null) {
                try {
                    $value = CarbonImmutable::parse((string) $forecast[$field], 'Asia/Manila')->setTimezone('Asia/Manila');
                    if ($field === 'valid_from' && $targetStart !== null && ($value->lt($targetStart) || $value->gt($targetEnd))) $reasons[] = 'Forecast validity start must fall within the target month.';
                    if ($field === 'valid_until' && $targetEnd !== null && !$value->isSameDay($targetEnd)) $reasons[] = 'Forecast validity end does not match the target month.';
                    if ($field === 'valid_until' && $value->lt($now->startOfDay())) $reasons[] = 'The forecast validity period has expired.';
                } catch (\Throwable) { $reasons[] = 'Forecast validity metadata is invalid.'; }
            }
        }
        return ['eligible' => $reasons === [], 'state' => $reasons === [] ? 'eligible' : 'blocked', 'reasons' => $reasons];
    }
}

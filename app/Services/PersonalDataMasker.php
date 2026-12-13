<?php

namespace App\Services;

final class PersonalDataMasker
{
    public static function phone(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $trimmed = trim($value);
        $digits = preg_replace('/\D/u', '', $trimmed) ?? '';

        if ($digits === '' || !preg_match('/^[\s()+.\-\d]+$/u', $trimmed) || strlen($digits) < 4) {
            return str_repeat("\u{2022}", max(1, mb_strlen($trimmed)));
        }

        return str_repeat("\u{2022}", strlen($digits) - 3) . substr($digits, -3);
    }

    public static function email(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $email = trim($value);
        $atPosition = mb_strrpos($email, '@');

        if ($atPosition === false) {
            return 'Unavailable';
        }

        $username = mb_substr($email, 0, $atPosition);
        $domain = mb_substr($email, $atPosition + 1);

        if (
            $username === '' ||
            $domain === '' ||
            str_contains($username, '@') ||
            str_contains($domain, '@') ||
            preg_match('/\s/u', $username) ||
            preg_match('/\s/u', $domain)
        ) {
            return 'Unavailable';
        }

        $usernameLength = mb_strlen($username);
        $visibleSuffix = $usernameLength > 2
            ? mb_substr($username, -2)
            : '';

        return str_repeat("\u{2022}", max(1, $usernameLength - 2)) . $visibleSuffix . '@' . $domain;
    }
}

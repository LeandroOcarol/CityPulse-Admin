<?php

namespace Tests\Unit;

use App\Services\PersonalDataMasker;
use PHPUnit\Framework\TestCase;

class PersonalDataMaskerTest extends TestCase
{
    public function test_phone_numbers_only_reveal_the_last_three_digits(): void
    {
        $local = PersonalDataMasker::phone('09123456468');
        $international = PersonalDataMasker::phone('+63 912 345 6468');

        self::assertStringEndsWith('468', $local);
        self::assertSame(11, mb_strlen($local));
        self::assertStringEndsWith('468', $international);
        self::assertSame(12, mb_strlen($international));
        self::assertSame(str_repeat("\u{2022}", 3), PersonalDataMasker::phone('123'));
        self::assertStringNotContainsString('123456', PersonalDataMasker::phone('call 123456'));
    }

    public function test_email_masks_the_username_and_preserves_only_the_domain(): void
    {
        $masked = PersonalDataMasker::email('sampleuser@gmail.com');

        self::assertSame(str_repeat("\u{2022}", 8) . 'er@gmail.com', $masked);
        self::assertStringNotContainsString('sampleus', $masked);
        self::assertSame("\u{2022}@example.com", PersonalDataMasker::email("\u{65c5}\u{4eba}@example.com"));
        self::assertSame('Unavailable', PersonalDataMasker::email('not-an-email'));
        self::assertSame('Unavailable', PersonalDataMasker::email('bad user@example.com'));
        self::assertSame('Unavailable', PersonalDataMasker::email('bad@user@example.com'));
    }

    public function test_missing_contact_values_are_distinguished_from_unavailable_email(): void
    {
        self::assertNull(PersonalDataMasker::phone(null));
        self::assertNull(PersonalDataMasker::email(null));
        self::assertSame('Unavailable', PersonalDataMasker::email('missing-at-symbol'));
    }
}

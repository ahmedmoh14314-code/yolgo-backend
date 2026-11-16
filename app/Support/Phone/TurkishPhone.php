<?php

declare(strict_types=1);

namespace App\Support\Phone;

/**
 * Turkish mobile numbers.
 *
 * Yolgo stores and transports phone numbers in E.164 (`+905XXXXXXXXX`).
 * Users type them in many local shapes; normalize() maps the common ones to
 * E.164 and leaves anything else untouched so validation can reject it.
 *
 * Accepted inputs (spaces, dashes, dots and parentheses are ignored):
 *   +90 532 123 45 67   0090 532 123 45 67   90 532 123 45 67
 *   0532 123 45 67      532 123 45 67
 */
final class TurkishPhone
{
    public const COUNTRY_CODE = '+90';

    /** E.164 Turkish mobile: +90, then a 5, then 9 more digits. */
    public const E164_PATTERN = '/^\+905\d{9}$/';

    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }

        $compact = preg_replace('/[\s\-().]/u', '', trim($input)) ?? '';

        $national = match (true) {
            (bool) preg_match('/^\+905\d{9}$/', $compact) => substr($compact, 3),
            (bool) preg_match('/^00905\d{9}$/', $compact) => substr($compact, 4),
            (bool) preg_match('/^905\d{9}$/', $compact) => substr($compact, 2),
            (bool) preg_match('/^05\d{9}$/', $compact) => substr($compact, 1),
            (bool) preg_match('/^5\d{9}$/', $compact) => $compact,
            default => null,
        };

        return $national === null ? $input : self::COUNTRY_CODE.$national;
    }

    public static function isValid(?string $phone): bool
    {
        return $phone !== null && preg_match(self::E164_PATTERN, $phone) === 1;
    }
}

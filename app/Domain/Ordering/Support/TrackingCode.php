<?php

declare(strict_types=1);

namespace App\Domain\Ordering\Support;

/**
 * An order's tracking code (audit S-2, owner decision 2026-12-21): six characters from an
 * alphabet without 0/O/1/I, printed on the order messages (in the tracking link) and the invoice.
 * Public tracking needs the order number, the last 4 phone digits AND this code (rule 22), so the
 * 10⁴ phone-digit space is multiplied by 32⁶ ≈ 1.07 × 10⁹.
 *
 * Generated once when the order is created (Order::creating) and never changed.
 */
final class TrackingCode
{
    /** 32 symbols: 2–9 and A–Z without I and O. */
    public const string ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public const int LENGTH = 6;

    public static function generate(): string
    {
        $code = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, $max)];
        }

        return $code;
    }

    /** "ab c-23x", "AB C 23X" → "ABC23X"; null when it cannot be a code. */
    public static function normalise(string $input): ?string
    {
        $code = strtoupper((string) preg_replace('/[\s\-]+/u', '', $input));

        return strlen($code) === self::LENGTH && strspn($code, self::ALPHABET) === self::LENGTH ? $code : null;
    }
}

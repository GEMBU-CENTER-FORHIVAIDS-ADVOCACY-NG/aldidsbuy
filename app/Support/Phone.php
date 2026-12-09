<?php

namespace App\Support;

/**
 * Phone normalisation to E.164.
 * Local formats like 08061559532 become +2348061559532 (default country 234).
 */
class Phone
{
    public static function normalize(?string $phone, string $defaultCountryCode = '234'): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $cleaned = preg_replace('/[\s\-\(\)]/', '', trim($phone));

        if (str_starts_with($cleaned, '+')) {
            $digits = substr($cleaned, 1);
        } elseif (str_starts_with($cleaned, '00')) {
            $digits = substr($cleaned, 2);
        } elseif (str_starts_with($cleaned, '0')) {
            $digits = $defaultCountryCode.ltrim(substr($cleaned, 1), '0');
        } else {
            $digits = $cleaned;
        }

        if (! preg_match('/^\d{8,15}$/', $digits)) {
            return null;
        }

        return '+'.$digits;
    }

    /** Digits only (WhatsApp Cloud API expects no leading +). */
    public static function digits(?string $phone, string $defaultCountryCode = '234'): ?string
    {
        $normalized = self::normalize($phone, $defaultCountryCode);

        return $normalized === null ? null : substr($normalized, 1);
    }
}
